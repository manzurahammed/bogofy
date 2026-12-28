<?php
/**
 * "Stack with coupon codes" with real WooCommerce coupons.
 *
 * @package Bogofy\Tests\Integration\Cart
 */

namespace Bogofy\Tests\Integration\Cart;

use Bogofy\Models\Rule;
use Bogofy\Tests\Integration\IntegrationTestCase;

/**
 * Class CouponStackingTest
 */
class CouponStackingTest extends IntegrationTestCase {

	/**
	 * T-shirt (18.00, buy 1 get 1 free) and hoodie (45.00, no offer).
	 *
	 * @var int[]
	 */
	private $products;

	/**
	 * Set up the products and the offer.
	 */
	public function set_up() {
		parent::set_up();

		$this->products = array(
			'shirt'  => $this->product( 18 ),
			'hoodie' => $this->product( 45 ),
		);

		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $this->products['shirt'] ),
			)
		);
	}

	/**
	 * Fill the cart with a T-shirt (and its gift), optionally a hoodie, and a coupon.
	 *
	 * @param string $type    Coupon type.
	 * @param float  $amount  Coupon amount.
	 * @param bool   $hoodie  Whether to add the hoodie.
	 *
	 * @return void
	 */
	private function cart_with_coupon( $type, $amount, $hoodie = true ) {
		$items = array( $this->products['shirt'] => 1 );

		if ( $hoodie ) {
			$items[ $this->products['hoodie'] ] = 1;
		}

		$this->fill_cart( $items, array( $this->coupon( $type, $amount ) ) );
	}

	/**
	 * Coupon types, amounts, and the discount expected on the hoodie.
	 *
	 * @return array
	 */
	public function coupon_types() {
		return array(
			'percent'       => array( 'percent', 20, 9.0 ),
			'fixed product' => array( 'fixed_product', 5, 5.0 ),
			'fixed cart'    => array( 'fixed_cart', 10, 10.0 ),
		);
	}

	/**
	 * Stacking off: only the hoodie gets the coupon, and gets all of it.
	 *
	 * @dataProvider coupon_types
	 *
	 * @param string $type     Coupon type.
	 * @param float  $amount   Coupon amount.
	 * @param float  $expected Discount on the hoodie.
	 */
	public function test_stacking_off_keeps_the_coupon_off_offer_lines( $type, $amount, $expected ) {
		$this->settings( array( 'stack_with_coupons' => false ) );

		$this->cart_with_coupon( $type, $amount );

		$this->assertSame( 0.0, $this->coupon_discount( $this->paid_lines( $this->products['shirt'] ) ) );
		$this->assertSame( 0.0, $this->coupon_discount( $this->gift_lines() ) );
		$this->assertSame( $expected, $this->coupon_discount( $this->paid_lines( $this->products['hoodie'] ) ) );
		$this->assertSame( $expected, round( (float) WC()->cart->get_discount_total(), 2 ) );
	}

	/**
	 * Stacking on (the default): the paid T-shirt gets its share of the coupon too.
	 */
	public function test_stacking_on_lets_the_coupon_discount_offer_lines() {
		$this->cart_with_coupon( 'percent', 20 );

		$this->assertSame( 3.6, $this->coupon_discount( $this->paid_lines( $this->products['shirt'] ) ) );
		$this->assertSame( 12.6, round( (float) WC()->cart->get_discount_total(), 2 ) );
	}

	/**
	 * A cart that is all offer keeps the coupon applied, at no discount.
	 */
	public function test_cart_of_only_offer_lines_gets_no_coupon_discount() {
		$this->settings( array( 'stack_with_coupons' => false ) );

		$this->cart_with_coupon( 'percent', 20, false );

		$this->assertCount( 1, WC()->cart->get_applied_coupons() );
		$this->assertSame( 0.0, round( (float) WC()->cart->get_discount_total(), 2 ) );
		$this->assertSame( 18.0, $this->cart_total() );
	}

	/**
	 * An offer that gives nothing yet doesn't block the coupon.
	 */
	public function test_offer_not_yet_earned_leaves_the_coupon_alone() {
		$this->settings( array( 'stack_with_coupons' => false ) );
		$polo = $this->product( 20 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $polo ),
				'buy_quantity'    => 2,
			)
		);

		$this->fill_cart( array( $polo => 1 ), array( $this->coupon( 'percent', 20 ) ) );
		$this->assertSame( 4.0, $this->coupon_discount( $this->paid_lines( $polo ) ) );

		$this->fill_cart( array( $polo => 1 ) );
		$this->assertSame( array( $polo => 1 ), $this->gifts() );
		$this->assertSame( 0.0, $this->coupon_discount( $this->paid_lines( $polo ) ) );
	}
}
