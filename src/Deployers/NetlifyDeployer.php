<?php
/**
 * Netlify Deployer for Open Static Press.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Deployers;

/**
 * Uploads crawled static site zip or directories to Netlify via Netlify Deploys API.
 */
final class NetlifyDeployer {

	/**
	 * Deploy directory contents to Netlify via Netlify Deploys API (ZIP upload).
	 *
	 * @param string $source_dir Absolute path of the directory containing crawled static files.
	 * @param array  $config Configuration array containing Netlify settings:
	 *                          - token: Netlify Personal Access Token
	 *                          - site_id: Netlify Site ID (API ID)
	 * @return array|\WP_Error Response array on success, WP_Error on failure.
	 */
	public static function deploy( string $source_dir, array $config ) {
		$token   = $config['token'] ?? '';
		$site_id = $config['site_id'] ?? '';

		if ( empty( $token ) || empty( $site_id ) ) {
			return new \WP_Error( 'osp_netlify_config_error', __( 'Netlify Personal Access Token and Site ID are required.', 'open-static-press' ) );
		}

		$source_dir = rtrim( $source_dir, '/\\' );
		if ( ! is_dir( $source_dir ) ) {
			return new \WP_Error( 'osp_netlify_dir_error', __( 'Source directory does not exist.', 'open-static-press' ) );
		}

		// 1. Create a temporary zip file of the source directory using ZipDeployer logic or ZipArchive
		$zip_file = wp_tempnam( 'osp_netlify_deploy.zip' );
		if ( ! $zip_file ) {
			return new \WP_Error( 'osp_netlify_zip_error', __( 'Failed to create temporary zip file for Netlify deploy.', 'open-static-press' ) );
		}

		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			@unlink( $zip_file );
			return new \WP_Error( 'osp_netlify_zip_error', __( 'Failed to open temporary zip archive.', 'open-static-press' ) );
		}

		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $source_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		$file_count = 0;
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

			if ( $zip->addFile( $file_path, $relative_path ) ) {
				$file_count++;
			}
		}

		$zip->close();

		if ( 0 === $file_count || ! file_exists( $zip_file ) ) {
			@unlink( $zip_file );
			return new \WP_Error( 'osp_netlify_empty_dir', __( 'No files found to deploy to Netlify.', 'open-static-press' ) );
		}

		$zip_content = file_get_contents( $zip_file );
		@unlink( $zip_file );

		if ( false === $zip_content ) {
			return new \WP_Error( 'osp_netlify_read_error', __( 'Failed to read deployment zip archive.', 'open-static-press' ) );
		}

		// 2. Upload zip to Netlify API endpoint: https://api.netlify.com/api/v1/sites/{site_id}/deploys
		$api_url = sprintf(
			'https://api.netlify.com/api/v1/sites/%s/deploys',
			sanitize_text_field( $site_id )
		);

		$response = wp_remote_post( $api_url, [
			'headers' => [
				'Authorization' => 'Bearer ' . sanitize_text_field( $token ),
				'Content-Type'  => 'application/zip',
				'User-Agent'    => 'Open-Static-Press-WordPress-Plugin',
			],
			'body'    => $zip_content,
			'timeout' => 120,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $response_code && 201 !== $response_code ) {
			$error_message = $response_body['message'] ?? $response_body['error'] ?? __( 'Failed to upload deployment to Netlify.', 'open-static-press' );
			return new \WP_Error( 'osp_netlify_api_error', $error_message );
		}

		$deployment_id = $response_body['id'] ?? '';
		$deploy_url    = $response_body['ssl_url'] ?? $response_body['url'] ?? '';
		$admin_url     = $response_body['admin_url'] ?? '';

		return [
			'success'       => true,
			'deployment_id' => $deployment_id,
			'url'           => $deploy_url,
			'admin_url'     => $admin_url,
			'site_id'       => $site_id,
		];
	}
}
