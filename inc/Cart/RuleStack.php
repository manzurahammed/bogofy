<?php
/**
 * Which active rules are in effect for a cart.
 *
 * @package Bogofy\Cart
 */

namespace Bogofy\Cart;

use Bogofy\Cart\Contracts\EligibilityCheckerInterface;
use Bogofy\Cart\Contracts\FreeItemManagerInterface;
use Bogofy\Models\Rule;

/**
 * Class RuleStack
 *
 * Rules stack: every eligible rule applies, in priority order. An exclusive
 * rule that grants something stops every rule ranked after it. The gift
 * sync, the pricing pass and the cart nudges all ask this class, so they
 * agree on which rules are in effect.
 *
 * @since 2.3.0
 */
class RuleStack {

	/**
	 * Eligibility checker.
	 *
	 * @var EligibilityCheckerInterface
	 */
	private $eligibility_checker;

	/**
	 * Gift stock checks; without it, a calculated reward counts as granted.
	 *
	 * @var FreeItemManagerInterface|null
	 */
	private $free_item_manager;

	/**
	 * Constructor.
	 *
	 * @param EligibilityCheckerInterface   $eligibility_checker Eligibility checker.
	 * @param FreeItemManagerInterface|null $free_item_manager   Gift stock checks.
	 */
	public function __construct( EligibilityCheckerInterface $eligibility_checker, ?FreeItemManagerInterface $free_item_manager = null ) {
		$this->eligibility_checker = $eligibility_checker;
		$this->free_item_manager   = $free_item_manager;
	}

	/**
	 * Split the active rules into those in effect for the cart and the rest.
	 *
	 * A rule is in effect when it is eligible, after developer overrides, and
	 * no exclusive rule ranked above it grants anything. Rules ranked after an
	 * exclusive rule that grants something aren't evaluated at all.
	 *
	 * @since 2.3.0
	 *
	 * @param \WC_Cart $cart  Cart object.
	 * @param Rule[]   $rules Active rules, in any order.
	 *
	 * @return array{in_effect: array<int,array{rule:Rule,items:array}>, not_in_effect: Rule[], suppressor: Rule|null}
	 *         Rules in effect, in the order they apply, with their eligible
	 *         items; the others, ineligible or suppressed; and the exclusive
	 *         rule that suppressed them, if any.
	 */
	public function resolve( $cart, array $rules ) {
		$in_effect     = array();
		$not_in_effect = array();
		$suppressing   = null;

		foreach ( self::by_priority( $rules ) as $rule ) {
			if ( $suppressing ) {
				$not_in_effect[] = $rule;
				continue;
			}

			$items = $this->eligibility_checker->get_eligible_items( $cart, $rule );

			if ( ! $this->is_rule_eligible( $cart, $rule, $items ) ) {
				$not_in_effect[] = $rule;
				continue;
			}

			$in_effect[] = array(
				'rule'  => $rule,
				'items' => $items,
			);

			// Only an exclusive rule that grants something takes over the cart;
			// one still short of a set, or whose gifts are out of stock, leaves
			// the other offers alone.
			if ( $rule->exclusive && $this->grants_something( $cart, $rule, $items, $in_effect ) ) {
				$suppressing = $rule;
			}
		}

		return array(
			'in_effect'     => $in_effect,
			'not_in_effect' => $not_in_effect,
			'suppressor'    => $suppressing,
		);
	}

