<?php
/**
 * Contract for BOGO eligibility checking.
 *
 * @package Bogofy\Cart\Contracts
 */

namespace Bogofy\Cart\Contracts;

use Bogofy\Models\Rule;

/**
 * Interface EligibilityCheckerInterface
 *
 * Determines which cart items qualify for a rule and how many free units are earned.
 */
interface EligibilityCheckerInterface {

	/**
	 * Get eligible cart items for a rule.
	 *
	 * @param \WC_Cart $cart Cart object.
	 * @param Rule     $rule Rule object.
	 *
	 * @return array Array of eligible cart items keyed by cart item key.
	 */
	public function get_eligible_items( $cart, Rule $rule );

	/**
	 * Check whether the cart reaches the rule's minimum subtotal and item count.
	 *
	 * @since 2.2.0
	 *
	 * @param \WC_Cart $cart Cart object.
	 * @param Rule     $rule Rule object.
	 *
	 * @return bool
	 */
	public function meets_cart_minimums( $cart, Rule $rule );

	/**
	 * Get the cart items a rule targets, whether or not the cart meets its minimums.
	 *
	 * @since 2.3.0
	 *
	 * @param \WC_Cart $cart Cart object.
	 * @param Rule     $rule Rule object.
	 *
	 * @return array Qualifying cart items keyed by cart item key.
	 */
	public function get_qualifying_items( $cart, Rule $rule );

	/**
	 * Project what a cart below the rule's minimums still needs, and what it earns.
	 *
	 * @since 2.3.0
	 *
	 * @param \WC_Cart $cart             Cart object.
	 * @param array    $qualifying_items Result of get_qualifying_items().
	 * @param Rule     $rule             Rule object.
	 *
	 * @return array{remaining:int,spend:float,free_qty:int}|null Null when there is nothing to nudge towards.
	 */
	public function get_minimum_unlock( $cart, $qualifying_items, Rule $rule );

	/**
	 * Check if the rule's exclusions rule out a product.
	 *
	 * @since 2.2.0
	 *
	 * @param int              $product_id Product or variation ID.
	 * @param int              $parent_id  Parent product ID.
	 * @param Rule             $rule       Rule object.
	 * @param \WC_Product|null $product    Product object, when the caller has one.
	 *
	 * @return bool
	 */
	public function is_product_excluded( $product_id, $parent_id, Rule $rule, $product = null );

	/**
	 * Check if a product is eligible for a rule, after its exclusions.
	 *
	 * @param int              $product_id Product or variation ID.
	 * @param int              $parent_id  Parent product ID.
	 * @param Rule             $rule       Rule object.
	 * @param \WC_Product|null $product    Product object, when the caller has one.
	 *
	 * @return bool
	 */
	public function is_product_eligible( $product_id, $parent_id, Rule $rule, $product = null );

	/**
	 * Calculate how many free items the customer is entitled to.
	 *
	 * @param array $eligible_items Eligible cart items.
	 * @param Rule  $rule           Rule object.
	 *
	 * @return int Number of free items.
	 */
	public function calculate_free_quantity( $eligible_items, Rule $rule );

	/**
	 * Work out what the next partly-met set of a rule would unlock.
	 *
	 * @since 2.2.0
	 *
	 * @param array $eligible_items Eligible cart items.
	 * @param Rule  $rule           Rule object.
	 *
	 * @return array{remaining:int,free_qty:int}|null Null when there is nothing to nudge towards.
	 */
	public function get_next_unlock( $eligible_items, Rule $rule );

	/**
	 * Check if a rule is currently active (within its date range).
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return bool
	 */
	public function is_rule_active( Rule $rule );
}
