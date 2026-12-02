<?php
/**
 * Queue Worker for crawl processing and production static bundle generation.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Crawler;

final class QueueWorker {
	public const ACTION_HOOK = 'osp_process_crawl_queue';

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

		return false;
	}

	public static function discover_and_queue( string $home_url ): int {
		$scheduled = self::schedule_url( $home_url, 'page' );

		// Also queue WordPress Site Icon if configured so favicons never 404.
		if ( function_exists( 'get_site_icon_url' ) ) {
			$icon_url = get_site_icon_url( 512 );
			if ( ! empty( $icon_url ) ) {
				self::schedule_url( $icon_url, 'asset' );
			}
			$ico_32 = get_site_icon_url( 32 );
			if ( ! empty( $ico_32 ) ) {
				self::schedule_url( $ico_32, 'asset' );
			}
		}

		return false !== $scheduled ? 1 : 0;
	}

	public static function process_batch( int $limit = 50 ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'osp_urls';

		if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
			return 0;
		}

		$total_processed = 0;
		$export_dir      = WP_CONTENT_DIR . '/uploads/open-static-press/export';
		if ( ! is_dir( $export_dir ) ) {
			wp_mkdir_p( $export_dir );
		}

		$home_url   = home_url();
		$ssl_verify = apply_filters( 'https_local_ssl_verify', false );

		while ( true ) {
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

				$body         = wp_remote_retrieve_body( $response );
				$content_hash = hash( 'sha256', $body );

				$path = parse_url( $row->url, PHP_URL_PATH ) ?: '/';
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

		// Generate production SEO & edge essentials: sitemap.xml, robots.txt, 404.html, and root /favicon.ico.
		self::generate_production_files( $export_dir, $home_url, $ssl_verify );

		return $total_processed;
	}

	private static function generate_production_files( string $export_dir, string $home_url, bool $ssl_verify ): void {
		$base = rtrim( $home_url, '/' );

		// 1. Export sitemap.xml (checks /sitemap.xml first for Yoast/RankMath, falls back to /wp-sitemap.xml or generated static sitemap)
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

		// 2. Export robots.txt
		$robots_res = wp_remote_get( $base . '/robots.txt', [ 'timeout' => 15, 'sslverify' => $ssl_verify ] );
		if ( ! is_wp_error( $robots_res ) && 200 === wp_remote_retrieve_response_code( $robots_res ) ) {
			$robots = UrlRewriter::rewrite_xml_or_robots( wp_remote_retrieve_body( $robots_res ), $home_url );
			file_put_contents( $export_dir . '/robots.txt', $robots );
		}

		// 3. Export custom 404.html from WordPress 404 template
		$res_404 = wp_remote_get( $base . '/?p=999999999', [ 'timeout' => 15, 'sslverify' => $ssl_verify ] );
		if ( ! is_wp_error( $res_404 ) ) {
			$html_404 = wp_remote_retrieve_body( $res_404 );
			if ( str_contains( strtolower( $html_404 ), '<html' ) ) {
				file_put_contents( $export_dir . '/404.html', UrlRewriter::process( $html_404, $home_url ) );
			}
		}

		// 4. Copy WordPress Site Icon to root /favicon.ico so browser root requests never 404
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
