<?php
/**
 * UsageLimits tests.
 *
 * @package Bogofy\Tests\Unit\Orders
 */

namespace {

	// Same stand-ins as OrderTrackerTest; whichever file loads first defines them.
	if ( ! class_exists( 'Bogo_Test_Order_Item' ) ) {
		class Bogo_Test_Order_Item {
			public $meta = array();
			private $quantity;

			public function __construct( $quantity = 1 ) {
				$this->quantity = $quantity;
			}

			public function add_meta_data( $key, $value, $unique = false ) {
				$this->meta[ $key ] = $value;
			}

			public function get_meta( $key ) {
				return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
			}

			public function get_quantity() {
				return $this->quantity;
			}
		}
	}

	if ( ! class_exists( 'WC_Order' ) ) {
		class WC_Order {
			public $items = array();
			public $meta  = array();
			public $saves = 0;

			public function get_items() {
				return $this->items;
			}

			public function get_meta( $key ) {
				return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
			}

			public function update_meta_data( $key, $value ) {
				$this->meta[ $key ] = $value;
			}

			public function delete_meta_data( $key ) {
				unset( $this->meta[ $key ] );
			}

			public function save() {
				++$this->saves;
			}
		}
	}

	if ( ! class_exists( 'WC_Cart' ) ) {
		class WC_Cart {
			public $cart_contents;

			public function __construct( $items = array() ) {
				$this->cart_contents = $items;
			}

			public function get_cart() {
				return $this->cart_contents;
			}

			public function remove_cart_item( $key ) {
				unset( $this->cart_contents[ $key ] );
				return true;
			}
		}
	}
}

namespace Bogofy\Tests\Unit\Orders {

	use Bogofy\Cart\CartHandler;
	use Bogofy\Models\Rule;
	use Bogofy\Orders\OrderTracker;
	use Bogofy\Orders\UsageLimits;
	use Brain\Monkey\Functions;
	use PHPUnit\Framework\TestCase;

	/**
	 * Class UsageLimitsTest
	 */
	class UsageLimitsTest extends TestCase {

		/**
		 * Arguments of every wc_get_orders() call.
		 *
		 * @var array[]
		 */
		private $queries = array();

		/**
		 * Set up test fixtures.
		 */
		protected function setUp(): void {
			parent::setUp();
			bogo_tests_setup();
			$this->queries = array();
		}

		/**
		 * Tear down test fixtures.
		 */
		protected function tearDown(): void {
			bogo_tests_teardown();
			parent::tearDown();
		}

		/**
		 * A rule with the given limits.
		 *
		 * @param int|null $total        Total limit.
		 * @param int|null $per_customer Per-customer limit.
		 * @param int      $used         Completed orders so far.
		 *
		 * @return Rule
		 */
		private function rule( $total = null, $per_customer = null, $used = 0 ) {
			$rule                           = new Rule();
			$rule->id                       = 7;
			$rule->title                    = 'Summer gift';
			$rule->usage_limit              = $total;
			$rule->usage_limit_per_customer = $per_customer;
			$rule->orders_count             = $used;

			return $rule;
		}

		/**
		 * A completed order in which the given rules applied.
		 *
		 * @param int[] $rule_ids Rule IDs.
		 *
		 * @return \WC_Order
		 */
		private function order( array $rule_ids ) {
			$order = new \WC_Order();

			foreach ( $rule_ids as $rule_id ) {
				$item = new \Bogo_Test_Order_Item();
				$item->add_meta_data( OrderTracker::RULE_ITEM_META, $rule_id );
				$item->add_meta_data( OrderTracker::BASE_ITEM_META, 10 );
				$order->items[] = $item;
			}

			return $order;
		}

		/**
		 * The current customer and their completed orders.
		 *
		 * @param int         $user_id User ID; 0 for a guest.
		 * @param string      $email   Billing email.
		 * @param \WC_Order[] $orders  Completed orders wc_get_orders() returns.
		 */
		private function customer( $user_id, $email, array $orders = array() ) {
			$customer = new class( $user_id, $email ) {
				private $id;
				private $email;

				public function __construct( $id, $email ) {
					$this->id    = $id;
					$this->email = $email;
				}

				public function get_id() {
					return $this->id;
				}

				public function get_billing_email() {
					return $this->email;
				}
			};

			Functions\when( 'WC' )->justReturn( (object) array( 'customer' => $customer ) );
			Functions\when( 'wc_get_orders' )->alias(
				function ( $args ) use ( $orders ) {
					$this->queries[] = $args;
					return $orders;
				}
			);
		}

