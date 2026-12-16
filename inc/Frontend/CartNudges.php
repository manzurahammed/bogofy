<?php
/**
 * "Add N more" cart nudges.
 *
 * @package Bogofy\Frontend
 */

namespace Bogofy\Frontend;

use Bogofy\Admin\Settings;
use Bogofy\Cart\CartHandler;
use Bogofy\Cart\DiscountApplier;
use Bogofy\Cart\RuleStack;
use Bogofy\Cart\Contracts\EligibilityCheckerInterface;
use Bogofy\Cart\Contracts\FreeItemManagerInterface;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;

/**
 * Class CartNudges
 *
 * Tells shoppers how many more qualifying items unlock the next free or
 * discounted item, or how much more to spend when a rule's minimum subtotal
 * or item count is not met yet. Messages are plain text: the classic cart
 * escapes them on output and the block cart receives them through the Store API.
 *
 * @since 2.2.0
 */
class CartNudges {

	/**
	 * Rule repository.
	 *
	 * @var RuleRepository
	 */
	private $repository;

	/**
	 * Eligibility checker.
	 *
	 * @var EligibilityCheckerInterface
	 */
	private $eligibility_checker;

	/**
	 * Free item manager.
	 *
	 * @var FreeItemManagerInterface
	 */
	private $free_item_manager;

	/**
	 * Constructor.
	 *
	 * @since 2.2.0
	 *
	 * @param RuleRepository              $repository          Rule repository.
	 * @param EligibilityCheckerInterface $eligibility_checker Eligibility checker.
	 * @param FreeItemManagerInterface    $free_item_manager   Free item manager.
	 */
	public function __construct( RuleRepository $repository, EligibilityCheckerInterface $eligibility_checker, FreeItemManagerInterface $free_item_manager ) {
		$this->repository          = $repository;
		$this->eligibility_checker = $eligibility_checker;
		$this->free_item_manager   = $free_item_manager;
	}

	/**
	 * Nudge messages for every active rule the cart has partly met.
	 *
	 * @since 2.2.0
	 *
	 * @param \WC_Cart|null $cart Cart object. Defaults to the current cart.
	 *
	 * @return string[] Plain-text messages.
	 */
	public function get_messages( $cart = null ) {
		if ( ! Settings::is_enabled() || ! Settings::get( 'show_cart_nudges' ) ) {
			return array();
		}

		if ( null === $cart && function_exists( 'WC' ) ) {
			$cart = WC()->cart;
		}

		if ( ! $cart instanceof \WC_Cart ) {
			return array();
		}

		// The rules pricing puts in effect, in the order it applies them: a rule
		// pricing vetoes, or an exclusive rule suppresses, must not be advertised.
		$rules     = RuleStack::by_priority( $this->repository->get_active_rules() );
		$stack     = ( new RuleStack( $this->eligibility_checker ) )->resolve( $cart, $rules );
		$in_effect = array();

		foreach ( $stack['in_effect'] as $entry ) {
			$in_effect[ spl_object_id( $entry['rule'] ) ] = $entry['items'];
		}

		// An exclusive rule that grants something ends the stack; rules after it are suppressed.
		$last       = end( $stack['in_effect'] );
		$suppressor = $last && $last['rule']->exclusive && $this->eligibility_checker->calculate_free_quantity( $last['items'], $last['rule'] ) > 0
			? $last['rule']
			: null;

		$messages = array();
		$claimed  = array();

		$suppressed = false;

		foreach ( $rules as $rule ) {
			if ( $suppressed ) {
				break;
			}

			$suppressed     = $rule === $suppressor;
			$below_minimums = false;

			if ( isset( $in_effect[ spl_object_id( $rule ) ] ) ) {
				$eligible_items = $in_effect[ spl_object_id( $rule ) ];
			} else {
				// Not in effect: vetoed, or below the rule's minimums. Only the
				// latter is worth a nudge, with the items it targets and
				// what the cart is still missing.
				if ( $this->eligibility_checker->meets_cart_minimums( $cart, $rule ) ) {
					continue;
				}

				$below_minimums = true;
				$eligible_items = $this->eligibility_checker->get_qualifying_items( $cart, $rule );

				// Documented in CartHandler::is_rule_eligible().
				if ( ! apply_filters( 'bogofy_rule_is_eligible', ! empty( $eligible_items ), $rule, $cart ) ) {
					continue;
				}
			}

			// A discounted line goes to the highest-priority rule only, so a lower
			// rule sharing any of its lines would never deliver what it advertises.
			if ( Rule::TYPE_BUY_X_GET_X_DISCOUNTED === $rule->rule_type && ! empty( $eligible_items ) ) {
				$keys = array_keys( $eligible_items );

				if ( array_intersect( $keys, $claimed ) ) {
					continue;
				}

				$claimed = array_merge( $claimed, $keys );
			}

			$unlock   = $below_minimums
				? $this->eligibility_checker->get_minimum_unlock( $cart, $eligible_items, $rule )
				: $this->eligibility_checker->get_next_unlock( $eligible_items, $rule );
			$free_qty = $unlock ? $this->deliverable_reward( $cart, $rule, $eligible_items, $unlock ) : 0;

			if ( $free_qty > 0 ) {
				$messages[] = $this->format_message( $rule, $unlock['remaining'], $free_qty, $unlock['spend'] ?? 0.0 );
			}
		}

		return $messages;
	}

