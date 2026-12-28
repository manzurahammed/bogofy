<?php
/**
 * OrderTracker tests.
 *
 * @package Bogofy\Tests\Unit\Orders
 */

namespace {

	// Lightweight stand-ins for the WooCommerce objects OrderTracker touches.
	if ( ! class_exists( 'Bogo_Test_Product' ) ) {
		class Bogo_Test_Product {
			private $regular;
			private $price;

			public function __construct( $regular, $price = null ) {
				$this->regular = $regular;
				$this->price   = null === $price ? $regular : $price;
			}

			public function get_regular_price() {
				return $this->regular;
			}

			public function get_price() {
				return $this->price;
			}
		}
	}

	require_once __DIR__ . '/order-stubs.php';
}

namespace Bogofy\Tests\Unit\Orders {

	use Bogofy\Cart\CartHandler;
	use Bogofy\Models\RuleRepository;
	use Bogofy\Models\RuleStatsRepository;
	use Bogofy\Orders\OrderTracker;
	use PHPUnit\Framework\TestCase;

	/**
	 * Repository double that records the stat calls instead of touching the DB.
	 */
	class FakeRepo extends RuleRepository {
		public $added   = array();
		public $removed = array();

		public function add_order_stats( $rule_id, $revenue ) {
			$this->added[] = array( (int) $rule_id, (float) $revenue );
		}

		public function remove_order_stats( $rule_id, $revenue ) {
			$this->removed[] = array( (int) $rule_id, (float) $revenue );
		}
	}

	/**
	 * Daily stats double that records the calls.
	 */
	class FakeDaily extends \Bogofy\Models\RuleStatsRepository {
		public $added   = array();
		public $removed = array();

		public function add( $rule_id, $date, $revenue ) {
			$this->added[] = array( (int) $rule_id, $date, (float) $revenue );
		}

		public function remove( $rule_id, $date, $revenue ) {
			$this->removed[] = array( (int) $rule_id, $date, (float) $revenue );
		}
	}

	/**
	 * Class OrderTrackerTest
	 */
	class OrderTrackerTest extends TestCase {

		/**
		 * Set up test fixtures.
		 */
		protected function setUp(): void {
			parent::setUp();
			bogo_tests_setup();
		}

		/**
		 * Tear down test fixtures.
		 */
		protected function tearDown(): void {
			bogo_tests_teardown();
			parent::tearDown();
		}

		/**
		 * Build an order item already stamped with a rule + base price.
		 *
		 * @param int   $rule_id  Rule ID.
		 * @param float $base     Base price.
		 * @param int   $quantity Quantity.
		 *
		 * @return \Bogo_Test_Order_Item
		 */
		private function stamped_item( $rule_id, $base, $quantity ) {
			$item = new \Bogo_Test_Order_Item( $quantity );
			$item->add_meta_data( OrderTracker::RULE_ITEM_META, $rule_id );
			$item->add_meta_data( OrderTracker::BASE_ITEM_META, $base );
			return $item;
		}

		/**
		 * persist_line_meta stamps the rule id and base price on a BOGO line item.
		 */
		public function test_persist_line_meta_stamps_rule_and_base_price() {
			$item    = new \Bogo_Test_Order_Item( 2 );
			$values  = array(
				CartHandler::BOGO_RULE_KEY => 4,
				'data'                     => new \Bogo_Test_Product( 25.0 ),
				'quantity'                 => 2,
			);
			$tracker = new OrderTracker( new FakeRepo() );

			$tracker->persist_line_meta( $item, 'key', $values );

			$this->assertSame( 4, $item->get_meta( OrderTracker::RULE_ITEM_META ) );
			$this->assertSame( 25.0, $item->get_meta( OrderTracker::BASE_ITEM_META ) );
		}

		/**
		 * persist_line_meta records the gift the shopper chose, and only then.
		 */
		public function test_persist_line_meta_records_chosen_gift() {
			$chosen  = new \Bogo_Test_Order_Item( 1 );
			$default = new \Bogo_Test_Order_Item( 1 );
			$values  = array(
				CartHandler::BOGO_RULE_KEY => 4,
				'data'                     => new \Bogo_Test_Product( 25.0 ),
				'quantity'                 => 1,
			);
			$tracker = new OrderTracker( new FakeRepo() );

			$tracker->persist_line_meta( $chosen, 'key', $values + array( CartHandler::BOGO_GIFT_CHOICE_KEY => 40 ) );
			$tracker->persist_line_meta( $default, 'key', $values );

			$this->assertSame( 40, $chosen->get_meta( OrderTracker::GIFT_CHOICE_ITEM_META ) );
			$this->assertSame( '', $default->get_meta( OrderTracker::GIFT_CHOICE_ITEM_META ) );
		}

