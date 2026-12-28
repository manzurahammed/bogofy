<?php
/**
 * Enforces each rule's total and per-customer usage limits.
 *
 * @package Bogofy\Orders
 */

namespace Bogofy\Orders;

use Bogofy\Cart\CartHandler;
use Bogofy\Models\Rule;

/**
 * Class UsageLimits
 *
 * A use is a completed order the rule applied to, the same count the rule's
 * stats show. Orders that are placed but not yet completed don't count, so
 * a limit can be passed by orders still in progress when it is reached.
 *
 * @since 2.3.0
 */
class UsageLimits {

	/**
	 * Per-request cache of the current customer's completed-order rule usage.
	 *
	 * Keyed by the customer identity the orders were looked up for.
	 *
	 * @var array<string,array<int,int>>
	 */
	private $customer_usage = array();

	/**
	 * Titles of offers the cart was using that a limit has withdrawn, by rule ID.
	 *
	 * @var array<int,string>
	 */
	private $withdrawn = array();

	/**
	 * Whether a rule has reached its total limit.
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return bool
	 */
	public static function is_used_up( Rule $rule ) {
		return null !== $rule->usage_limit && (int) $rule->orders_count >= (int) $rule->usage_limit;
	}

	/**
	 * Veto a rule that has reached its total or per-customer limit.
	 *
	 * Hooked to `bogofy_rule_is_eligible`.
	 *
	 * @param bool     $eligible Whether the rule is eligible so far.
	 * @param Rule     $rule     Rule object.
	 * @param \WC_Cart $cart     Cart object.
	 *
	 * @return bool
	 */
	public function filter_eligibility( $eligible, $rule, $cart ) {
		if ( ! $eligible || ! $rule instanceof Rule ) {
			return $eligible;
		}

		if ( ! self::is_used_up( $rule ) && ! $this->customer_used_up( $rule ) ) {
			return $eligible;
		}

		if ( $this->cart_uses_rule( $cart, $rule->id ) ) {
			$this->withdrawn[ $rule->id ] = $rule->title;
		}

		return false;
	}

	/**
	 * Stop classic checkout when a limit withdrew an offer the cart was using.
	 *
	 * The cart has already dropped the offer, so placing the order again goes
	 * through at the new total. Hooked to `woocommerce_after_checkout_validation`.
	 *
	 * @param array     $data   Posted checkout data.
	 * @param \WP_Error $errors Checkout errors.
	 *
	 * @return void
	 */
	public function checkout_validation( $data, $errors ) {
		$this->add_errors( $errors );
	}

	/**
	 * Stop block checkout when a limit withdrew an offer the cart was using.
	 *
	 * Hooked to `woocommerce_store_api_cart_errors`.
	 *
	 * @param \WP_Error $errors Cart errors.
	 *
	 * @return void
	 */
	public function store_api_validation( $errors ) {
		$this->add_errors( $errors );
	}

	/**
	 * Add one error per withdrawn offer.
	 *
	 * @param \WP_Error $errors Errors to add to.
	 *
	 * @return void
	 */
	private function add_errors( $errors ) {
		foreach ( $this->withdrawn as $title ) {
			$errors->add(
				'bogofy_usage_limit',
				sprintf(
					/* translators: %s: offer name */
					__( 'The offer "%s" has reached its usage limit and was removed from your cart. Please review your order and place it again.', 'bogofy' ),
					$title
				)
			);
		}

		$this->withdrawn = array();
	}

	/**
	 * Whether the current customer has used up the rule's per-customer limit.
	 *
	 * A guest with no billing email yet can't be identified, so the limit is
	 * applied once checkout knows the email.
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return bool
	 */
	private function customer_used_up( Rule $rule ) {
		if ( null === $rule->usage_limit_per_customer ) {
			return false;
		}

		$usage = $this->customer_usage();

		return null !== $usage && ( $usage[ $rule->id ] ?? 0 ) >= (int) $rule->usage_limit_per_customer;
	}

	/**
	 * How many of the current customer's completed orders each rule applied to.
	 *
	 * Orders are matched by user ID and billing email, so a customer's guest
	 * orders count once they log in, and a guest can't reset the count by
	 * creating an account.
	 *
	 * @return array<int,int>|null Map of rule ID => orders; null if the customer is unknown.
	 */
	private function customer_usage() {
		$customer = function_exists( 'WC' ) && WC() ? WC()->customer : null;
		if ( ! $customer ) {
			return null;
		}

		$identity = array_values(
			array_filter(
				array(
					(int) $customer->get_id(),
					strtolower( trim( (string) $customer->get_billing_email() ) ),
				)
			)
		);

		if ( empty( $identity ) ) {
			return null;
		}

		$key = implode( '|', $identity );

		if ( ! isset( $this->customer_usage[ $key ] ) ) {
			$this->customer_usage[ $key ] = $this->count_rule_orders(
				wc_get_orders(
					array(
						'customer'     => $identity,
						'status'       => array( 'completed' ),
						'limit'        => -1,
						// Only orders Bogofy recorded can count as a use, so skip the rest of the history.
						// Top-level meta args, not meta_query: the posts order store ignores meta_query.
						'meta_key'     => OrderTracker::RECORDED_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'meta_compare' => 'EXISTS',
					)
				)
			);
		}

		return $this->customer_usage[ $key ];
	}

	/**
	 * Count the orders each rule applied to.
	 *
	 * @param \WC_Order[] $orders Orders.
	 *
	 * @return array<int,int> Map of rule ID => orders.
	 */
	private function count_rule_orders( $orders ) {
		$counts = array();

		foreach ( (array) $orders as $order ) {
			$rule_ids = array();

			foreach ( $order->get_items() as $item ) {
				$rule_id = (int) $item->get_meta( OrderTracker::RULE_ITEM_META );
				if ( $rule_id ) {
					$rule_ids[ $rule_id ] = true;
				}
			}

			foreach ( array_keys( $rule_ids ) as $rule_id ) {
				$counts[ $rule_id ] = ( $counts[ $rule_id ] ?? 0 ) + 1;
			}
		}

		return $counts;
	}

	/**
	 * Whether the cart holds a gift or discounted line from the rule.
	 *
	 * @param \WC_Cart $cart    Cart object.
	 * @param int      $rule_id Rule ID.
	 *
	 * @return bool
	 */
	private function cart_uses_rule( $cart, $rule_id ) {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			return false;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( isset( $cart_item[ CartHandler::BOGO_RULE_KEY ] ) && (int) $cart_item[ CartHandler::BOGO_RULE_KEY ] === (int) $rule_id ) {
				return true;
			}
		}

		return false;
	}
}