	/**
	 * Whether a rule would give the shopper anything now.
	 *
	 * A rule short of a set grants nothing. One that adds gift lines grants
	 * nothing if none of its gifts can be supplied, or all are excluded.
	 * Discounts on lines already in the cart count once the set is reached.
	 *
	 * @param \WC_Cart $cart      Cart object.
	 * @param Rule     $rule      Rule object.
	 * @param array    $items     Eligible cart items.
	 * @param array    $in_effect Rules in effect so far (this one and those ranked above it).
	 *
	 * @return bool
	 */
	private function grants_something( $cart, Rule $rule, $items, array $in_effect ) {
		$free_qty = $this->eligibility_checker->calculate_free_quantity( $items, $rule );

		if ( $free_qty <= 0 ) {
			return false;
		}

		if ( $rule->discounts_in_place() ) {
			return $this->discounts_an_open_line( $cart, $rule, $items, $free_qty, $in_effect );
		}

		if ( ! $this->free_item_manager ) {
			return true;
		}

		// If this rule takes over, every gift line except those of the rules
		// ranked above it goes: its own are replaced, lower-priority ones are
		// removed. Their stock is free for its gifts.
		$kept = array();
		foreach ( $in_effect as $entry ) {
			if ( $entry['rule'] !== $rule ) {
				$kept[ (int) $entry['rule']->id ] = true;
			}
		}

		$held = array();
		foreach ( $cart->get_cart() as $key => $line ) {
			if ( CartHandler::is_bogo_item( $line ) && ! isset( $kept[ (int) ( $line[ CartHandler::BOGO_RULE_KEY ] ?? 0 ) ] ) ) {
				$held[] = $key;
			}
		}

		if ( $rule->grants_gift_product() ) {
			foreach ( $rule->free_product_ids as $product_id ) {
				if ( DiscountApplier::gift_excluded( $this->eligibility_checker, (int) $product_id, $rule ) ) {
					continue;
				}

				if ( $this->free_item_manager->can_supply( $cart, (int) $product_id, $held ) ) {
					return true;
				}
			}

			return false;
		}

		// Buy X Get X: free copies of the bought products.
		$allocation = DiscountApplier::free_copy_allocation( $items, $free_qty );
		foreach ( array_keys( $allocation['quantities'] ) as $product_id ) {
			if ( $this->free_item_manager->supplyable( $cart, $product_id, 1, $allocation['variations'][ $product_id ], $held ) > 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a discount rule would find a line to discount.
	 *
	 * Higher-priority discount rules take their lines first, and a line is
	 * discounted by one rule only, so a rule whose lines are all taken gives
	 * nothing. Claims are worked out as pricing makes them.
	 *
	 * @param \WC_Cart $cart      Cart object.
	 * @param Rule     $rule      The discount rule.
	 * @param array    $items     Its eligible cart items.
	 * @param int      $free_qty  Units it would discount.
	 * @param array    $in_effect Rules in effect so far, this one last.
	 *
	 * @return bool
	 */
	private function discounts_an_open_line( $cart, Rule $rule, $items, $free_qty, array $in_effect ) {
		$claimed = array();

		foreach ( $in_effect as $entry ) {
			if ( $entry['rule'] === $rule || ! $entry['rule']->discounts_in_place() ) {
				continue;
			}

			$quantity = $this->eligibility_checker->calculate_free_quantity( $entry['items'], $entry['rule'] );
			$claimed  = array_merge( $claimed, array_keys( DiscountApplier::lines_to_claim( $cart, $entry['items'], $quantity, $claimed ) ) );
		}

		return array() !== DiscountApplier::lines_to_claim( $cart, $items, $free_qty, $claimed );
	}

	/**
	 * Rules in the order they apply: priority first (lower runs first), then ID.
	 *
	 * @since 2.3.0
	 *
	 * @param Rule[] $rules Rules.
	 *
	 * @return Rule[]
	 */
	public static function by_priority( array $rules ) {
		usort(
			$rules,
			static function ( $a, $b ) {
				return array( (int) $a->priority, (int) $a->id ) <=> array( (int) $b->priority, (int) $b->id );
			}
		);

		return $rules;
	}

	/**
	 * Whether a rule applies to the cart, after developer overrides.
	 *
	 * @param \WC_Cart $cart           Cart object.
	 * @param Rule     $rule           Rule object.
	 * @param array    $eligible_items Eligible cart items.
	 *
	 * @return bool
	 */
	private function is_rule_eligible( $cart, Rule $rule, $eligible_items ) {
		/**
		 * Filters whether a rule applies to the cart.
		 *
		 * Return false to veto a rule (its gifts are removed and it discounts
		 * nothing) or true to force it. A forced rule with no qualifying items
		 * earns no free units unless `bogofy_free_quantity` grants some. Rules
		 * below an exclusive rule that grants something are not evaluated.
		 *
		 * @since 2.2.0
		 *
		 * @param bool     $eligible Whether any cart item qualifies for the rule.
		 * @param Rule     $rule     Rule object.
		 * @param \WC_Cart $cart     Cart object.
		 */
		return (bool) apply_filters( 'bogofy_rule_is_eligible', ! empty( $eligible_items ), $rule, $cart );
	}
}
