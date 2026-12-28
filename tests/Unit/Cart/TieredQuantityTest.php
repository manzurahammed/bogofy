<?php
/**
 * Tiered quantity tests.
 *
 * @package Bogofy\Tests\Unit\Cart
 */

namespace Bogofy\Tests\Unit\Cart;

use Bogofy\Cart\EligibilityChecker;
use Bogofy\Models\Rule;
use PHPUnit\Framework\TestCase;

/**
 * Class TieredQuantityTest
 */
class TieredQuantityTest extends TestCase {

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
	 * A "buy 2 get 1, buy 4 get 3" rule.
	 *
	 * @param array $data Overrides.
	 *
	 * @return Rule
	 */
	private function rule( array $data = array() ) {
		return Rule::from_request(
			array_merge(
				array(
					'title'     => 'Tiers',
					'rule_type' => Rule::TYPE_BUY_X_GET_X,
					'apply_to'  => Rule::APPLY_ALL_PRODUCTS,
					'tiers'     => array(
						array(
							'buy'  => 2,
							'free' => 1,
						),
						array(
							'buy'  => 4,
							'free' => 3,
						),
					),
				),
				$data
			)
		);
	}

	/**
	 * Eligible items totalling the given quantity.
	 *
	 * @param int $quantity Quantity.
	 *
	 * @return array
	 */
	private function items( $quantity ) {
		return array(
			'a' => array(
				'product_id'   => 10,
				'variation_id' => 0,
				'quantity'     => $quantity,
			),
		);
	}

	/**
	 * The highest tier the cart reaches applies, once.
	 */
	public function test_highest_reached_tier_applies() {
		$checker = new EligibilityChecker();
		$rule    = $this->rule();

		$expected = array(
			1 => 0,
			2 => 1,
			3 => 1,
			4 => 3,
			9 => 3,
		);

		foreach ( $expected as $quantity => $free ) {
			$this->assertSame( $free, $checker->calculate_free_quantity( $this->items( $quantity ), $rule ), "quantity $quantity" );
		}
	}

	/**
	 * Max free quantity still caps a tier.
	 */
	public function test_max_free_quantity_caps_a_tier() {
		$checker = new EligibilityChecker();

		$this->assertSame( 2, $checker->calculate_free_quantity( $this->items( 4 ), $this->rule( array( 'max_free_qty' => 2 ) ) ) );
	}

	/**
	 * The nudge points at the next tier and what it adds.
	 */
	public function test_nudge_points_at_the_next_tier() {
		$checker = new EligibilityChecker();
		$rule    = $this->rule();

		$this->assertSame(
			array(
				'remaining' => 1,
				'free_qty'  => 1,
			),
			$checker->get_next_unlock( $this->items( 1 ), $rule )
		);
		$this->assertSame(
			array(
				'remaining' => 2,
				'free_qty'  => 2,
			),
			$checker->get_next_unlock( $this->items( 2 ), $rule )
		);
		$this->assertNull( $checker->get_next_unlock( $this->items( 4 ), $rule ) );
		$this->assertNull( $checker->get_next_unlock( $this->items( 0 ), $rule ) );
	}

	/**
	 * Discounted tiers never discount more items than the cart will hold.
	 */
	public function test_discounted_tiers_stay_within_the_cart() {
		$checker = new EligibilityChecker();
		$rule    = $this->rule(
			array(
				'rule_type'      => Rule::TYPE_BUY_X_GET_X_DISCOUNTED,
				'discount_type'  => Rule::DISCOUNT_PERCENTAGE,
				'discount_value' => 50,
				'tiers'          => array(
					array(
						'buy'  => 2,
						'free' => 1,
					),
					array(
						'buy'  => 3,
						'free' => 5,
					),
				),
			)
		);

		$this->assertSame(
			array(
				'remaining' => 1,
				'free_qty'  => 2,
			),
			$checker->get_next_unlock( $this->items( 2 ), $rule )
		);
	}
}
