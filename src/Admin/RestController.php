<?php
/**
 * RestController.php
 *
 * Registers WordPress REST API endpoints for PressToStatic admin dashboard.
 *
 * @package OpenStaticPress\Admin
 */

declare(strict_types=1);

namespace OpenStaticPress\Admin;

use OpenStaticPress\Crawler\QueueWorker;
use OpenStaticPress\Deployers\ZipDeployer;
use OpenStaticPress\Deployers\GitHubDeployer;
use OpenStaticPress\Deployers\CloudflareDeployer;
use OpenStaticPress\Deployers\NetlifyDeployer;
use OpenStaticPress\Features\SearchIndexGenerator;
use OpenStaticPress\Features\FormHandler;
use OpenStaticPress\Features\AstroGenerator;

final class RestController {

	public static function register_routes(): void {
		register_rest_route(
			'open-static-press/v1',
			'/status',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ self::class, 'get_status' ],
				'permission_callback' => [ self::class, 'permissions_check' ],
			]
		);

		register_rest_route(
			'open-static-press/v1',
			'/crawl',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ self::class, 'start_crawl' ],
				'permission_callback' => [ self::class, 'permissions_check' ],
			]
		);

		register_rest_route(
			'open-static-press/v1',
			'/export',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ self::class, 'export_static' ],
				'permission_callback' => [ self::class, 'permissions_check' ],
			]
		);

		register_rest_route(
			'open-static-press/v1',
			'/deploy',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ self::class, 'deploy_site' ],
				'permission_callback' => [ self::class, 'permissions_check' ],
			]
		);

		register_rest_route(
			'open-static-press/v1',
			'/check-update',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ self::class, 'check_update' ],
				'permission_callback' => [ self::class, 'permissions_check' ],
			]
		);

		register_rest_route(
			'open-static-press/v1',
			'/settings',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ self::class, 'get_settings' ],
					'permission_callback' => [ self::class, 'permissions_check' ],
				],
				[
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => [ self::class, 'update_settings' ],
					'permission_callback' => [ self::class, 'permissions_check' ],
				],
			]
		);
	}

	public static function permissions_check(): bool {
		return current_user_can( 'manage_options' );
	}

	public static function get_status( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		$urls_table = $wpdb->prefix . 'osp_urls';
		$jobs_table = $wpdb->prefix . 'osp_jobs';

		$total_urls   = 0;
		$crawled_urls = 0;
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$urls_table'" ) === $urls_table ) {
			$total_urls   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$urls_table}" );
			$crawled_urls = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$urls_table} WHERE status = 'completed'" );
		}

		$pending_jobs = 0;
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$jobs_table'" ) === $jobs_table ) {
			$pending_jobs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$jobs_table} WHERE status = 'pending'" );
		}

		return new \WP_REST_Response(
			[
				'success' => true,
				'data'    => [
					'total_urls'      => $total_urls,
					'crawled_urls'    => $crawled_urls,
					'pending_jobs'    => $pending_jobs,
					'last_deploy_url' => get_option( 'osp_last_deploy_url', '' ),
					'version'         => defined( 'OSP_VERSION' ) ? OSP_VERSION : '1.0.0',
				],
			],
			200
		);
	}

	public static function start_crawl( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		$table = $wpdb->prefix . 'osp_urls';
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) === $table ) {
			$home_host = parse_url( home_url(), PHP_URL_HOST );
			if ( ! empty( $home_host ) ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE url NOT LIKE %s OR url LIKE %s OR url LIKE %s OR url LIKE %s", '%' . $home_host . '%', '%/css2%', '%/wp-json%', '%/xmlrpc.php%' ) );
			} else {
				$wpdb->query( "DELETE FROM {$table} WHERE url LIKE '%/css2%' OR url LIKE '%/wp-json%' OR url LIKE '%/xmlrpc.php%'" );
			}
			$wpdb->query( "UPDATE {$table} SET status = 'pending', content_hash = NULL, last_crawled_at = NULL, updated_at = NOW()" );
		}

		$discovered = QueueWorker::discover_and_queue( home_url() );

		return new \WP_REST_Response(
			[
				'success' => true,
				'message' => sprintf( 'Discovered and queued %d URLs.', $discovered ),
				'data'    => [ 'discovered' => $discovered ],
			],
			200
		);
	}

	public static function export_static( \WP_REST_Request $request ) {
		try {
			global $wpdb;
			$urls_table  = $wpdb->prefix . 'osp_urls';
			$is_continue = (bool) $request->get_param( 'continue' );
			$export_dir  = WP_CONTENT_DIR . '/uploads/open-static-press/export';
			if ( ! $is_continue && is_dir( $export_dir ) ) {
				$files = new \RecursiveIteratorIterator(
					new \RecursiveDirectoryIterator( $export_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
					\RecursiveIteratorIterator::CHILD_FIRST
				);
				foreach ( $files as $fileinfo ) {
					if ( $fileinfo->isDir() ) {
						rmdir( $fileinfo->getRealPath() );
					} else {
						unlink( $fileinfo->getRealPath() );
					}
				}
			} else {
				wp_mkdir_p( $export_dir );
			}

			$processed     = QueueWorker::process_batch( 50, 40 );
			$remaining     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$urls_table} WHERE status = 'pending'" );
			if ( $remaining > 0 ) {
				return new \WP_REST_Response(
					[
						'success' => true,
						'message' => sprintf( 'Processed %d items (%d remaining in queue)...', $processed, $remaining ),
						'data'    => [
							'processed' => $processed,
							'remaining' => $remaining,
							'has_more'  => true,
						],
					],
					200
				);
			}
			$export_format = sanitize_text_field( $request->get_param( 'export_format' ) ?: get_option( 'osp_export_format', 'html' ) );

			if ( 'astro' === $export_format ) {
				$astro_dir = WP_CONTENT_DIR . '/uploads/open-static-press/astro-project';
				if ( is_dir( $astro_dir ) ) {
					$astro_files = new \RecursiveIteratorIterator(
						new \RecursiveDirectoryIterator( $astro_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
						\RecursiveIteratorIterator::CHILD_FIRST
					);
					foreach ( $astro_files as $fileinfo ) {
						if ( $fileinfo->isDir() ) {
							rmdir( $fileinfo->getRealPath() );
						} else {
							unlink( $fileinfo->getRealPath() );
						}
					}
				} else {
					wp_mkdir_p( $astro_dir );
				}

				$astro_result = ( new AstroGenerator() )->generate( $export_dir, $astro_dir );
				if ( is_wp_error( $astro_result ) ) {
					return $astro_result;
				}

				$astro_zip_filename = WP_CONTENT_DIR . '/uploads/open-static-press/astro-project.zip';
				ZipDeployer::export( $astro_zip_filename, $astro_dir );

				return new \WP_REST_Response(
					[
						'success' => true,
						'message' => 'Astro project export generated successfully.',
						'data'    => [
							'processed'     => $processed,
							'export_format' => 'astro',
							'zip_url'       => content_url( 'uploads/open-static-press/astro-project.zip' ),
						],
					],
					200
				);
			}

			SearchIndexGenerator::generate_index( $export_dir );
			$webhook_url = get_option( 'osp_form_webhook_url', '' );
			FormHandler::process_export( $export_dir, $webhook_url );

			$zip_filename = WP_CONTENT_DIR . '/uploads/open-static-press/static-site.zip';
			$zip_result   = ZipDeployer::export( $zip_filename, $export_dir );

			if ( ! $zip_result ) {
				return new \WP_Error( 'osp_export_zip_failed', 'Failed to create static export ZIP archive.' );
			}

			return new \WP_REST_Response(
				[
					'success' => true,
					'message' => 'Static export generated successfully.',
					'data'    => [
						'processed'     => $processed,
						'export_format' => 'html',
						'zip_url'       => content_url( 'uploads/open-static-press/static-site.zip' ),
					],
				],
				200
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'osp_export_exception', $e->getMessage() );
		}
	}

	public static function deploy_site( \WP_REST_Request $request ): \WP_REST_Response {
		$deployer_type = sanitize_text_field( $request->get_param( 'deployer' ) ?: get_option( 'osp_deployer_type', 'cloudflare_workers' ) );
		$export_format = sanitize_text_field( get_option( 'osp_export_format', 'html' ) );
		$export_dir    = ( 'astro' === $export_format )
			? WP_CONTENT_DIR . '/uploads/open-static-press/astro-project'
			: WP_CONTENT_DIR . '/uploads/open-static-press/export';

		if ( ! is_dir( $export_dir ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'Export directory not found. Please run Stage 2 (Build Static Files) first.',
				],
				400
			);
		}

		$result       = false;
		$message      = '';
		$download_url = null;
		$live_url     = '';

		if ( 'github' === $deployer_type ) {
			$deploy_result = GitHubDeployer::deploy(
				$export_dir,
				[
					'token'  => get_option( 'osp_github_token', '' ),
					'repo'   => get_option( 'osp_github_repo', '' ),
					'branch' => get_option( 'osp_github_branch', 'main' ),
				]
			);
			$result  = ! is_wp_error( $deploy_result );
			$message = $result ? 'Successfully deployed to GitHub.' : ( $deploy_result->get_error_message() ?? 'GitHub deployment failed.' );
		} elseif ( in_array( $deployer_type, [ 'cloudflare', 'cloudflare_workers' ], true ) ) {
			$deploy_result = CloudflareDeployer::deploy(
				$export_dir,
				[
					'api_token'    => get_option( 'osp_cf_token', '' ),
					'account_id'   => get_option( 'osp_cf_account_id', '' ),
					'project_name' => get_option( 'osp_cf_project', '' ),
					'mode'         => ( 'cloudflare_workers' === $deployer_type ) ? 'workers' : 'pages',
				]
			);
			$result   = ! is_wp_error( $deploy_result );
			$live_url = $result ? ( $deploy_result['url'] ?? '' ) : '';
			if ( $live_url ) {
				update_option( 'osp_last_deploy_url', esc_url_raw( $live_url ) );
			}
			$message = $result
				? ( $live_url ? 'Deployed live to Cloudflare: ' . $live_url : 'Successfully deployed to Cloudflare.' )
				: ( $deploy_result->get_error_message() ?? 'Cloudflare deployment failed.' );
		} elseif ( 'netlify' === $deployer_type ) {
			$deploy_result = NetlifyDeployer::deploy(
				$export_dir,
				[
					'token'   => get_option( 'osp_netlify_token', '' ),
					'site_id' => get_option( 'osp_netlify_site_id', '' ),
				]
			);
			$result  = ! is_wp_error( $deploy_result );
			$message = $result ? 'Successfully deployed to Netlify.' : ( $deploy_result->get_error_message() ?? 'Netlify deployment failed.' );
		} elseif ( 'zip' === $deployer_type ) {
			$zip_filename = ( 'astro' === $export_format )
				? WP_CONTENT_DIR . '/uploads/open-static-press/astro-project.zip'
				: WP_CONTENT_DIR . '/uploads/open-static-press/static-site.zip';
			$result       = ZipDeployer::export( $zip_filename, $export_dir );
			$download_url = ( 'astro' === $export_format )
				? content_url( 'uploads/open-static-press/astro-project.zip' )
				: content_url( 'uploads/open-static-press/static-site.zip' );
			$message      = $result ? 'ZIP archive created successfully.' : 'Failed to create ZIP archive.';
		} else {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'Invalid deployer type specified.',
				],
				400
			);
		}

		return new \WP_REST_Response(
			[
				'success'      => $result,
				'message'      => $message,
				'download_url' => $download_url,
				'live_url'     => $live_url,
			],
			$result ? 200 : 500
		);
	}

	public static function get_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$fmt = get_option( 'osp_export_format', 'html' );
		if ( 'static_html' === $fmt ) {
			$fmt = 'html';
		}

		return new \WP_REST_Response(
			[
				'success' => true,
				'data'    => [
					'export_format'       => $fmt,
					'deployer_type'       => get_option( 'osp_deployer_type', 'cloudflare_workers' ),
					'github_repo'         => get_option( 'osp_github_repo', '' ),
					'github_branch'       => get_option( 'osp_github_branch', 'main' ),
					'cf_project'          => get_option( 'osp_cf_project', '' ),
					'cf_account_id'       => get_option( 'osp_cf_account_id', '' ),
					'has_cf_token'        => ! empty( get_option( 'osp_cf_token', '' ) ),
					'netlify_site_id'     => get_option( 'osp_netlify_site_id', '' ),
					'form_webhook_url'    => get_option( 'osp_form_webhook_url', '' ),
					'auto_deploy_on_save' => (bool) get_option( 'osp_auto_deploy_on_save', false ),
					'auto_update'         => (bool) get_option( 'osp_auto_update', false ),
					'last_deploy_url'     => get_option( 'osp_last_deploy_url', '' ),
					'production_url'      => get_option( 'osp_production_url', '' ),
					'production_url'      => get_option( 'osp_production_url', '' ),
				],
			],
			200
		);
	}

	public static function update_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params();

		if ( isset( $params['export_format'] ) ) {
			$fmt = sanitize_text_field( $params['export_format'] );
			if ( 'static_html' === $fmt ) {
				$fmt = 'html';
			}
			update_option( 'osp_export_format', $fmt );
		}
		if ( isset( $params['deployer_type'] ) ) {
			update_option( 'osp_deployer_type', sanitize_text_field( $params['deployer_type'] ) );
		}
		if ( isset( $params['auto_update'] ) ) {
			$auto = (bool) $params['auto_update'];
			update_option( 'osp_auto_update', $auto );
			$auto_list = (array) get_site_option( 'auto_update_plugins', [] );
			if ( $auto && ! in_array( 'presstostatic/presstostatic.php', $auto_list, true ) ) {
				$auto_list[] = 'presstostatic/presstostatic.php';
			} elseif ( ! $auto ) {
				$auto_list = array_values( array_diff( $auto_list, [ 'presstostatic/presstostatic.php' ] ) );
			}
			update_site_option( 'auto_update_plugins', $auto_list );
		}
		if ( isset( $params['github_repo'] ) ) {
			update_option( 'osp_github_repo', sanitize_text_field( $params['github_repo'] ) );
		}
		if ( isset( $params['github_branch'] ) ) {
			update_option( 'osp_github_branch', sanitize_text_field( $params['github_branch'] ) );
		}
		if ( ! empty( $params['github_token'] ) ) {
			update_option( 'osp_github_token', sanitize_text_field( $params['github_token'] ) );
		}
		if ( ! empty( $params['cf_project'] ) ) {
			update_option( 'osp_cf_project', sanitize_text_field( $params['cf_project'] ) );
		}
		if ( ! empty( $params['cf_account_id'] ) ) {
			update_option( 'osp_cf_account_id', sanitize_text_field( $params['cf_account_id'] ) );
		}
		if ( ! empty( $params['cf_token'] ) ) {
			update_option( 'osp_cf_token', sanitize_text_field( $params['cf_token'] ) );
		}
		if ( isset( $params['netlify_site_id'] ) ) {
			update_option( 'osp_netlify_site_id', sanitize_text_field( $params['netlify_site_id'] ) );
		}
		if ( ! empty( $params['netlify_token'] ) ) {
			update_option( 'osp_netlify_token', sanitize_text_field( $params['netlify_token'] ) );
		}
		if ( isset( $params['production_url'] ) ) {
			update_option( 'osp_production_url', esc_url_raw( rtrim( trim( $params['production_url'] ), '/' ) ) );
		}
		if ( isset( $params['production_url'] ) ) {
			update_option( 'osp_production_url', esc_url_raw( rtrim( trim( $params['production_url'] ), '/' ) ) );
		}
		if ( isset( $params['form_webhook_url'] ) ) {
			update_option( 'osp_form_webhook_url', esc_url_raw( $params['form_webhook_url'] ) );
		}
		if ( isset( $params['auto_deploy_on_save'] ) ) {
			update_option( 'osp_auto_deploy_on_save', (bool) $params['auto_deploy_on_save'] );
		}

		return new \WP_REST_Response(
			[
				'success' => true,
				'message' => 'Settings updated successfully.',
			],
			200
		);
	}

	public static function check_update(): \WP_REST_Response {
		$current    = GitHubUpdater::get_current_version();
		$latest     = GitHubUpdater::get_latest_release( true );
		delete_site_transient( 'update_plugins' );
		$has_update = ( $latest && version_compare( $latest['version'], $current, '>' ) );

		return rest_ensure_response(
			[
				'success' => true,
				'data'    => [
					'current_version' => $current,
					'latest_version'  => $latest['version'] ?? $current,
					'has_update'      => $has_update,
					'release_url'     => $latest['url'] ?? '',
					'changelog'       => $latest['changelog'] ?? '',
				],
			]
		);
	}
}
