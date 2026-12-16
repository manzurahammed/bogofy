<?php
/**
 * Countdown to the end of an offer.
 *
 * @package Bogofy\Frontend
 */

namespace Bogofy\Frontend;

use Bogofy\Admin\Settings;
use Bogofy\Models\Rule;

/**
 * Class Countdown
 *
 * Renders "Ends in 2 days 04:13:22" under a product-page offer that ends within
 * the configured window. Rule dates are stored in the store's timezone, so the
 * end is read in that timezone and handed to the browser as a Unix timestamp:
 * the shopper's clock then counts down to the same instant wherever they are.
 * The storefront countdown script ticks it every second and hides it at zero.
 *
 * @since 2.3.0
 */
class Countdown {

	/**
	 * Script handle.
	 *
	 * @var string
	 */
	const SCRIPT_HANDLE = 'bogofy-countdown';

	/**
	 * Seconds in a day.
	 *
	 * @var int
	 */
	const DAY = 86400;

	/**
	 * Countdown markup for a rule, or an empty string when none should show.
	 *
	 * @param Rule     $rule Rule.
	 * @param int|null $now  Current Unix time; now when omitted.
	 *
	 * @return string
	 */
	public static function markup( Rule $rule, $now = null ) {
		if ( ! Settings::get( 'show_countdown' ) ) {
			return '';
		}

		$ends = self::end_timestamp( $rule );

		if ( null === $ends ) {
			return '';
		}

		$now  = null === $now ? time() : (int) $now;
		$left = $ends - $now;

		if ( $left <= 0 || $left > self::window_days() * self::DAY ) {
			return '';
		}

		return sprintf(
			'<span class="bogo-countdown" data-bogo-ends="%1$d"><span class="bogo-countdown__label">%2$s</span> <span class="bogo-countdown__time">%3$s</span></span>',
			$ends,
			esc_html__( 'Ends in', 'bogofy' ),
			esc_html( self::format( $left ) )
		);
	}

	/**
	 * Time left as "2 days 04:13:22", or "04:13:22" under a day.
	 *
	 * The storefront script formats it the same way.
	 *
	 * @param int $seconds Seconds left.
	 *
	 * @return string
	 */
	public static function format( $seconds ) {
		$seconds = max( 0, (int) $seconds );
		$days    = intdiv( $seconds, self::DAY );
		$clock   = sprintf( '%02d:%02d:%02d', intdiv( $seconds % self::DAY, 3600 ), intdiv( $seconds % 3600, 60 ), $seconds % 60 );

		if ( ! $days ) {
			return $clock;
		}

		return sprintf(
			/* translators: 1: number of days, 2: hours:minutes:seconds */
			_n( '%1$d day %2$s', '%1$d days %2$s', $days, 'bogofy' ),
			$days,
			$clock
		);
	}

	/**
	 * When the rule ends, as a Unix timestamp.
	 *
	 * @param Rule $rule Rule.
	 *
	 * @return int|null Null when it has no usable end date.
	 */
	private static function end_timestamp( Rule $rule ) {
		if ( empty( $rule->end_date ) ) {
			return null;
		}

		try {
			$end = new \DateTimeImmutable( (string) $rule->end_date, wp_timezone() );
		} catch ( \Exception $e ) {
			return null;
		}

		return $end->getTimestamp();
	}

	/**
	 * How many days before the end the countdown appears.
	 *
	 * @return int
	 */
	private static function window_days() {
		return max( 1, (int) Settings::get( 'countdown_window_days', 7 ) );
	}
}
