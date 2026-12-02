<?php
/**
 * GitHubUpdater.php
 *
 * Fetches official releases exclusively from dev-oryktos/presstostatic.
 *
 * @package OpenStaticPress\Admin
 */

declare(strict_types=1);

namespace OpenStaticPress\Admin;

final class GitHubUpdater {
	private const GITHUB_REPO  = 'dev-oryktos/presstostatic';
	private const CACHE_KEY    = 'p2s_latest_release_v1';
	private const CACHE_TTL    = 21600; // 6 hours
	private const PLUGIN_SLUG  = 'presstostatic/presstostatic.php';

	public static function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', [ self::class, 'check_for_update' ] );
		add_filter( 'plugins_api', [ self::class, 'plugin_info' ], 20, 3 );
		add_filter( 'upgrader_source_selection', [ self::class, 'fix_zip_folder_name' ], 10, 4 );
	}

	public static function get_current_version(): string {
		if ( defined( 'OSP_VERSION' ) ) {
			return (string) OSP_VERSION;
		}
		$plugin_file = WP_PLUGIN_DIR . '/' . self::PLUGIN_SLUG;
		if ( file_exists( $plugin_file ) && function_exists( 'get_file_data' ) ) {
			$data = get_file_data( $plugin_file, [ 'Version' => 'Version' ] );
			if ( ! empty( $data['Version'] ) ) {
				return (string) $data['Version'];
			}
		}
		return '1.2.0';
	}

	public static function get_latest_release( bool $force = false ): ?array {
		if ( ! $force ) {
			$cached = get_site_transient( self::CACHE_KEY );
			if ( is_array( $cached ) && ! empty( $cached['version'] ) ) {
				return $cached;
			}
		}

		$api_url  = sprintf( 'https://api.github.com/repos/%s/releases/latest', self::GITHUB_REPO );
		$response = wp_remote_get(
			$api_url,
			[
				'timeout' => 15,
				'headers' => [
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'PressToStatic-Updater/' . self::get_current_version(),
				],
			]
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
			return null;
		}

		$version      = ltrim( (string) $data['tag_name'], 'vV' );
		$download_url = (string) ( $data['zipball_url'] ?? '' );

		if ( ! empty( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				$name = (string) ( $asset['name'] ?? '' );
				$url  = (string) ( $asset['browser_download_url'] ?? '' );
				if ( '' !== $url && str_ends_with( strtolower( $name ), '.zip' ) ) {
					$download_url = $url;
					break;
				}
			}
		}

		// Ensure package URL always points strictly to github.com / objects.githubusercontent.com
		$host = strtolower( (string) parse_url( $download_url, PHP_URL_HOST ) );
		if ( ! in_array( $host, [ 'github.com', 'objects.githubusercontent.com', 'api.github.com' ], true ) ) {
			return null;
		}

		$release = [
			'version'   => $version,
			'url'       => (string) ( $data['html_url'] ?? 'https://github.com/' . self::GITHUB_REPO . '/releases' ),
			'package'   => $download_url,
			'changelog' => (string) ( $data['body'] ?? '' ),
		];

		set_site_transient( self::CACHE_KEY, $release, self::CACHE_TTL );
		return $release;
	}

	public static function check_for_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$latest  = self::get_latest_release( false );
		$current = self::get_current_version();

		if ( $latest && version_compare( $latest['version'], $current, '>' ) && ! empty( $latest['package'] ) ) {
			$item = (object) [
				'slug'        => 'presstostatic',
				'plugin'      => self::PLUGIN_SLUG,
				'new_version' => $latest['version'],
				'url'         => $latest['url'],
				'package'     => $latest['package'],
			];
			$transient->response[ self::PLUGIN_SLUG ] = $item;
		}

		return $transient;
	}

	public static function plugin_info( $res, string $action, $args ) {
		if ( 'plugin_information' !== $action || ( $args->slug ?? '' ) !== 'presstostatic' ) {
			return $res;
		}

		$latest = self::get_latest_release( false );
		if ( ! $latest ) {
			return $res;
		}

		return (object) [
			'name'          => 'PressToStatic',
			'slug'          => 'presstostatic',
			'version'       => $latest['version'],
			'author'        => '<a href="https://github.com/dev-oryktos">dev-oryktos</a>',
			'homepage'      => 'https://github.com/' . self::GITHUB_REPO,
			'download_link' => $latest['package'],
			'sections'      => [
				'changelog' => nl2br( esc_html( $latest['changelog'] ) ),
			],
		];
	}

	public static function fix_zip_folder_name( string $source, string $remote_source, $upgrader, array $hook_extra = [] ): string {
		if ( ( $hook_extra['plugin'] ?? '' ) !== self::PLUGIN_SLUG ) {
			return $source;
		}

		$desired = trailingslashit( $remote_source ) . 'presstostatic';
		if ( $source !== $desired && @rename( $source, $desired ) ) {
			return $desired;
		}
		return $source;
	}
}
