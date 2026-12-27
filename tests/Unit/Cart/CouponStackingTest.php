<?php
/**
 * CouponStacking tests.
 *
 * @package Bogofy\Tests\Unit\Cart
 */

namespace Bogofy\Tests\Unit\Cart;

use Bogofy\Cart\CartHandler;
use Bogofy\Cart\CouponStacking;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Class CouponStackingTest
 */
class CouponStackingTest extends TestCase {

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
	 * Store the plugin settings.
	 *
	 * @param array $settings Settings.
	 *
	 * @return void
	 */
	private function settings( array $settings ) {
		Functions\when( 'get_option' )->justReturn( $settings );
	}

	/**
	 * A paid line that earned a gift, and an unrelated line.
	 *
	 * @return object[]
	 */
	private function items() {
		return array(
			(object) array(
				'key'    => 'paid',
				'object' => array( CartHandler::BOGO_IN_OFFER_KEY => true ),
			),
			(object) array(
				'key'    => 'other',
				'object' => array( 'product_id' => 2 ),
			),
		);
	}

	/**
	 * With stacking off a coupon discounts only the lines outside the offer.
	 */
	public function test_coupon_skips_offer_lines_when_stacking_is_off() {
		$this->settings(
			array(
				'enabled'            => true,
				'stack_with_coupons' => false,
			)
		);

		$items = ( new CouponStacking() )->filter_items_to_apply( $this->items() );

		$this->assertSame( array( 'other' ), array_column( $items, 'key' ) );
	}

	/**
	 * With stacking on, the default, the coupon discounts every line.
	 */
	public function test_coupon_discounts_offer_lines_when_stacking_is_on() {
		$this->settings(
			array(
				'enabled'            => true,
				'stack_with_coupons' => true,
			)
		);

		$this->assertCount( 2, ( new CouponStacking() )->filter_items_to_apply( $this->items() ) );
	}

	/**
	 * With the plugin off nothing is discounted by an offer, so coupons apply as usual.
	 */
	public function test_coupon_discounts_every_line_when_plugin_is_off() {
		$this->settings(
			array(
				'enabled'            => false,
				'stack_with_coupons' => false,
			)
		);

		$this->assertCount( 2, ( new CouponStacking() )->filter_items_to_apply( $this->items() ) );
	}

	/**
	 * Before WooCommerce 8.8 the per-line discount is zeroed instead.
	 */
	public function test_legacy_filter_zeroes_discount_on_offer_lines() {
		$this->settings(
			array(
				'enabled'            => true,
				'stack_with_coupons' => false,
			)
		);

		$stacking = new CouponStacking();

		$this->assertSame( 0, $stacking->filter_discount_amount( 4.0, 20.0, array( CartHandler::BOGO_IN_OFFER_KEY => true ) ) );
		$this->assertSame( 4.0, $stacking->filter_discount_amount( 4.0, 20.0, array( 'product_id' => 2 ) ) );
	}
}