		/**
		 * persist_line_meta flags gift lines, not discounted paid lines.
		 */
		public function test_persist_line_meta_flags_gift_lines() {
			$gift       = new \Bogo_Test_Order_Item( 1 );
			$discounted = new \Bogo_Test_Order_Item( 2 );
			$values     = array(
				CartHandler::BOGO_RULE_KEY => 4,
				'data'                     => new \Bogo_Test_Product( 25.0 ),
				'quantity'                 => 1,
			);
			$tracker    = new OrderTracker( new FakeRepo() );

			$tracker->persist_line_meta( $gift, 'key', $values + array( CartHandler::BOGO_ITEM_KEY => true ) );
			$tracker->persist_line_meta( $discounted, 'key', $values );

			$this->assertSame( 1, $gift->get_meta( OrderTracker::GIFT_ITEM_META ) );
			$this->assertSame( '', $discounted->get_meta( OrderTracker::GIFT_ITEM_META ) );
		}

		/**
		 * persist_line_meta leaves non-BOGO line items untouched.
		 */
		public function test_persist_line_meta_ignores_non_bogo_item() {
			$item    = new \Bogo_Test_Order_Item( 1 );
			$values  = array(
				'data'     => new \Bogo_Test_Product( 9.0 ),
				'quantity' => 1,
			);
			$tracker = new OrderTracker( new FakeRepo() );

			$tracker->persist_line_meta( $item, 'key', $values );

			$this->assertSame( '', $item->get_meta( OrderTracker::RULE_ITEM_META ) );
		}

		/**
		 * persist_line_meta falls back to the active price when regular price is 0.
		 */
		public function test_persist_line_meta_falls_back_to_price_when_regular_zero() {
			$item    = new \Bogo_Test_Order_Item( 1 );
			$values  = array(
				CartHandler::BOGO_RULE_KEY => 5,
				'data'                     => new \Bogo_Test_Product( 0.0, 15.0 ),
				'quantity'                 => 1,
			);
			$tracker = new OrderTracker( new FakeRepo() );

			$tracker->persist_line_meta( $item, 'key', $values );

			$this->assertSame( 15.0, $item->get_meta( OrderTracker::BASE_ITEM_META ) );
		}

		/**
		 * revenue_by_rule sums base price * quantity per rule, ignoring other lines.
		 */
		public function test_revenue_by_rule_sums_base_price_times_quantity() {
			$order          = new \WC_Order();
			$order->items   = array(
				$this->stamped_item( 4, 25.0, 2 ), // 50
				$this->stamped_item( 7, 10.0, 1 ), // 10
				new \Bogo_Test_Order_Item( 3 ),    // non-BOGO
			);
			$tracker = new OrderTracker( new FakeRepo() );

			$revenue = $tracker->revenue_by_rule( $order );

			$this->assertSame( 50.0, $revenue[4] );
			$this->assertSame( 10.0, $revenue[7] );
			$this->assertCount( 2, $revenue );
		}

		/**
		 * revenue_by_rule returns an empty map when given a non-order.
		 */
		public function test_revenue_by_rule_handles_non_order() {
			$tracker = new OrderTracker( new FakeRepo() );

			$this->assertSame( array(), $tracker->revenue_by_rule( null ) );
		}

		/**
		 * Completing an order folds each rule's base-price revenue into the totals.
		 */
		public function test_records_stats_on_completed() {
			$order        = new \WC_Order();
			$order->items = array(
				$this->stamped_item( 4, 25.0, 2 ),
				$this->stamped_item( 7, 10.0, 1 ),
			);
			$repo    = new FakeRepo();
			$tracker = new OrderTracker( $repo );

			\Brain\Monkey\Functions\when( 'current_time' )->justReturn( '2026-12-11' );

			$tracker->on_status_changed( 1, 'processing', 'completed', $order );

			$this->assertCount( 2, $repo->added );
			$this->assertContains( array( 4, 50.0 ), $repo->added );
			$this->assertContains( array( 7, 10.0 ), $repo->added );
			$this->assertSame( '2026-12-11', $order->get_meta( OrderTracker::RECORDED_META ) );
		}

		/**
		 * A second completion does not double count (guard meta).
		 */
		public function test_completion_is_idempotent() {
			$order          = new \WC_Order();
			$order->items   = array( $this->stamped_item( 4, 25.0, 1 ) );
			$order->meta[ OrderTracker::RECORDED_META ] = 1;
			$repo    = new FakeRepo();
			$tracker = new OrderTracker( $repo );

			$tracker->on_status_changed( 1, 'completed', 'completed', $order );

			$this->assertCount( 0, $repo->added );
		}

