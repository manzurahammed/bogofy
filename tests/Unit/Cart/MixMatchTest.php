<?php
/**
 * Mix & match ("buy any N from a group, cheapest free") tests.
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
 * Class MixMatchTest
 */
class MixMatchTest extends TestCase {

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		bogo_tests_setup();
		Functions\when( 'wc_get_price_decimals' )->justReturn( 2 );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_get_post_terms' )->alias(
			static function ( $product_id ) {
				// Products 10-19 are in the Summer category (7); the rest aren't.
				return $product_id >= 10 && $product_id < 20 ? array( 7 ) : array( 2 );
			}
		);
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
	 * A "buy any 3 from category 7, cheapest free" rule.
	 *
	 * @param array $data Overrides.
	 *
	 * @return Rule
	 */
	private function rule( array $data = array() ) {
		$rule     = Rule::from_request(
			array_merge(
				array(
					'title'         => 'Summer mix',
					'rule_type'     => Rule::TYPE_BUY_MIX_MATCH,
					'apply_to'      => Rule::APPLY_SPECIFIC_CATEGORIES,
					'category_ids'  => array( 7 ),
					'buy_quantity'  => 3,
					'free_quantity' => 1,
					'discount_type' => Rule::DISCOUNT_FREE,
				),
				$data
			)
		);
		$rule->id = 9;

		return $rule;
	}

	/**
	 * A cart line keyed by its own key, as WooCommerce stores it.
	 *
	 * @param string $key      Cart item key.
	 * @param int    $id       Product ID.
	 * @param int    $quantity Quantity.
	 * @param float  $price    Unit price.
	 *
	 * @return array
	 */
	private function line( $key, $id, $quantity, $price ) {
		return array(
			'key'          => $key,
			'product_id'   => $id,
			'variation_id' => 0,
			'quantity'     => $quantity,
			'data'         => new \Bogo_Fake_Priced_Product( $price ),
		);
	}

	/**
	 * Price the cart the way the totals pass does, and return each line's unit price.
	 *
	 * @param Rule  $rule  Rule.
	 * @param array $lines Cart lines.
	 *
	 * @return array{prices:array<string,float>,cart:object}
	 */
	private function price( Rule $rule, array $lines ) {
		$contents = array();
		foreach ( $lines as $line ) {
			$contents[ $line['key'] ] = $line;
		}

		$cart = new class( $contents ) {
			public $cart_contents;

			public function __construct( $contents ) {
				$this->cart_contents = $contents;
			}

			public function get_cart() {
				return $this->cart_contents;
			}
		};

		$manager = Mockery::mock( FreeItemManagerInterface::class );
		$manager->shouldNotReceive( 'add_free_item' );
		$manager->shouldReceive( 'remove_rule_items' );

		$checker  = new EligibilityChecker();
		$applier  = new DiscountApplier( $checker, $manager );
		$eligible = $checker->get_eligible_items( $cart, $rule );

		$applier->sync( $cart, $rule, $eligible );
		$applier->apply_discounted( $cart, $rule, $eligible );

		$prices = array();
		foreach ( $cart->cart_contents as $key => $line ) {
			$prices[ $key ] = round( (float) $line['data']->get_price(), 2 );
		}

		return array(
			'prices' => $prices,
			'cart'   => $cart,
		);
	}

	/**
	 * Any 3 different items from the group make the cheapest one free, in place.
	 */
	public function test_cheapest_of_any_three_is_free() {
		$result = $this->price(
			$this->rule(),
			array(
				$this->line( 'a', 10, 1, 30 ),
				$this->line( 'b', 11, 1, 12 ),
				$this->line( 'c', 12, 1, 20 ),
			)
		);

		$this->assertSame(
			array(
				'a' => 30.0,
				'b' => 0.0,
				'c' => 20.0,
			),
			$result['prices']
		);
		$this->assertSame( 9, $result['cart']->cart_contents['b'][ CartHandler::BOGO_RULE_KEY ] );
		$this->assertSame( 12.0, (float) $result['cart']->cart_contents['b'][ CartHandler::BOGO_DISCOUNT_KEY ] );
		$this->assertArrayNotHasKey( CartHandler::BOGO_RULE_KEY, $result['cart']->cart_contents['a'] );
	}

	/**
	 * Each completed set frees one more; an incomplete set frees nothing extra.
	 */
	public function test_one_free_per_completed_set() {
		$lines = array(
			$this->line( 'a', 10, 2, 5 ),
			$this->line( 'b', 11, 2, 8 ),
			$this->line( 'c', 12, 1, 20 ),
		);

		// 5 items: one set, so one unit of the cheapest line is free: (5 + 0) / 2.
		$this->assertSame( 2.5, $this->price( $this->rule(), $lines )['prices']['a'] );

		// 6 items: two sets, both units of the cheapest line are free.
		$lines[2]['quantity'] = 2;
		$prices               = $this->price( $this->rule(), $lines )['prices'];
		$this->assertSame( 0.0, $prices['a'] );
		$this->assertSame( 8.0, $prices['b'] );
	}

	/**
	 * Items outside the targeted category neither count nor get discounted.
	 */
	public function test_only_the_group_counts() {
		$prices = $this->price(
			$this->rule(),
			array(
				$this->line( 'a', 10, 1, 30 ),
				$this->line( 'b', 11, 1, 25 ),
				$this->line( 'x', 50, 1, 1 ),
			)
		)['prices'];

		$this->assertSame(
			array(
				'a' => 30.0,
				'b' => 25.0,
				'x' => 1.0,
			),
			$prices
		);
	}

	/**
	 * Product targeting works the same way.
	 */
	public function test_works_with_product_targeting() {
		$rule = $this->rule(
			array(
				'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
				'buy_product_ids' => array( 40, 41 ),
				'category_ids'    => array(),
				'buy_quantity'    => 2,
			)
		);

		$prices = $this->price(
			$rule,
			array(
				$this->line( 'a', 40, 1, 30 ),
				$this->line( 'b', 41, 1, 18 ),
			)
		)['prices'];

		$this->assertSame( 0.0, $prices['b'] );
		$this->assertSame( 30.0, $prices['a'] );
	}

	/**
	 * The percentage variant takes that much off the cheapest instead.
	 */
	public function test_percentage_variant() {
		$rule = $this->rule(
			array(
				'discount_type'  => Rule::DISCOUNT_PERCENTAGE,
				'discount_value' => 50,
			)
		);

		$prices = $this->price(
			$rule,
			array(
				$this->line( 'a', 10, 1, 30 ),
				$this->line( 'b', 11, 1, 12 ),
				$this->line( 'c', 12, 1, 20 ),
			)
		)['prices'];

		$this->assertSame( 6.0, $prices['b'] );
	}

	/**
	 * Max free quantity caps the discounted units.
	 */
	public function test_max_free_quantity_caps_it() {
		$prices = $this->price(
			$this->rule( array( 'max_free_qty' => 1 ) ),
			array(
				$this->line( 'a', 10, 3, 5 ),
				$this->line( 'b', 11, 3, 9 ),
			)
		)['prices'];

		// Two sets would free two units; the cap leaves one: (0 + 5 + 5) / 3.
		$this->assertSame( 3.33, $prices['a'] );
		$this->assertSame( 9.0, $prices['b'] );
	}

	/**
	 * The nudge counts toward the next set and never promises more than the cart holds.
	 */
	public function test_next_unlock_nudge() {
		$checker = new EligibilityChecker();
		$items   = array(
			'a' => $this->line( 'a', 10, 1, 30 ),
			'b' => $this->line( 'b', 11, 1, 12 ),
		);

		$this->assertSame(
			array(
				'remaining' => 1,
				'free_qty'  => 1,
			),
			$checker->get_next_unlock( $items, $this->rule() )
		);
	}
}
