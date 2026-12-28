<?php
/**
 * Product page display handler.
 *
 * @package Bogofy\Frontend
 */

namespace Bogofy\Frontend;

use Bogofy\Admin\Settings;
use Bogofy\Integrations\StringTranslation;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;

/**
 * Class ProductPage
 *
 * Handles BOGO message display on product pages.
 */
class ProductPage {

	/**
	 * Rule repository.
	 *
	 * @var RuleRepository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param RuleRepository $repository Rule repository.
	 */
	public function __construct( RuleRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Display BOGO message on single product page.
	 *
	 * @return void
	 */
	public function display_bogo_message() {
		if ( ! Settings::is_enabled() || ! Settings::get( 'show_product_page_messages' ) ) {
			return;
		}

		global $product;

		if ( ! $product ) {
			return;
		}

		$rules = $this->repository->get_rules_for_product( $product->get_id() );

		if ( empty( $rules ) ) {
			return;
		}

		foreach ( $rules as $rule ) {
			$this->render_product_message( $rule );
		}
	}

	/**
	 * Display BOGO strip on shop loop items (image footer band).
	 *
	 * @return void
	 */
	public function display_bogo_badge() {
		if ( ! Settings::is_enabled() || ! Settings::get( 'show_shop_badges' ) ) {
			return;
		}

		global $product;

		if ( ! $product ) {
			return;
		}

		$rules = $this->repository->get_rules_for_product( $product->get_id() );

		if ( empty( $rules ) ) {
			return;
		}

		// Use the first applicable rule for the promotional strip label.
		printf(
			'<div class="bogo-loop-strip">%s<span>%s</span></div>',
			self::gift_icon_svg( 14 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
			esc_html( $this->get_badge_label( $rules[0] ) )
		);
	}

	/**
	 * Render the product-page notice box for a rule.
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return void
	 */
	private function render_product_message( Rule $rule ) {
		$message = $this->get_formatted_message( $rule );

		if ( empty( $message ) ) {
			return;
		}

		printf(
			'<div class="bogo-offer-message"><span class="bogo-offer-icon">%s</span><span class="bogo-offer-body"><span class="bogo-offer-title">%s</span><span class="bogo-offer-sub">%s</span>%s</span></div>',
			self::gift_icon_svg( 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
			wp_kses_post( $message ),
			esc_html( self::message_subtitle( $rule ) ),
			Countdown::markup( $rule ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in Countdown::markup().
		);
	}

	/**
	 * The line under the product-page offer: how the shopper receives it.
	 *
	 * @since 2.3.0
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return string
	 */
	public static function message_subtitle( Rule $rule ) {
		if ( $rule->discounts_in_place() ) {
			return __( 'Discount applied automatically in your cart', 'bogofy' );
		}

		return __( 'Free item added automatically at checkout', 'bogofy' );
	}

	/**
	 * Short promotional label for the shop-loop strip.
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return string
	 */
	private function get_badge_label( Rule $rule ) {
		if ( $rule->tiers ) {
			$entry = $rule->tiers[0];
			$top   = end( $rule->tiers );

			return Rule::TYPE_BUY_X_GET_X_DISCOUNTED === $rule->rule_type
				? sprintf(
					/* translators: 1: items for the first tier, 2: most items discounted, 3: amount off each, e.g. "20%" or "$5.00" */
					__( 'Buy %1$d+ Get up to %2$d at %3$s off', 'bogofy' ),
					$entry['buy'],
					$top['free'],
					self::discount_label( $rule )
				)
				: sprintf(
					/* translators: 1: items for the first tier, 2: most items free */
					__( 'Buy %1$d+ Get up to %2$d Free', 'bogofy' ),
					$entry['buy'],
					$top['free']
				);
		}

		if ( Rule::TYPE_BUY_MIX_MATCH === $rule->rule_type ) {
			return Rule::DISCOUNT_FREE === $rule->discount_type
				/* translators: %d: items in a set */
				? sprintf( __( 'Buy any %d, cheapest free', 'bogofy' ), $rule->buy_quantity )
				: sprintf(
					/* translators: 1: items in a set, 2: discount percentage */
					__( 'Buy any %1$d, cheapest %2$d%% off', 'bogofy' ),
					$rule->buy_quantity,
					$rule->discount_value
				);
		}

		if ( Rule::TYPE_SPEND_GET_GIFT === $rule->rule_type ) {
			/* translators: %s: amount to spend */
			return sprintf( __( 'Free gift over %s', 'bogofy' ), self::spend_amount( $rule ) );
		}

		if ( Rule::TYPE_BUY_X_GET_X_DISCOUNTED === $rule->rule_type && Rule::DISCOUNT_FIXED === $rule->discount_type ) {
			return sprintf(
				/* translators: 1: buy quantity, 2: discounted quantity, 3: amount off each, with currency */
				__( 'Buy %1$d Get %2$d at %3$s off', 'bogofy' ),
				$rule->buy_quantity,
				$rule->free_quantity,
				Price::plain( $rule->discount_value )
			);
		}

		if ( Rule::TYPE_BUY_X_GET_X_DISCOUNTED === $rule->rule_type ) {
			return sprintf(
				/* translators: 1: buy quantity, 2: free quantity, 3: discount percentage */
				__( 'Buy %1$d Get %2$d at %3$d%% off', 'bogofy' ),
				$rule->buy_quantity,
				$rule->free_quantity,
				$rule->discount_value
			);
		}

		return sprintf(
			/* translators: 1: buy quantity, 2: free quantity */
			__( 'Buy %1$d Get %2$d Free', 'bogofy' ),
			$rule->buy_quantity,
			$rule->free_quantity
		);
	}

	/**
	 * One line listing every tier, e.g. "Buy 2, get 1 free · Buy 4, get 3 free".
	 *
	 * @param Rule $rule Tiered rule.
	 *
	 * @return string
	 */
	private function get_tiers_message( Rule $rule ) {
		$parts = array();

		foreach ( $rule->tiers as $tier ) {
			$parts[] = Rule::TYPE_BUY_X_GET_X_DISCOUNTED === $rule->rule_type
				? sprintf(
					/* translators: 1: items to buy, 2: items discounted, 3: amount off each, e.g. "20%" or "$5.00" */
					__( 'Buy %1$d, get %2$d at %3$s off', 'bogofy' ),
					$tier['buy'],
					$tier['free'],
					self::discount_label( $rule )
				)
				: sprintf(
					/* translators: 1: items to buy, 2: free items */
					__( 'Buy %1$d, get %2$d free', 'bogofy' ),
					$tier['buy'],
					$tier['free']
				);
		}

		return implode( ' · ', $parts );
	}

	/**
	 * A discounted rule's amount off each item: "20%" or the formatted amount.
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return string
	 */
	private static function discount_label( Rule $rule ) {
		return Rule::DISCOUNT_FIXED === $rule->discount_type
			? Price::plain( $rule->discount_value )
			: (float) $rule->discount_value . '%';
	}

	/**
	 * A rule's minimum subtotal as plain text in the store currency, e.g. "$75.00".
	 *
	 * The threshold of a "Spend X, get a gift" rule. Plain text, so callers can
	 * escape it for HTML or use it in a translatable sentence.
	 *
	 * @since 2.3.0
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return string
	 */
	public static function spend_amount( Rule $rule ) {
		return Price::plain( (float) $rule->conditions['min_subtotal'] );
	}

	/**
	 * Inline gift icon SVG.
	 *
	 * @param int $size Icon size in pixels.
	 *
	 * @return string
	 */
	public static function gift_icon_svg( $size = 20 ) {
		$size = (int) $size;
		return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 12 20 22 4 22 4 12"></polyline><rect x="2" y="7" width="20" height="5"></rect><line x1="12" y1="22" x2="12" y2="7"></line><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>';
	}

	/**
	 * Get formatted message for rule.
	 *
	 * The merchant's template when set, otherwise the default wording for the
	 * rule's type. Also used by the offers list.
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return string May contain HTML from the merchant's template: pass it through wp_kses_post().
	 */
	public function get_formatted_message( Rule $rule ) {
		// Use custom template if set.
		// The template in the shopper's language when WPML or Polylang translated it.
		$template = StringTranslation::translate( $rule );

		if ( '' !== $template ) {
			return $this->parse_message_template( $template, $rule );
		}

		// Generate default message based on rule type.
		return $this->get_default_message( $rule );
	}

	/**
	 * Parse message template with placeholders.
	 *
	 * @param string $template Template string.
	 * @param Rule   $rule     Rule object.
	 *
	 * @return string
	 */
	private function parse_message_template( $template, Rule $rule ) {
		$free_product_name = '';
		if ( ! empty( $rule->free_product_ids ) ) {
			$free_product = wc_get_product( $rule->free_product_ids[0] );
			if ( $free_product ) {
				$free_product_name = $free_product->get_name();
			}
		}

		$replacements = array(
			'{buy_qty}'      => $rule->buy_quantity,
			'{free_qty}'     => $rule->free_quantity,
			'{free_product}' => $free_product_name,
			'{discount}'     => Price::discount_value( $rule ),
			'{min_spend}'    => false !== strpos( $template, '{min_spend}' ) ? self::spend_amount( $rule ) : '',
			'{start_date}'   => $rule->start_date ? date_i18n( get_option( 'date_format' ), strtotime( $rule->start_date ) ) : '',
			'{end_date}'     => $rule->end_date ? date_i18n( get_option( 'date_format' ), strtotime( $rule->end_date ) ) : '',
		);

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
	}

	/**
	 * Get default message for rule type.
	 *
	 * @param Rule $rule Rule object.
	 *
	 * @return string
	 */
	private function get_default_message( Rule $rule ) {
		if ( $rule->tiers ) {
			return $this->get_tiers_message( $rule );
		}

		switch ( $rule->rule_type ) {
			case Rule::TYPE_BUY_X_GET_X:
				return sprintf(
					/* translators: 1: buy quantity, 2: free quantity */
					__( 'Buy %1$d, Get %2$d FREE!', 'bogofy' ),
					$rule->buy_quantity,
					$rule->free_quantity
				);

			case Rule::TYPE_BUY_X_GET_Y:
				$free_product_name = '';
				if ( ! empty( $rule->free_product_ids ) ) {
					$free_product = wc_get_product( $rule->free_product_ids[0] );
					if ( $free_product ) {
						$free_product_name = $free_product->get_name();
					}
				}
				return sprintf(
					/* translators: 1: buy quantity, 2: free product name */
					__( 'Buy %1$d, Get %2$s FREE!', 'bogofy' ),
					$rule->buy_quantity,
					$free_product_name
				);

			case Rule::TYPE_BUY_CAT_GET_FREE:
				return sprintf(
					/* translators: 1: buy quantity, 2: free quantity */
					__( 'Buy %1$d from this category, Get %2$d FREE!', 'bogofy' ),
					$rule->buy_quantity,
					$rule->free_quantity
				);

			case Rule::TYPE_BUY_MIX_MATCH:
				return Rule::DISCOUNT_FREE === $rule->discount_type
					? sprintf(
						/* translators: 1: items in a set, 2: free items per set */
						__( 'Buy any %1$d, get the cheapest %2$d FREE!', 'bogofy' ),
						$rule->buy_quantity,
						$rule->free_quantity
					)
					: sprintf(
						/* translators: 1: items in a set, 2: discounted items per set, 3: discount percentage */
						__( 'Buy any %1$d, get the cheapest %2$d at %3$d%% OFF!', 'bogofy' ),
						$rule->buy_quantity,
						$rule->free_quantity,
						$rule->discount_value
					);

			case Rule::TYPE_SPEND_GET_GIFT:
				$gift = ! empty( $rule->free_product_ids ) ? wc_get_product( $rule->free_product_ids[0] ) : false;

				return $gift
					? sprintf(
						/* translators: 1: amount to spend, 2: gift product name */
						__( 'Spend %1$s, get %2$s FREE!', 'bogofy' ),
						self::spend_amount( $rule ),
						$gift->get_name()
					)
					: sprintf(
						/* translators: %s: amount to spend */
						__( 'Spend %s, get a free gift!', 'bogofy' ),
						self::spend_amount( $rule )
					);

			case Rule::TYPE_BUY_X_GET_X_DISCOUNTED:
				if ( Rule::DISCOUNT_FIXED === $rule->discount_type ) {
					return sprintf(
						/* translators: 1: buy quantity, 2: discounted quantity, 3: amount off each, with currency */
						__( 'Buy %1$d, Get %2$d at %3$s OFF!', 'bogofy' ),
						$rule->buy_quantity,
						$rule->free_quantity,
						Price::plain( $rule->discount_value )
					);
				}

				return sprintf(
					/* translators: 1: buy quantity, 2: free quantity, 3: discount percentage */
					__( 'Buy %1$d, Get %2$d at %3$d%% OFF!', 'bogofy' ),
					$rule->buy_quantity,
					$rule->free_quantity,
					$rule->discount_value
				);

			default:
				return '';
		}
	}
}
