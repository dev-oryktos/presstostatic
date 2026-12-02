<?php
/**
 * Plugin Name:       PressToStatic
 * Description:       100% open-source static site generator for WordPress with GitHub, Cloudflare Pages, and client-side search included.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Open Source Contributors
 * License:           GPL-2.0-or-later
 * Text Domain:       presstostatic
 * Update URI:        false
 */

defined( 'ABSPATH' ) || exit;

define( 'OSP_VERSION', '1.1.5' );
define( 'OSP_PATH', plugin_dir_path( __FILE__ ) );
define( 'OSP_URL', plugin_dir_url( __FILE__ ) );

if ( file_exists( OSP_PATH . 'vendor/autoload.php' ) ) {
	require_once OSP_PATH . 'vendor/autoload.php';
}

if ( file_exists( OSP_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php' ) ) {
	require_once OSP_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
}

if ( class_exists( 'OpenStaticPress\\Crawler\\QueueWorker' ) ) {
	\OpenStaticPress\Crawler\QueueWorker::init();
}

if ( class_exists( 'OpenStaticPress\\Admin\\AdminMenu' ) ) {
	\OpenStaticPress\Admin\AdminMenu::init();
}

register_activation_hook( __FILE__, function () {
	if ( class_exists( 'OpenStaticPress\\Database\\Schema' ) ) {
		\OpenStaticPress\Database\Schema::create_tables();
	}
} );

add_action( 'plugins_loaded', static function () {
	if ( class_exists( \OpenStaticPress\Admin\GitHubUpdater::class ) ) {
		\OpenStaticPress\Admin\GitHubUpdater::register();
	}
} );
