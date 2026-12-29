<?php
/**
 * Discount applier for BOGO rules.
 *
 * @package Bogofy\Cart
 */

namespace Bogofy\Cart;

use Bogofy\Cart\Contracts\DiscountApplierInterface;
use Bogofy\Cart\Contracts\EligibilityCheckerInterface;
use Bogofy\Cart\Contracts\FreeItemManagerInterface;
use Bogofy\Models\Rule;

/**
 * Class DiscountApplier
 *
 * Applies BOGO discounts to cart.
 */
class DiscountApplier implements DiscountApplierInterface {

	/**
	 * Free item manager.
	 *
	 * @var FreeItemManagerInterface
	 */
	private $free_item_manager;

	/**
	 * Eligibility checker.
	 *
	 * @var EligibilityCheckerInterface
	 */
	private $eligibility_checker;

	/**
	 * Constructor.
	 *
	 * @param EligibilityCheckerInterface $eligibility_checker Eligibility checker.
	 * @param FreeItemManagerInterface    $free_item_manager   Free item manager.
	 */
	public function __construct(
		EligibilityCheckerInterface $eligibility_checker,
		FreeItemManagerInterface $free_item_manager
	) {
		$this->eligibility_checker = $eligibility_checker;
		$this->free_item_manager   = $free_item_manager;
	}

	/**
	 * Reconcile the free item lines for a rule (add / update / remove).
	 *
	 * @param \WC_Cart $cart           Cart object.
	 * @param Rule     $rule           Rule object.
	 * @param array    $eligible_items Eligible cart items.
	 *
	 * @return void
	 */
	public function sync( $cart, Rule $rule, $eligible_items ) {
		switch ( $rule->rule_type ) {
			case Rule::TYPE_BUY_X_GET_X:
				$this->sync_buy_x_get_x( $cart, $rule, $eligible_items );
				break;

			case Rule::TYPE_BUY_X_GET_Y:
			case Rule::TYPE_BUY_CAT_GET_FREE:
			case Rule::TYPE_SPEND_GET_GIFT:
				$this->sync_free_product( $cart, $rule, $eligible_items );
				break;

			case Rule::TYPE_BUY_X_GET_X_DISCOUNTED:
			case Rule::TYPE_BUY_MIX_MATCH:
				// No free line to add; discount is applied during totals calculation.
				break;
		}
	}

	/**
	 * Apply a rule that discounts existing lines: "Buy X Get X Discounted" or mix & match.
	 *
	 * The cheapest eligible units are discounted, one set at a time, whichever
	 * products they are.
	 *
	 * @param \WC_Cart $cart           Cart object.
	 * @param Rule     $rule           Rule object.
	 * @param array    $eligible_items Eligible cart items.
	 * @param array    $claimed        Cart item keys already discounted by a
	 *                                 higher-priority rule.
	 *
	 * @return array The updated list of claimed cart item keys.
	 */
	public function apply_discounted( $cart, Rule $rule, $eligible_items, array $claimed = array() ) {
		$free_quantity = $this->eligibility_checker->calculate_free_quantity( $eligible_items, $rule );

		if ( $free_quantity <= 0 ) {
			return $claimed;
		}

		return $this->apply_discount_to_cheapest( $cart, $rule, $eligible_items, $free_quantity, $claimed );
	}

	/**
	 * Reconcile the free item(s) for a Buy X Get X Free rule.
	 *
	 * @param \WC_Cart $cart           Cart object.
	 * @param Rule     $rule           Rule object.
	 * @param array    $eligible_items Eligible cart items.
	 *
	 * @return void
	 */
	private function sync_buy_x_get_x( $cart, Rule $rule, $eligible_items ) {
		$free_quantity = $this->eligibility_checker->calculate_free_quantity( $eligible_items, $rule );

		if ( $free_quantity <= 0 ) {
			$this->free_item_manager->remove_rule_items( $cart, $rule->id );
			return;
		}

		// Add free copies of the cheapest eligible products the customer actually bought,
		// so they receive an additional item rather than the purchased one becoming free.
		$this->add_free_cheapest( $cart, $rule, $eligible_items, $free_quantity );
	}

	/**
	 * Add free copies of the cheapest eligible products.
	 *
	 * @param \WC_Cart $cart           Cart object.
	 * @param Rule     $rule           Rule object.
	 * @param array    $eligible_items Eligible cart items.
	 * @param int      $free_quantity  Total number of free units to grant.
	 *
	 * @return void
	 */
	private function add_free_cheapest( $cart, Rule $rule, $eligible_items, $free_quantity ) {
		$allocation = self::free_copy_allocation( $eligible_items, $free_quantity );

		foreach ( $allocation['quantities'] as $product_id => $quantity ) {
			$this->free_item_manager->add_free_item( $cart, $product_id, $quantity, $rule, $allocation['variations'][ $product_id ] );
		}

		$this->free_item_manager->remove_rule_items_except( $cart, $rule->id, array_keys( $allocation['quantities'] ) );
	}

