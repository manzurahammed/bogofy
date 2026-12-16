<?php
/**
 * DiscountApplier and free-gift reconciliation tests.
 *
 * @package Bogofy\Tests\Unit\Cart
 */

namespace Bogofy\Tests\Unit\Cart;

use Bogofy\Cart\CartHandler;
use Bogofy\Cart\Contracts\FreeItemManagerInterface;
use Bogofy\Cart\DiscountApplier;
use Bogofy\Cart\EligibilityChecker;
use Bogofy\Cart\FreeItemManager;
use Bogofy\Models\Rule;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;

/**
 * Class DiscountApplierTest
 */
class DiscountApplierTest extends TestCase {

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
		Mockery::close();
		bogo_tests_teardown();
		parent::tearDown();
	}

	/**
	 * Build a Buy X Get X rule.
	 *
	 * @param int   $buy  Buy quantity.
	 * @param int   $free Free quantity.
	 * @param array $ids  Buy product IDs.
	 *
	 * @return Rule
	 */
	private function rule( $buy, $free, $ids ) {
		$rule                  = new Rule();
		$rule->id              = 5;
		$rule->rule_type       = Rule::TYPE_BUY_X_GET_X;
		$rule->apply_to        = Rule::APPLY_SPECIFIC_PRODUCTS;
		$rule->buy_quantity    = $buy;
		$rule->free_quantity   = $free;
		$rule->buy_product_ids = $ids;

		return $rule;
	}

	/**
	 * Build a cart line.
	 *
	 * @param int   $id       Product ID.
	 * @param int   $quantity Quantity.
	 * @param float $price    Price.
	 *
	 * @return array
	 */
	private function line( $id, $quantity, $price ) {
		return array(
			'product_id'   => $id,
			'variation_id' => 0,
			'quantity'     => $quantity,
			'data'         => new \Bogo_Fake_Priced_Product( $price ),
		);
	}

	/**
	 * Run the sync and capture what was granted.
	 *
	 * @param Rule  $rule  Rule.
	 * @param array $items Eligible items.
	 *
	 * @return array Map of product ID to granted quantity.
	 */
	private function granted( Rule $rule, array $items ) {
		$granted = array();
		$manager = Mockery::mock( FreeItemManagerInterface::class );
		$manager->shouldReceive( 'remove_rule_items_except' );
		$manager->shouldReceive( 'add_free_item' )->andReturnUsing(
			function ( $cart, $product_id, $quantity ) use ( &$granted ) {
				$granted[ $product_id ] = $quantity;
				return 'key';
			}
		);

		( new DiscountApplier( new EligibilityChecker(), $manager ) )->sync( new \stdClass(), $rule, $items );

		return $granted;
	}

	/**
	 * The free copy must be the product the customer bought, not the rule's first.
	 */
	public function test_buy_x_get_x_gives_the_purchased_product() {
		$granted = $this->granted(
			$this->rule( 1, 1, array( 10, 20 ) ),
			array( 'b' => $this->line( 20, 1, 15.0 ) )
		);

		$this->assertSame( array( 20 => 1 ), $granted );
	}

	/**
	 * "Any" variations pass on the attributes the customer chose.
	 */
	public function test_buy_x_get_x_passes_the_chosen_attributes() {
		$received = null;
		$line     = $this->line( 20, 1, 15.0 );

		$line['variation'] = array( 'attribute_size' => 'L' );

		$manager = Mockery::mock( FreeItemManagerInterface::class );
		$manager->shouldReceive( 'remove_rule_items_except' );
		$manager->shouldReceive( 'add_free_item' )->andReturnUsing(
			function ( $cart, $product_id, $quantity, $rule, $variation ) use ( &$received ) {
				$received = $variation;
				return 'key';
			}
		);

		( new DiscountApplier( new EligibilityChecker(), $manager ) )->sync( new \stdClass(), $this->rule( 1, 1, array( 20 ) ), array( 'a' => $line ) );

		$this->assertSame( array( 'attribute_size' => 'L' ), $received );
	}

	/**
	 * "Buy 1 Get 2" grants the full free quantity, even above the bought quantity.
	 */
	public function test_free_quantity_may_exceed_purchased_quantity() {
		$granted = $this->granted(
			$this->rule( 1, 2, array( 10 ) ),
			array( 'a' => $this->line( 10, 1, 15.0 ) )
		);

		$this->assertSame( array( 10 => 2 ), $granted );
	}

	/**
	 * Two lines of one product accumulate instead of overwriting each other.
	 */
	public function test_split_lines_of_one_product_accumulate() {
		$granted = $this->granted(
			$this->rule( 1, 1, array( 10 ) ),
			array(
				'a' => $this->line( 10, 1, 15.0 ),
				'b' => $this->line( 10, 2, 15.0 ),
			)
		);

		$this->assertSame( array( 10 => 3 ), $granted );
	}

	/**
	 * Free quantity is always a whole number, and a zero buy quantity is safe.
	 */
	public function test_free_quantity_is_int_and_survives_zero_buy_quantity() {
		$checker = new EligibilityChecker();

		$this->assertSame( 2, $checker->calculate_free_quantity( array( array( 'quantity' => 2 ) ), $this->rule( 1, 1, array() ) ) );
		$this->assertSame( 2, $checker->calculate_free_quantity( array( array( 'quantity' => 2 ) ), $this->rule( 0, 1, array() ) ) );
	}

	/**
	 * Developers can change the free quantity, and the gift follows it.
	 */
	public function test_free_quantity_filter_changes_the_granted_quantity() {
		$rule  = $this->rule( 2, 1, array( 10 ) );
		$items = array( 'a' => $this->line( 10, 2, 5 ) );

		Filters\expectApplied( 'bogofy_free_quantity' )
			->once()
			->with( 1, $rule, $items )
			->andReturn( '3' );

		$this->assertSame( array( 10 => 3 ), $this->granted( $rule, $items ) );
	}

	/**
	 * A negative filtered quantity grants nothing rather than a negative line.
	 */
	public function test_negative_filtered_free_quantity_is_zero() {
		Filters\expectApplied( 'bogofy_free_quantity' )->once()->andReturn( -4 );

		$checker = new EligibilityChecker();

		$this->assertSame( 0, $checker->calculate_free_quantity( array( array( 'quantity' => 2 ) ), $this->rule( 1, 1, array() ) ) );
	}

	/**
	 * Sync a Buy X Get Y rule whose gift is product 50 and report what happened.
	 *
	 * @param array $conditions Rule conditions.
	 * @param bool  $on_sale    Whether the gift is on sale.
	 *
	 * @return array{granted:array,removed:bool}
	 */
	private function sync_gift( array $conditions, $on_sale = false ) {
		$gift = Mockery::mock();
		$gift->shouldReceive( 'get_parent_id' )->andReturn( 0 );
		$gift->shouldReceive( 'is_on_sale' )->andReturn( $on_sale );
		Functions\when( 'wc_get_product' )->justReturn( $gift );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_get_post_terms' )->justReturn( array( 3 ) );

		$rule = Rule::from_request(
			array(
				'title'            => 'Gift',
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'apply_to'         => Rule::APPLY_ALL_PRODUCTS,
				'free_product_ids' => array( 50 ),
				'conditions'       => $conditions,
			)
		);
		$rule->id = 5;

		$result  = array(
			'granted' => array(),
			'removed' => false,
		);
		$manager = Mockery::mock( FreeItemManagerInterface::class );
		$manager->shouldReceive( 'remove_rule_items_except' );
		$manager->shouldReceive( 'remove_rule_items' )->andReturnUsing(
			function () use ( &$result ) {
				$result['removed'] = true;
			}
		);
		$manager->shouldReceive( 'add_free_item' )->andReturnUsing(
			function ( $cart, $product_id, $quantity ) use ( &$result ) {
				$result['granted'][ $product_id ] = $quantity;
				return 'key';
			}
		);

		( new DiscountApplier( new EligibilityChecker(), $manager ) )->sync( $this->gift_cart(), $rule, array( $this->line( 10, 1, 5 ) ) );

		return $result;
	}

	/**
	 * A gift the rule excludes (by product, category, or sale) is never granted.
	 */
	public function test_excluded_gift_is_not_granted() {
		$this->assertSame( array( 50 => 1 ), $this->sync_gift( array( 'excluded_product_ids' => array( 99 ) ) )['granted'] );

		foreach (
			array(
				array( array( 'excluded_product_ids' => array( 50 ) ), false ),
				array( array( 'excluded_category_ids' => array( 3 ) ), false ),
				array( array( 'exclude_sale_items' => true ), true ),
			) as $case
		) {
			$result = $this->sync_gift( $case[0], $case[1] );

			$this->assertSame( array(), $result['granted'] );
			$this->assertTrue( $result['removed'] );
		}
	}

	/**
	 * Build a Buy X Get Y rule with the given gift products.
	 *
	 * @param array $gift_ids Gift product IDs.
	 *
	 * @return Rule
	 */
	private function gift_rule( array $gift_ids ) {
		$rule                   = $this->rule( 1, 1, array( 10 ) );
		$rule->rule_type        = Rule::TYPE_BUY_X_GET_Y;
		$rule->free_product_ids = $gift_ids;

		return $rule;
	}

	/**
	 * Cart whose gift lines the mocked manager adds and removes.
	 *
	 * @param array $contents Initial cart contents.
	 *
	 * @return object
	 */
	private function gift_cart( array $contents = array() ) {
		return new class( $contents ) {
			public $cart_contents;

			public function __construct( $contents ) {
				$this->cart_contents = $contents;
			}

			public function get_cart() {
				return $this->cart_contents;
			}
		};
	}

	/**
	 * A gift line for rule 5.
	 *
	 * @param int   $product_id Gift product ID.
	 * @param int   $quantity   Quantity.
	 * @param array $extra      Extra cart item data.
	 *
	 * @return array
	 */
	private function gift_line( $product_id, $quantity, array $extra = array() ) {
		return array_merge(
			array(
				'product_id'               => $product_id,
				'variation_id'             => 0,
				'quantity'                 => $quantity,
				CartHandler::BOGO_ITEM_KEY => true,
				CartHandler::BOGO_RULE_KEY => 5,
			),
			$extra
		);
	}

	/**
	 * Applier whose manager mutates the fake cart like the real one.
	 *
	 * @param array $unavailable Gift product IDs that cannot be supplied.
	 *
	 * @return DiscountApplier
	 */
	private function gift_applier( array $unavailable = array() ) {
		$manager = Mockery::mock( FreeItemManagerInterface::class );
		$manager->shouldReceive( 'add_free_item' )->andReturnUsing(
			function ( $cart, $product_id, $quantity ) use ( $unavailable ) {
				$key = 'gift_' . $product_id;
				if ( in_array( $product_id, $unavailable, true ) ) {
					unset( $cart->cart_contents[ $key ] );
					return false;
				}
				$line                        = $cart->cart_contents[ $key ] ?? $this->gift_line( $product_id, $quantity );
				$line['quantity']            = $quantity;
				$cart->cart_contents[ $key ] = $line;
				return $key;
			}
		);
		$manager->shouldReceive( 'remove_rule_items_except' )->andReturnUsing(
			function ( $cart, $rule_id, $keep ) {
				foreach ( $cart->cart_contents as $key => $line ) {
					if ( ! in_array( (int) $line['product_id'], $keep, true ) ) {
						unset( $cart->cart_contents[ $key ] );
					}
				}
			}
		);
		$manager->shouldReceive( 'remove_rule_items' )->andReturnUsing(
			function ( $cart ) {
				$cart->cart_contents = array();
			}
		);

		return new DiscountApplier( new EligibilityChecker(), $manager );
	}

	/**
	 * With several gifts and no choice yet, the first gift is added by default.
	 */
	public function test_multi_gift_rule_adds_first_gift_by_default() {
		$cart = $this->gift_cart();

		$this->gift_applier()->sync( $cart, $this->gift_rule( array( 30, 40 ) ), array( 'a' => $this->line( 10, 1, 15.0 ) ) );

		$this->assertSame( array( 'gift_30' ), array_keys( $cart->cart_contents ) );
		$this->assertSame( 30, $cart->cart_contents['gift_30'][ CartHandler::BOGO_GIFT_CHOICE_KEY ] );
	}

	/**
	 * A single-gift rule keeps its old behaviour and stores no choice.
	 */
	public function test_single_gift_rule_is_unchanged() {
		$cart = $this->gift_cart();

		$this->gift_applier()->sync( $cart, $this->gift_rule( array( 30 ) ), array( 'a' => $this->line( 10, 2, 15.0 ) ) );

		$this->assertSame( 2, $cart->cart_contents['gift_30']['quantity'] );
		$this->assertArrayNotHasKey( CartHandler::BOGO_GIFT_CHOICE_KEY, $cart->cart_contents['gift_30'] );
	}

	/**
	 * Switching replaces the gift line, and the choice survives a later sync.
	 */
	public function test_switched_gift_is_kept_on_recalculation() {
		$rule    = $this->gift_rule( array( 30, 40 ) );
		$applier = $this->gift_applier();
		$cart    = $this->gift_cart( array( 'gift_30' => $this->gift_line( 30, 1 ) ) );

		$this->assertTrue( $applier->switch_gift( $cart, $rule, 40 ) );
		$this->assertSame( array( 'gift_40' ), array_keys( $cart->cart_contents ) );
		$this->assertSame( 40, $cart->cart_contents['gift_40'][ CartHandler::BOGO_GIFT_CHOICE_KEY ] );

		$applier->sync( $cart, $rule, array( 'a' => $this->line( 10, 1, 15.0 ) ) );

		$this->assertSame( array( 'gift_40' ), array_keys( $cart->cart_contents ) );
	}

	/**
	 * A product that isn't one of the rule's gifts is rejected and nothing changes.
	 */
	public function test_switching_to_a_product_outside_the_rule_is_rejected() {
		$cart = $this->gift_cart( array( 'gift_30' => $this->gift_line( 30, 1 ) ) );

		$this->assertFalse( $this->gift_applier()->switch_gift( $cart, $this->gift_rule( array( 30, 40 ) ), 99 ) );
		$this->assertSame( array( 'gift_30' ), array_keys( $cart->cart_contents ) );
	}

	/**
	 * Without an earned gift line there is nothing to switch.
	 */
	public function test_switching_without_an_earned_gift_is_rejected() {
		$cart = $this->gift_cart();

		$this->assertFalse( $this->gift_applier()->switch_gift( $cart, $this->gift_rule( array( 30, 40 ) ), 40 ) );
		$this->assertSame( array(), $cart->cart_contents );
	}

	/**
	 * A switch carries over the earned quantity, and the next sync caps it at
	 * the rule's free quantity.
	 */
	public function test_switching_never_grants_more_than_the_free_quantity() {
		$rule    = $this->gift_rule( array( 30, 40 ) );
		$applier = $this->gift_applier();
		$cart    = $this->gift_cart( array( 'gift_30' => $this->gift_line( 30, 2 ) ) );

		$applier->switch_gift( $cart, $rule, 40 );
		$this->assertSame( 2, $cart->cart_contents['gift_40']['quantity'] );

		// The customer now only qualifies for one free unit.
		$applier->sync( $cart, $rule, array( 'a' => $this->line( 10, 1, 15.0 ) ) );
		$this->assertSame( 1, $cart->cart_contents['gift_40']['quantity'] );
		$this->assertCount( 1, $cart->cart_contents );
	}

	/**
	 * The old gift leaves the cart before the new one is added, so WooCommerce's
	 * stock check doesn't count both against stock they share.
	 */
	public function test_old_gift_is_out_of_the_cart_while_the_new_gift_is_added() {
		$old_present = null;
		$manager     = Mockery::mock( FreeItemManagerInterface::class );
		$manager->shouldReceive( 'add_free_item' )->once()->andReturnUsing(
			function ( $cart, $product_id, $quantity ) use ( &$old_present ) {
				$old_present                  = isset( $cart->cart_contents['gift_30'] );
				$cart->cart_contents['gift_40'] = $this->gift_line( $product_id, $quantity );
				return 'gift_40';
			}
		);
		$manager->shouldReceive( 'remove_rule_items_except' )->once();

		$cart    = $this->gift_cart( array( 'gift_30' => $this->gift_line( 30, 1 ) ) );
		$applier = new DiscountApplier( new EligibilityChecker(), $manager );

		$this->assertTrue( $applier->switch_gift( $cart, $this->gift_rule( array( 30, 40 ) ), 40 ) );
		$this->assertFalse( $old_present );
		$this->assertSame( array( 'gift_40' ), array_keys( $cart->cart_contents ) );
	}

	/**
	 * Switching between variations that share their last unit of stock works
	 * through the real manager and WooCommerce-style stock checks, and keeps
	 * the paid lines.
	 */
	public function test_switch_between_variations_sharing_the_last_unit() {
		Functions\when( 'wc_get_notices' )->justReturn( array() );
		Functions\when( 'wc_set_notices' )->justReturn( null );
		Functions\when( 'wc_get_held_stock_quantity' )->justReturn( 0 );
		Functions\when( 'WC' )->justReturn( (object) array( 'session' => null ) );

		// Variations 101 and 102 share their parent's stock: one unit in all.
		$products = array(
			101 => $this->stock_product( 100, 1 ),
			102 => $this->stock_product( 100, 1 ),
			200 => $this->stock_product( 200, -1 ),
		);
		Functions\when( 'wc_get_product' )->alias(
			function ( $id ) use ( $products ) {
				return $products[ (int) $id ] ?? false;
			}
		);

		$paid = array(
			'product_id'   => 200,
			'variation_id' => 0,
			'quantity'     => 1,
			'data'         => $products[200],
		);
		$cart = $this->stock_cart(
			$products,
			array(
				'paid'         => $paid,
				'bogo_101_5'   => array(
					'product_id'               => 100,
					'variation_id'             => 101,
					'quantity'                 => 1,
					'data'                     => $products[101],
					CartHandler::BOGO_ITEM_KEY => true,
					CartHandler::BOGO_RULE_KEY => 5,
				),
			)
		);

		$applier = new DiscountApplier( new EligibilityChecker(), new FreeItemManager() );

		$this->assertTrue( $applier->switch_gift( $cart, $this->gift_rule( array( 101, 102 ) ), 102 ) );
		$this->assertSame( array( 'paid', 'bogo_102_5' ), array_keys( $cart->cart_contents ) );
		$this->assertSame( $paid, $cart->cart_contents['paid'] );
		$this->assertSame( 102, $cart->cart_contents['bogo_102_5']['variation_id'] );
	}

	/**
	 * A product whose stock is managed by $stock_id, with $stock units in all.
	 *
	 * @param int $stock_id Product ID managing the stock.
	 * @param int $stock    Units in stock; -1 for unmanaged.
	 *
	 * @return object
	 */
	private function stock_product( $stock_id, $stock ) {
		$product = Mockery::mock();
		$product->shouldReceive( 'get_stock_managed_by_id' )->andReturn( $stock_id );
		$product->shouldReceive( 'get_max_purchase_quantity' )->andReturn( $stock );
		$product->shouldReceive( 'get_parent_id' )->andReturn( $stock_id );
		$product->shouldReceive( 'get_variation_attributes' )->andReturn( array() );
		$product->shouldReceive( 'is_type' )->andReturnUsing(
			function ( $type ) use ( $stock_id ) {
				return 'variation' === $type && 100 === $stock_id;
			}
		);
		$product->shouldReceive( 'is_purchasable' )->andReturn( true );
		$product->shouldReceive( 'is_in_stock' )->andReturn( true );
		$product->shouldReceive( 'is_on_sale' )->andReturn( false );

		return $product;
	}

	/**
	 * A cart whose add_to_cart() refuses, like WooCommerce, any add that takes
	 * the lines sharing a product's stock past what is in stock.
	 *
	 * @param array $products Products by ID.
	 * @param array $contents Initial cart contents.
	 *
	 * @return object
	 */
	private function stock_cart( array $products, array $contents ) {
		return new class( $products, $contents ) {
			public $cart_contents = array();
			private $products     = array();

			public function __construct( $products, $contents ) {
				$this->products      = $products;
				$this->cart_contents = $contents;
			}

			public function get_cart() {
				return $this->cart_contents;
			}

			public function remove_cart_item( $key ) {
				if ( ! isset( $this->cart_contents[ $key ] ) ) {
					return false;
				}

				unset( $this->cart_contents[ $key ] );

				return true;
			}

			public function add_to_cart( $product_id, $quantity, $variation_id = 0, $variation = array(), $data = array() ) {
				$id      = $variation_id ? $variation_id : $product_id;
				$product = $this->products[ $id ];
				$stock   = $product->get_max_purchase_quantity();
				$in_cart = array_sum(
					array_map(
						static function ( $line ) use ( $product ) {
							return $line['data']->get_stock_managed_by_id() === $product->get_stock_managed_by_id() ? $line['quantity'] : 0;
						},
						$this->cart_contents
					)
				);

				if ( $stock >= 0 && $in_cart + $quantity > $stock ) {
					return false;
				}

				$key                         = $data['_bogo_cart_key'];
				$this->cart_contents[ $key ] = array_merge(
					$data,
					array(
						'product_id'   => $product_id,
						'variation_id' => $variation_id,
						'quantity'     => $quantity,
						'data'         => $product,
					)
				);

				return $key;
			}
		};
	}

	/**
	 * When the new gift can't be added, the cart is restored exactly: the old
	 * gift line, its data, and the order of every line.
	 */
	public function test_failed_switch_restores_the_cart_unchanged() {
		$manager = Mockery::mock( FreeItemManagerInterface::class );
		$manager->shouldReceive( 'add_free_item' )->andReturn( false );
		$manager->shouldNotReceive( 'remove_rule_items_except' );

		$contents = array(
			'a'       => $this->line( 10, 1, 15.0 ),
			'gift_30' => $this->gift_line( 30, 2, array( CartHandler::BOGO_GIFT_CHOICE_KEY => 30 ) ),
			'b'       => $this->line( 11, 1, 5.0 ),
		);
		$cart     = $this->gift_cart( $contents );
		$applier  = new DiscountApplier( new EligibilityChecker(), $manager );

		$this->assertFalse( $applier->switch_gift( $cart, $this->gift_rule( array( 30, 40 ) ), 40 ) );
		$this->assertSame( $contents, $cart->cart_contents );
	}

	/**
	 * A successful switch announces the removed gift once.
	 */
	public function test_switch_announces_the_removed_gift() {
		Actions\expectDone( 'bogofy_gift_removed' )->once()->with( 'gift_30', 5 );

		$rule = $this->gift_rule( array( 30, 40 ) );
		$cart = $this->gift_cart( array( 'gift_30' => $this->gift_line( 30, 1 ) ) );

		$this->assertTrue( $this->gift_applier()->switch_gift( $cart, $rule, 40 ) );
	}

	/**
	 * Choosing the gift already in the cart changes nothing.
	 */
	public function test_switching_to_the_current_gift_is_a_no_op() {
		$manager = Mockery::mock( FreeItemManagerInterface::class );
		$manager->shouldNotReceive( 'add_free_item' );
		$manager->shouldNotReceive( 'remove_rule_items_except' );

		$contents = array( 'gift_30' => $this->gift_line( 30, 1, array( CartHandler::BOGO_GIFT_CHOICE_KEY => 30 ) ) );
		$cart     = $this->gift_cart( $contents );
		$applier  = new DiscountApplier( new EligibilityChecker(), $manager );

		$this->assertTrue( $applier->switch_gift( $cart, $this->gift_rule( array( 30, 40 ) ), 30 ) );
		$this->assertSame( $contents, $cart->cart_contents );
	}

	/**
	 * A chosen gift that can't be supplied falls back to the next gift.
	 */
	public function test_unavailable_choice_falls_back_to_next_gift() {
		$cart = $this->gift_cart(
			array( 'gift_40' => $this->gift_line( 40, 1, array( CartHandler::BOGO_GIFT_CHOICE_KEY => 40 ) ) )
		);

		$this->gift_applier( array( 40 ) )->sync( $cart, $this->gift_rule( array( 30, 40 ) ), array( 'a' => $this->line( 10, 1, 15.0 ) ) );

		$this->assertSame( array( 'gift_30' ), array_keys( $cart->cart_contents ) );
	}

	/**
	 * An excluded gift is skipped for the rule's next gift, and can't be switched to.
	 */
	public function test_excluded_gift_is_skipped_and_cannot_be_chosen() {
		$gift = Mockery::mock();
		$gift->shouldReceive( 'get_parent_id' )->andReturn( 0 );
		$gift->shouldReceive( 'is_on_sale' )->andReturn( false );
		Functions\when( 'wc_get_product' )->justReturn( $gift );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_get_post_terms' )->justReturn( array() );

		$rule                                     = $this->gift_rule( array( 30, 40 ) );
		$rule->conditions['excluded_product_ids'] = array( 30 );

		$cart    = $this->gift_cart();
		$applier = $this->gift_applier();
		$applier->sync( $cart, $rule, array( $this->line( 10, 1, 5 ) ) );

		$this->assertSame( array( 'gift_40' ), array_keys( $cart->cart_contents ) );
		$this->assertFalse( $applier->switch_gift( $cart, $rule, 30 ) );
		$this->assertSame( array( 'gift_40' ), array_keys( $cart->cart_contents ) );
	}

	/**
	 * Run a Buy X Get X Discounted rule (buy 2, get 1 discounted) over the lines.
	 *
	 * @param string $type  Discount type.
	 * @param float  $value Discount value.
	 * @param array  $lines Cart lines keyed by cart item key.
	 *
	 * @return \stdClass The cart, with prices and discounts applied.
	 */
	private function discounted( $type, $value, array $lines ) {
		$rule                 = $this->rule( 2, 1, array() );
		$rule->rule_type      = Rule::TYPE_BUY_X_GET_X_DISCOUNTED;
		$rule->apply_to       = Rule::APPLY_ALL_PRODUCTS;
		$rule->discount_type  = $type;
		$rule->discount_value = $value;

		$cart                = new \stdClass();
		$cart->cart_contents = $lines;

		$applier = new DiscountApplier( new EligibilityChecker(), Mockery::mock( FreeItemManagerInterface::class ) );
		$applier->apply_discounted( $cart, $rule, $lines );

		return $cart;
	}

	/**
	 * A fixed discount takes the amount off the cheapest line.
	 */
	public function test_fixed_discount_takes_amount_off_cheapest_line() {
		$cart = $this->discounted(
			Rule::DISCOUNT_FIXED,
			5,
			array(
				'a' => $this->line( 10, 2, 20 ),
				'b' => $this->line( 11, 1, 12 ),
			)
		);

		$this->assertSame( 7.0, $cart->cart_contents['b']['data']->get_price() );
		$this->assertSame( 5.0, $cart->cart_contents['b'][ CartHandler::BOGO_DISCOUNT_KEY ] );
		$this->assertSame( 20, $cart->cart_contents['a']['data']->get_price() );
	}

	/**
	 * A fixed discount larger than the price makes the item free, never negative.
	 */
	public function test_fixed_discount_never_goes_below_zero() {
		$cart = $this->discounted(
			Rule::DISCOUNT_FIXED,
			30,
			array(
				'a' => $this->line( 10, 2, 20 ),
				'b' => $this->line( 11, 1, 12 ),
			)
		);

		$this->assertSame( 0.0, $cart->cart_contents['b']['data']->get_price() );
		$this->assertSame( 12.0, $cart->cart_contents['b'][ CartHandler::BOGO_DISCOUNT_KEY ] );
	}

	/**
	 * A fixed discount on part of a line averages over the line's units.
	 */
	public function test_fixed_discount_on_part_of_a_line() {
		$cart = $this->discounted( Rule::DISCOUNT_FIXED, 6, array( 'a' => $this->line( 10, 3, 20 ) ) );

		$this->assertSame( 18.0, $cart->cart_contents['a']['data']->get_price() );
		$this->assertSame( 6.0, $cart->cart_contents['a'][ CartHandler::BOGO_DISCOUNT_KEY ] );
	}

	/**
	 * Percentage discounts work as before.
	 */
	public function test_percentage_discount_is_unchanged() {
		$cart = $this->discounted(
			Rule::DISCOUNT_PERCENTAGE,
			50,
			array(
				'a' => $this->line( 10, 2, 20 ),
				'b' => $this->line( 11, 1, 12 ),
			)
		);

		$this->assertSame( 6.0, $cart->cart_contents['b']['data']->get_price() );
		$this->assertSame( 6.0, $cart->cart_contents['b'][ CartHandler::BOGO_DISCOUNT_KEY ] );
	}
}
