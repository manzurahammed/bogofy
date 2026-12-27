<?php
/**
 * Coupon stacking control.
 *
 * @package Bogofy\Cart
 */

namespace Bogofy\Cart;

use Bogofy\Admin\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps coupons off the lines an offer uses when "Stack with coupon codes" is off.
 *
 * The gift, any discounted lines and the lines that earned them get no coupon
 * discount; other lines in the cart still do. CartHandler marks those lines
 * while pricing the cart.
 *
 * @since 2.3.0
 */
class CouponStacking {

	/**
	 * Drop offer lines from the items a coupon discounts (WooCommerce 8.8+).
	 *
	 * @param array $items Items the coupon will discount.
	 *
	 * @return array
	 */
	public function filter_items_to_apply( $items ) {
		if ( ! is_array( $items ) || ! self::blocks_stacking() ) {
			return $items;
		}

		return array_values(
			array_filter(
				$items,
				static function ( $item ) {
					return ! self::in_offer( $item->object ?? null );
				}
			)
		);
	}

	/**
	 * Zero a coupon's discount on an offer line (WooCommerce before 8.8).
	 *
	 * @param float $discount           Discount for the line.
	 * @param float $discounting_amount Amount being discounted (unused).
	 * @param mixed $cart_item          Cart item.
	 *
	 * @return float
	 */
	public function filter_discount_amount( $discount, $discounting_amount, $cart_item ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		if ( self::blocks_stacking() && self::in_offer( $cart_item ) ) {
			return 0;
		}

		return $discount;
	}

	/**
	 * Whether WooCommerce lacks the filter on the items a coupon discounts.
	 *
	 * @return bool
	 */
	public static function needs_legacy_filter() {
		return defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '8.8.0', '<' );
	}

	/**
	 * Whether coupons must stay off offer lines.
	 *
	 * @return bool
	 */
	private static function blocks_stacking() {
		return Settings::is_enabled() && ! Settings::get( 'stack_with_coupons', true );
	}

	/**
	 * Whether a cart line takes part in an offer.
	 *
	 * @param mixed $cart_item Cart item.
	 *
	 * @return bool
	 */
	private static function in_offer( $cart_item ) {
		return is_array( $cart_item ) && ! empty( $cart_item[ CartHandler::BOGO_IN_OFFER_KEY ] );
	}
}
