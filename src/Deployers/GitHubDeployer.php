<?php
/**
 * GitHub Deployer for Open Static Press.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Deployers;

/**
 * Uploads crawled static files to a GitHub repository using the GitHub Trees API and WordPress HTTP API.
 */
final class GitHubDeployer {

	/**
	 * Deploy directory contents to a GitHub repository via GitHub Trees API.
	 *
	 * @param string $source_dir Absolute path of the directory containing crawled static files.
	 * @param array  $config Configuration array containing repository settings:
	 *                          - token: GitHub Personal Access Token
	 *                          - repo: Repository in owner/repo format
	 *                          - branch: Branch name (e.g. 'main' or 'gh-pages')
	 *                          - commit_message: Commit message (optional)
	 * @return array|\WP_Error Response array on success, WP_Error on failure.
	 */
	public static function deploy( string $source_dir, array $config ) {
		$token          = $config['token'] ?? '';
		$repo           = $config['repo'] ?? '';
		$branch         = $config['branch'] ?? 'main';
		$commit_message = $config['commit_message'] ?? 'Deploy static site via Open Static Press';

		if ( empty( $token ) || empty( $repo ) ) {
			return new \WP_Error( 'osp_github_config_error', __( 'GitHub token and repository (owner/repo) are required.', 'open-static-press' ) );
		}

		$source_dir = rtrim( $source_dir, '/\\' );
		if ( ! is_dir( $source_dir ) ) {
			return new \WP_Error( 'osp_github_dir_error', __( 'Source directory does not exist.', 'open-static-press' ) );
		}

		$api_base = 'https://api.github.com/repos/' . sanitize_text_field( $repo );
		$headers  = [
			'Authorization' => 'Bearer ' . sanitize_text_field( $token ),
			'Accept'        => 'application/vnd.github+json',
			'User-Agent'    => 'Open-Static-Press-WordPress-Plugin',
			'X-GitHub-Api-Version' => '2022-11-28',
		];

		// 1. Get the latest commit SHA of the branch to get base tree
		$ref_url = $api_base . '/git/ref/heads/' . sanitize_text_field( $branch );
		$ref_response = wp_remote_get( $ref_url, [ 'headers' => $headers, 'timeout' => 30 ] );

		if ( is_wp_error( $ref_response ) ) {
			return $ref_response;
		}

		$ref_code = wp_remote_retrieve_response_code( $ref_response );
		$ref_body = json_decode( wp_remote_retrieve_body( $ref_response ), true );

		$base_tree_sha = '';
		if ( 200 === $ref_code && isset( $ref_body['object']['sha'] ) ) {
			$commit_url = $api_base . '/git/commits/' . $ref_body['object']['sha'];
			$commit_response = wp_remote_get( $commit_url, [ 'headers' => $headers, 'timeout' => 30 ] );
			if ( ! is_wp_error( $commit_response ) && 200 === wp_remote_retrieve_response_code( $commit_response ) ) {
				$commit_body = json_decode( wp_remote_retrieve_body( $commit_response ), true );
				$base_tree_sha = $commit_body['tree']['sha'] ?? '';
			}
		}

		// 2. Iterate through files and create blobs
		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $source_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		$tree_items = [];

		foreach ( $files as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}

			$file_path = $file->getRealPath();
			if ( false === $file_path ) {
				continue;
			}

			$relative_path = substr( $file_path, strlen( $source_dir ) + 1 );
			$relative_path = str_replace( '\\', '/', $relative_path );

			$content = file_get_contents( $file_path );
			if ( false === $content ) {
				continue;
			}

			// Create blob on GitHub
			$blob_url = $api_base . '/git/blobs';
			$blob_body = [
				'content'  => base64_encode( $content ),
				'encoding' => 'base64',
			];

			$blob_response = wp_remote_post( $blob_url, [
				'headers' => $headers,
				'body'    => wp_json_encode( $blob_body ),
				'timeout' => 45,
			] );

			if ( is_wp_error( $blob_response ) ) {
				return $blob_response;
			}

			$blob_code = wp_remote_retrieve_response_code( $blob_response );
			$blob_data = json_decode( wp_remote_retrieve_body( $blob_response ), true );

			if ( 201 !== $blob_code || empty( $blob_data['sha'] ) ) {
				return new \WP_Error( 'osp_github_blob_error', sprintf( __( 'Failed to create GitHub blob for file: %s', 'open-static-press' ), $relative_path ) );
			}

			$tree_items[] = [
				'path' => $relative_path,
				'mode' => '100644',
				'type' => 'blob',
				'sha'  => $blob_data['sha'],
			];
		}

