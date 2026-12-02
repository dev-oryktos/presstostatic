<?php
/**
 * Cloudflare Pages & Workers Static Assets Deployer for PressToStatic.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Deployers;

final class CloudflareDeployer {

	public static function deploy( string $source_dir, array $config ) {
		$api_token    = sanitize_text_field( $config['api_token'] ?? '' );
		$account_id   = sanitize_text_field( $config['account_id'] ?? '' );
		$project_name = sanitize_title( $config['project_name'] ?? '' );
		$mode         = sanitize_text_field( $config['mode'] ?? 'pages' );

		if ( empty( $api_token ) || empty( $account_id ) || empty( $project_name ) ) {
			return new \WP_Error( 'osp_cf_config_error', __( 'Cloudflare API token, Account ID, and Project/Worker name are required.', 'presstostatic' ) );
		}

		$source_dir = rtrim( $source_dir, '/\\' );
		if ( is_dir( $source_dir . '/export' ) ) {
			$source_dir .= '/export';
		}
		if ( is_dir( $source_dir . '/export' ) ) {
			$source_dir .= '/export';
		}
		if ( ! is_dir( $source_dir ) ) {
			return new \WP_Error( 'osp_cf_dir_error', __( 'Source export directory does not exist. Run Step 2 first.', 'presstostatic' ) );
		}

		$files_data = self::collect_files( $source_dir );
		if ( empty( $files_data ) ) {
			return new \WP_Error( 'osp_cf_empty_dir', __( 'No files found in export directory to deploy.', 'presstostatic' ) );
		}

		if ( 'workers' === $mode ) {
			return self::deploy_to_workers( $account_id, $project_name, $api_token, $files_data );
		}

		return self::deploy_to_pages( $account_id, $project_name, $api_token, $files_data );
	}

	private static function collect_files( string $source_dir ): array {
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $source_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		$result = [];
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$real_path = $file->getRealPath();
			if ( false === $real_path ) {
				continue;
			}

			$rel_path = str_replace( '\\', '/', substr( $real_path, strlen( $source_dir ) + 1 ) );
			$web_path = '/' . ltrim( $rel_path, '/' );
			$content  = file_get_contents( $real_path );
			if ( false === $content ) {
				continue;
			}

			$hash               = substr( hash( 'sha256', $content ), 0, 32 );
			$result[ $web_path ] = [
				'path'    => $real_path,
				'hash'    => $hash,
				'content' => $content,
				'mime'    => self::detect_mime( $web_path ),
			];
		}

		return $result;
	}

	private static function deploy_to_pages( string $account_id, string $project_name, string $api_token, array $files_data ) {
		$auth_headers = [
			'Authorization' => 'Bearer ' . $api_token,
			'User-Agent'    => 'PressToStatic-WordPress-Plugin',
		];

		$project_url = sprintf( 'https://api.cloudflare.com/client/v4/accounts/%s/pages/projects/%s', $account_id, $project_name );
		$check       = wp_remote_get( $project_url, [ 'headers' => $auth_headers, 'timeout' => 30 ] );

		if ( ! is_wp_error( $check ) && 404 === wp_remote_retrieve_response_code( $check ) ) {
			$create = wp_remote_post(
				sprintf( 'https://api.cloudflare.com/client/v4/accounts/%s/pages/projects', $account_id ),
				[
					'headers' => array_merge( $auth_headers, [ 'Content-Type' => 'application/json' ] ),
					'body'    => wp_json_encode( [
						'name'              => $project_name,
						'production_branch' => 'main',
					] ),
					'timeout' => 30,
				]
			);
			if ( is_wp_error( $create ) ) {
				return $create;
			}
			if ( wp_remote_retrieve_response_code( $create ) >= 400 ) {
				$err = json_decode( wp_remote_retrieve_body( $create ), true );
				return new \WP_Error( 'osp_cf_create_err', $err['errors'][0]['message'] ?? 'Could not create Cloudflare Pages project.' );
			}
		}

		$token_res = wp_remote_get( $project_url . '/upload-token', [ 'headers' => $auth_headers, 'timeout' => 30 ] );
		if ( is_wp_error( $token_res ) ) {
			return $token_res;
		}
		$token_body = json_decode( wp_remote_retrieve_body( $token_res ), true );
		$jwt        = $token_body['result']['jwt'] ?? '';
		if ( empty( $jwt ) ) {
			return new \WP_Error( 'osp_cf_jwt_err', $token_body['errors'][0]['message'] ?? 'Failed to obtain Cloudflare Pages upload token.' );
		}

		$upload_payload = [];
		$manifest       = [];
		$hashes         = [];

		foreach ( $files_data as $web_path => $item ) {
			$manifest[ $web_path ] = $item['hash'];
			$hashes[]              = $item['hash'];
			$upload_payload[]      = [
				'key'      => $item['hash'],
				'value'    => base64_encode( $item['content'] ),
				'metadata' => [ 'contentType' => $item['mime'] ],
				'base64'   => true,
			];
		}

		$upload_res = wp_remote_post(
			'https://api.cloudflare.com/client/v4/pages/assets/upload',
			[
				'headers' => [
					'Authorization' => 'Bearer ' . $jwt,
					'Content-Type'  => 'application/json',
				],
				'body'    => wp_json_encode( $upload_payload ),
				'timeout' => 90,
			]
		);
		if ( is_wp_error( $upload_res ) ) {
			return $upload_res;
		}
		if ( wp_remote_retrieve_response_code( $upload_res ) >= 400 ) {
			$err = json_decode( wp_remote_retrieve_body( $upload_res ), true );
			return new \WP_Error( 'osp_cf_upload_err', $err['errors'][0]['message'] ?? 'Failed uploading files to Cloudflare Pages.' );
		}

		wp_remote_post(
			'https://api.cloudflare.com/client/v4/pages/assets/upsert-hashes',
			[
				'headers' => [
					'Authorization' => 'Bearer ' . $jwt,
					'Content-Type'  => 'application/json',
				],
				'body'    => wp_json_encode( [ 'hashes' => array_values( array_unique( $hashes ) ) ] ),
				'timeout' => 30,
			]
		);

		$boundary = wp_generate_password( 24, false );
		$body     = "--{$boundary}\r\n"
			. "Content-Disposition: form-data; name=\"manifest\"\r\n\r\n"
			. wp_json_encode( $manifest ) . "\r\n"
			. "--{$boundary}--\r\n";

		$deploy_res = wp_remote_post(
			$project_url . '/deployments',
			[
				'headers' => [
					'Authorization' => 'Bearer ' . $api_token,
					'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
				],
				'body'    => $body,
				'timeout' => 60,
			]
		);
		if ( is_wp_error( $deploy_res ) ) {
			return $deploy_res;
		}
		$deploy_code = wp_remote_retrieve_response_code( $deploy_res );
		$deploy_body = json_decode( wp_remote_retrieve_body( $deploy_res ), true );
		if ( $deploy_code >= 400 ) {
			return new \WP_Error( 'osp_cf_deploy_err', $deploy_body['errors'][0]['message'] ?? 'Cloudflare Pages deployment failed.' );
		}

		$live_url = $deploy_body['result']['url'] ?? sprintf( 'https://%s.pages.dev', $project_name );

		return [
			'success'       => true,
			'deployment_id' => $deploy_body['result']['id'] ?? '',
			'project_name'  => $project_name,
			'url'           => $live_url,
		];
	}

	private static function deploy_to_workers( string $account_id, string $worker_name, string $api_token, array $files_data ) {
		$auth_headers = [
			'Authorization' => 'Bearer ' . $api_token,
			'User-Agent'    => 'PressToStatic-WordPress-Plugin',
		];

		$manifest = [];
		$by_hash  = [];
		foreach ( $files_data as $web_path => $item ) {
			$manifest[ $web_path ] = [
				'hash' => $item['hash'],
				'size' => strlen( $item['content'] ),
			];
			$by_hash[ $item['hash'] ] = $item;
		}

		$session_url = sprintf( 'https://api.cloudflare.com/client/v4/accounts/%s/workers/scripts/%s/assets-upload-session', $account_id, $worker_name );
		$session_res = wp_remote_post(
			$session_url,
			[
				'headers' => array_merge( $auth_headers, [ 'Content-Type' => 'application/json' ] ),
				'body'    => wp_json_encode( [ 'manifest' => $manifest ] ),
				'timeout' => 45,
			]
		);
		if ( is_wp_error( $session_res ) ) {
			return $session_res;
		}
		$session_code = wp_remote_retrieve_response_code( $session_res );
		$session_body = json_decode( wp_remote_retrieve_body( $session_res ), true );
		if ( $session_code >= 400 ) {
			return new \WP_Error( 'osp_cf_worker_session_err', $session_body['errors'][0]['message'] ?? 'Failed to start Cloudflare Workers asset session.' );
		}

		$jwt     = $session_body['result']['jwt'] ?? '';
		$buckets = $session_body['result']['buckets'] ?? [];

		foreach ( $buckets as $bucket ) {
			$boundary = wp_generate_password( 24, false );
			$body     = '';
			foreach ( $bucket as $hash ) {
				if ( ! isset( $by_hash[ $hash ] ) ) {
					continue;
				}
				$item  = $by_hash[ $hash ];
				$body .= "--{$boundary}\r\n";
				$body .= 'Content-Disposition: form-data; name="' . $hash . '"; filename="' . basename( $item['path'] ) . "\"\r\n";
				$body .= 'Content-Type: ' . $item['mime'] . "\r\n\r\n";
				$body .= base64_encode( $item['content'] ) . "\r\n";
			}
			$body .= "--{$boundary}--\r\n";

			$up_res = wp_remote_post(
				sprintf( 'https://api.cloudflare.com/client/v4/accounts/%s/workers/assets/upload?base64=true', $account_id ),
				[
					'headers' => [
						'Authorization' => 'Bearer ' . $jwt,
						'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
					],
					'body'    => $body,
					'timeout' => 90,
				]
			);
			if ( is_wp_error( $up_res ) ) {
				return $up_res;
			}
			$up_body = json_decode( wp_remote_retrieve_body( $up_res ), true );
			if ( ! empty( $up_body['result']['jwt'] ) ) {
				$jwt = $up_body['result']['jwt'];
			}
		}

		// Plugin-managed Worker script with production caching & security headers.
		$worker_js = <<<'JS'
export default {
  async fetch(request, env) {
    const res = await env.ASSETS.fetch(request);
    const headers = new Headers(res.headers);
    const pathname = new URL(request.url).pathname;

    headers.set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
    headers.set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
    headers.set('X-Content-Type-Options', 'nosniff');
    headers.set('X-Frame-Options', 'SAMEORIGIN');
    headers.set('Referrer-Policy', 'strict-origin-when-cross-origin');
    headers.set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

    if (/\.(css|js|png|jpg|jpeg|webp|gif|svg|ico|woff|woff2|ttf|eot)$/i.test(pathname)) {
      headers.set('Cache-Control', 'public, max-age=31536000, immutable');
    } else {
      headers.set('Cache-Control', 'public, max-age=300, s-maxage=3600, stale-while-revalidate=86400');
    }

    return new Response(res.body, {
      status: res.status,
      statusText: res.statusText,
      headers,
    });
  },
};
JS;

		$metadata = [
			'main_module'        => 'worker.js',
			'compatibility_date' => '2024-11-01',
			'assets'             => [
				'jwt'    => $jwt,
				'config' => [
					'not_found_handling' => '404-page',
					'html_handling'      => 'auto-trailing-slash',
				],
			],
			'bindings'           => [
				[ 'type' => 'assets', 'name' => 'ASSETS' ],
			],
		];

		$boundary = wp_generate_password( 24, false );
		$body     = "--{$boundary}\r\n"
			. "Content-Disposition: form-data; name=\"metadata\"\r\n"
			. "Content-Type: application/json\r\n\r\n"
			. wp_json_encode( $metadata ) . "\r\n"
			. "--{$boundary}\r\n"
			. "Content-Disposition: form-data; name=\"worker.js\"; filename=\"worker.js\"\r\n"
			. "Content-Type: application/javascript+module\r\n\r\n"
			. $worker_js . "\r\n"
			. "--{$boundary}--\r\n";

		$put_res = wp_remote_request(
			sprintf( 'https://api.cloudflare.com/client/v4/accounts/%s/workers/scripts/%s', $account_id, $worker_name ),
			[
				'method'  => 'PUT',
				'headers' => [
					'Authorization' => 'Bearer ' . $api_token,
					'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
				],
				'body'    => $body,
				'timeout' => 60,
			]
		);
		if ( is_wp_error( $put_res ) ) {
			return $put_res;
		}
		$put_code = wp_remote_retrieve_response_code( $put_res );
		$put_body = json_decode( wp_remote_retrieve_body( $put_res ), true );
		if ( $put_code >= 400 ) {
			return new \WP_Error( 'osp_cf_worker_put_err', $put_body['errors'][0]['message'] ?? 'Failed to publish Cloudflare Worker.' );
		}

		wp_remote_post(
			sprintf( 'https://api.cloudflare.com/client/v4/accounts/%s/workers/scripts/%s/subdomain', $account_id, $worker_name ),
			[
				'headers' => array_merge( $auth_headers, [ 'Content-Type' => 'application/json' ] ),
				'body'    => wp_json_encode( [ 'enabled' => true ] ),
				'timeout' => 20,
			]
		);

		$sub_res  = wp_remote_get(
			sprintf( 'https://api.cloudflare.com/client/v4/accounts/%s/workers/subdomain', $account_id ),
			[ 'headers' => $auth_headers, 'timeout' => 20 ]
		);
		$sub_body = ! is_wp_error( $sub_res ) ? json_decode( wp_remote_retrieve_body( $sub_res ), true ) : [];
		$sub      = $sub_body['result']['subdomain'] ?? '';
		$live_url = $sub ? sprintf( 'https://%s.%s.workers.dev', $worker_name, $sub ) : '';

		return [
			'success'       => true,
			'deployment_id' => $put_body['result']['id'] ?? $worker_name,
			'project_name'  => $worker_name,
			'url'           => $live_url,
		];
	}

	private static function detect_mime( string $path ): string {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$map = [
			'html'  => 'text/html; charset=utf-8',
			'css'   => 'text/css; charset=utf-8',
			'js'    => 'application/javascript; charset=utf-8',
			'json'  => 'application/json; charset=utf-8',
			'svg'   => 'image/svg+xml',
			'png'   => 'image/png',
			'jpg'   => 'image/jpeg',
			'jpeg'  => 'image/jpeg',
			'webp'  => 'image/webp',
			'gif'   => 'image/gif',
			'ico'   => 'image/x-icon',
			'woff'  => 'font/woff',
			'woff2' => 'font/woff2',
			'ttf'   => 'font/ttf',
			'xml'   => 'application/xml',
			'txt'   => 'text/plain; charset=utf-8',
		];
		return $map[ $ext ] ?? 'application/octet-stream';
	}
}