	/**
	 * How many of the next set's reward units the store could actually grant.
	 *
	 * Below a rule's minimums the "next set" is the whole reward the cart would
	 * earn, since the rule grants nothing yet.
	 *
	 * Mirrors the gift code, so a nudge never promises more than the cart will
	 * receive. The shopper is assumed to add more of the cheapest qualifying
	 * product, and those paid units are reserved from any stock they share
	 * with the reward. Gift rules use the gift sync would pick: the current
	 * gift first, then the rule's other gifts in order, skipping excluded ones.
	 * Buy X Get X splits its reward across the bought products exactly as
	 * DiscountApplier does. Discounted rules reward the bought items themselves
	 * and need no extra stock.
	 *
	 * @param \WC_Cart $cart           Cart object.
	 * @param Rule     $rule           Rule object.
	 * @param array    $eligible_items Eligible cart items.
	 * @param array    $unlock         Result of get_next_unlock().
	 *
	 * @return int Reward units to advertise; 0 for no nudge.
	 */
	private function deliverable_reward( $cart, Rule $rule, $eligible_items, $unlock ) {
		$free_qty = (int) $unlock['free_qty'];

		if ( Rule::TYPE_BUY_X_GET_X_DISCOUNTED === $rule->rule_type ) {
			return $free_qty;
		}

		$cheapest_key = $this->cheapest_line_key( $eligible_items );

		if ( null === $cheapest_key ) {
			return 0;
		}

		$held     = $this->held_gift_lines( $cart, $rule );
		$held_qty = (int) array_sum( $held );
		$keys     = array_keys( $held );
		$paid     = (int) $unlock['remaining'];
		$paid_id  = $this->line_product_id( $eligible_items[ $cheapest_key ] );

		if ( Rule::TYPE_BUY_X_GET_X === $rule->rule_type ) {
			$projected                              = $eligible_items;
			$projected[ $cheapest_key ]['quantity'] = (int) $projected[ $cheapest_key ]['quantity'] + $paid;
			$allocation                             = DiscountApplier::free_copy_allocation( $projected, $held_qty + $free_qty );
			$stock_ids                              = $this->stock_ids( $eligible_items );
			$granted                                = 0;

			// One budget per shared stock: the paid units come first, then each
			// copy in turn, as the cart adds them one after another.
			$claimed = array( $stock_ids[ $paid_id ] ?? $paid_id => $paid );

			foreach ( $allocation['quantities'] as $product_id => $quantity ) {
				$stock_id             = $stock_ids[ $product_id ] ?? $product_id;
				$before               = $claimed[ $stock_id ] ?? 0;
				$units                = $this->free_item_manager->supplyable( $cart, $product_id, $before + $quantity, $allocation['variations'][ $product_id ], $keys );
				$units                = max( 0, $units - $before );
				$granted             += $units;
				$claimed[ $stock_id ] = $before + $units;
			}

			return max( 0, min( $free_qty, $granted - $held_qty ) );
		}

		foreach ( $this->gift_order( $cart, $rule, $held ) as $gift_id ) {
			if ( $this->is_gift_excluded( $gift_id, $rule ) ) {
				continue;
			}

			$reserve = $this->shares_stock( $gift_id, $eligible_items[ $cheapest_key ] ) ? $paid : 0;
			$units   = $this->free_item_manager->supplyable( $cart, $gift_id, $held_qty + $free_qty + $reserve, array(), $keys ) - $reserve;

			// Sync settles on the first gift it can add at all, so stop here.
			if ( $units > 0 ) {
				return max( 0, min( $free_qty, $units - $held_qty ) );
			}
		}

		return 0;
	}

	/**
	 * The stock each eligible line's product draws on.
	 *
	 * @param array $eligible_items Eligible cart items.
	 *
	 * @return array<int,int> Stock-managing product ID, keyed by product or variation ID.
	 */
	private function stock_ids( $eligible_items ) {
		$stock_ids = array();

		foreach ( $eligible_items as $cart_item ) {
			$product_id               = $this->line_product_id( $cart_item );
			$stock_ids[ $product_id ] = isset( $cart_item['data'] ) ? (int) $cart_item['data']->get_stock_managed_by_id() : $product_id;
		}

		return $stock_ids;
	}

