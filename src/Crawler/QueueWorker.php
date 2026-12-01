<?php
/**
 * Queue Worker for crawl processing using Action Scheduler.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Crawler;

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
	 * Process a single URL batch item from Action Scheduler.
	 *
	 * @param string $url The URL to process.
	 * @return void
	 */
	public static function process_url_batch( string $url ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'osp_urls';

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE url = %s", $url )
		);

		if ( ! $row ) {
			return;
		}

		$wpdb->update(
			$table,
			[
				'status'     => 'processing',
				'updated_at' => current_time( 'mysql' ),
			],
			[ 'id' => $row->id ],
			[ '%s', '%s' ],
			[ '%d' ]
		);

		// Use WordPress HTTP API to fetch content
		$response = wp_remote_get( $url, [
			'timeout'   => 30,
			'sslverify' => false,
		] );

		if ( is_wp_error( $response ) ) {
			$wpdb->update(
				$table,
				[
					'status'     => 'failed',
					'updated_at' => current_time( 'mysql' ),
				],
				[ 'id' => $row->id ],
				[ '%s', '%s' ],
				[ '%d' ]
			);
			return;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code !== 200 ) {
			$wpdb->update(
				$table,
				[
					'status'     => 'failed',
					'updated_at' => current_time( 'mysql' ),
				],
				[ 'id' => $row->id ],
				[ '%s', '%s' ],
				[ '%d' ]
			);
			return;
		}

		$body = wp_remote_retrieve_body( $response );
		$content_hash = hash( 'sha256', $body );

		// Check incremental hash change
		$needs_discovery = ( $row->content_hash !== $content_hash );

		$wpdb->update(
			$table,
			[
				'status'           => 'completed',
				'content_hash'     => $content_hash,
				'last_crawled_at'  => current_time( 'mysql' ),
				'updated_at'       => current_time( 'mysql' ),
			],
			[ 'id' => $row->id ],
			[ '%s', '%s', '%s', '%s' ],
			[ '%d' ]
		);

		// If page type and content changed or newly crawled, discover child links/assets
		if ( $row->type === 'page' && $needs_discovery ) {
			$discovered = UrlDiscovery::discover( $body, $url );
			foreach ( $discovered as $item ) {
				self::schedule_url( $item['url'], $item['type'] );
			}
		}
	}
}
