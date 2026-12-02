<?php
/**
 * AdminMenu.php
 *
 * Registers the WordPress admin menu page for PressToStatic.
 *
 * @package OpenStaticPress\Admin
 */

declare(strict_types=1);

namespace OpenStaticPress\Admin;

/**
 * Class AdminMenu
 *
 * Adds the admin menu page and enqueues the dashboard assets.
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
			__( 'PressToStatic', 'presstostatic' ),
			__( 'PressToStatic', 'presstostatic' ),
			'manage_options',
			'presstostatic',
			[ self::class, 'render_dashboard' ],
			'dashicons-cloud-upload',
			30
		);
	}

	/**
	 * Render dashboard root container and enqueue scripts.
	 */
	public static function render_dashboard(): void {
		wp_enqueue_style(
			'presstostatic-admin',
			OSP_URL . 'assets/admin.css',
			[],
			OSP_VERSION
		);

		wp_enqueue_script(
			'presstostatic-admin',
			OSP_URL . 'assets/admin.js',
			[],
			OSP_VERSION,
			true
		);

		wp_localize_script(
			'presstostatic-admin',
			'ospAdminData',
			[
				'restUrl' => esc_url_raw( rest_url( 'open-static-press/v1' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
			]
		);

		echo '<div class="wrap"><div id="osp-admin-root"></div></div>';
	}
}
