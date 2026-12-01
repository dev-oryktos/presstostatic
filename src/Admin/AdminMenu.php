<?php
/**
 * AdminMenu.php
 *
 * Registers the WordPress admin menu page for Open Static Press.
 *
 * @package OpenStaticPress\Admin
 */

declare(strict_types=1);

namespace OpenStaticPress\Admin;

/**
 * Class AdminMenu
 *
 * Adds the admin menu page and enqueues the React dashboard assets.
 */
final class AdminMenu {

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'register_menu' ] );
		add_action( 'rest_api_init', [ RestController::class, 'register_routes' ] );
	}

	/**
	 * Register admin menu page.
	 */
	public static function register_menu(): void {
		add_menu_page(
			__( 'Open Static Press', 'open-static-press' ),
			__( 'Static Press', 'open-static-press' ),
			'manage_options',
			'open-static-press',
			[ self::class, 'render_dashboard' ],
			'dashicons-cloud-upload',
			30
		);
	}

	/**
	 * Render dashboard root container and enqueue scripts.
	 */
	public static function render_dashboard(): void {
		$asset_file_path = OSP_PATH . 'assets/build/index.asset.php';
		$asset_file = file_exists( $asset_file_path )
			? include $asset_file_path
			: [ 'dependencies' => [ 'wp-element', 'wp-api-fetch', 'wp-i18n' ], 'version' => OSP_VERSION ];

		wp_enqueue_script(
			'open-static-press-admin',
			OSP_URL . 'assets/build/index.js',
			$asset_file['dependencies'],
			$asset_file['version'],
			true
		);

		wp_enqueue_style( 'wp-admin' );

		echo '<div class="wrap"><div id="open-static-press-root"></div></div>';
	}
}
