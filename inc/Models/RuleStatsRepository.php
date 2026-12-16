<?php
/**
 * Daily per-rule stats.
 *
 * @package Bogofy\Models
 */

namespace Bogofy\Models;

use Bogofy\Database\Schema;

/**
 * Class RuleStatsRepository
 *
 * Reads and writes the bogo_rule_stats table: for each rule and store-local
 * day, the completed orders it applied to and their base-price revenue. It sits
 * alongside the running totals on bogo_rules, which stay the all-time figures.
 *
 * @since 2.3.0
 */
class RuleStatsRepository {

	/**
	 * Date ranges the dashboard offers, in days.
	 *
	 * @var int[]
	 */
	const RANGES = array( 7, 30, 90 );

	/**
	 * Rule ID of the per-day row that counts each order once, across all rules.
	 *
	 * @since 2.3.0
	 *
	 * @var int
	 */
	const ALL_RULES = 0;

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public function get_table() {
		return Schema::get_table_name( Schema::STATS_TABLE );
	}

	/**
	 * Add one completed order to a rule's day.
	 *
	 * @param int    $rule_id Rule ID.
	 * @param string $date    Store-local day, Y-m-d.
	 * @param float  $revenue Base-price revenue.
	 *
	 * @return void
	 */
	public function add( $rule_id, $date, $revenue ) {
		global $wpdb;

		$table = $this->get_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				// $table is internally controlled.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT INTO {$table} (rule_id, stat_date, orders, revenue) VALUES (%d, %s, 1, %f)
				ON DUPLICATE KEY UPDATE orders = orders + 1, revenue = revenue + %f",
				(int) $rule_id,
				$date,
				(float) $revenue,
				(float) $revenue
			)
		);
	}

	/**
	 * Take one completed order back off a rule's day, never below zero.
	 *
	 * @param int    $rule_id Rule ID.
	 * @param string $date    Store-local day the order was added to, Y-m-d.
	 * @param float  $revenue Base-price revenue.
	 *
	 * @return void
	 */
	public function remove( $rule_id, $date, $revenue ) {
		global $wpdb;

		$table = $this->get_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				// $table is internally controlled. IF() avoids an unsigned underflow on orders.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"UPDATE {$table} SET orders = IF(orders > 0, orders - 1, 0), revenue = GREATEST(0, revenue - %f)
				WHERE rule_id = %d AND stat_date = %s",
				(float) $revenue,
				(int) $rule_id,
				$date
			)
		);
	}

	/**
	 * Orders and revenue per day across all rules, every day in the range included.
	 *
	 * @param string $from First day, Y-m-d.
	 * @param int    $days Number of days.
	 *
	 * @return array<int, array{date:string,orders:int,revenue:float}>
	 */
	public function get_daily( $from, $days ) {
		global $wpdb;

		$table = $this->get_table();
		$to    = self::add_days( $from, $days - 1 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT stat_date, orders, revenue FROM {$table}
				WHERE rule_id = %d AND stat_date BETWEEN %s AND %s",
				self::ALL_RULES,
				$from,
				$to
			),
			ARRAY_A
		);

		return self::fill_days( (array) $rows, $from, $days );
	}

	/**
	 * The rules with the most revenue in a range, then the most orders.
	 *
	 * Rules deleted since keep their history and come back with an empty title.
	 *
	 * @param string $from  First day, Y-m-d.
	 * @param int    $days  Number of days.
	 * @param int    $limit Most rules.
	 *
	 * @return array<int, array{id:int,title:string,orders:int,revenue:float}>
	 */
	public function get_top_rules( $from, $days, $limit = 5 ) {
		global $wpdb;

		$table = $this->get_table();
		$rules = Schema::get_table_name( Schema::RULES_TABLE );
		$to    = self::add_days( $from, $days - 1 );

		// Both table names are internally controlled.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.rule_id, r.title, SUM(s.orders) AS orders, SUM(s.revenue) AS revenue
				FROM {$table} s LEFT JOIN {$rules} r ON r.id = s.rule_id
				WHERE s.rule_id <> %d AND s.stat_date BETWEEN %s AND %s
				GROUP BY s.rule_id, r.title
				HAVING orders > 0 OR revenue > 0
				ORDER BY revenue DESC, orders DESC, s.rule_id ASC
				LIMIT %d",
				self::ALL_RULES,
				$from,
				$to,
				max( 1, (int) $limit )
			),
			ARRAY_A
		);
		// phpcs:enable

		return array_map(
			static function ( $row ) {
				return array(
					'id'      => (int) $row['rule_id'],
					'title'   => (string) $row['title'],
					'orders'  => (int) $row['orders'],
					'revenue' => round( (float) $row['revenue'], 2 ),
				);
			},
			(array) $rows
		);
	}

	/**
	 * One entry per day of the range, zero where the query had no row.
	 *
	 * @param array  $rows Rows with stat_date, orders, revenue.
	 * @param string $from First day, Y-m-d.
	 * @param int    $days Number of days.
	 *
	 * @return array<int, array{date:string,orders:int,revenue:float}>
	 */
	public static function fill_days( array $rows, $from, $days ) {
		$by_date = array();
		foreach ( $rows as $row ) {
			$row                                   = (array) $row;
			$by_date[ (string) $row['stat_date'] ] = $row;
		}

		$series = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$date     = self::add_days( $from, $i );
			$series[] = array(
				'date'    => $date,
				'orders'  => (int) ( $by_date[ $date ]['orders'] ?? 0 ),
				'revenue' => round( (float) ( $by_date[ $date ]['revenue'] ?? 0 ), 2 ),
			);
		}

		return $series;
	}

	/**
	 * A day some days after another.
	 *
	 * @param string $date Day, Y-m-d.
	 * @param int    $days Days to add.
	 *
	 * @return string Y-m-d.
	 */
	public static function add_days( $date, $days ) {
		return gmdate( 'Y-m-d', strtotime( $date . ' 00:00:00 UTC' ) + (int) $days * 86400 );
	}
}