	/**
	 * Split a Buy X Get X reward into free copies of the cheapest bought products.
	 *
	 * Each line, cheapest first, gives up to its own quantity. "Buy 1 Get 2" can
	 * grant more than was bought, so the cheapest product takes the rest. Cart
	 * nudges use this too, so they promise exactly what the cart will grant.
	 *
	 * @since 2.2.1
	 *
	 * @param array $eligible_items Eligible cart items.
	 * @param int   $free_quantity  Total number of free units to grant.
	 *
	 * @return array{quantities:array<int,int>,variations:array<int,array>} Keyed by product or variation ID.
	 */
	public static function free_copy_allocation( $eligible_items, $free_quantity ) {
		uasort(
			$eligible_items,
			static function ( $a, $b ) {
				$price_a = isset( $a['data'] ) ? $a['data']->get_price() : 0;
				$price_b = isset( $b['data'] ) ? $b['data']->get_price() : 0;

				return $price_a <=> $price_b;
			}
		);

		$remaining  = (int) $free_quantity;
		$quantities = array();
		$variations = array();

		foreach ( $eligible_items as $cart_item ) {
			if ( $remaining <= 0 ) {
				break;
			}

			$product_id = (int) ( $cart_item['variation_id'] ? $cart_item['variation_id'] : $cart_item['product_id'] );
			$free_qty   = min( (int) $cart_item['quantity'], $remaining );

			$quantities[ $product_id ] = ( $quantities[ $product_id ] ?? 0 ) + $free_qty;
			$remaining                -= $free_qty;

			// "Any" variations only know their attributes from the purchased line.
			$variations[ $product_id ] = $variations[ $product_id ] ?? ( $cart_item['variation'] ?? array() );
		}

		if ( $remaining > 0 && ! empty( $quantities ) ) {
			$quantities[ array_key_first( $quantities ) ] += $remaining;
		}

		return array(
			'quantities' => $quantities,
			'variations' => $variations,
		);
	}

	/**
	 * Reconcile the free item for a rule that grants a specific free product.
	 *
	 * @param \WC_Cart $cart           Cart object.
	 * @param Rule     $rule           Rule object.
	 * @param array    $eligible_items Eligible cart items.
	 *
	 * @return void
	 */
	private function sync_free_product( $cart, Rule $rule, $eligible_items ) {
		$free_quantity = $this->eligibility_checker->calculate_free_quantity( $eligible_items, $rule );

		if ( $free_quantity <= 0 || empty( $rule->free_product_ids ) ) {
			$this->free_item_manager->remove_rule_items( $cart, $rule->id );
			return;
		}

		// The shopper's chosen gift goes first; the rest, in the merchant's order,
		// stand in when the choice can't be supplied.
		$gift_ids = $rule->gift_product_ids();
		$chosen   = $this->chosen_gift( $cart, $rule );

		if ( in_array( $chosen, $gift_ids, true ) ) {
			$gift_ids = array_values( array_unique( array_merge( array( $chosen ), $gift_ids ) ) );
		}

		foreach ( $gift_ids as $gift_id ) {
			// An excluded gift is never granted.
			if ( $this->is_gift_excluded( $gift_id, $rule ) ) {
				continue;
			}

			$cart_item_key = $this->free_item_manager->add_free_item( $cart, $gift_id, $free_quantity, $rule );

			if ( $cart_item_key ) {
				$this->remember_choice( $cart, $cart_item_key, $rule, $gift_id );
				$this->free_item_manager->remove_rule_items_except( $cart, $rule->id, array( $gift_id ) );
				return;
			}
		}

		// No gift can be granted (all excluded or unavailable), so any copy goes.
		$this->free_item_manager->remove_rule_items( $cart, $rule->id );
	}

