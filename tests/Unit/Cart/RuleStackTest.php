<?php
/**
 * RuleStack tests: priority order and exclusive rules.
 *
 * @package Bogofy\Tests\Unit\Cart
 */

namespace {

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

namespace Bogofy\Tests\Unit\Cart {

	use Bogofy\Cart\CartHandler;
	use Bogofy\Cart\Contracts\FreeItemManagerInterface;
	use Bogofy\Cart\EligibilityChecker;
	use Bogofy\Cart\RuleStack;
	use Bogofy\Models\Rule;
	use Brain\Monkey\Filters;
	use Brain\Monkey\Functions;
	use PHPUnit\Framework\TestCase;

	/**
	 * Class RuleStackTest
	 */
	class RuleStackTest extends TestCase {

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
		 * A "buy 2 get 1" rule on product 1.
		 *
		 * @param int  $id        Rule ID.
		 * @param int  $priority  Priority (lower runs first).
		 * @param bool $exclusive Whether the rule is exclusive.
		 *
		 * @return Rule
		 */
		private function rule( $id, $priority, $exclusive = false ) {
			$rule                  = new Rule();
			$rule->id              = $id;
			$rule->rule_type       = Rule::TYPE_BUY_X_GET_X;
			$rule->apply_to        = Rule::APPLY_SPECIFIC_PRODUCTS;
			$rule->buy_product_ids = array( 1 );
			$rule->buy_quantity    = 2;
			$rule->free_quantity   = 1;
			$rule->priority        = $priority;
			$rule->exclusive       = $exclusive;

			return $rule;
		}

		/**
		 * A cart holding product 1.
		 *
		 * @param int $quantity Quantity.
		 *
		 * @return \WC_Cart
		 */
		private function cart( $quantity ) {
			return new \WC_Cart(
				array(
					'a' => array(
						'product_id'   => 1,
						'variation_id' => 0,
						'quantity'     => $quantity,
						'data'         => new \Bogo_Fake_Priced_Product( 10 ),
					),
				)
			);
		}

		/**
		 * IDs of the rules in effect, in the order they apply.
		 *
		 * @param array    $rules Active rules.
		 * @param \WC_Cart $cart  Cart.
		 *
		 * @return int[]
		 */
		private function in_effect( array $rules, $cart ) {
			return array_map(
				static function ( $entry ) {
					return $entry['rule']->id;
				},
				( new RuleStack( new EligibilityChecker() ) )->resolve( $cart, $rules )['in_effect']
			);
		}

		/**
		 * Without exclusive rules every eligible rule applies, in priority order.
		 */
		public function test_rules_stack_in_priority_order() {
			$this->assertSame(
				array( 2, 1 ),
				$this->in_effect( array( $this->rule( 1, 20 ), $this->rule( 2, 5 ) ), $this->cart( 2 ) )
			);
		}

		/**
		 * An exclusive rule that grants something stops every lower-priority rule.
		 */
		public function test_applying_exclusive_rule_suppresses_lower_rules() {
			$result = ( new RuleStack( new EligibilityChecker() ) )->resolve(
				$this->cart( 2 ),
				array( $this->rule( 1, 5 ), $this->rule( 2, 10, true ), $this->rule( 3, 20 ) )
			);

			$this->assertSame( array( 1, 2 ), array_map( static function ( $entry ) {
				return $entry['rule']->id;
			}, $result['in_effect'] ) );
			$this->assertSame( array( 3 ), array_map( static function ( $rule ) {
				return $rule->id;
			}, $result['not_in_effect'] ) );
		}

		/**
		 * An exclusive rule that grants nothing yet (a partial set) suppresses nothing.
		 */
		public function test_exclusive_rule_earning_nothing_does_not_suppress() {
			$this->assertSame(
				array( 2, 3 ),
				$this->in_effect( array( $this->rule( 2, 10, true ), $this->rule( 3, 20 ) ), $this->cart( 1 ) )
			);
		}

		/**
		 * A stock check that answers the same for every product.
		 *
		 * @param bool $in_stock Whether gifts can be supplied.
		 *
		 * @return FreeItemManagerInterface
		 */
		private function stock( $in_stock ) {
			$manager = \Mockery::mock( FreeItemManagerInterface::class );
			$manager->shouldReceive( 'can_supply' )->andReturn( $in_stock );
			$manager->shouldReceive( 'supplyable' )->andReturn( $in_stock ? 1 : 0 );

			return $manager;
		}

