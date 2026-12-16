<?php
/**
 * Database schema handler.
 *
 * @package Bogofy\Database
 */

namespace Bogofy\Database;

/**
 * Class Schema
 *
 * Handles database table creation.
 */
class Schema {

	/**
	 * Table name for BOGO rules.
	 *
	 * @var string
	 */
	const RULES_TABLE = 'bogo_rules';

	/**
	 * Daily per-rule stats table name (without prefix).
	 *
	 * @var string
	 */
	const STATS_TABLE = 'bogo_rule_stats';

	/**
	 * Get the full table name with prefix.
	 *
	 * @param string $table Table name without prefix.
	 *
	 * @return string
	 */
	public static function get_table_name( $table ) {
		global $wpdb;
		return $wpdb->prefix . $table;
	}

	/**
	 * Create all database tables.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$table_name      = self::get_table_name( self::RULES_TABLE );

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			title VARCHAR(255) NOT NULL,
			rule_type VARCHAR(50) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			buy_quantity INT(11) NOT NULL DEFAULT 1,
			free_quantity INT(11) NOT NULL DEFAULT 1,
			discount_type VARCHAR(20) NOT NULL DEFAULT 'free',
			discount_value DECIMAL(10,2) NOT NULL DEFAULT 100.00,
			apply_to VARCHAR(20) NOT NULL DEFAULT 'specific_products',
			buy_product_ids TEXT,
			free_product_ids TEXT,
			category_ids TEXT,
			max_free_qty INT(11) DEFAULT NULL,
			message_template VARCHAR(500) DEFAULT '',
			priority INT(11) NOT NULL DEFAULT 10,
			start_date DATETIME DEFAULT NULL,
			end_date DATETIME DEFAULT NULL,
			orders_count BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			revenue_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			conditions TEXT,
			tiers TEXT,
			usage_limit INT(11) DEFAULT NULL,
			usage_limit_per_customer INT(11) DEFAULT NULL,
			exclusive TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_status (status),
			KEY idx_priority (priority),
			KEY idx_dates (start_date, end_date),
			KEY idx_rule_type (rule_type)
		) {$charset_collate};";

		$stats_table = self::get_table_name( self::STATS_TABLE );

		// One row per rule per store-local day: orders completed and their base-price revenue.
		$stats_sql = "CREATE TABLE {$stats_table} (
			rule_id BIGINT(20) UNSIGNED NOT NULL,
			stat_date DATE NOT NULL,
			orders BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			revenue DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			PRIMARY KEY  (rule_id,stat_date),
			KEY idx_stat_date (stat_date)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		dbDelta( $stats_sql );
	}

	/**
	 * Drop all database tables.
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;

		foreach ( array( self::RULES_TABLE, self::STATS_TABLE ) as $table ) {
			$table_name = self::get_table_name( $table );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );
		}
	}
}
