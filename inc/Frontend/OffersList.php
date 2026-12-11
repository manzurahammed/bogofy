<?php
/**
 * The [bogofy_offers] shortcode and the Bogofy Offers block.
 *
 * @package Bogofy\Frontend
 */

namespace Bogofy\Frontend;

use Bogofy\Admin\Settings;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;

/**
 * Class OffersList
 *
 * Lists the offers that are live now (active, and within their dates) with
 * each one's message, the products or categories it applies to, and its gift.
 * The shortcode and the dynamic block share render(), so they always match.
 *
 * @since 2.3.0
 */
class OffersList {

	/**
	 * Shortcode tag.
	 *
	 * @var string
	 */
	const SHORTCODE = 'bogofy_offers';

	/**
	 * Script handle for the block's editor script.
	 *
	 * @var string
	 */
	const EDITOR_HANDLE = 'bogofy-offers-block';

	/**
	 * Most products or categories listed per offer.
	 *
	 * @var int
	 */
	const MAX_LINKS = 12;

	/**
	 * Rule repository.
	 *
	 * @var RuleRepository
	 */
	private $repository;

	/**
	 * Product page display, which words each offer's message.
	 *
	 * @var ProductPage
	 */
	private $product_page;

	/**
	 * Constructor.
	 *
	 * @param RuleRepository $repository   Rule repository.
	 * @param ProductPage    $product_page Product page display.
	 */
	public function __construct( RuleRepository $repository, ProductPage $product_page ) {
		$this->repository   = $repository;
		$this->product_page = $product_page;
	}

	/**
	 * Register the shortcode and the block.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );

		$script = 'assets/build/offers-block.js';
		$path   = BOGO_PLUGIN_DIR . $script;

		wp_register_script(
			self::EDITOR_HANDLE,
			BOGO_PLUGIN_URL . $script,
			array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ),
			file_exists( $path ) ? (string) filemtime( $path ) : BOGO_VERSION,
			true
		);
		wp_set_script_translations( self::EDITOR_HANDLE, 'bogofy' );

		// The block's style (block.json); Assets enqueues the same handle site-wide.
		$style = 'assets/css/storefront.css';
		wp_register_style(
			Assets::STYLE_HANDLE,
			BOGO_PLUGIN_URL . $style,
			array(),
			file_exists( BOGO_PLUGIN_DIR . $style ) ? (string) filemtime( BOGO_PLUGIN_DIR . $style ) : BOGO_VERSION
		);

		register_block_type(
			BOGO_PLUGIN_DIR . 'blocks/offers',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);
	}

	/**
	 * Render the shortcode.
	 *
	 * Attributes: `limit` (most offers; 0 for all) and `products` ("no" to
	 * leave out the product links).
	 *
	 * @param array|string $atts Shortcode attributes.
	 *
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit'    => 0,
				'products' => 'yes',
			),
			$atts,
			self::SHORTCODE
		);

		return $this->render(
			array(
				'limit'         => absint( $atts['limit'] ),
				'show_products' => ! in_array( strtolower( (string) $atts['products'] ), array( 'no', 'false', '0', 'off' ), true ),
			)
		);
	}

	/**
	 * Render the block.
	 *
	 * @param array $attributes Block attributes: limit, showProducts.
	 *
	 * @return string
	 */
	public function render_block( $attributes ) {
		return $this->render(
			array(
				'limit'         => absint( $attributes['limit'] ?? 0 ),
				'show_products' => (bool) ( $attributes['showProducts'] ?? true ),
			)
		);
	}

	/**
	 * Render the offers list.
	 *
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type int  $limit         Most offers to show; 0 for all. Default 0.
	 *     @type bool $show_products Whether to link each offer's products. Default true.
	 * }
	 *
	 * @return string HTML.
	 */
	public function render( array $args = array() ) {
		$limit         = absint( $args['limit'] ?? 0 );
		$show_products = (bool) ( $args['show_products'] ?? true );
		$items         = array();

		foreach ( Settings::is_enabled() ? $this->repository->get_active_rules() : array() as $rule ) {
			$item = $this->render_offer( $rule, $show_products );

			if ( '' !== $item ) {
				$items[] = $item;
			}

			if ( $limit && count( $items ) >= $limit ) {
				break;
			}
		}

		if ( ! $items ) {
			return '<div class="bogo-offers bogo-offers--empty"><p class="bogo-offers__empty">'
				. esc_html__( 'There are no offers right now. Check back soon!', 'bogofy' )
				. '</p></div>';
		}

		return '<div class="bogo-offers">' . implode( '', $items ) . '</div>';
	}

