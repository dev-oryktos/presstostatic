<?php
/**
 * Queue Worker for crawl processing using Action Scheduler.
 *
 * @package OpenPressToStatic
 */

declare(strict_types=1);

namespace OpenPressToStatic\Crawler;

/**
 * Manages crawl queue and processes URL fetching, hashing, and child discovery via Action Scheduler.
 */
final class QueueWorker {
	/**
	 * Hook action name for Action Scheduler.
	 */
	public const ACTION_HOOK = 'osp_process_crawl_queue';

	/**
	 * Initialize queue worker hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( self::ACTION_HOOK, [ self::class, 'process_url_batch' ], 10, 1 );
	}

	/**
	 * Schedule a URL for crawling.
	 *
	 * @param string $url URL to crawl.
	 * @param string $type URL type (page, asset).
	 * @return int|false Action ID if scheduled, false otherwise.
	 */
	public static function schedule_url( string $url, string $type = 'page' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'osp_urls';

		// Check if already in table
		$existing = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, status FROM {$table} WHERE url = %s", $url )
		);

		if ( $existing ) {
			if ( $existing->status === 'completed' ) {
				// Already crawled
				return false;
			}
		} else {
			$wpdb->insert(
				$table,
				[
					'url'        => $url,
					'type'       => $type,
					'status'     => 'pending',
					'created_at' => current_time( 'mysql' ),
					'updated_at' => current_time( 'mysql' ),
				],
				[ '%s', '%s', '%s', '%s', '%s' ]
			);
		}

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			return as_enqueue_async_action( self::ACTION_HOOK, [ 'url' => $url ] );
		}

		return false;
	}

	/**
	 * Discover home URL and queue initial crawl.
	 *
	 * @param string $home_url Home URL to crawl.
	 * @return int Number of URLs queued.
	 */
	public static function discover_and_queue( string $home_url ): int {
		$scheduled = self::schedule_url( $home_url, 'page' );
		return $scheduled !== false ? 1 : 0;
	}

	/**
	 * Process a batch of pending queue items.
	 *
	 * @param int $limit Maximum items to process.
	 * @return int Number of items processed.
	 */
	public static function process_batch( int $limit = 50 ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'osp_urls';

		if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
			return 0;
		}

		$total_processed = 0;
		$export_dir = WP_CONTENT_DIR . '/uploads/open-static-press/export';
		if ( ! is_dir( $export_dir ) ) {
			wp_mkdir_p( $export_dir );
		}

		// Continue batch loop until SELECT COUNT(*) FROM wp_osp_urls WHERE status='pending' equals 0 (or safety max iterations/limit)
		while ( true ) {
			$pending_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'pending'" );
			if ( $pending_count === 0 ) {
				break;
			}

			$batch_limit = min( $limit, $pending_count );
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT url FROM {$table} WHERE status = 'pending' LIMIT %d", $batch_limit )
			);

			if ( empty( $rows ) ) {
				break;
			}

			$batch_processed = 0;

			foreach ( $rows as $row ) {
				// Fetch and save static file to export directory
				$ssl_verify = apply_filters( 'https_local_ssl_verify', false );
				$response = wp_remote_get( $row->url, [
					'timeout'   => 30,
					'sslverify' => $ssl_verify,
				] );

				if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
					$wpdb->update(
						$table,
						[
							'status'     => 'failed',
							'updated_at' => current_time( 'mysql' ),
						],
						[ 'url' => $row->url ],
						[ '%s', '%s' ],
						[ '%s' ]
					);
					$batch_processed++;
					$total_processed++;
					continue;
				}

				$body = wp_remote_retrieve_body( $response );
				$content_hash = hash( 'sha256', $body );

				// Determine relative path for saving file strictly from parse_url($url, PHP_URL_PATH)
				$path = parse_url( $row->url, PHP_URL_PATH ) ?: '/';
				if ( $path === '/' || substr( $path, -1 ) === '/' ) {
					$file_relative = rtrim( $path, '/' ) . '/index.html';
				} elseif ( pathinfo( $path, PATHINFO_EXTENSION ) === '' ) {
					$file_relative = $path . '/index.html';
				} else {
					$file_relative = $path;
				}

				$file_absolute = $export_dir . $file_relative;
				$file_dir = dirname( $file_absolute );
				if ( ! is_dir( $file_dir ) ) {
					wp_mkdir_p( $file_dir );
				}

				$content_type = wp_remote_retrieve_header( $response, 'content-type' );
				$is_html = is_string( $content_type ) && str_contains( strtolower( $content_type ), 'text/html' );

				// Check HTTP Content-Type header AND body content: if $path is '/' (root index.html) and response does not contain '<html' or '<!DOCTYPE' (case-insensitive), DO NOT write it to index.html—log it as failed instead.
				if ( $path === '/' ) {
					$body_lower = strtolower( $body );
					if ( ! str_contains( $body_lower, '<html' ) && ! str_contains( $body_lower, '<!doctype' ) ) {
						$wpdb->update(
							$table,
							[
								'status'     => 'failed',
								'updated_at' => current_time( 'mysql' ),
							],
							[ 'url' => $row->url ],
							[ '%s', '%s' ],
							[ '%s' ]
						);
						$batch_processed++;
						$total_processed++;
						continue;
					}
				}

				if ( $is_html ) {
					$home_url = home_url();
					$body = UrlRewriter::process( $body, $home_url );
					file_put_contents( $file_absolute, $body );

					$wpdb->update(
						$table,
						[
							'status'          => 'completed',
							'content_hash'    => $content_hash,
							'last_crawled_at' => current_time( 'mysql' ),
							'updated_at'      => current_time( 'mysql' ),
						],
						[ 'url' => $row->url ],
						[ '%s', '%s', '%s', '%s' ],
						[ '%s' ]
					);

					// Discover child links if HTML, ensuring all internal URLs returned are inserted into wp_osp_urls with status='pending' (ignoring duplicates)
					$discovered = UrlDiscovery::discover( $body, $row->url );
					foreach ( $discovered as $item ) {
						self::schedule_url( $item['url'], $item['type'] );
					}
				} else {
					file_put_contents( $file_absolute, $body );

					$wpdb->update(
						$table,
						[
							'status'          => 'completed',
							'content_hash'    => $content_hash,
							'last_crawled_at' => current_time( 'mysql' ),
							'updated_at'      => current_time( 'mysql' ),
						],
						[ 'url' => $row->url ],
						[ '%s', '%s', '%s', '%s' ],
						[ '%s' ]
					);
				}

				$batch_processed++;
				$total_processed++;
			}

			if ( $batch_processed === 0 ) {
				break;
			}
		}

		return $total_processed;
	}

}
