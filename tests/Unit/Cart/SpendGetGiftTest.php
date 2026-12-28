<?php
/**
 * "Spend X, get a gift" cart tests.
 *
 * @package Bogofy\Tests\Unit\Cart
 */

namespace Bogofy\Tests\Unit\Cart;

use Bogofy\Cart\CartHandler;
use Bogofy\Cart\Contracts\FreeItemManagerInterface;
use Bogofy\Cart\DiscountApplier;
use Bogofy\Cart\EligibilityChecker;
use Bogofy\Models\Rule;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;

/**
 * Class SpendGetGiftTest
 */
class SpendGetGiftTest extends TestCase {

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		bogo_tests_setup();
		Functions\when( 'wc_get_price_decimals' )->justReturn( 2 );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_get_post_terms' )->justReturn( array( 1 ) );

		$gift = Mockery::mock();
		$gift->shouldReceive( 'get_parent_id' )->andReturn( 0 );
		$gift->shouldReceive( 'is_on_sale' )->andReturn( false );
		Functions\when( 'wc_get_product' )->justReturn( $gift );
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
	 * A "spend 75, get product 50" rule.
	 *
	 * @param array $data Overrides.
	 *
	 * @return Rule
	 */
	private function rule( array $data = array() ) {
		$rule     = Rule::from_request(
			array_merge(
				array(
					'title'            => 'Free tote over 75',
					'rule_type'        => Rule::TYPE_SPEND_GET_GIFT,
					'free_product_ids' => array( 50 ),
					'conditions'       => array( 'min_subtotal' => 75 ),
				),
				$data
			)
		);
		$rule->id = 5;

		return $rule;
	}

	/**
	 * A paid cart line.
	 *
	 * @param int   $id       Product ID.
	 * @param int   $quantity Quantity.
	 * @param float $price    Unit price.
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
	 * A cart the mocked manager adds gift lines to and removes them from.
	 *
	 * @param array $contents Cart contents.
	 *
	 * @return object
	 */
	private function cart( array $contents ) {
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
	 * Reconcile the rule's gift the way the cart does, and return the gift lines.
	 *
	 * @param Rule   $rule Rule object.
	 * @param object $cart Cart.
	 *
	 * @return array<int,int> Gift product ID => quantity.
	 */
	private function sync( Rule $rule, $cart ) {
		$manager = Mockery::mock( FreeItemManagerInterface::class );
		$manager->shouldReceive( 'add_free_item' )->andReturnUsing(
			function ( $cart, $product_id, $quantity ) {
				$cart->cart_contents[ 'gift_' . $product_id ] = array(
					'product_id'               => $product_id,
					'variation_id'             => 0,
					'quantity'                 => $quantity,
					CartHandler::BOGO_ITEM_KEY => true,
					CartHandler::BOGO_RULE_KEY => 5,
					'data'                     => new \Bogo_Fake_Priced_Product( 0 ),
				);
				return 'gift_' . $product_id;
			}
		);
		$manager->shouldReceive( 'remove_rule_items_except' );
		$manager->shouldReceive( 'remove_rule_items' )->andReturnUsing(
			function ( $cart ) {
				foreach ( $cart->cart_contents as $key => $line ) {
					if ( CartHandler::is_bogo_item( $line ) ) {
						unset( $cart->cart_contents[ $key ] );
					}
				}
			}
		);

		$checker = new EligibilityChecker();
		( new DiscountApplier( $checker, $manager ) )->sync( $cart, $rule, $checker->get_eligible_items( $cart, $rule ) );

		$gifts = array();
		foreach ( $cart->cart_contents as $line ) {
			if ( CartHandler::is_bogo_item( $line ) ) {
				$gifts[ $line['product_id'] ] = $line['quantity'];
			}
		}

		return $gifts;
	}

	/**
	 * The gift is added once the subtotal reaches the threshold, with no trigger product.
	 */
	public function test_gift_is_added_at_the_threshold() {
		$this->assertSame( array(), $this->sync( $this->rule(), $this->cart( array( 'a' => $this->line( 10, 1, 74.99 ) ) ) ) );
		$this->assertSame( array( 50 => 1 ), $this->sync( $this->rule(), $this->cart( array( 'a' => $this->line( 10, 1, 75 ) ) ) ) );
		$this->assertSame( array( 50 => 1 ), $this->sync( $this->rule(), $this->cart( array( 'a' => $this->line( 10, 2, 20 ), 'b' => $this->line( 11, 1, 40 ) ) ) ) );
	}

	/**
	 * The gift goes when the subtotal drops back below the threshold.
	 */
	public function test_gift_is_removed_below_the_threshold() {
		$cart = $this->cart( array( 'a' => $this->line( 10, 2, 40 ) ) );
		$this->assertSame( array( 50 => 1 ), $this->sync( $this->rule(), $cart ) );

		$cart->cart_contents['a']['quantity'] = 1;

		$this->assertSame( array(), $this->sync( $this->rule(), $cart ) );
	}

	/**
	 * The subtotal is taken before BOGO discounts, and gift lines don't count.
	 */
	public function test_subtotal_is_before_discounts_and_excludes_the_gift() {
		$discounted                                   = $this->line( 10, 2, 20 );
		$discounted[ CartHandler::BOGO_BASELINE_KEY ] = 40.0;

		$this->assertSame( array( 50 => 1 ), $this->sync( $this->rule(), $this->cart( array( 'a' => $discounted ) ) ) );

		$gift                               = $this->line( 50, 1, 100 );
		$gift[ CartHandler::BOGO_ITEM_KEY ] = true;
		$gift[ CartHandler::BOGO_RULE_KEY ] = 5;

		$this->assertSame(
			array(),
			$this->sync(
				$this->rule(),
				$this->cart(
					array(
						'a'    => $this->line( 10, 1, 30 ),
						'gift' => $gift,
					)
				)
			)
		);
	}

	/**
	 * The gift quantity doesn't grow with the cart, and max free quantity caps it.
	 */
	public function test_gift_quantity_is_flat_and_capped() {
		$big_cart = array( 'a' => $this->line( 10, 10, 50 ) );

		$this->assertSame( array( 50 => 2 ), $this->sync( $this->rule( array( 'free_quantity' => 2 ) ), $this->cart( $big_cart ) ) );
		$this->assertSame(
			array( 50 => 1 ),
			$this->sync(
				$this->rule(
					array(
						'free_quantity' => 2,
						'max_free_qty'  => 1,
					)
				),
				$this->cart( $big_cart )
			)
		);
	}

	/**
	 * Excluded products don't count toward the threshold.
	 */
	public function test_excluded_products_do_not_count() {
		$rule = $this->rule(
			array(
				'conditions' => array(
					'min_subtotal'         => 75,
					'excluded_product_ids' => array( 10 ),
				),
			)
		);

		$this->assertSame( array(), $this->sync( $rule, $this->cart( array( 'a' => $this->line( 10, 1, 100 ) ) ) ) );
		$this->assertSame( array( 50 => 1 ), $this->sync( $rule, $this->cart( array( 'b' => $this->line( 11, 1, 100 ) ) ) ) );
	}

	/**
	 * A spend rule never nudges toward a "next set": spending more doesn't add gifts.
	 */
	public function test_no_next_set_nudge() {
		$checker = new EligibilityChecker();
		$rule    = $this->rule();
		$cart    = $this->cart( array( 'a' => $this->line( 10, 3, 40 ) ) );

		$this->assertNull( $checker->get_next_unlock( $checker->get_eligible_items( $cart, $rule ), $rule ) );
	}
}