		if ( empty( $tree_items ) ) {
			return new \WP_Error( 'osp_github_empty_tree', __( 'No files found to deploy to GitHub.', 'open-static-press' ) );
		}

		// 3. Create a new tree
		$tree_url = $api_base . '/git/trees';
		$tree_payload = [
			'tree' => $tree_items,
		];
		if ( ! empty( $base_tree_sha ) ) {
			$tree_payload['base_tree'] = $base_tree_sha;
		}

		$tree_response = wp_remote_post( $tree_url, [
			'headers' => $headers,
			'body'    => wp_json_encode( $tree_payload ),
			'timeout' => 45,
		] );

		if ( is_wp_error( $tree_response ) ) {
			return $tree_response;
		}

		$tree_code = wp_remote_retrieve_response_code( $tree_response );
		$tree_data = json_decode( wp_remote_retrieve_body( $tree_response ), true );

		if ( 201 !== $tree_code || empty( $tree_data['sha'] ) ) {
			return new \WP_Error( 'osp_github_tree_error', __( 'Failed to create GitHub tree.', 'open-static-press' ) );
		}

		$new_tree_sha = $tree_data['sha'];

		// 4. Create a commit
		$commits_url = $api_base . '/git/commits';
		$commit_payload = [
			'message' => sanitize_text_field( $commit_message ),
			'tree'    => $new_tree_sha,
		];
		if ( ! empty( $ref_body['object']['sha'] ) ) {
			$commit_payload['parents'] = [ $ref_body['object']['sha'] ];
		}

		$commit_response = wp_remote_post( $commits_url, [
			'headers' => $headers,
			'body'    => wp_json_encode( $commit_payload ),
			'timeout' => 45,
		] );

		if ( is_wp_error( $commit_response ) ) {
			return $commit_response;
		}

		$commit_code = wp_remote_retrieve_response_code( $commit_response );
		$commit_data = json_decode( wp_remote_retrieve_body( $commit_response ), true );

		if ( 201 !== $commit_code || empty( $commit_data['sha'] ) ) {
			return new \WP_Error( 'osp_github_commit_error', __( 'Failed to create GitHub commit.', 'open-static-press' ) );
		}

		$new_commit_sha = $commit_data['sha'];

		// 5. Update reference (branch pointer)
		$update_ref_url = $api_base . '/git/refs/heads/' . sanitize_text_field( $branch );
		$update_ref_payload = [
			'sha'   => $new_commit_sha,
			'force' => false,
		];

		// If ref already exists, update it. If not, create ref.
		$method = ( 200 === $ref_code ) ? 'PATCH' : 'POST';
		// Note: WordPress wp_remote_request supports method override
		$update_ref_response = wp_remote_request( $update_ref_url, [
			'method'  => ( 200 === $ref_code ) ? 'PATCH' : 'POST',
			'headers' => $headers,
			'body'    => wp_json_encode( $update_ref_payload ),
			'timeout' => 45,
		] );

		if ( is_wp_error( $update_ref_response ) ) {
			return $update_ref_response;
		}

		$update_ref_code = wp_remote_retrieve_response_code( $update_ref_response );
		if ( 200 !== $update_ref_code && 201 !== $update_ref_code ) {
			return new \WP_Error( 'osp_github_ref_error', __( 'Failed to update GitHub branch reference.', 'open-static-press' ) );
		}

		return [
			'success'    => true,
			'commit_sha' => $new_commit_sha,
			'branch'     => $branch,
			'repo'       => $repo,
		];
	}
}
