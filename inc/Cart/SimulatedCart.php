<?php
/**
 * An in-memory cart for previewing rules.
 *
 * @package Bogofy\Cart
 */

namespace Bogofy\Cart;

/**
 * Class SimulatedCart
 *
 * Holds lines in memory only. It extends WC_Cart so code typed against a cart,
 * such as `bogofy_rule_is_eligible` callbacks, accepts it, but skips the parent
 * constructor: that wires the cart to the session and to totals hooks, which
 * a preview must never touch. Only what the rule engine uses is implemented:
 * the contents, adding, and removing lines.
 *
 * Each line holds a copy of its product, so pricing a line never changes a
 * product object anything else holds.
 *
 * @since 2.3.0
 */
class SimulatedCart extends \WC_Cart {

	/**
	 * Create an empty cart, detached from the session.
	 *
	 * Deliberately doesn't call the parent constructor.
	 */
	public function __construct() {
		$this->cart_contents = array();
	}

	/**
	 * The cart's lines.
	 *
	 * @return array
	 */
	public function get_cart() {
		return $this->cart_contents;
	}

	/**
	 * Add a product line, or add to the line it matches.
	 *
	 * @param int   $product_id     Product ID (the parent for a variation).
	 * @param int   $quantity       Quantity.
	 * @param int   $variation_id   Variation ID.
	 * @param array $variation      Variation attributes.
	 * @param array $cart_item_data Extra line data.
	 *
	 * @return string|false Line key, or false when the product can't be bought.
	 */
	public function add_to_cart( $product_id = 0, $quantity = 1, $variation_id = 0, $variation = array(), $cart_item_data = array() ) {
		$quantity = (int) $quantity;
		$product  = wc_get_product( $variation_id ? $variation_id : $product_id );

		if ( $quantity < 1 || ! $product || ! $product->is_purchasable() ) {
			return false;
		}

		$key = hash( 'sha256', (string) wp_json_encode( array( (int) $product_id, (int) $variation_id, (array) $variation, (array) $cart_item_data ) ) );

		if ( isset( $this->cart_contents[ $key ] ) ) {
			$this->cart_contents[ $key ]['quantity'] += $quantity;

			return $key;
		}

		$this->cart_contents[ $key ] = array_merge(
			(array) $cart_item_data,
			array(
				'key'          => $key,
				'product_id'   => (int) $product_id,
				'variation_id' => (int) $variation_id,
				'variation'    => (array) $variation,
				'quantity'     => $quantity,
				'data'         => clone $product,
			)
		);

		return $key;
	}

	/**
	 * Remove a line.
	 *
	 * @param string $cart_item_key Line key.
	 *
	 * @return bool
	 */
	public function remove_cart_item( $cart_item_key ) {
		unset( $this->cart_contents[ $cart_item_key ] );

		return true;
	}
}
