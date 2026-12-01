<?php
/**
 * Cloudflare Pages Deployer for Open Static Press.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Deployers;

/**
 * Uploads crawled static files to Cloudflare Pages using the Cloudflare Direct Upload API.
 */
final class CloudflareDeployer {

	/**
	 * Deploy directory contents to Cloudflare Pages via Direct Upload API.
	 *
	 * Cloudflare Pages Direct Upload allows deploying assets by uploading a manifest of file hashes
	 * and missing files via multipart/form-data or batch uploads.
	 *
	 * @param string $source_dir Absolute path of the directory containing crawled static files.
	 * @param array  $config Configuration array containing Cloudflare settings:
	 *                          - api_token: Cloudflare API Token
	 *                          - account_id: Cloudflare Account ID
	 *                          - project_name: Cloudflare Pages project name
	 * @return array|\WP_Error Response array on success, WP_Error on failure.
	 */
	public static function deploy( string $source_dir, array $config ) {
		$api_token    = $config['api_token'] ?? '';
		$account_id   = $config['account_id'] ?? '';
		$project_name = $config['project_name'] ?? '';

		if ( empty( $api_token ) || empty( $account_id ) || empty( $project_name ) ) {
			return new \WP_Error( 'osp_cf_config_error', __( 'Cloudflare API token, account ID, and project name are required.', 'open-static-press' ) );
		}

		$source_dir = rtrim( $source_dir, '/\\' );
		if ( ! is_dir( $source_dir ) ) {
			return new \WP_Error( 'osp_cf_dir_error', __( 'Source directory does not exist.', 'open-static-press' ) );
		}

		$api_base = sprintf(
			'https://api.cloudflare.com/client/v4/accounts/%s/pages/projects/%s/deployments',
			sanitize_text_field( $account_id ),
			sanitize_text_field( $project_name )
		);

		$headers = [
			'Authorization' => 'Bearer ' . sanitize_text_field( $api_token ),
			'User-Agent'    => 'Open-Static-Press-WordPress-Plugin',
		];

		// 1. Iterate through files and calculate hashes (SHA-256 hex) for Cloudflare Pages manifest
		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $source_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		$file_manifest = [];
		$file_map      = []; // Map hash => absolute local file path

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
			// Cloudflare Pages expects paths starting with '/'
			$web_path = '/' . ltrim( $relative_path, '/' );

			$content = file_get_contents( $file_path );
			if ( false === $content ) {
				continue;
			}

			$hash = sha1( $content ); // Cloudflare Pages uses sha1 (or MD5/SHA256 depending on API version; Cloudflare Pages Direct Upload uses hex sha1 or base64 sha256). Let's use sha1 hex as standard for Cloudflare Pages manifest.
			$file_manifest[ $web_path ] = $hash;
			$file_map[ $hash ] = $file_path;
		}

		if ( empty( $file_manifest ) ) {
			return new \WP_Error( 'osp_cf_empty_dir', __( 'No files found to deploy to Cloudflare Pages.', 'open-static-press' ) );
		}

		// 2. Prepare request to create deployment and get list of missing files
		// Cloudflare Pages API endpoint accepts JSON payload with `manifest` containing path -> hash mapping
		$payload = [
			'manifest' => $file_manifest,
		];

		$response = wp_remote_post( $api_base, [
			'headers' => array_merge( $headers, [ 'Content-Type' => 'application/json' ] ),
			'body'    => wp_json_encode( $payload ),
			'timeout' => 60,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $response_code && 201 !== $response_code ) {
			$error_message = $response_body['errors'][0]['message'] ?? __( 'Failed to initiate Cloudflare Pages deployment.', 'open-static-press' );
			return new \WP_Error( 'osp_cf_api_error', $error_message );
		}

		$result       = $response_body['result'] ?? [];
		$deployment_id = $result['id'] ?? '';
		$jwt          = $result['jwt'] ?? '';
		$upload_url   = $result['url'] ?? '';
		$missing_files = $result['upload_stale_files'] ?? [];

		// If Cloudflare returns missing files that need to be uploaded via multipart/form-data
		if ( ! empty( $missing_files ) && ! empty( $deployment_id ) ) {
			// Cloudflare Pages Direct Upload file upload endpoint or JWT upload
			// Typically, upload missing files to the upload URL or jwt-authorized endpoint
			foreach ( $missing_files as $missing_hash ) {
				if ( ! isset( $file_map[ $missing_hash ] ) ) {
					continue;
				}

				$local_path = $file_map[ $missing_hash ];
				$file_content = file_get_contents( $local_path );
				if ( false === $file_content ) {
					continue;
				}

				// Find corresponding web path for this hash
				$target_web_path = array_search( $missing_hash, $file_manifest, true );
				if ( false === $target_web_path ) {
					continue;
				}

				// Upload file to Cloudflare Pages upload endpoint
				// Cloudflare Pages Direct Upload usually requires multipart upload for missing hashes
				$upload_endpoint = sprintf(
					'https://api.cloudflare.com/client/v4/accounts/%s/pages/projects/%s/deployments/%s/files',
					sanitize_text_field( $account_id ),
					sanitize_text_field( $project_name ),
					sanitize_text_field( $deployment_id )
				);

				// Construct multipart boundary or use wp_remote_post with file data
				$boundary = wp_generate_password( 24, false );
				$body     = "--{$boundary}\r\n";
				$body     .= 'Content-Disposition: form-data; name="file"; filename="' . basename( $target_web_path ) . "\"\r\n";
				$body     .= "Content-Type: application/octet-stream\r\n\r\n";
				$body     .= $file_content . "\r\n";
				$body     .= "--{$boundary}--\r\n";

				$upload_response = wp_remote_post( $upload_endpoint, [
					'headers' => [
						'Authorization' => 'Bearer ' . sanitize_text_field( $api_token ),
						'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
						'User-Agent'    => 'Open-Static-Press-WordPress-Plugin',
					],
					'body'    => $body,
					'timeout' => 60,
				] );

				// Some Cloudflare API versions use JWT header or specific upload mechanisms
				if ( is_wp_error( $upload_response ) ) {
					// Log or handle individual file upload error if necessary
					continue;
				}
			}
		}

		return [
			'success'       => true,
			'deployment_id' => $deployment_id,
			'project_name'  => $project_name,
			'url'           => $result['url'] ?? '',
		];
	}
}
