<?php
/**
 * CartSimulator tests.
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

	if ( ! class_exists( 'Bogo_Sim_Product' ) ) {
		/**
		 * A simple, purchasable product without stock management.
		 */
		class Bogo_Sim_Product {
			public $id;
			public $name;
			public $price;
			public $purchasable;

			public function __construct( $id, $name, $price, $purchasable = true ) {
				$this->id          = $id;
				$this->name        = $name;
				$this->price       = $price;
				$this->purchasable = $purchasable;
			}

			public function get_id() {
				return $this->id;
			}

			public function get_name() {
				return $this->name;
			}

			public function get_price() {
				return $this->price;
			}

			public function set_price( $price ) {
				$this->price = $price;
			}

			public function get_parent_id() {
				return 0;
			}

			public function is_type( $type ) {
				return 'simple' === $type;
			}

			public function is_purchasable() {
				return $this->purchasable;
			}

			public function is_in_stock() {
				return true;
			}

			public function get_max_purchase_quantity() {
				return -1;
			}

			public function get_variation_attributes() {
				return array();
			}

			public function is_on_sale() {
				return false;
			}
		}
	}
}

namespace Bogofy\Tests\Unit\Cart {

	use Bogofy\Cart\CartSimulator;
	use Bogofy\Models\Rule;
	use Bogofy\Models\RuleRepository;
	use Brain\Monkey\Functions;
	use PHPUnit\Framework\TestCase;

	/**
	 * Class CartSimulatorTest
	 */
	class CartSimulatorTest extends TestCase {

		/**
		 * WooCommerce's stand-in, whose cart and session must survive untouched.
		 *
		 * @var object
		 */
		private $woocommerce;

		/**
		 * Set up test fixtures.
		 */
		protected function setUp(): void {
			parent::setUp();
			bogo_tests_setup();

			$products = array(
				10 => array( 'Tee', 20.0 ),
				11 => array( 'Cap', 12.0 ),
				50 => array( 'Tote', 15.0 ),
				60 => array( 'Retired', 9.0, false ),
			);

			Functions\when( 'wc_get_product' )->alias(
				static function ( $id ) use ( $products ) {
					if ( ! isset( $products[ $id ] ) ) {
						return false;
					}

					return new \Bogo_Sim_Product( $id, $products[ $id ][0], $products[ $id ][1], $products[ $id ][2] ?? true );
				}
			);
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );
			Functions\when( 'is_admin' )->justReturn( false );
			Functions\when( 'wc_get_price_decimals' )->justReturn( 2 );
			Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
			Functions\when( 'wc_price' )->alias(
				static function ( $amount ) {
					return '<span>$' . number_format( (float) $amount, 2 ) . '</span>';
				}
			);

			$this->woocommerce = (object) array(
				'cart'    => 'the shopper cart',
				'session' => 'the shopper session',
			);
			Functions\when( 'WC' )->justReturn( $this->woocommerce );

			// Like WooCommerce, notices live in the session: the sandboxed one during a run.
			Functions\when( 'wc_get_notices' )->alias(
				function () {
					return $this->woocommerce->session->get( 'wc_notices', array() );
				}
			);
			Functions\when( 'wc_set_notices' )->alias(
				function ( $notices ) {
					$this->woocommerce->session->set( 'wc_notices', $notices );
				}
			);
		}

		/**
		 * Tear down test fixtures.
		 */
		protected function tearDown(): void {
			bogo_tests_teardown();
			parent::tearDown();
		}

		/**
		 * A repository with the given active rules.
		 *
		 * @param Rule[] $rules Rules.
		 *
		 * @return RuleRepository
		 */
		private function repository( array $rules ) {
			$repository = $this->createMock( RuleRepository::class );
			$repository->method( 'get_active_rules' )->willReturn( $rules );

			return $repository;
		}

		/**
		 * A rule built from request data.
		 *
		 * @param int   $id   Rule ID.
		 * @param array $data Request data.
		 *
		 * @return Rule
		 */
		private function rule( $id, array $data ) {
			$rule     = Rule::from_request( $data + array( 'title' => "Rule $id" ) );
			$rule->id = $id;

			return $rule;
		}

		/**
		 * The real engine adds the gift and prices the cart, reporting each line.
		 */
		public function test_gift_rule_is_applied_to_the_test_cart() {
			$gift = $this->rule(
				5,
				array(
					'title'            => 'Free tote',
					'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
					'apply_to'         => Rule::APPLY_SPECIFIC_PRODUCTS,
					'buy_product_ids'  => array( 10 ),
					'buy_quantity'     => 2,
					'free_product_ids' => array( 50 ),
				)
			);
			$idle = $this->rule(
				6,
				array(
					'rule_type'       => Rule::TYPE_BUY_X_GET_X,
					'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
					'buy_product_ids' => array( 11 ),
					'buy_quantity'    => 3,
				)
			);

			$result = ( new CartSimulator( $this->repository( array( $gift, $idle ) ) ) )->run(
				array(
					array(
						'product_id' => 10,
						'quantity'   => 2,
					),
					array(
						'product_id' => 11,
						'quantity'   => 1,
					),
				)
			);

			$this->assertTrue( $result['enabled'] );
			$this->assertCount( 3, $result['lines'] );

			$tote = $result['lines'][2];
			$this->assertSame( 'Tote', $tote['name'] );
			$this->assertTrue( $tote['is_gift'] );
			$this->assertSame( 5, $tote['rule_id'] );
			$this->assertSame( 'Free tote', $tote['rule_title'] );
			$this->assertSame( '$15.00', $tote['unit_was'] );
			$this->assertSame( '$0.00', $tote['unit_price'] );

			$this->assertSame( 0, $result['lines'][0]['rule_id'] );
			$this->assertSame(
				array(
					'before'  => '$67.00',
					'after'   => '$52.00',
					'savings' => '$15.00',
				),
				$result['totals']
			);
			$this->assertSame( array( true, false ), array_column( $result['rules'], 'applied' ) );
		}

