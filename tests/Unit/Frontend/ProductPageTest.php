<?php
/**
 * ProductPage tests.
 *
 * @package Bogofy\Tests\Unit\Frontend
 */

namespace Bogofy\Tests\Unit\Frontend;

use Bogofy\Frontend\ProductPage;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Class ProductPageTest
 */
class ProductPageTest extends TestCase {

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		bogo_tests_setup();
	}

	/**
	 * Tear down test fixtures.
	 */
	protected function tearDown(): void {
		bogo_tests_teardown();
		parent::tearDown();
	}

	/**
	 * The gift icon helper returns a sized inline SVG.
	 */
	public function test_gift_icon_svg_returns_sized_svg() {
		$svg = ProductPage::gift_icon_svg( 14 );

		$this->assertStringContainsString( '<svg', $svg );
		$this->assertStringContainsString( 'width="14"', $svg );
		$this->assertStringContainsString( 'height="14"', $svg );
	}

	/**
	 * The strip label reflects the rule type (free vs. discounted).
	 *
	 * @param string $type     Rule type.
	 * @param int    $discount Discount value.
	 * @param string $needle   Expected substring.
	 *
	 * @dataProvider badge_label_provider
	 */
	public function test_badge_label_varies_by_rule_type( $type, $discount, $needle ) {
		$rule                 = new Rule();
		$rule->rule_type      = $type;
		$rule->buy_quantity   = 1;
		$rule->free_quantity  = 1;
		$rule->discount_value = $discount;

		$page   = new ProductPage( $this->createMock( RuleRepository::class ) );
		$method = new \ReflectionMethod( $page, 'get_badge_label' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$this->assertStringContainsString( $needle, $method->invoke( $page, $rule ) );
	}

	/**
	 * Data provider for badge labels.
	 *
	 * @return array
	 */
	public function badge_label_provider() {
		return array(
			'free'       => array( Rule::TYPE_BUY_X_GET_Y, 100, 'Free' ),
			'discounted' => array( Rule::TYPE_BUY_X_GET_X_DISCOUNTED, 20, '20% off' ),
		);
	}

	/**
	 * A WPML-translated template is used, with its placeholders still filled in.
	 */
	public function test_translated_message_template_is_used() {
		do_action( 'wpml_loaded' );
		\Brain\Monkey\Filters\expectApplied( 'wpml_translate_single_string' )
			->once()
			->with( 'Buy {buy_qty}, get {free_qty} free', 'Bogofy', 'Rule 9 message' )
			->andReturn( 'Compra {buy_qty}, llévate {free_qty} gratis' );

		$rule                   = new Rule();
		$rule->id               = 9;
		$rule->buy_quantity     = 2;
		$rule->free_quantity    = 1;
		$rule->message_template = 'Buy {buy_qty}, get {free_qty} free';

		$page   = new ProductPage( $this->createMock( \Bogofy\Models\RuleRepository::class ) );
		$method = new \ReflectionMethod( ProductPage::class, 'get_formatted_message' );
		$method->setAccessible( true );

		$this->assertSame( 'Compra 2, llévate 1 gratis', $method->invoke( $page, $rule ) );
	}

	/**
	 * A tiered rule lists its tiers, and the badge names the entry tier and the top reward.
	 */
	public function test_tiered_rule_messages() {
		$rule = \Bogofy\Models\Rule::from_request(
			array(
				'title'     => 'Tiers',
				'rule_type' => Rule::TYPE_BUY_X_GET_X,
				'tiers'     => array(
					array(
						'buy'  => 2,
						'free' => 1,
					),
					array(
						'buy'  => 4,
						'free' => 3,
					),
				),
			)
		);

		$page = new ProductPage( $this->createMock( RuleRepository::class ) );
		$call = function ( $name ) use ( $page, $rule ) {
			$method = new \ReflectionMethod( $page, $name );
			if ( PHP_VERSION_ID < 80100 ) {
				$method->setAccessible( true );
			}
			return $method->invoke( $page, $rule );
		};

		$this->assertSame( 'Buy 2, get 1 free · Buy 4, get 3 free', $call( 'get_default_message' ) );
		$this->assertSame( 'Buy 2+ Get up to 3 Free', $call( 'get_badge_label' ) );

		$rule->rule_type      = Rule::TYPE_BUY_X_GET_X_DISCOUNTED;
		$rule->discount_value = 50;

		$this->assertSame( 'Buy 2, get 1 at 50% off · Buy 4, get 3 at 50% off', $call( 'get_default_message' ) );
		$this->assertSame( 'Buy 2+ Get up to 3 at 50% off', $call( 'get_badge_label' ) );

		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wc_price' )->justReturn( '$5.00' );
		$rule->discount_type  = Rule::DISCOUNT_FIXED;
		$rule->discount_value = 5;

		$this->assertSame( 'Buy 2, get 1 at $5.00 off · Buy 4, get 3 at $5.00 off', $call( 'get_default_message' ) );
		$this->assertSame( 'Buy 2+ Get up to 3 at $5.00 off', $call( 'get_badge_label' ) );
	}

	/**
	 * Call a private ProductPage method.
	 *
	 * @param string $name Method name.
	 * @param mixed  ...$args Arguments.
	 *
	 * @return mixed
	 */
	private function call( $name, ...$args ) {
		$page   = new ProductPage( $this->createMock( RuleRepository::class ) );
		$method = new \ReflectionMethod( $page, $name );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( $page, ...$args );
	}

	/**
	 * A "buy 2 get 1, $5 off" rule, with store price formatting.
	 *
	 * @return Rule
	 */
	private function fixed_rule() {
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wc_price' )->alias(
			static function ( $amount ) {
				return '<span class="woocommerce-Price-amount"><bdi><span class="woocommerce-Price-currencySymbol">&#36;</span>' . number_format( $amount, 2 ) . '</bdi></span>';
			}
		);

		$rule                 = new Rule();
		$rule->rule_type      = Rule::TYPE_BUY_X_GET_X_DISCOUNTED;
		$rule->buy_quantity   = 2;
		$rule->free_quantity  = 1;
		$rule->discount_type  = Rule::DISCOUNT_FIXED;
		$rule->discount_value = 5;

		return $rule;
	}

	/**
	 * Fixed-amount rules show the amount, not a percentage.
	 */
	public function test_fixed_discount_labels_show_the_amount() {
		$rule = $this->fixed_rule();

		$this->assertSame( 'Buy 2 Get 1 at $5.00 off', $this->call( 'get_badge_label', $rule ) );
		$this->assertSame( 'Buy 2, Get 1 at $5.00 OFF!', $this->call( 'get_default_message', $rule ) );
	}

	/**
	 * In a custom message, {discount} is the formatted amount for fixed rules.
	 */
	public function test_discount_placeholder_is_the_amount_for_fixed_rules() {
		$this->assertSame( 'Save $5.00 today', $this->call( 'parse_message_template', 'Save {discount} today', $this->fixed_rule() ) );
	}

	/**
	 * A spend rule advertises its threshold and gift, not a "buy N" set.
	 */
	public function test_spend_rule_messages_name_the_threshold() {
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wc_price' )->justReturn( '<span class="amount">$75.00&nbsp;</span>' );
		Functions\when( 'wc_get_product' )->justReturn(
			new class() {
				public function get_name() {
					return 'Tote';
				}
			}
		);

		$rule = Rule::from_request(
			array(
				'title'            => 'Tote',
				'rule_type'        => Rule::TYPE_SPEND_GET_GIFT,
				'free_product_ids' => array( 50 ),
				'conditions'       => array( 'min_subtotal' => 75 ),
			)
		);

		$this->assertSame( 'Free gift over $75.00', $this->call( 'get_badge_label', $rule ) );
		$this->assertSame( 'Spend $75.00, get Tote FREE!', $this->call( 'get_default_message', $rule ) );
		$this->assertSame( 'Over $75.00? Tote is on us', $this->call( 'parse_message_template', 'Over {min_spend}? {free_product} is on us', $rule ) );
	}

	/**
	 * Mix & match advertises "any N", the cheapest free or at a percentage off.
	 */
	public function test_mix_match_messages() {
		$free = Rule::from_request(
			array(
				'title'         => 'Mix',
				'rule_type'     => Rule::TYPE_BUY_MIX_MATCH,
				'buy_quantity'  => 3,
				'free_quantity' => 1,
				'discount_type' => Rule::DISCOUNT_FREE,
			)
		);

		$this->assertSame( 'Buy any 3, cheapest free', $this->call( 'get_badge_label', $free ) );
		$this->assertSame( 'Buy any 3, get the cheapest 1 FREE!', $this->call( 'get_default_message', $free ) );

		$off                 = clone $free;
		$off->discount_type  = Rule::DISCOUNT_PERCENTAGE;
		$off->discount_value = 50;

		$this->assertSame( 'Buy any 3, cheapest 50% off', $this->call( 'get_badge_label', $off ) );
		$this->assertSame( 'Buy any 3, get the cheapest 1 at 50% OFF!', $this->call( 'get_default_message', $off ) );
	}

	/**
	 * Discount rules say the discount is applied; gift rules say an item is added.
	 */
	public function test_subtitle_matches_how_the_offer_is_given() {
		$discounted            = new Rule();
		$discounted->rule_type = Rule::TYPE_BUY_X_GET_X_DISCOUNTED;
		$mix                   = new Rule();
		$mix->rule_type        = Rule::TYPE_BUY_MIX_MATCH;
		$gift                  = new Rule();
		$gift->rule_type       = Rule::TYPE_SPEND_GET_GIFT;

		$this->assertSame( 'Discount applied automatically in your cart', ProductPage::message_subtitle( $discounted ) );
		$this->assertSame( 'Discount applied automatically in your cart', ProductPage::message_subtitle( $mix ) );
		$this->assertSame( 'Free item added automatically at checkout', ProductPage::message_subtitle( $gift ) );
	}
}
