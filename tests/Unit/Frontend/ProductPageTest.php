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
	 * Call a private ProductPage method.
	 *
	 * @param string $name Method name.
	 * @param array  $args Arguments.
	 *
	 * @return mixed
	 */
	private function call_private( $name, array $args ) {
		$page   = new ProductPage( $this->createMock( RuleRepository::class ) );
		$method = new \ReflectionMethod( $page, $name );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invokeArgs( $page, $args );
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

		$this->assertSame( 'Buy any 3, cheapest free', $this->call_private( 'get_badge_label', array( $free ) ) );
		$this->assertSame( 'Buy any 3, get the cheapest 1 FREE!', $this->call_private( 'get_default_message', array( $free ) ) );

		$off                 = clone $free;
		$off->discount_type  = Rule::DISCOUNT_PERCENTAGE;
		$off->discount_value = 50;

		$this->assertSame( 'Buy any 3, cheapest 50% off', $this->call_private( 'get_badge_label', array( $off ) ) );
		$this->assertSame( 'Buy any 3, get the cheapest 1 at 50% OFF!', $this->call_private( 'get_default_message', array( $off ) ) );
	}
}