		/**
		 * Leaving the completed status rolls the recorded stats back.
		 */
		public function test_rolls_back_when_leaving_completed() {
			$order          = new \WC_Order();
			$order->items   = array( $this->stamped_item( 4, 25.0, 2 ) );
			$order->meta[ OrderTracker::RECORDED_META ] = 1;
			$repo    = new FakeRepo();
			$tracker = new OrderTracker( $repo );

			$tracker->on_status_changed( 1, 'completed', 'refunded', $order );

			$this->assertContains( array( 4, 50.0 ), $repo->removed );
			$this->assertSame( '', $order->get_meta( OrderTracker::RECORDED_META ) );
		}

		/**
		 * Rollback is a no-op if the order was never recorded.
		 */
		public function test_rollback_noop_when_not_recorded() {
			$order        = new \WC_Order();
			$order->items = array( $this->stamped_item( 4, 25.0, 2 ) );
			$repo    = new FakeRepo();
			$tracker = new OrderTracker( $repo );

			$tracker->on_status_changed( 1, 'completed', 'cancelled', $order );

			$this->assertCount( 0, $repo->removed );
		}

		/**
		 * Completing an order also adds each rule's revenue to today's daily row.
		 */
		public function test_records_daily_stats_on_completed() {
			$order        = new \WC_Order();
			$order->items = array(
				$this->stamped_item( 4, 25.0, 2 ),
				$this->stamped_item( 7, 10.0, 1 ),
			);
			$daily = new FakeDaily();
			\Brain\Monkey\Functions\when( 'current_time' )->justReturn( '2026-12-11' );

			( new OrderTracker( new FakeRepo(), $daily ) )->on_status_changed( 1, 'processing', 'completed', $order );

			$this->assertSame(
				array(
					array( 4, '2026-12-11', 50.0 ),
					array( 7, '2026-12-11', 10.0 ),
					// The order once in the all-rules row, though it used two rules.
					array( RuleStatsRepository::ALL_RULES, '2026-12-11', 60.0 ),
				),
				$daily->added
			);
		}

		/**
		 * A rollback comes off the day the order was recorded on, not today.
		 */
		public function test_daily_rollback_uses_the_recorded_day() {
			$order        = new \WC_Order();
			$order->items = array( $this->stamped_item( 4, 25.0, 2 ) );
			$order->meta[ OrderTracker::RECORDED_META ] = '2026-12-01';
			$daily = new FakeDaily();
			\Brain\Monkey\Functions\when( 'current_time' )->justReturn( '2026-12-11' );

			( new OrderTracker( new FakeRepo(), $daily ) )->on_status_changed( 1, 'completed', 'refunded', $order );

			$this->assertSame(
				array(
					array( 4, '2026-12-01', 50.0 ),
					array( RuleStatsRepository::ALL_RULES, '2026-12-01', 50.0 ),
				),
				$daily->removed
			);
		}

		/**
		 * The dashboard's order count is the number of orders carrying the recorded marker.
		 */
		public function test_counts_each_recorded_order_once() {
			\Brain\Monkey\Functions\expect( 'wc_get_orders' )
				->once()
				->with(
					\Mockery::on(
						static function ( $args ) {
							return true === $args['paginate'] && OrderTracker::RECORDED_META === $args['meta_key'] && 'EXISTS' === $args['meta_compare'];
						}
					)
				)
				->andReturn( (object) array( 'total' => 3 ) );

			$this->assertSame( 3, OrderTracker::count_recorded_orders() );
		}

		/**
		 * An order recorded before daily stats (meta `1`, no dates) only rolls back the totals.
		 */
		public function test_legacy_rollback_without_a_date_skips_daily() {
			$order        = new \WC_Order();
			$order->items = array( $this->stamped_item( 4, 25.0, 2 ) );
			$order->meta[ OrderTracker::RECORDED_META ] = 1;
			$repo  = new FakeRepo();
			$daily = new FakeDaily();

			( new OrderTracker( $repo, $daily ) )->on_status_changed( 1, 'completed', 'refunded', $order );

			$this->assertSame( array( array( 4, 50.0 ) ), $repo->removed );
			$this->assertSame( array(), $daily->removed );
		}

		/**
		 * A legacy order with a completion date still skips daily stats: it was
		 * never added to that day, so subtracting would eat other orders' stats.
		 */
		public function test_legacy_rollback_with_a_date_skips_daily() {
			$order        = new class() extends \WC_Order {
				/**
				 * Completed today, before the update.
				 *
				 * @return \WC_DateTime
				 */
				public function get_date_completed() {
					return new \WC_DateTime( '2026-12-16 08:00:00' );
				}
			};
			$order->items = array( $this->stamped_item( 4, 25.0, 2 ) );
			$order->meta[ OrderTracker::RECORDED_META ] = 1;
			$repo  = new FakeRepo();
			$daily = new FakeDaily();

			( new OrderTracker( $repo, $daily ) )->on_status_changed( 1, 'completed', 'refunded', $order );

			$this->assertSame( array( array( 4, 50.0 ) ), $repo->removed );
			$this->assertSame( array(), $daily->removed );
		}
	}
}