	/**
	 * Whether a gift draws on the same stock as a cart line's product.
	 *
	 * @param int   $gift_id   Gift product or variation ID.
	 * @param array $cart_item Cart item.
	 *
	 * @return bool
	 */
	private function shares_stock( $gift_id, $cart_item ) {
		if ( empty( $cart_item['data'] ) ) {
			return $this->line_product_id( $cart_item ) === (int) $gift_id;
		}

		$gift = wc_get_product( $gift_id );

		return $gift && $gift->get_stock_managed_by_id() === $cart_item['data']->get_stock_managed_by_id();
	}

	/**
	 * The product or variation ID a cart line holds.
	 *
	 * @param array $cart_item Cart item.
	 *
	 * @return int
	 */
	private function line_product_id( $cart_item ) {
		return (int) ( $cart_item['variation_id'] ? $cart_item['variation_id'] : $cart_item['product_id'] );
	}

	/**
	 * The rule's gift lines already in the cart.
	 *
	 * @param \WC_Cart $cart Cart object.
	 * @param Rule     $rule Rule object.
	 *
	 * @return array<string,int> Quantity keyed by cart item key.
	 */
	private function held_gift_lines( $cart, Rule $rule ) {
		$held = array();

		foreach ( $cart->get_cart() as $key => $cart_item ) {
			if ( CartHandler::is_bogo_item( $cart_item ) && (int) ( $cart_item[ CartHandler::BOGO_RULE_KEY ] ?? 0 ) === (int) $rule->id ) {
				$held[ $key ] = (int) $cart_item['quantity'];
			}
		}

		return $held;
	}

	/**
	 * Gift products in the order sync tries them: the current gift, then the rest.
	 *
	 * @param \WC_Cart $cart Cart object.
	 * @param Rule     $rule Rule object.
	 * @param array    $held The rule's gift lines in the cart.
	 *
	 * @return int[]
	 */
	private function gift_order( $cart, Rule $rule, $held ) {
		$gift_ids = $rule->gift_product_ids();
		$contents = $cart->get_cart();

		foreach ( array_keys( $held ) as $key ) {
			$current = CartHandler::gift_product_id( $contents[ $key ] );

			if ( in_array( $current, $gift_ids, true ) ) {
				return array_values( array_unique( array_merge( array( $current ), $gift_ids ) ) );
			}
		}

		return $gift_ids;
	}

	/**
	 * The cheapest eligible line: the product a shopper most likely adds more of.
	 *
	 * @param array $eligible_items Eligible cart items.
	 *
	 * @return string|null Cart item key, or null when there are none.
	 */
	private function cheapest_line_key( $eligible_items ) {
		$cheapest = null;
		$lowest   = null;

		foreach ( $eligible_items as $key => $cart_item ) {
			$price = isset( $cart_item['data'] ) ? (float) $cart_item['data']->get_price() : 0.0;

			if ( null === $lowest || $price < $lowest ) {
				$cheapest = $key;
				$lowest   = $price;
			}
		}

		return $cheapest;
	}

	/**
	 * Whether the rule's exclusions rule out a gift product.
	 *
	 * @param int  $product_id Gift product or variation ID.
	 * @param Rule $rule       Rule object.
	 *
	 * @return bool
	 */
	private function is_gift_excluded( $product_id, Rule $rule ) {
		if ( ! $rule->has_exclusions() ) {
			return false;
		}

		$product   = wc_get_product( $product_id );
		$product   = $product ? $product : null;
		$parent_id = $product && $product->get_parent_id() ? (int) $product->get_parent_id() : $product_id;

		return $this->eligibility_checker->is_product_excluded( $product_id, $parent_id, $rule, $product );
	}

