<?php
/**
 * Queue Worker for large-site crawl processing and static bundle generation.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Crawler;

final class QueueWorker {
	public const ACTION_HOOK     = 'osp_process_crawl_queue';
	public const MAX_ASSET_BYTES = 26214400; // 25 MiB Cloudflare static asset per-file limit

	public static function init(): void {
		add_action( self::ACTION_HOOK, [ self::class, 'process_url_batch' ], 10, 1 );
	}

	public static function schedule_url( string $url, string $type = 'page' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'osp_urls';

		$existing = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, status FROM {$table} WHERE url = %s", $url )
		);

		if ( $existing ) {
			if ( 'completed' === $existing->status ) {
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

		return true;
	}

	public static function discover_and_queue( string $home_url ): int {
		$count      = 0;
		$ssl_verify = apply_filters( 'https_local_ssl_verify', false );

		if ( false !== self::schedule_url( $home_url, 'page' ) ) {
			$count++;
		}

		// Queue WordPress Site Icons if configured.
		if ( function_exists( 'get_site_icon_url' ) ) {
			foreach ( [ 512, 192, 180, 32 ] as $size ) {
				$icon_url = get_site_icon_url( $size );
				if ( ! empty( $icon_url ) && false !== self::schedule_url( $icon_url, 'asset' ) ) {
					$count++;
				}
			}
		}

		// Seed queue from WordPress / SEO plugin XML sitemaps so large sites with deep pages are discovered immediately.
		$base      = rtrim( $home_url, '/' );
		$home_host = parse_url( $base, PHP_URL_HOST ) ?: '';
		foreach ( [ '/sitemap.xml', '/wp-sitemap.xml' ] as $sitemap_path ) {
			$res = wp_remote_get( $base . $sitemap_path, [ 'timeout' => 15, 'sslverify' => $ssl_verify ] );
			if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
				$xml = wp_remote_retrieve_body( $res );
				if ( str_contains( $xml, '<urlset' ) || str_contains( $xml, '<sitemapindex' ) ) {
					$count += self::queue_from_sitemap_xml( $xml, $home_host, $ssl_verify, 0 );
					break;
				}
			}
		}

		return $count;
	}

	private static function queue_from_sitemap_xml( string $xml, string $home_host, bool $ssl_verify, int $depth ): int {
		if ( $depth > 2 ) {
			return 0;
		}
		$added = 0;
		if ( preg_match_all( '/<loc>\s*(https?:\/\/[^<\s]+)\s*<\/loc>/i', $xml, $matches ) ) {
			foreach ( array_unique( $matches[1] ) as $loc ) {
				$loc_host = parse_url( $loc, PHP_URL_HOST ) ?: '';
				if ( '' !== $home_host && 0 !== strcasecmp( $loc_host, $home_host ) ) {
					continue;
				}
				if ( str_ends_with( strtolower( $loc ), '.xml' ) ) {
					$sub = wp_remote_get( $loc, [ 'timeout' => 15, 'sslverify' => $ssl_verify ] );
					if ( ! is_wp_error( $sub ) && 200 === wp_remote_retrieve_response_code( $sub ) ) {
						$added += self::queue_from_sitemap_xml( wp_remote_retrieve_body( $sub ), $home_host, $ssl_verify, $depth + 1 );
					}
				} elseif ( false !== self::schedule_url( $loc, 'page' ) ) {
					$added++;
				}
			}
		}
		return $added;
	}

	public static function process_batch( int $limit = 50, int $max_seconds = 45 ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'osp_urls';

		if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
			return 0;
		}

		$start_time      = microtime( true );
		$total_processed = 0;
		$export_dir      = WP_CONTENT_DIR . '/uploads/open-static-press/export';
		if ( ! is_dir( $export_dir ) ) {
			wp_mkdir_p( $export_dir );
		}

		$home_url   = home_url();
		$ssl_verify = apply_filters( 'https_local_ssl_verify', false );

		while ( true ) {
			if ( ( microtime( true ) - $start_time ) >= $max_seconds ) {
				break;
			}

			$pending_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'pending'" );
			if ( 0 === $pending_count ) {
				break;
			}

			$batch_limit = min( $limit, $pending_count );
			$rows        = $wpdb->get_results(
				$wpdb->prepare( "SELECT url FROM {$table} WHERE status = 'pending' LIMIT %d", $batch_limit )
			);

			if ( empty( $rows ) ) {
				break;
			}

			$batch_processed = 0;

			foreach ( $rows as $row ) {
				if ( ( microtime( true ) - $start_time ) >= $max_seconds ) {
					break 2;
				}

				$response = wp_remote_get(
					$row->url,
					[
						'timeout'   => 30,
						'sslverify' => $ssl_verify,
					]
				);

				if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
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

				// Skip files exceeding Cloudflare's 25 MiB single-asset cap to prevent deploy rejection.
				if ( strlen( $body ) > self::MAX_ASSET_BYTES ) {
					$wpdb->update(
						$table,
						[
							'status'     => 'skipped_too_large',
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

				$content_hash = hash( 'sha256', $body );
				$path         = parse_url( $row->url, PHP_URL_PATH ) ?: '/';
				if ( '/' === $path || '/' === substr( $path, -1 ) ) {
					$file_relative = rtrim( $path, '/' ) . '/index.html';
				} elseif ( '' === pathinfo( $path, PATHINFO_EXTENSION ) ) {
					$file_relative = $path . '/index.html';
				} else {
					$file_relative = $path;
				}

				$file_absolute = $export_dir . $file_relative;
				$file_dir      = dirname( $file_absolute );
				if ( ! is_dir( $file_dir ) ) {
					wp_mkdir_p( $file_dir );
				}

				$content_type = wp_remote_retrieve_header( $response, 'content-type' );
				$is_html      = is_string( $content_type ) && str_contains( strtolower( $content_type ), 'text/html' );
				$is_css       = is_string( $content_type ) && str_contains( strtolower( $content_type ), 'text/css' );

				if ( '/' === $path ) {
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
					$discovered = UrlDiscovery::discover( $body, $row->url );
					foreach ( $discovered as $item ) {
						self::schedule_url( $item['url'], $item['type'] );
					}

					$body = UrlRewriter::process( $body, $home_url );
					file_put_contents( $file_absolute, $body );
				} elseif ( $is_css ) {
					if ( preg_match_all( '/url\(\s*["\']?([^"\'\)\s]+)["\']?\s*\)/i', $body, $css_matches ) ) {
						foreach ( $css_matches[1] as $asset_ref ) {
							if ( str_starts_with( $asset_ref, 'data:' ) ) {
								continue;
							}
							$resolved_asset = UrlDiscovery::resolve_url( $asset_ref, $row->url );
							if ( '' !== $resolved_asset ) {
								self::schedule_url( $resolved_asset, 'asset' );
							}
						}
					}
					$body = UrlRewriter::rewrite_urls( $body, $home_url );
					file_put_contents( $file_absolute, $body );
				} else {
					file_put_contents( $file_absolute, $body );
				}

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

				$batch_processed++;
				$total_processed++;
			}

			if ( 0 === $batch_processed ) {
				break;
			}
		}

		$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'pending'" );
		if ( 0 === $remaining ) {
			self::generate_production_files( $export_dir, $home_url, $ssl_verify );
		}

		return $total_processed;
	}

	private static function generate_production_files( string $export_dir, string $home_url, bool $ssl_verify ): void {
		$base = rtrim( $home_url, '/' );

		foreach ( [ '/sitemap.xml', '/wp-sitemap.xml' ] as $sitemap_path ) {
			$res = wp_remote_get( $base . $sitemap_path, [ 'timeout' => 15, 'sslverify' => $ssl_verify ] );
			if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
				$xml = wp_remote_retrieve_body( $res );
				if ( str_contains( $xml, '<urlset' ) || str_contains( $xml, '<sitemapindex' ) ) {
					$xml = UrlRewriter::rewrite_xml_or_robots( $xml, $home_url );
					file_put_contents( $export_dir . '/sitemap.xml', $xml );
					break;
				}
			}
		}

		$robots_res = wp_remote_get( $base . '/robots.txt', [ 'timeout' => 15, 'sslverify' => $ssl_verify ] );
		if ( ! is_wp_error( $robots_res ) && 200 === wp_remote_retrieve_response_code( $robots_res ) ) {
			$robots = UrlRewriter::rewrite_xml_or_robots( wp_remote_retrieve_body( $robots_res ), $home_url );
			file_put_contents( $export_dir . '/robots.txt', $robots );
		}

		$res_404 = wp_remote_get( $base . '/?p=999999999', [ 'timeout' => 15, 'sslverify' => $ssl_verify ] );
		if ( ! is_wp_error( $res_404 ) ) {
			$html_404 = wp_remote_retrieve_body( $res_404 );
			if ( str_contains( strtolower( $html_404 ), '<html' ) ) {
				file_put_contents( $export_dir . '/404.html', UrlRewriter::process( $html_404, $home_url ) );
			}
		}

		if ( ! file_exists( $export_dir . '/favicon.ico' ) && function_exists( 'get_site_icon_url' ) ) {
			$icon_url = get_site_icon_url( 32 ) ?: get_site_icon_url( 512 );
			if ( ! empty( $icon_url ) ) {
				$icon_path = parse_url( $icon_url, PHP_URL_PATH ) ?: '';
				if ( '' !== $icon_path && file_exists( $export_dir . $icon_path ) ) {
					copy( $export_dir . $icon_path, $export_dir . '/favicon.ico' );
				}
			}
		}
	}
}
