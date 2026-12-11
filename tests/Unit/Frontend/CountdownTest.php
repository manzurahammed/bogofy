<?php
/**
 * Countdown tests.
 *
 * @package Bogofy\Tests\Unit\Frontend
 */

namespace Bogofy\Tests\Unit\Frontend;

use Bogofy\Frontend\Countdown;
use Bogofy\Models\Rule;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Class CountdownTest
 */
class CountdownTest extends TestCase {

	/**
	 * 2026-12-10 12:00:00 UTC.
	 *
	 * @var int
	 */
	const NOW = 1796904000;

	/**
	 * Settings the stubbed option returns.
	 *
	 * @var array
	 */
	private $settings = array();

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		bogo_tests_setup();

		$this->settings = array(
			'enabled'               => true,
			'show_countdown'        => true,
			'countdown_window_days' => 7,
		);

		Functions\when( 'get_option' )->alias(
			function ( $name, $default_value = false ) {
				return 'bogo_settings' === $name ? $this->settings : $default_value;
			}
		);
		// The store is in Dhaka (UTC+6); rule dates are stored in store time.
		Functions\when( 'wp_timezone' )->justReturn( new \DateTimeZone( 'Asia/Dhaka' ) );
		Functions\when( '_n' )->alias(
			static function ( $single, $plural, $number ) {
				return 1 === $number ? $single : $plural;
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
	 * A rule ending at a store-time date.
	 *
	 * @param string|null $end_date Store-time end date.
	 *
	 * @return Rule
	 */
	private function rule( $end_date ) {
		$rule           = new Rule();
		$rule->end_date = $end_date;

		return $rule;
	}

	/**
	 * The end date is read in the store's timezone and rendered for the script.
	 */
	public function test_renders_time_left_using_the_store_timezone() {
		// 2026-12-12 20:30:15 in Dhaka is 14:30:15 UTC: 2 days 02:30:15 after NOW.
		$html = Countdown::markup( $this->rule( '2026-12-12 20:30:15' ), self::NOW );

		$this->assertStringContainsString( 'class="bogo-countdown"', $html );
		$this->assertStringContainsString( 'data-bogo-ends="' . ( self::NOW + 181815 ) . '"', $html );
		$this->assertStringContainsString( '2 days 02:30:15', $html );
		$this->assertStringContainsString( 'Ends in', $html );
	}

	/**
	 * Under a day, only the clock shows; one day is singular.
	 */
	public function test_formats_hours_and_a_single_day() {
		$this->assertSame( '00:00:09', Countdown::format( 9 ) );
		$this->assertSame( '23:59:59', Countdown::format( 86399 ) );
		$this->assertSame( '1 day 00:00:00', Countdown::format( 86400 ) );
		$this->assertSame( '7 days 01:02:03', Countdown::format( 608523 ) );
	}

	/**
	 * Nothing shows when the end is outside the window, passed, or unset.
	 */
	public function test_hidden_outside_the_window() {
		// 8 days away, window 7.
		$this->assertSame( '', Countdown::markup( $this->rule( '2026-12-18 18:00:01' ), self::NOW ) );
		// Already ended.
		$this->assertSame( '', Countdown::markup( $this->rule( '2026-12-10 18:00:00' ), self::NOW ) );
		// No end date.
		$this->assertSame( '', Countdown::markup( $this->rule( null ), self::NOW ) );
		// Unparseable end date.
		$this->assertSame( '', Countdown::markup( $this->rule( 'soon' ), self::NOW ) );
	}

	/**
	 * The window comes from the settings.
	 */
	public function test_window_is_configurable() {
		$this->settings['countdown_window_days'] = 30;

		$this->assertNotSame( '', Countdown::markup( $this->rule( '2026-12-30 18:00:00' ), self::NOW ) );
	}

	/**
	 * The countdown is off unless the setting is on.
	 */
	public function test_off_by_default() {
		unset( $this->settings['show_countdown'] );

		$this->assertSame( '', Countdown::markup( $this->rule( '2026-12-11 18:00:00' ), self::NOW ) );
	}
}
