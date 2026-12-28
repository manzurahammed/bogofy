<?php
/**
 * Plain-text price and discount formatting for shopper-facing messages.
 *
 * @package Bogofy\Frontend
 */

namespace Bogofy\Frontend;

use Bogofy\Models\Rule;

/**
 * Class Price
 *
 * Messages are plain text, escaped where they are printed, so amounts are
 * reduced from wc_price()'s markup to the characters it shows.
 *
 * @since 2.3.0
 */
class Price {

	/**
	 * An amount in the store's currency format, as plain text.
	 *
	 * Some symbols carry their own space (WooCommerce's taka is
	 * "&#2547;&nbsp;"); it is trimmed so the message's own spacing applies.
	 *
	 * @since 2.3.0
	 *
	 * @param float $amount Amount.
	 *
	 * @return string
	 */
	public static function plain( $amount ) {
		$text = html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );

		return (string) preg_replace( '/(?:^[\s\x{00A0}]+)|(?:[\s\x{00A0}]+$)/u', '', $text );
	}

	/**
	 * The value for a message's {discount} placeholder.
	 *
	 * A percentage stays a bare number, as templates write "{discount}%";
	 * a fixed amount is the formatted amount.
	 *
	 * @since 2.3.0
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return string
	 */
	public static function discount_value( Rule $rule ) {
		if ( Rule::DISCOUNT_FIXED === $rule->discount_type ) {
			return self::plain( $rule->discount_value );
		}

		return (string) (float) $rule->discount_value;
	}
}
