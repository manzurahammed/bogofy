<?php
/**
 * CartHandler tests.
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
	use Bogofy\Cart\DiscountApplier;
	use Bogofy\Cart\EligibilityChecker;
	use Bogofy\Cart\FreeItemManager;
	use Bogofy\Models\Rule;
	use Bogofy\Models\RuleRepository;
	use Brain\Monkey\Actions;
	use Brain\Monkey\Filters;
	use Brain\Monkey\Functions;
	use Mockery;
	use PHPUnit\Framework\TestCase;

	/**
	 * Class CartHandlerTest
	 */
	class CartHandlerTest extends TestCase {

		/**
		 * Set up test fixtures.
		 */
		protected function setUp(): void {
			parent::setUp();
			bogo_tests_setup();
			Functions\when( 'is_admin' )->justReturn( false );
		}

		/**
		 * Tear down test fixtures.
		 */
		protected function tearDown(): void {
			Mockery::close();
			bogo_tests_teardown();
			parent::tearDown();
		}

		/**
		 * Build a handler backed by a repository returning the given active rules.
		 *
		 * @param array $rules Active rules.
		 *
		 * @return CartHandler
		 */
		private function make_handler( $rules = array() ) {
			$repository = Mockery::mock( RuleRepository::class );
			$repository->shouldReceive( 'get_active_rules' )->andReturn( $rules );

			$checker = new EligibilityChecker();
			$manager = new FreeItemManager();

			return new CartHandler( $repository, $checker, new DiscountApplier( $checker, $manager ), $manager );
		}

		/**
		 * Turning the plugin off must not leave gifts in the cart at full price.
		 */
		public function test_sync_removes_gifts_when_plugin_disabled() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => false ) );

			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'gift'   => array(
					CartHandler::BOGO_ITEM_KEY => true,
					CartHandler::BOGO_RULE_KEY => 5,
				),
				'normal' => array( 'product_id' => 99 ),
			);

			Functions\when( 'WC' )->justReturn( (object) array( 'cart' => $cart ) );

			$this->make_handler()->sync_free_items();

			$this->assertArrayNotHasKey( 'gift', $cart->cart_contents );
			$this->assertArrayHasKey( 'normal', $cart->cart_contents );
		}

		/**
		 * With the plugin off a session claim would credit an order the rule didn't
		 * discount, so it goes, while the gift line keeps its rule until sync drops it.
		 */
		public function test_totals_drop_paid_claims_when_plugin_disabled() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => false ) );

			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'paid' => array( CartHandler::BOGO_RULE_KEY => 5 ),
				'gift' => array(
					CartHandler::BOGO_ITEM_KEY => true,
					CartHandler::BOGO_RULE_KEY => 5,
				),
			);

			$this->make_handler()->apply_bogo_prices( $cart );

			$this->assertArrayNotHasKey( CartHandler::BOGO_RULE_KEY, $cart->cart_contents['paid'] );
			$this->assertArrayHasKey( CartHandler::BOGO_RULE_KEY, $cart->cart_contents['gift'] );
		}

		/**
		 * The baseline must not survive in the session, or a customer keeps paying
		 * an old price after the product price changes.
		 */
		public function test_session_item_drops_stale_baseline() {
			$item = $this->make_handler()->clean_session_item(
				array(
					'data'                         => new \Bogo_Fake_Priced_Product( 50 ),
					CartHandler::BOGO_BASELINE_KEY => 10.0,
					CartHandler::BOGO_DISCOUNT_KEY => 5.0,
				)
			);

			$this->assertArrayNotHasKey( CartHandler::BOGO_BASELINE_KEY, $item );
			$this->assertArrayNotHasKey( CartHandler::BOGO_DISCOUNT_KEY, $item );
			$this->assertArrayHasKey( 'data', $item );
		}

		/**
		 * A paid line claimed by a discount rule earlier must not stay attributed
		 * to that rule once the rule no longer discounts it.
		 */
		public function test_totals_clear_stale_rule_from_paid_lines() {
			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'paid' => array(
					'product_id'               => 1,
					'variation_id'             => 0,
					'quantity'                 => 1,
					'data'                     => new \Bogo_Fake_Priced_Product( 20 ),
					CartHandler::BOGO_RULE_KEY => 5,
				),
			);

			$this->make_handler()->apply_bogo_prices( $cart );

			$this->assertArrayNotHasKey( CartHandler::BOGO_RULE_KEY, $cart->cart_contents['paid'] );
		}

		/**
		 * Build an active rule covering product 1.
		 *
		 * @param string $type Rule type.
		 *
		 * @return Rule
		 */
		private function make_rule( $type ) {
			$rule                  = new Rule();
			$rule->id              = 5;
			$rule->rule_type       = $type;
			$rule->apply_to        = Rule::APPLY_SPECIFIC_PRODUCTS;
			$rule->buy_product_ids = array( 1 );
			$rule->buy_quantity    = 1;
			$rule->free_quantity   = 1;
			$rule->discount_value  = 50;

			return $rule;
		}

		/**
		 * A vetoed rule loses the gift it had already granted.
		 */
		public function test_vetoed_rule_has_its_gifts_removed() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );

			$rule                = $this->make_rule( Rule::TYPE_BUY_X_GET_X );
			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'paid' => array(
					'product_id'   => 1,
					'variation_id' => 0,
					'quantity'     => 1,
					'data'         => new \Bogo_Fake_Priced_Product( 20 ),
				),
				'gift' => array(
					'product_id'               => 1,
					'variation_id'             => 0,
					'quantity'                 => 1,
					CartHandler::BOGO_ITEM_KEY => true,
					CartHandler::BOGO_RULE_KEY => 5,
				),
			);

			Functions\when( 'WC' )->justReturn( (object) array( 'cart' => $cart ) );

			Filters\expectApplied( 'bogofy_rule_is_eligible' )
				->once()
				->with( true, $rule, $cart )
				->andReturn( false );
			Actions\expectDone( 'bogofy_gift_removed' )->once()->with( 'gift', 5 );

			$this->make_handler( array( $rule ) )->sync_free_items();

			$this->assertArrayNotHasKey( 'gift', $cart->cart_contents );
			$this->assertArrayHasKey( 'paid', $cart->cart_contents );
		}

		/**
		 * A vetoed "Buy X Get X Discounted" rule leaves paid lines at full price.
		 */
		public function test_vetoed_discount_rule_is_not_applied() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );

			$rule                = $this->make_rule( Rule::TYPE_BUY_X_GET_X_DISCOUNTED );
			$product             = new \Bogo_Fake_Priced_Product( 20 );
			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'paid' => array(
					'key'          => 'paid',
					'product_id'   => 1,
					'variation_id' => 0,
					'quantity'     => 2,
					'data'         => $product,
				),
			);

			Filters\expectApplied( 'bogofy_rule_is_eligible' )->once()->andReturn( false );

			$this->make_handler( array( $rule ) )->apply_bogo_prices( $cart );

			$this->assertSame( 20.0, (float) $product->get_price() );
			$this->assertArrayNotHasKey( CartHandler::BOGO_RULE_KEY, $cart->cart_contents['paid'] );
		}

		/**
		 * A veto that changes without a gift sync (e.g. a coupon applied over AJAX)
		 * still removes the gift before totals are calculated.
		 */
		public function test_totals_remove_gifts_of_a_vetoed_rule() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );

			$rule                = $this->make_rule( Rule::TYPE_BUY_X_GET_X );
			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'paid' => array(
					'product_id'   => 1,
					'variation_id' => 0,
					'quantity'     => 1,
					'data'         => new \Bogo_Fake_Priced_Product( 20 ),
				),
				'gift' => array(
					'product_id'               => 1,
					'variation_id'             => 0,
					'quantity'                 => 1,
					'data'                     => new \Bogo_Fake_Priced_Product( 20 ),
					CartHandler::BOGO_ITEM_KEY => true,
					CartHandler::BOGO_RULE_KEY => 5,
				),
			);

			Filters\expectApplied( 'bogofy_rule_is_eligible' )->once()->andReturn( false );
			Actions\expectDone( 'bogofy_gift_removed' )->once()->with( 'gift', 5 );

			$this->make_handler( array( $rule ) )->apply_bogo_prices( $cart );

			$this->assertArrayNotHasKey( 'gift', $cart->cart_contents );
			$this->assertArrayHasKey( 'paid', $cart->cart_contents );
		}

		/**
		 * An applying exclusive rule removes a lower-priority rule's gift.
		 */
		public function test_sync_removes_gifts_of_rules_an_exclusive_rule_suppresses() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );

			$exclusive            = $this->make_rule( Rule::TYPE_BUY_X_GET_X_DISCOUNTED );
			$exclusive->id        = 1;
			$exclusive->priority  = 5;
			$exclusive->exclusive = true;

			$gift_rule           = $this->make_rule( Rule::TYPE_BUY_X_GET_X );
			$gift_rule->priority = 10;

			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'paid' => array(
					'product_id'   => 1,
					'variation_id' => 0,
					'quantity'     => 2,
					'data'         => new \Bogo_Fake_Priced_Product( 20 ),
				),
				'gift' => array(
					'product_id'               => 1,
					'variation_id'             => 0,
					'quantity'                 => 1,
					CartHandler::BOGO_ITEM_KEY => true,
					CartHandler::BOGO_RULE_KEY => 5,
				),
			);

			Functions\when( 'WC' )->justReturn( (object) array( 'cart' => $cart ) );
			Actions\expectDone( 'bogofy_gift_removed' )->once()->with( 'gift', 5 );

			$this->make_handler( array( $gift_rule, $exclusive ) )->sync_free_items();

			$this->assertArrayNotHasKey( 'gift', $cart->cart_contents );
		}

		/**
		 * A discounted rule below an applying exclusive rule discounts nothing.
		 */
		public function test_totals_skip_discounts_an_exclusive_rule_suppresses() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );

			$exclusive            = $this->make_rule( Rule::TYPE_BUY_X_GET_X );
			$exclusive->id        = 1;
			$exclusive->priority  = 5;
			$exclusive->exclusive = true;

			$discounted           = $this->make_rule( Rule::TYPE_BUY_X_GET_X_DISCOUNTED );
			$discounted->priority = 10;

			$product             = new \Bogo_Fake_Priced_Product( 20 );
			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'paid' => array(
					'key'          => 'paid',
					'product_id'   => 1,
					'variation_id' => 0,
					'quantity'     => 2,
					'data'         => $product,
				),
			);

			// The exclusive rule's free copy is in stock, so it does take over.
			Functions\when( 'wc_get_product' )->justReturn(
				new class() {
					public function is_type( $type ) {
						return false;
					}

					public function is_purchasable() {
						return true;
					}

					public function is_in_stock() {
						return true;
					}

					public function get_max_purchase_quantity() {
						return -1;
					}
				}
			);

			$this->make_handler( array( $exclusive, $discounted ) )->apply_bogo_prices( $cart );

			$this->assertSame( 20.0, (float) $product->get_price() );
		}

		/**
		 * Without the exclusive flag the same rules stack, as before.
		 */
		public function test_totals_stack_rules_without_exclusive_flag() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );

			$gift_rule           = $this->make_rule( Rule::TYPE_BUY_X_GET_X );
			$gift_rule->id       = 1;
			$gift_rule->priority = 5;

			$discounted           = $this->make_rule( Rule::TYPE_BUY_X_GET_X_DISCOUNTED );
			$discounted->priority = 10;

			$product             = new \Bogo_Fake_Priced_Product( 20 );
			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'paid' => array(
					'key'          => 'paid',
					'product_id'   => 1,
					'variation_id' => 0,
					'quantity'     => 2,
					'data'         => $product,
				),
			);

			$this->make_handler( array( $gift_rule, $discounted ) )->apply_bogo_prices( $cart );

			$this->assertLessThan( 20.0, (float) $product->get_price() );
		}

		/**
		 * WooCommerce uses the return value of this filter to recalculate totals.
		 */
		public function test_on_cart_updated_returns_filter_value() {
			Functions\when( 'WC' )->justReturn( (object) array( 'cart' => null ) );

			$this->assertTrue( $this->make_handler()->on_cart_updated( true ) );
			$this->assertFalse( $this->make_handler()->on_cart_updated( false ) );
		}

		/**
		 * The picker only offers gifts that could replace the current one, and
		 * always keeps the current gift listed.
		 */
		public function test_gift_choices_skip_gifts_that_cannot_be_supplied() {
			$rule                   = new \Bogofy\Models\Rule();
			$rule->id               = 5;
			$rule->title            = 'Pick a gift';
			$rule->rule_type        = \Bogofy\Models\Rule::TYPE_BUY_X_GET_Y;
			$rule->free_product_ids = array( 30, 40, 50 );

			$repository = Mockery::mock( RuleRepository::class );
			$repository->shouldReceive( 'get_active_rules' )->andReturn( array( $rule ) );

			$checks  = array();
			$manager = Mockery::mock( \Bogofy\Cart\Contracts\FreeItemManagerInterface::class );
			$manager->shouldReceive( 'can_supply' )->andReturnUsing(
				function ( $cart, $product_id, $replacing ) use ( &$checks ) {
					$checks[ $product_id ] = $replacing;
					return 50 === $product_id;
				}
			);

			Functions\when( 'wc_get_product' )->alias(
				function ( $id ) {
					return new class( $id ) {
						private $id;

						public function __construct( $id ) {
							$this->id = $id;
						}

						public function get_name() {
							return 'Gift ' . $this->id;
						}
					};
				}
			);

			$gift = array(
				'product_id'               => 30,
				'variation_id'             => 0,
				'quantity'                 => 1,
				CartHandler::BOGO_ITEM_KEY => true,
				CartHandler::BOGO_RULE_KEY => 5,
			);
			$cart                = new \WC_Cart( array( 'gift' => $gift ) );
			$cart->cart_contents = array( 'gift' => $gift );

			$checker = new EligibilityChecker();
			$handler = new CartHandler( $repository, $checker, new DiscountApplier( $checker, $manager ), $manager );
			$choices = $handler->get_gift_choices( $cart );

			$this->assertCount( 1, $choices );
			$this->assertSame( 30, $choices[0]['selected'] );
			$this->assertSame( array( 30, 50 ), array_column( $choices[0]['options'], 'id' ) );
			$this->assertSame( array( 'gift' ), $checks[40] );
		}

		/**
		 * Gift quantities are locked in the block cart, as in the classic cart.
		 */
		public function test_store_api_locks_gift_quantity() {
			$handler = $this->make_handler();

			$this->assertFalse( $handler->filter_quantity_editable( true, null, array( CartHandler::BOGO_ITEM_KEY => true ) ) );
			$this->assertTrue( $handler->filter_quantity_editable( true, null, array( 'product_id' => 1 ) ) );
			$this->assertTrue( $handler->filter_quantity_editable( true ) );
		}

		/**
		 * A paid line and the line it earns.
		 *
		 * @param bool $with_gift Whether the gift line is in the cart.
		 *
		 * @return \WC_Cart
		 */
		private function offer_cart( $with_gift ) {
			$cart                = new \WC_Cart();
			$cart->cart_contents = array(
				'paid'  => array(
					'key'          => 'paid',
					'product_id'   => 1,
					'variation_id' => 0,
					'quantity'     => 1,
					'data'         => new \Bogo_Fake_Priced_Product( 20 ),
				),
				'other' => array(
					'key'          => 'other',
					'product_id'   => 2,
					'variation_id' => 0,
					'quantity'     => 1,
					'data'         => new \Bogo_Fake_Priced_Product( 30 ),
				),
			);

			if ( $with_gift ) {
				$cart->cart_contents['gift'] = array(
					'key'                      => 'gift',
					'product_id'               => 1,
					'variation_id'             => 0,
					'quantity'                 => 1,
					'data'                     => new \Bogo_Fake_Priced_Product( 20 ),
					CartHandler::BOGO_ITEM_KEY => true,
					CartHandler::BOGO_RULE_KEY => 5,
				);
			}

			return $cart;
		}

		/**
		 * Coupons skip the lines an offer uses when stacking is off, so the
		 * paid line that earned the gift and the gift are marked; others aren't.
		 */
		public function test_totals_mark_the_lines_an_offer_uses() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );

			$cart = $this->offer_cart( true );

			$this->make_handler( array( $this->make_rule( Rule::TYPE_BUY_X_GET_X ) ) )->apply_bogo_prices( $cart );

			$this->assertTrue( $cart->cart_contents['paid'][ CartHandler::BOGO_IN_OFFER_KEY ] );
			$this->assertTrue( $cart->cart_contents['gift'][ CartHandler::BOGO_IN_OFFER_KEY ] );
			$this->assertArrayNotHasKey( CartHandler::BOGO_IN_OFFER_KEY, $cart->cart_contents['other'] );
		}

		/**
		 * A rule that gives nothing yet (no gift line) leaves its lines open to coupons,
		 * and a mark from an earlier calculation goes.
		 */
		public function test_totals_leave_lines_unmarked_when_the_offer_gives_nothing() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );

			$cart = $this->offer_cart( false );
			$cart->cart_contents['paid'][ CartHandler::BOGO_IN_OFFER_KEY ] = true;

			$this->make_handler( array( $this->make_rule( Rule::TYPE_BUY_X_GET_X ) ) )->apply_bogo_prices( $cart );

			$this->assertArrayNotHasKey( CartHandler::BOGO_IN_OFFER_KEY, $cart->cart_contents['paid'] );
		}

		/**
		 * A discount rule marks its paid lines once it discounts one of them.
		 */
		public function test_totals_mark_lines_of_a_discount_rule() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );

			$cart = $this->offer_cart( false );
			$cart->cart_contents['paid']['quantity'] = 2;

			$this->make_handler( array( $this->make_rule( Rule::TYPE_BUY_X_GET_X_DISCOUNTED ) ) )->apply_bogo_prices( $cart );

			$this->assertTrue( $cart->cart_contents['paid'][ CartHandler::BOGO_IN_OFFER_KEY ] );
			$this->assertArrayNotHasKey( CartHandler::BOGO_IN_OFFER_KEY, $cart->cart_contents['other'] );
		}

		/**
		 * The mark is recomputed on each calculation, never trusted from the session.
		 */
		public function test_session_item_drops_offer_mark() {
			$item = $this->make_handler()->clean_session_item( array( CartHandler::BOGO_IN_OFFER_KEY => true ) );

			$this->assertArrayNotHasKey( CartHandler::BOGO_IN_OFFER_KEY, $item );
		}
	}
}
