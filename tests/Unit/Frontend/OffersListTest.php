<?php
/**
 * OffersList tests.
 *
 * @package Bogofy\Tests\Unit\Frontend
 */

namespace Bogofy\Tests\Unit\Frontend;

use Bogofy\Frontend\OffersList;
use Bogofy\Frontend\ProductPage;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Class OffersListTest
 */
class OffersListTest extends TestCase {

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		bogo_tests_setup();

		// Products: 10 Tee, 11 Cap, 50 Tote (gift), 60 hidden.
		$products = array(
			10 => array( 'Tee', true ),
			11 => array( 'Cap <b>new</b>', true ),
			50 => array( 'Tote', true ),
			60 => array( 'Hidden', false ),
		);
		Functions\when( 'wc_get_product' )->alias(
			function ( $id ) use ( $products ) {
				if ( ! isset( $products[ $id ] ) ) {
					return false;
				}

				$product = $this->getMockBuilder( \stdClass::class )
					->addMethods( array( 'get_name', 'get_permalink', 'is_visible', 'get_image' ) )
					->getMock();
				$product->method( 'get_name' )->willReturn( $products[ $id ][0] );
				$product->method( 'get_permalink' )->willReturn( "https://shop.test/p/$id" );
				$product->method( 'is_visible' )->willReturn( $products[ $id ][1] );
				$product->method( 'get_image' )->willReturn( "<img src=\"https://shop.test/i/$id.jpg\" alt=\"\">" );

				return $product;
			}
		);
		Functions\when( 'get_term' )->alias(
			static function ( $id ) {
				return 7 === (int) $id ? (object) array(
					'term_id' => 7,
					'name'    => 'Shirts & Tops',
				) : null;
			}
		);
		Functions\when( 'get_term_link' )->justReturn( 'https://shop.test/c/shirts' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'date_i18n' )->justReturn( 'December 31, 2026' );
		Functions\when( 'get_option' )->alias(
			static function ( $name, $default_value = false ) {
				return 'bogo_settings' === $name ? array( 'enabled' => true ) : $default_value;
			}
		);
		Functions\when( 'shortcode_atts' )->alias(
			static function ( $pairs, $atts ) {
				return array_merge( $pairs, array_intersect_key( (array) $atts, $pairs ) );
			}
		);
	}

	/**
	 * Tear down test fixtures.
	 */
	protected function tearDown(): void {
		bogo_tests_teardown();
		parent::tearDown();
	}

	/**
	 * An offers list over the given active rules.
	 *
	 * @param Rule[] $rules Active rules.
	 *
	 * @return OffersList
	 */
	private function offers( array $rules ) {
		$repository = $this->createMock( RuleRepository::class );
		$repository->method( 'get_active_rules' )->willReturn( $rules );

		return new OffersList( $repository, new ProductPage( $repository ) );
	}

	/**
	 * A rule built from request data.
	 *
	 * @param int   $id   Rule ID.
	 * @param array $data Request data.
	 *
	 * @return Rule
	 */
	private function rule( $id, array $data ) {
		$rule     = Rule::from_request( $data + array( 'title' => "Rule $id" ) );
		$rule->id = $id;

		return $rule;
	}

	/**
	 * Each active offer shows its message and links its products and gift.
	 */
	public function test_lists_offers_with_message_and_linked_products() {
		$html = $this->offers(
			array(
				$this->rule(
					1,
					array(
						'rule_type'       => Rule::TYPE_BUY_X_GET_X,
						'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
						'buy_product_ids' => array( 10, 11 ),
						'buy_quantity'    => 2,
						'end_date'        => '2026-12-31 23:59:00',
					)
				),
				$this->rule(
					2,
					array(
						'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
						'apply_to'         => Rule::APPLY_SPECIFIC_PRODUCTS,
						'buy_product_ids'  => array( 10 ),
						'free_product_ids' => array( 50 ),
					)
				),
			)
		)->render();

		$this->assertStringContainsString( '<div class="bogo-offers">', $html );
		$this->assertSame( 2, substr_count( $html, 'class="bogo-offers__item' ) );
		$this->assertStringContainsString( 'Buy 2, Get 1 FREE!', $html );
		$this->assertStringContainsString( 'href="https://shop.test/p/10"', $html );
		$this->assertStringContainsString( 'href="https://shop.test/p/11"', $html );
		$this->assertStringContainsString( 'Ends December 31, 2026', $html );

		// The gift is listed under its own heading for the gift rule.
		$this->assertStringContainsString( 'bogo-offers__gift', $html );
		$this->assertStringContainsString( 'href="https://shop.test/p/50"', $html );
	}

	/**
	 * A "Spend X, get a gift" offer lists its gift too.
	 */
	public function test_spend_offer_lists_its_gift() {
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wc_price' )->justReturn( '$75.00' );

		$html = $this->offers(
			array(
				$this->rule(
					1,
					array(
						'rule_type'        => Rule::TYPE_SPEND_GET_GIFT,
						'free_product_ids' => array( 50 ),
						'conditions'       => array( 'min_subtotal' => 75 ),
					)
				),
			)
		)->render();

		$this->assertStringContainsString( 'Applies to every product', $html );
		$this->assertStringContainsString( 'bogo-offers__gift', $html );
		$this->assertStringContainsString( 'href="https://shop.test/p/50"', $html );
	}

	/**
	 * Product names are escaped.
	 */
	public function test_product_names_are_escaped() {
		$html = $this->offers(
			array(
				$this->rule(
					1,
					array(
						'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
						'buy_product_ids' => array( 11 ),
					)
				),
			)
		)->render();

		$this->assertStringContainsString( 'Cap &lt;b&gt;new&lt;/b&gt;', $html );
		$this->assertStringNotContainsString( '<b>new</b>', $html );
	}

	/**
	 * Category and store-wide rules say what they apply to.
	 */
	public function test_category_and_all_products_offers() {
		$html = $this->offers(
			array(
				$this->rule(
					1,
					array(
						'rule_type'        => Rule::TYPE_BUY_CAT_GET_FREE,
						'apply_to'         => Rule::APPLY_SPECIFIC_CATEGORIES,
						'category_ids'     => array( 7, 404 ),
						'free_product_ids' => array( 50 ),
					)
				),
				$this->rule(
					2,
					array(
						'rule_type' => Rule::TYPE_BUY_X_GET_X,
						'apply_to'  => Rule::APPLY_ALL_PRODUCTS,
					)
				),
			)
		)->render();

		$this->assertStringContainsString( 'href="https://shop.test/c/shirts"', $html );
		$this->assertStringContainsString( 'Shirts &amp; Tops', $html );
		$this->assertStringContainsString( 'Applies to every product', $html );
	}

	/**
	 * Hidden products aren't linked, and an offer with nothing left to show is dropped.
	 */
	public function test_hidden_products_are_left_out() {
		$html = $this->offers(
			array(
				$this->rule(
					1,
					array(
						'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
						'buy_product_ids' => array( 60, 999 ),
					)
				),
				$this->rule(
					2,
					array(
						'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
						'buy_product_ids' => array( 10, 60 ),
					)
				),
			)
		)->render();

		$this->assertSame( 1, substr_count( $html, 'class="bogo-offers__item' ) );
		$this->assertStringNotContainsString( 'shop.test/p/60', $html );
		$this->assertStringContainsString( 'shop.test/p/10', $html );
	}

	/**
	 * The limit and show_products options are honoured.
	 */
	public function test_limit_and_hiding_products() {
		$rules = array();
		foreach ( array( 1, 2, 3 ) as $id ) {
			$rules[] = $this->rule(
				$id,
				array(
					'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
					'buy_product_ids' => array( 10 ),
				)
			);
		}

		$html = $this->offers( $rules )->render(
			array(
				'limit'         => 2,
				'show_products' => false,
			)
		);

		$this->assertSame( 2, substr_count( $html, 'class="bogo-offers__item' ) );
		$this->assertStringNotContainsString( 'bogo-offers__products', $html );
	}

	/**
	 * With no active rules, or the plugin off, an empty-state message shows.
	 */
	public function test_empty_state() {
		$this->assertStringContainsString( 'bogo-offers__empty', $this->offers( array() )->render() );

		Functions\when( 'get_option' )->justReturn( array( 'enabled' => false ) );
		$html = $this->offers(
			array(
				$this->rule(
					1,
					array(
						'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
						'buy_product_ids' => array( 10 ),
					)
				),
			)
		)->render();

		$this->assertStringContainsString( 'bogo-offers__empty', $html );
		$this->assertStringNotContainsString( 'bogo-offers__item', $html );
	}

	/**
	 * The shortcode and the block map their options onto the same output.
	 */
	public function test_shortcode_and_block_share_the_renderer() {
		$rules = array();
		foreach ( array( 1, 2 ) as $id ) {
			$rules[] = $this->rule(
				$id,
				array(
					'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
					'buy_product_ids' => array( 10 ),
				)
			);
		}
		$offers = $this->offers( $rules );

		$expected = $offers->render(
			array(
				'limit'         => 1,
				'show_products' => false,
			)
		);

		$this->assertSame(
			$expected,
			$offers->shortcode(
				array(
					'limit'    => '1',
					'products' => 'no',
				)
			)
		);
		$this->assertSame(
			$expected,
			$offers->render_block(
				array(
					'limit'        => 1,
					'showProducts' => false,
				)
			)
		);
	}
}