	/**
	 * Render one offer, or nothing when it has nothing a shopper could buy.
	 *
	 * @param Rule $rule          Rule.
	 * @param bool $show_products Whether to link its products.
	 *
	 * @return string
	 */
	private function render_offer( Rule $rule, $show_products ) {
		$targets = $this->target_links( $rule );

		// A product or category rule whose products are all gone or hidden offers nothing.
		if ( Rule::APPLY_ALL_PRODUCTS !== $rule->apply_to && ! $targets ) {
			return '';
		}

		$html  = '<article class="bogo-offers__item">';
		$html .= '<span class="bogo-offers__icon">' . ProductPage::gift_icon_svg( 20 ) . '</span>';
		$html .= '<div class="bogo-offers__body">';
		$html .= '<h3 class="bogo-offers__title">' . wp_kses_post( $this->product_page->get_formatted_message( $rule ) ) . '</h3>';

		if ( $rule->end_date ) {
			$html .= '<p class="bogo-offers__dates">' . esc_html(
				sprintf(
					/* translators: %s: date the offer ends */
					__( 'Ends %s', 'bogofy' ),
					date_i18n( get_option( 'date_format' ), strtotime( $rule->end_date ) )
				)
			) . '</p>';
		}

		if ( $show_products ) {
			if ( Rule::APPLY_ALL_PRODUCTS === $rule->apply_to ) {
				$html .= '<p class="bogo-offers__scope">' . esc_html__( 'Applies to every product', 'bogofy' ) . '</p>';
			} else {
				$html .= '<ul class="bogo-offers__products">' . implode( '', $targets ) . '</ul>';
			}

			$gifts = $this->gift_links( $rule );

			if ( $gifts ) {
				$html .= '<div class="bogo-offers__gift"><span class="bogo-offers__gift-label">'
					. esc_html__( 'Free gift', 'bogofy' )
					. '</span><ul class="bogo-offers__products">' . implode( '', $gifts ) . '</ul></div>';
			}
		}

		return $html . '</div></article>';
	}

	/**
	 * Links to what the rule applies to: its products or its categories.
	 *
	 * @param Rule $rule Rule.
	 *
	 * @return string[] List items.
	 */
	private function target_links( Rule $rule ) {
		if ( Rule::APPLY_SPECIFIC_CATEGORIES === $rule->apply_to ) {
			return $this->category_links( (array) $rule->category_ids );
		}

		if ( Rule::APPLY_SPECIFIC_PRODUCTS === $rule->apply_to ) {
			return $this->product_links( (array) $rule->buy_product_ids );
		}

		return array();
	}

	/**
	 * Links to the gift products of a rule that grants one.
	 *
	 * @param Rule $rule Rule.
	 *
	 * @return string[] List items.
	 */
	private function gift_links( Rule $rule ) {
		if ( ! in_array( $rule->rule_type, array( Rule::TYPE_BUY_X_GET_Y, Rule::TYPE_BUY_CAT_GET_FREE ), true ) ) {
			return array();
		}

		return $this->product_links( $rule->gift_product_ids() );
	}

	/**
	 * List items linking visible products.
	 *
	 * @param int[] $ids Product IDs.
	 *
	 * @return string[]
	 */
	private function product_links( array $ids ) {
		$links = array();

		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			$product = $id ? wc_get_product( $id ) : false;

			if ( ! $product || ! $product->is_visible() ) {
				continue;
			}

			$links[] = sprintf(
				'<li class="bogo-offers__product"><a class="bogo-offers__link" href="%s">%s<span class="bogo-offers__name">%s</span></a></li>',
				esc_url( $product->get_permalink() ),
				$product->get_image( 'woocommerce_gallery_thumbnail' ),
				esc_html( $product->get_name() )
			);

			if ( count( $links ) >= self::MAX_LINKS ) {
				break;
			}
		}

		return $links;
	}

	/**
	 * List items linking product categories.
	 *
	 * @param int[] $ids Category term IDs.
	 *
	 * @return string[]
	 */
	private function category_links( array $ids ) {
		$links = array();

		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			$term = $id ? get_term( $id, 'product_cat' ) : null;
			$link = $term && ! is_wp_error( $term ) ? get_term_link( $term ) : '';

			if ( ! $link || is_wp_error( $link ) ) {
				continue;
			}

			$links[] = sprintf(
				'<li class="bogo-offers__product bogo-offers__product--category"><a class="bogo-offers__link" href="%s"><span class="bogo-offers__name">%s</span></a></li>',
				esc_url( $link ),
				esc_html( $term->name )
			);

			if ( count( $links ) >= self::MAX_LINKS ) {
				break;
			}
		}

		return $links;
	}
}
