<?php
/**
 * Which active rules are in effect for a cart.
 *
 * @package Bogofy\Cart
 */

namespace Bogofy\Cart;

use Bogofy\Cart\Contracts\EligibilityCheckerInterface;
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
	 * Constructor.
	 *
	 * @param EligibilityCheckerInterface $eligibility_checker Eligibility checker.
	 */
	public function __construct( EligibilityCheckerInterface $eligibility_checker ) {
		$this->eligibility_checker = $eligibility_checker;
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
	 * @return array{in_effect: array<int,array{rule:Rule,items:array}>, not_in_effect: Rule[]}
	 *         Rules in effect, in the order they apply, with their eligible
	 *         items; the others, ineligible or suppressed.
	 */
	public function resolve( $cart, array $rules ) {
		$in_effect     = array();
		$not_in_effect = array();
		$suppressing   = false;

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
			// one still short of a set leaves the other offers alone.
			if ( $rule->exclusive && $this->eligibility_checker->calculate_free_quantity( $items, $rule ) > 0 ) {
				$suppressing = true;
			}
		}

		return array(
			'in_effect'     => $in_effect,
			'not_in_effect' => $not_in_effect,
		);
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
