<?php
/**
 * SQL built for the live status filter and the dashboard stats.
 *
 * @package Bogofy\Tests\Unit\Models
 */

namespace Bogofy\Tests\Unit\Models;

use Bogofy\Models\RuleRepository;
use Bogofy\Models\RuleStatsRepository;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

/**
 * Records the queries it is asked to run; prepare() fills placeholders like wpdb.
 */
class RecordingWpdb {
	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Queries run, in order.
	 *
	 * @var string[]
	 */
	public $queries = array();

	/**
	 * Rows get_results() returns.
	 *
	 * @var array
	 */
	public $rows = array();

	/**
	 * Fill %s, %d and %f placeholders.
	 *
	 * @param string $query Query.
	 * @param mixed  ...$args Values.
	 *
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		return preg_replace_callback(
			'/%[sdf]/',
			static function ( $m ) use ( &$args ) {
				$value = array_shift( $args );

				if ( '%d' === $m[0] ) {
					return (string) (int) $value;
				}

				return '%f' === $m[0] ? (string) (float) $value : "'" . $value . "'";
			},
			$query
		);
	}

	/**
	 * Record a scalar query.
	 *
	 * @param string $query Query.
	 *
	 * @return int
	 */
	public function get_var( $query ) {
		$this->queries[] = $query;

		return 0;
	}

	/**
	 * Record a rows query.
	 *
	 * @param string $query Query.
	 *
	 * @return array
	 */
	public function get_results( $query ) {
		$this->queries[] = $query;

		return $this->rows;
	}
}

/**
 * Status filter and stats queries.
 */
class StatsQueriesTest extends TestCase {

	/**
	 * Set up a recording wpdb and a fixed clock.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		$GLOBALS['wpdb'] = new RecordingWpdb();
		Functions\when( 'current_time' )->justReturn( '2026-12-16 10:00:00' );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'wp_cache_set' )->justReturn( true );
	}

	/**
	 * Tear down.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * The last query run.
	 *
	 * @return string
	 */
	private function last_query() {
		return (string) end( $GLOBALS['wpdb']->queries );
	}

	/**
	 * "live" means active, within its dates and under its usage limit.
	 */
	public function test_live_filter_checks_dates_and_usage_limit() {
		( new RuleRepository() )->get_count( array( 'status' => RuleRepository::STATUS_LIVE ) );
		$sql = $this->last_query();

		$this->assertStringContainsString( "status = 'active'", $sql );
		$this->assertStringContainsString( "start_date <= '2026-12-16 10:00:00'", $sql );
		$this->assertStringContainsString( "end_date >= '2026-12-16 10:00:00'", $sql );
		$this->assertStringContainsString( 'orders_count < usage_limit', $sql );
	}

	/**
	 * Other status filters match the stored status only.
	 */
	public function test_other_status_filters_match_the_stored_status() {
		( new RuleRepository() )->get_count( array( 'status' => 'inactive' ) );
		$sql = $this->last_query();

		$this->assertStringContainsString( "status = 'inactive'", $sql );
		$this->assertStringNotContainsString( 'usage_limit', $sql );
	}

	/**
	 * Active rules are filtered by dates in SQL; the usage limit is applied after,
	 * so the cart engine can still see a used-up rule and withdraw it.
	 */
	public function test_active_rules_leave_used_up_rules_to_the_caller() {
		$rows = array(
			(object) array( 'id' => 1, 'title' => 'Open', 'usage_limit' => null, 'orders_count' => 9 ),
			(object) array( 'id' => 2, 'title' => 'Used up', 'usage_limit' => 3, 'orders_count' => 3 ),
			(object) array( 'id' => 3, 'title' => 'Room left', 'usage_limit' => 3, 'orders_count' => 2 ),
		);
		$GLOBALS['wpdb']->rows = $rows;
		$repo = new RuleRepository();

		$titles = static function ( $rules ) {
			return array_map(
				static function ( $rule ) {
					return $rule->title;
				},
				$rules
			);
		};

		$this->assertSame( array( 'Open', 'Room left' ), $titles( $repo->get_active_rules() ) );
		$this->assertSame( array( 'Open', 'Used up', 'Room left' ), $titles( $repo->get_active_rules( true ) ) );

		$sql = (string) $GLOBALS['wpdb']->queries[0];
		$this->assertStringContainsString( "end_date >= '2026-12-16 10:00:00'", $sql );
		$this->assertStringNotContainsString( 'usage_limit', $sql );
	}

	/**
	 * The chart's daily totals come from the all-rules row, so an order counts once.
	 */
	public function test_daily_totals_read_the_all_rules_row() {
		( new RuleStatsRepository() )->get_daily( '2026-12-01', 7 );
		$sql = $this->last_query();

		$this->assertStringContainsString( 'rule_id = 0', $sql );
		$this->assertStringNotContainsString( 'SUM(orders)', $sql );
	}

	/**
	 * Top rules leave the all-rules row out.
	 */
	public function test_top_rules_leave_out_the_all_rules_row() {
		( new RuleStatsRepository() )->get_top_rules( '2026-12-01', 7 );

		$this->assertStringContainsString( 's.rule_id <> 0', $this->last_query() );
	}
}