	/**
	 * Print the nudges above the classic cart table.
	 *
	 * Hooked to `woocommerce_before_cart_table`.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function render() {
		foreach ( $this->get_messages() as $message ) {
			printf(
				'<div class="bogo-nudge" role="status"><span class="bogo-nudge__icon">%s</span><span class="bogo-nudge__text">%s</span></div>',
				ProductPage::gift_icon_svg( 18 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
				esc_html( $message )
			);
		}
	}

	/**
	 * Fill the nudge template for a rule.
	 *
	 * Uses the merchant's custom text when set, otherwise a translatable default.
	 * A nudge with an amount to spend always uses the default, since the custom
	 * text has no placeholder for the amount.
	 *
	 * @param Rule  $rule      Rule object.
	 * @param int   $remaining Qualifying items still needed.
	 * @param int   $free_qty  Items the next set unlocks.
	 * @param float $spend     Amount still to spend after those items, for a rule's minimum subtotal.
	 *
	 * @return string
	 */
	private function format_message( Rule $rule, $remaining, $free_qty, $spend = 0.0 ) {
		$kind     = $this->discount_kind( $rule );
		$template = $spend > 0 ? $this->spend_template( $kind, $remaining ) : (string) Settings::get( 'cart_nudge_text' );

		if ( '' === $template ) {
			if ( 'fixed' === $kind ) {
				/* translators: {remaining}: items still needed, {free_qty}: discounted items unlocked, {discount}: amount off each, with currency. Keep the placeholders as-is. */
				$template = _n( 'Add {remaining} more item to get {free_qty} at {discount} off!', 'Add {remaining} more items to get {free_qty} at {discount} off!', $remaining, 'bogofy' );
			} elseif ( 'percent' === $kind ) {
				/* translators: {remaining}: items still needed, {free_qty}: discounted items unlocked, {discount}: discount percentage. Keep the placeholders as-is. */
				$template = _n( 'Add {remaining} more item to get {free_qty} at {discount}% off!', 'Add {remaining} more items to get {free_qty} at {discount}% off!', $remaining, 'bogofy' );
			} else {
				/* translators: {remaining}: items still needed, {free_qty}: free items unlocked. Keep the placeholders as-is. */
				$template = _n( 'Add {remaining} more item to get {free_qty} free!', 'Add {remaining} more items to get {free_qty} free!', $remaining, 'bogofy' );
			}
		}

		$replacements = array(
			'{remaining}' => (int) $remaining,
			'{free_qty}'  => (int) $free_qty,
			'{discount}'  => Price::discount_value( $rule ),
			'{amount}'    => $spend > 0 ? Price::plain( $spend ) : '',
		);

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
	}

	/**
	 * What a rule's reward is: free items, a percentage off, or a fixed amount off.
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return string "free", "percent" or "fixed".
	 */
	private function discount_kind( Rule $rule ) {
		if ( Rule::DISCOUNT_FIXED === $rule->discount_type ) {
			return 'fixed';
		}

		return Rule::TYPE_BUY_X_GET_X_DISCOUNTED === $rule->rule_type || Rule::DISCOUNT_FREE !== $rule->discount_type ? 'percent' : 'free';
	}

	/**
	 * Default message for a rule that still needs spend.
	 *
	 * @param string $kind      "free", "percent" or "fixed".
	 * @param int    $remaining Items still needed before the spend counts.
	 *
	 * @return string
	 */
	private function spend_template( $kind, $remaining ) {
		if ( $remaining < 1 ) {
			if ( 'fixed' === $kind ) {
				/* translators: {amount}: amount still to spend, {free_qty}: discounted items unlocked, {discount}: amount off each, with currency. Keep the placeholders as-is. */
				return __( 'Spend {amount} more to get {free_qty} at {discount} off!', 'bogofy' );
			}

			return 'percent' === $kind
				/* translators: {amount}: amount still to spend, {free_qty}: discounted items unlocked, {discount}: discount percentage. Keep the placeholders as-is. */
				? __( 'Spend {amount} more to get {free_qty} at {discount}% off!', 'bogofy' )
				/* translators: {amount}: amount still to spend, {free_qty}: free items unlocked. Keep the placeholders as-is. */
				: __( 'Spend {amount} more to get {free_qty} free!', 'bogofy' );
		}

		if ( 'fixed' === $kind ) {
			/* translators: {remaining}: items still needed, {amount}: amount still to spend after them, {free_qty}: discounted items unlocked, {discount}: amount off each, with currency. Keep the placeholders as-is. */
			return _n( 'Add {remaining} more item, then spend {amount} more, to get {free_qty} at {discount} off!', 'Add {remaining} more items, then spend {amount} more, to get {free_qty} at {discount} off!', $remaining, 'bogofy' );
		}

		return 'percent' === $kind
			/* translators: {remaining}: items still needed, {amount}: amount still to spend after them, {free_qty}: discounted items unlocked, {discount}: discount percentage. Keep the placeholders as-is. */
			? _n( 'Add {remaining} more item, then spend {amount} more, to get {free_qty} at {discount}% off!', 'Add {remaining} more items, then spend {amount} more, to get {free_qty} at {discount}% off!', $remaining, 'bogofy' )
			/* translators: {remaining}: items still needed, {amount}: amount still to spend after them, {free_qty}: free items unlocked. Keep the placeholders as-is. */
			: _n( 'Add {remaining} more item, then spend {amount} more, to get {free_qty} free!', 'Add {remaining} more items, then spend {amount} more, to get {free_qty} free!', $remaining, 'bogofy' );
	}
}