	/**
	 * Swap a rule's gift line for another of its gift products.
	 *
	 * The new gift takes the quantity the current gift line already holds, so a
	 * switch never grants more than the rule has earned.
	 *
	 * @since 2.2.0
	 *
	 * @param \WC_Cart $cart       Cart object.
	 * @param Rule     $rule       Rule object.
	 * @param int      $product_id Chosen gift product or variation ID.
	 *
	 * @return bool Whether the chosen gift is now in the cart.
	 */
	public function switch_gift( $cart, Rule $rule, $product_id ) {
		$product_id = (int) $product_id;

		if ( ! $rule->offers_gift_choice() || ! in_array( $product_id, $rule->gift_product_ids(), true ) || $this->is_gift_excluded( $product_id, $rule ) ) {
			return false;
		}

		$quantity  = 0;
		$replacing = array();
		foreach ( $cart->get_cart() as $key => $cart_item ) {
			if ( $this->is_rule_gift( $cart_item, $rule ) ) {
				$quantity   += (int) $cart_item['quantity'];
				$replacing[] = $key;
			}
		}

		// No gift line means the rule hasn't been earned yet.
		if ( $quantity < 1 ) {
			return false;
		}

		// Already the gift in the cart: nothing to swap.
		if ( 1 === count( $replacing ) && $this->chosen_gift( $cart, $rule ) === $product_id ) {
			return true;
		}

		// The swap frees the old gift's stock, but WooCommerce's add_to_cart()
		// counts every line drawing on the same stock, so the old line must leave
		// the cart first. It is detached silently and put back unchanged, in the
		// same position, if the new gift can't be added.
		$original = $cart->cart_contents;
		foreach ( $replacing as $key ) {
			unset( $cart->cart_contents[ $key ] );
		}

		$cart_item_key = $this->free_item_manager->add_free_item( $cart, $product_id, $quantity, $rule, array(), $replacing );

		if ( ! $cart_item_key ) {
			$cart->cart_contents = $original;
			return false;
		}

		$this->remember_choice( $cart, $cart_item_key, $rule, $product_id );
		$this->free_item_manager->remove_rule_items_except( $cart, $rule->id, array( $product_id ) );

		foreach ( $replacing as $key ) {
			if ( $key !== $cart_item_key ) {
				/** This action is documented in inc/Cart/FreeItemManager.php */
				do_action( 'bogofy_gift_removed', $key, (int) $rule->id );
			}
		}

		return true;
	}

	/**
	 * The gift the shopper currently holds for a rule.
	 *
	 * @param \WC_Cart $cart Cart object.
	 * @param Rule     $rule Rule object.
	 *
	 * @return int Gift product ID, or 0 when the rule has no gift line.
	 */
	private function chosen_gift( $cart, Rule $rule ) {
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( $this->is_rule_gift( $cart_item, $rule ) ) {
				return CartHandler::gift_product_id( $cart_item );
			}
		}