		/**
		 * A rule without limits is never vetoed and needs no order lookup.
		 */
		public function test_unlimited_rule_is_untouched() {
			$this->customer( 3, 'a@example.com', array( $this->order( array( 7 ) ) ) );

			$this->assertTrue( ( new UsageLimits() )->filter_eligibility( true, $this->rule(), new \WC_Cart() ) );
			$this->assertSame( array(), $this->queries );
		}

		/**
		 * A rule at its total limit stops applying; one below it still applies.
		 */
		public function test_total_limit() {
			$limits = new UsageLimits();

			$this->assertFalse( $limits->filter_eligibility( true, $this->rule( 100, null, 100 ), new \WC_Cart() ) );
			$this->assertTrue( $limits->filter_eligibility( true, $this->rule( 100, null, 99 ), new \WC_Cart() ) );
			$this->assertTrue( UsageLimits::is_used_up( $this->rule( 100, null, 100 ) ) );
		}

		/**
		 * An already-ineligible rule stays ineligible.
		 */
		public function test_ineligible_rule_stays_ineligible() {
			$this->assertFalse( ( new UsageLimits() )->filter_eligibility( false, $this->rule( 100 ), new \WC_Cart() ) );
		}

		/**
		 * The per-customer limit counts that customer's completed orders that used the rule.
		 */
		public function test_per_customer_limit_counts_orders_using_the_rule() {
			$this->customer( 3, 'a@example.com', array( $this->order( array( 7 ) ), $this->order( array( 8 ) ) ) );
			$limits = new UsageLimits();

			$this->assertFalse( $limits->filter_eligibility( true, $this->rule( null, 1 ), new \WC_Cart() ) );
			$this->assertTrue( $limits->filter_eligibility( true, $this->rule( null, 2 ), new \WC_Cart() ) );
		}

		/**
		 * Orders are matched by user ID and billing email, completed only, once per request.
		 */
		public function test_customer_orders_are_looked_up_once_by_id_and_email() {
			$this->customer( 3, 'a@example.com' );
			$limits = new UsageLimits();

			$limits->filter_eligibility( true, $this->rule( null, 1 ), new \WC_Cart() );
			$limits->filter_eligibility( true, $this->rule( null, 1 ), new \WC_Cart() );

			$this->assertCount( 1, $this->queries );
			$this->assertSame( array( 3, 'a@example.com' ), $this->queries[0]['customer'] );
			$this->assertSame( array( 'completed' ), $this->queries[0]['status'] );
		}

		/**
		 * A guest is matched by billing email alone.
		 */
		public function test_guest_is_matched_by_email() {
			$this->customer( 0, 'guest@example.com', array( $this->order( array( 7 ) ) ) );

			$this->assertFalse( ( new UsageLimits() )->filter_eligibility( true, $this->rule( null, 1 ), new \WC_Cart() ) );
			$this->assertSame( array( 'guest@example.com' ), $this->queries[0]['customer'] );
		}

		/**
		 * A shopper not yet known (guest, no email) isn't limited until checkout.
		 */
		public function test_unknown_shopper_is_not_limited_yet() {
			$this->customer( 0, '' );

			$this->assertTrue( ( new UsageLimits() )->filter_eligibility( true, $this->rule( null, 1 ), new \WC_Cart() ) );
			$this->assertSame( array(), $this->queries );
		}

		/**
		 * Withdrawing an offer the cart was using stops checkout with an explanation.
		 */
		public function test_checkout_stops_when_a_limit_withdraws_an_offer_in_the_cart() {
			$this->customer( 0, 'guest@example.com', array( $this->order( array( 7 ) ) ) );
			$cart   = new \WC_Cart(
				array(
					'gift' => array(
						CartHandler::BOGO_ITEM_KEY => true,
						CartHandler::BOGO_RULE_KEY => 7,
					),
				)
			);
			$limits = new UsageLimits();
			$errors = new \WP_Error();

			$limits->filter_eligibility( true, $this->rule( null, 1 ), $cart );
			$limits->checkout_validation( array(), $errors );

			$this->assertSame( array( 'bogofy_usage_limit' ), $errors->get_error_codes() );
			$this->assertStringContainsString( 'Summer gift', $errors->get_error_message() );
		}

		/**
		 * A limit on an offer the cart wasn't using doesn't stop checkout.
		 */
		public function test_checkout_continues_when_the_offer_was_not_in_the_cart() {
			$this->customer( 0, 'guest@example.com', array( $this->order( array( 7 ) ) ) );
			$limits = new UsageLimits();
			$errors = new \WP_Error();

			$limits->filter_eligibility( true, $this->rule( null, 1 ), new \WC_Cart() );
			$limits->checkout_validation( array(), $errors );

			$this->assertSame( array(), $errors->get_error_codes() );
		}
	}
}
