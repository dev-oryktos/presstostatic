<?php
/**
 * Database schema management for Open Static Press.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Database;

/**
 * Handles creation and management of custom database tables.
 */
final class Schema {
	/**
	 * Database version for schema migrations.
	 */
	private const DB_VERSION = '1';

	/**
	 * Option name to store the current database version.
	 */
	private const DB_VERSION_OPTION = 'osp_db_version';

	/**
	 * Create or update custom database tables.
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$urls_table = $wpdb->prefix . 'osp_urls';
		$jobs_table = $wpdb->prefix . 'osp_jobs';

		$urls_sql = "CREATE TABLE {$urls_table} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	url varchar(2048) NOT NULL,
	type varchar(50) NOT NULL DEFAULT 'page',
	status varchar(20) NOT NULL DEFAULT 'pending',
	content_hash varchar(64) DEFAULT NULL,
	last_crawled_at datetime DEFAULT NULL,
	created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
	updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	PRIMARY KEY  (id),
	KEY url (url(191)),
	KEY status (status),
	KEY type (type)
) {$charset_collate};";

		$jobs_sql = "CREATE TABLE {$jobs_table} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	job_type varchar(50) NOT NULL,
	status varchar(20) NOT NULL DEFAULT 'pending',
	payload longtext DEFAULT NULL,
	started_at datetime DEFAULT NULL,
	completed_at datetime DEFAULT NULL,
	created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
	updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	PRIMARY KEY  (id),
	KEY job_type (job_type),
	KEY status (status)
) {$charset_collate};";

		dbDelta($urls_sql);
		dbDelta($jobs_sql);

		update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
	}
}
