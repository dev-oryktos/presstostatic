<?php
/**
 * GitHub Releases Auto-Updater for PressToStatic.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Admin;

final class GitHubUpdater {

	private const REPO_SLUG     = 'dev-oryktos/presstostatic';
	private const PLUGIN_SLUG   = 'presstostatic/presstostatic.php';
	private const TRANSIENT_KEY = 'pts_github_latest_release';

	public static function register(): void {
		add_filter( 'pre_set_site_transient_update_plugins', [ self::class, 'inject_update' ] );
		add_filter( 'plugins_api', [ self::class, 'plugin_info' ], 20, 3 );
		add_filter( 'auto_update_plugin', [ self::class, 'maybe_auto_update' ], 10, 2 );
		add_action( 'upgrader_process_complete', [ self::class, 'clear_cache' ], 10, 2 );
	}

	/**
	 * Fetch latest release metadata from GitHub Releases API (cached 6 hours).
	 */
	public static function get_latest_release( bool $force = false ): ?array {
		if ( ! $force ) {
			$cached = get_transient( self::TRANSIENT_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO_SLUG . '/releases/latest',
			[
				'headers' => [
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'PressToStatic-WordPress-Updater',
				],
				'timeout' => 15,
			]
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['tag_name'] ) ) {
			return null;
		}

		$version = ltrim( (string) $body['tag_name'], 'vV' );
		$package = $body['zipball_url'] ?? '';

		// Prefer attached release ZIP asset (e.g., presstostatic-v1.0.1.zip) over source zipball.
		if ( ! empty( $body['assets'] ) && is_array( $body['assets'] ) ) {
			foreach ( $body['assets'] as $asset ) {
				if ( ! empty( $asset['browser_download_url'] ) && str_ends_with( $asset['name'] ?? '', '.zip' ) ) {
					$package = $asset['browser_download_url'];
					break;
				}
			}
		}

		$data = [
			'version'      => $version,
			'package'      => $package,
			'url'          => $body['html_url'] ?? 'https://github.com/' . self::REPO_SLUG . '/releases',
			'published_at' => $body['published_at'] ?? '',
			'changelog'    => $body['body'] ?? 'Bug fixes and performance improvements.',
		];

		set_transient( self::TRANSIENT_KEY, $data, 6 * HOUR_IN_SECONDS );
		return $data;
	}

	public static function get_current_version(): string {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$file = WP_PLUGIN_DIR . '/' . self::PLUGIN_SLUG;
		if ( file_exists( $file ) ) {
			$data = get_plugin_data( $file, false, false );
			if ( ! empty( $data['Version'] ) ) {
				return (string) $data['Version'];
			}
		}
		return '1.0.0';
	}

	public static function inject_update( $transient ) {
		if ( empty( $transient->checked ) ) {
			return $transient;
		}

		$current = $transient->checked[ self::PLUGIN_SLUG ] ?? self::get_current_version();
		$latest  = self::get_latest_release();

		if ( $latest && ! empty( $latest['package'] ) && version_compare( $latest['version'], $current, '>' ) ) {
			$transient->response[ self::PLUGIN_SLUG ] = (object) [
				'slug'        => 'presstostatic',
				'plugin'      => self::PLUGIN_SLUG,
				'new_version' => $latest['version'],
				'url'         => $latest['url'],
				'package'     => $latest['package'],
				'tested'      => get_bloginfo( 'version' ),
			];
		}

		return $transient;
	}

	public static function plugin_info( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || ( $args->slug ?? '' ) !== 'presstostatic' ) {
			return $result;
		}

		$latest = self::get_latest_release();
		if ( ! $latest ) {
			return $result;
		}

		return (object) [
			'name'          => 'PressToStatic',
			'slug'          => 'presstostatic',
			'version'       => $latest['version'],
			'author'        => '<a href="https://github.com/dev-oryktos">Oryktos</a>',
			'homepage'      => 'https://github.com/' . self::REPO_SLUG,
			'download_link' => $latest['package'],
			'last_updated'  => $latest['published_at'],
			'sections'      => [
				'description' => 'Static site generator & edge deployer for WordPress (Cloudflare Workers, Cloudflare Pages, GitHub Pages, Astro).',
				'changelog'   => nl2br( esc_html( $latest['changelog'] ) ),
			],
		];
	}

	public static function maybe_auto_update( $update, $item ) {
		if ( isset( $item->plugin ) && self::PLUGIN_SLUG === $item->plugin ) {
			if ( (bool) get_option( 'osp_auto_update', false ) ) {
				return true;
			}
		}
		return $update;
	}

	public static function clear_cache( $upgrader, array $options ): void {
		if ( 'update' === ( $options['action'] ?? '' ) && 'plugin' === ( $options['type'] ?? '' ) ) {
			delete_transient( self::TRANSIENT_KEY );
		}
	}
}