		/**
		 * A discounted line reports the rule and its saving.
		 */
		public function test_discounted_line_is_reported() {
			$rule = $this->rule(
				7,
				array(
					'rule_type'      => Rule::TYPE_BUY_X_GET_X_DISCOUNTED,
					'apply_to'       => Rule::APPLY_SPECIFIC_PRODUCTS,
					'buy_product_ids' => array( 10 ),
					'buy_quantity'   => 2,
					'discount_type'  => Rule::DISCOUNT_PERCENTAGE,
					'discount_value' => 50,
				)
			);

			$result = ( new CartSimulator( $this->repository( array( $rule ) ) ) )->run(
				array(
					array(
						'product_id' => 10,
						'quantity'   => 2,
					),
				)
			);

			$this->assertCount( 1, $result['lines'] );
			$this->assertSame( 7, $result['lines'][0]['rule_id'] );
			$this->assertSame( '$10.00', $result['lines'][0]['saving'] );
			$this->assertSame( '$30.00', $result['totals']['after'] );
		}

		/**
		 * A rule an exclusive rule suppresses is still listed, as not applied.
		 */
		public function test_rule_suppressed_by_an_exclusive_rule_is_listed_as_not_applied() {
			$exclusive = $this->rule(
				5,
				array(
					'rule_type'       => Rule::TYPE_BUY_X_GET_X_DISCOUNTED,
					'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
					'buy_product_ids' => array( 10 ),
					'buy_quantity'    => 2,
					'discount_type'   => Rule::DISCOUNT_PERCENTAGE,
					'discount_value'  => 50,
					'priority'        => 1,
					'exclusive'       => true,
				)
			);
			$suppressed = $this->rule(
				6,
				array(
					'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
					'apply_to'         => Rule::APPLY_SPECIFIC_PRODUCTS,
					'buy_product_ids'  => array( 10 ),
					'buy_quantity'     => 2,
					'free_product_ids' => array( 50 ),
					'priority'         => 2,
				)
			);

			$result = ( new CartSimulator( $this->repository( array( $exclusive, $suppressed ) ) ) )->run(
				array(
					array(
						'product_id' => 10,
						'quantity'   => 2,
					),
				)
			);

			$this->assertSame( array( 5, 6 ), array_column( $result['rules'], 'id' ) );
			$this->assertSame( array( true, false ), array_column( $result['rules'], 'applied' ) );
			$this->assertNotContains( true, array_column( $result['lines'], 'is_gift' ) );
		}

		/**
		 * The shopper's cart and session are left exactly as they were.
		 */
		public function test_shopper_cart_and_session_are_untouched() {
			( new CartSimulator( $this->repository( array() ) ) )->run(
				array(
					array(
						'product_id' => 10,
						'quantity'   => 1,
					),
				)
			);

			$this->assertSame( 'the shopper cart', $this->woocommerce->cart );
			$this->assertSame( 'the shopper session', $this->woocommerce->session );
		}

		/**
		 * Unknown, unpurchasable and zero-quantity products are skipped and reported.
		 */
		public function test_products_that_cannot_be_added_are_skipped() {
			$result = ( new CartSimulator( $this->repository( array() ) ) )->run(
				array(
					array(
						'product_id' => 999,
						'quantity'   => 1,
					),
					array(
						'product_id' => 60,
						'quantity'   => 1,
					),
					array(
						'product_id' => 11,
						'quantity'   => 0,
					),
					array(
						'product_id' => 10,
						'quantity'   => 1,
					),
				)
			);

			$this->assertSame( array( 999, 60, 11 ), $result['skipped'] );
			$this->assertCount( 1, $result['lines'] );
		}

		/**
		 * With the plugin turned off, no rule applies and the result says so.
		 */
		public function test_disabled_plugin_applies_nothing() {
			Functions\when( 'get_option' )->justReturn( array( 'enabled' => false ) );

			$rule = $this->rule(
				5,
				array(
					'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
					'apply_to'         => Rule::APPLY_ALL_PRODUCTS,
					'free_product_ids' => array( 50 ),
				)
			);

			$result = ( new CartSimulator( $this->repository( array( $rule ) ) ) )->run(
				array(
					array(
						'product_id' => 10,
						'quantity'   => 1,
					),
				)
			);

			$this->assertFalse( $result['enabled'] );
			$this->assertCount( 1, $result['lines'] );
			$this->assertSame( array(), $result['rules'] );
		}
	}
}
