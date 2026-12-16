<?php
/**
 * Emails the admin when scheduled rules start or end.
 *
 * @package Bogofy\Admin
 */

namespace Bogofy\Admin;

use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;

/**
 * Class ScheduleNotifier
 *
 * An hourly WP-Cron check looks for active rules whose start or end date fell
 * since the previous check, and, when the "Email me when scheduled rules start
 * or end" setting is on, sends the store admin one summary email. The window
 * (previous check, now] moves on every run, so each start or end is reported
 * once even when cron runs late; the first run only records the time, so
 * dates already past are never emailed. All times are the store's local time,
 * as rule dates are stored.
 *
 * @since 2.3.0
 */
class ScheduleNotifier {

	/**
	 * Cron hook.
	 *
	 * @var string
	 */
	const CRON_HOOK = 'bogofy_schedule_check';

	/**
	 * Option holding the store-local time of the previous check.
	 *
	 * @var string
	 */
	const LAST_CHECK_OPTION = 'bogofy_schedule_last_check';

	/**
	 * Most rules looked at per check.
	 *
	 * @var int
	 */
	const MAX_RULES = 1000;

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
	 * Schedule the hourly check if it isn't already.
	 *
	 * Hooked to `init`.
	 *
	 * @return void
	 */
	public function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Run one check: email what started or ended since the last one.
	 *
	 * Hooked to the cron event.
	 *
	 * @return void
	 */
	public function check() {
		$now   = current_time( 'mysql' );
		$since = get_option( self::LAST_CHECK_OPTION );

		update_option( self::LAST_CHECK_OPTION, $now, false );

		if ( ! $since || ! Settings::get( 'notify_schedule_emails' ) ) {
			return;
		}

		$found = self::transitions(
			$this->repository->get_all(
				array(
					'status'   => Rule::STATUS_ACTIVE,
					'per_page' => self::MAX_RULES,
				)
			),
			(string) $since,
			$now
		);

		if ( $found['started'] || $found['ended'] ) {
			$this->send( $found['started'], $found['ended'] );
		}
	}

	/**
	 * Active rules that started or ended in (since, now].
	 *
	 * @param Rule[] $rules Rules.
	 * @param string $since Previous check, store time (Y-m-d H:i:s), exclusive.
	 * @param string $now   This check, store time, inclusive.
	 *
	 * @return array{started:Rule[],ended:Rule[]}
	 */
	public static function transitions( array $rules, $since, $now ) {
		$found = array(
			'started' => array(),
			'ended'   => array(),
		);
		$in    = static function ( $date ) use ( $since, $now ) {
			return $date && $date > $since && $date <= $now;
		};

		foreach ( $rules as $rule ) {
			if ( Rule::STATUS_ACTIVE !== $rule->status ) {
				continue;
			}

			if ( $in( $rule->start_date ) ) {
				$found['started'][] = $rule;
			}

			if ( $in( $rule->end_date ) ) {
				$found['ended'][] = $rule;
			}
		}

		return $found;
	}

	/**
	 * Email the summary.
	 *
	 * @param Rule[] $started Rules that started.
	 * @param Rule[] $ended   Rules that ended.
	 *
	 * @return void
	 */
	private function send( array $started, array $ended ) {
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: 1: site name, 2: number of rules started, 3: number of rules ended */
			__( '[%1$s] Bogofy schedule: %2$d started, %3$d ended', 'bogofy' ),
			$site,
			count( $started ),
			count( $ended )
		);

		$lines = array();
		foreach ( $started as $rule ) {
			/* translators: 1: rule title, 2: start date and time */
			$lines[] = sprintf( __( 'Started: %1$s (%2$s)', 'bogofy' ), $rule->title, $this->when( $rule->start_date ) ) . "\n" . $this->edit_link( $rule );
		}
		foreach ( $ended as $rule ) {
			/* translators: 1: rule title, 2: end date and time */
			$lines[] = sprintf( __( 'Ended: %1$s (%2$s)', 'bogofy' ), $rule->title, $this->when( $rule->end_date ) ) . "\n" . $this->edit_link( $rule );
		}

		$body = __( 'These Bogofy rules started or ended on their schedule:', 'bogofy' ) . "\n\n"
			. implode( "\n\n", $lines ) . "\n\n"
			. __( 'You get this email because "Email me when scheduled rules start or end" is on in Bogofy settings.', 'bogofy' );

		/**
		 * Filters who gets the Bogofy schedule email.
		 *
		 * @since 2.3.0
		 *
		 * @param string|string[] $to Recipient(s). Defaults to the site admin email.
		 */
		$to = apply_filters( 'bogofy_schedule_email_recipients', get_option( 'admin_email' ) );

		wp_mail( $to, $subject, $body );
	}

	/**
	 * A store-time date as the site formats dates and times.
	 *
	 * @param string $date Store time, Y-m-d H:i:s.
	 *
	 * @return string
	 */
	private function when( $date ) {
		$format = trim( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ) );

		return date_i18n( $format, strtotime( $date . ' UTC' ) );
	}

	/**
	 * Link to edit a rule.
	 *
	 * @param Rule $rule Rule.
	 *
	 * @return string
	 */
	private function edit_link( Rule $rule ) {
		return admin_url( 'admin.php?page=bogofy&tab=rules&action=edit&rule_id=' . (int) $rule->id );
	}
}