		/**
		 * An exclusive gift rule whose gifts are all out of stock grants nothing,
		 * so lower-priority rules still apply.
		 */
		public function test_exclusive_rule_with_no_gift_stock_does_not_suppress() {
			$gift                   = $this->rule( 2, 10, true );
			$gift->rule_type        = Rule::TYPE_BUY_X_GET_Y;
			$gift->free_product_ids = array( 50, 60 );
			$rules                  = array( $gift, $this->rule( 3, 20 ) );

			$out = ( new RuleStack( new EligibilityChecker(), $this->stock( false ) ) )->resolve( $this->cart( 2 ), $rules );
			$this->assertCount( 2, $out['in_effect'] );
			$this->assertNull( $out['suppressor'] );

			$in = ( new RuleStack( new EligibilityChecker(), $this->stock( true ) ) )->resolve( $this->cart( 2 ), $rules );
			$this->assertCount( 1, $in['in_effect'] );
			$this->assertSame( $gift, $in['suppressor'] );
		}

		/**
		 * An exclusive rule whose only gift is excluded grants nothing, even in stock.
		 */
		public function test_exclusive_rule_with_only_excluded_gifts_does_not_suppress() {
			Functions\when( 'wc_get_product' )->justReturn( null );

			$gift                   = $this->rule( 2, 10, true );
			$gift->rule_type        = Rule::TYPE_BUY_X_GET_Y;
			$gift->free_product_ids = array( 50 );
			$gift->conditions['excluded_product_ids'] = array( 50 );

			$out = ( new RuleStack( new EligibilityChecker(), $this->stock( true ) ) )->resolve(
				$this->cart( 2 ),
				array( $gift, $this->rule( 3, 20 ) )
			);

			$this->assertCount( 2, $out['in_effect'] );
			$this->assertNull( $out['suppressor'] );
		}

		/**
		 * A lower-priority rule's gift line holding the last unit doesn't keep an
		 * exclusive rule from taking over: that line goes when it does.
		 */
		public function test_lower_priority_gift_stock_counts_for_the_exclusive_rule() {
			$gift                   = $this->rule( 2, 10, true );
			$gift->rule_type        = Rule::TYPE_BUY_X_GET_Y;
			$gift->free_product_ids = array( 50 );

			$cart                      = $this->cart( 2 );
			$cart->cart_contents['g3'] = array(
				'product_id'               => 50,
				'variation_id'             => 0,
				'quantity'                 => 1,
				'data'                     => new \Bogo_Fake_Priced_Product( 0 ),
				CartHandler::BOGO_ITEM_KEY => true,
				CartHandler::BOGO_RULE_KEY => 3,
			);

			$replacing = null;
			$manager   = \Mockery::mock( FreeItemManagerInterface::class );
			$manager->shouldReceive( 'can_supply' )->andReturnUsing(
				static function ( $cart, $product_id, $keys ) use ( &$replacing ) {
					$replacing = $keys;
					return in_array( 'g3', $keys, true );
				}
			);

			$out = ( new RuleStack( new EligibilityChecker(), $manager ) )->resolve( $cart, array( $gift, $this->rule( 3, 20 ) ) );

			$this->assertSame( array( 'g3' ), $replacing );
			$this->assertSame( $gift, $out['suppressor'] );
		}

		/**
		 * The same holds for the free copy of a Buy X Get X rule.
		 */
		public function test_exclusive_free_copy_out_of_stock_does_not_suppress() {
			$rules = array( $this->rule( 2, 10, true ), $this->rule( 3, 20 ) );

			$out = ( new RuleStack( new EligibilityChecker(), $this->stock( false ) ) )->resolve( $this->cart( 2 ), $rules );
			$this->assertCount( 2, $out['in_effect'] );
		}

		/**
		 * A vetoed exclusive rule suppresses nothing.
		 */
		public function test_vetoed_exclusive_rule_does_not_suppress() {
			Filters\expectApplied( 'bogofy_rule_is_eligible' )->twice()->andReturnUsing(
				static function ( $eligible, $rule ) {
					return 2 === $rule->id ? false : $eligible;
				}
			);

			$this->assertSame(
				array( 3 ),
				$this->in_effect( array( $this->rule( 2, 10, true ), $this->rule( 3, 20 ) ), $this->cart( 2 ) )
			);
		}

		/**
		 * Equal priorities are ordered by ID, so the outcome never depends on load order.
		 */
		public function test_equal_priorities_order_by_id() {
			$this->assertSame(
				array( 4 ),
				$this->in_effect( array( $this->rule( 7, 10 ), $this->rule( 4, 10, true ) ), $this->cart( 2 ) )
			);
		}
	}
}