		return 0;
	}

	/**
	 * Store the chosen gift on its cart line, so it survives the session.
	 *
	 * @param \WC_Cart $cart          Cart object.
	 * @param string   $cart_item_key Gift line key.
	 * @param Rule     $rule          Rule object.
	 * @param int      $product_id    Gift product ID.
	 *
	 * @return void
	 */
	private function remember_choice( $cart, $cart_item_key, Rule $rule, $product_id ) {
		if ( $rule->offers_gift_choice() && isset( $cart->cart_contents[ $cart_item_key ] ) ) {
			$cart->cart_contents[ $cart_item_key ][ CartHandler::BOGO_GIFT_CHOICE_KEY ] = (int) $product_id;
		}
	}

	/**
	 * Whether a cart line is a gift granted by the given rule.
	 *
	 * @param array $cart_item Cart item.
	 * @param Rule  $rule      Rule object.
	 *
	 * @return bool
	 */
	private function is_rule_gift( $cart_item, Rule $rule ) {
		return CartHandler::is_bogo_item( $cart_item )
			&& isset( $cart_item[ CartHandler::BOGO_RULE_KEY ] )
			&& (int) $cart_item[ CartHandler::BOGO_RULE_KEY ] === (int) $rule->id;
	}

	/**
	 * Check whether the rule's exclusions rule out its gift product.
	 *
	 * @param int  $product_id Gift product or variation ID.
	 * @param Rule $rule       Rule object.
	 *
	 * @return bool
	 */
	private function is_gift_excluded( $product_id, Rule $rule ) {
		return self::gift_excluded( $this->eligibility_checker, $product_id, $rule );
	}

	/**
	 * Whether a rule's exclusions rule out one of its gifts.
	 *
	 * Shared with RuleStack, so a rule only counts as granting a gift it can give.
	 *
	 * @since 2.3.0
	 *
	 * @param EligibilityCheckerInterface $checker    Eligibility checker.
	 * @param int                         $product_id Gift product or variation ID.
	 * @param Rule                        $rule       Rule object.
	 *
	 * @return bool
	 */
	public static function gift_excluded( EligibilityCheckerInterface $checker, $product_id, Rule $rule ) {
		if ( ! $rule->has_exclusions() ) {
			return false;
		}

		$product   = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$product   = $product ? $product : null;
		$parent_id = $product && $product->get_parent_id() ? (int) $product->get_parent_id() : $product_id;

		return $checker->is_product_excluded( $product_id, $parent_id, $rule, $product );
	}

	/**
	 * Apply discount to cheapest eligible items.
	 *
	 * Prices are calculated from each line's BOGO baseline (its effective,
	 * sale-aware price), and lines already claimed by a higher-priority rule are
	 * skipped so overlapping rules never overwrite each other.
	 *
	 * @param \WC_Cart $cart           Cart object.
	 * @param Rule     $rule           Rule object.
	 * @param array    $eligible_items Eligible cart items.
	 * @param int      $discount_qty   Quantity to discount.
	 * @param array    $claimed        Cart item keys already discounted.
	 *
	 * @return array The updated list of claimed cart item keys.
	 */
	private function apply_discount_to_cheapest( $cart, Rule $rule, $eligible_items, $discount_qty, array $claimed ) {
		foreach ( self::lines_to_claim( $cart, $eligible_items, $discount_qty, $claimed ) as $cart_item_key => $items_to_discount ) {
			$cart_item     = $eligible_items[ $cart_item_key ];
			$product       = $cart_item['data'];
			$item_quantity = $cart_item['quantity'];
			$baseline      = self::baseline_price( $cart, $cart_item );

			$discount_amount  = $rule->discount_amount( $baseline );
			$discounted_price = $baseline - $discount_amount;

			// If discounting partial quantity, split via a weighted average price.
			if ( $items_to_discount < $item_quantity ) {
				$regular_qty = $item_quantity - $items_to_discount;
				$total_price = ( $regular_qty * $baseline ) + ( $items_to_discount * $discounted_price );
				$product->set_price( $total_price / $item_quantity );
			} else {
				$product->set_price( $discounted_price );
			}

			// Store discount info and claim the line.
			$cart->cart_contents[ $cart_item_key ][ CartHandler::BOGO_DISCOUNT_KEY ] = $discount_amount * $items_to_discount;
			$cart->cart_contents[ $cart_item_key ][ CartHandler::BOGO_RULE_KEY ]     = $rule->id;
			$claimed[] = $cart_item_key;
		}

		return $claimed;
	}

	/**
	 * The lines a discount rule takes, cheapest first, and how many units of each.
	 *
	 * Lines a higher-priority rule already claimed are skipped. A line is
	 * claimed whole even when only some of its units are discounted.
	 *
	 * @since 2.3.1
	 *
	 * @param \WC_Cart $cart           Cart object.
	 * @param array    $eligible_items Eligible cart items, keyed by cart item key.
	 * @param int      $discount_qty   Units to discount.
	 * @param string[] $claimed        Cart item keys already claimed.
	 *
	 * @return array<string,int> Units to discount, by cart item key.
	 */
	public static function lines_to_claim( $cart, $eligible_items, $discount_qty, array $claimed = array() ) {
		$open = array_diff_key( (array) $eligible_items, array_flip( $claimed ) );

		uasort(
			$open,
			static function ( $a, $b ) use ( $cart ) {
				return self::baseline_price( $cart, $a ) <=> self::baseline_price( $cart, $b );
			}
		);

		$lines     = array();
		$remaining = (int) $discount_qty;

		foreach ( $open as $cart_item_key => $cart_item ) {
			if ( $remaining <= 0 ) {
				break;
			}

			$units                   = min( (int) $cart_item['quantity'], $remaining );
			$lines[ $cart_item_key ] = $units;
			$remaining              -= $units;
		}

		return $lines;
	}

	/**
	 * The BOGO baseline (effective, sale-aware) price for a cart line.
	 *
	 * The totals hook resets every line to this baseline before discounting, so it
	 * reflects the pre-promotion price even across repeated recalculations.
	 *
	 * @param \WC_Cart $cart      Cart object.
	 * @param array    $cart_item Cart item.
	 *
	 * @return float
	 */
	private static function baseline_price( $cart, $cart_item ) {
		$key = isset( $cart_item['key'] ) ? $cart_item['key'] : null;

		if ( $key && isset( $cart->cart_contents[ $key ][ CartHandler::BOGO_BASELINE_KEY ] ) ) {
			return (float) $cart->cart_contents[ $key ][ CartHandler::BOGO_BASELINE_KEY ];
		}

		return (float) $cart_item['data']->get_price();
	}
}
