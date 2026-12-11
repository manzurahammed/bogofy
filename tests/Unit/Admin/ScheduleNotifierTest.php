<?php
/**
 * ScheduleNotifier tests.
 *
 * @package Bogofy\Tests\Unit\Admin
 */

namespace Bogofy\Tests\Unit\Admin;

use Bogofy\Admin\ScheduleNotifier;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Class ScheduleNotifierTest
 */
class ScheduleNotifierTest extends TestCase {

	/**
	 * Options as stored during the test.
	 *
	 * @var array
	 */
	private $options = array();

	/**
	 * Emails sent: [to, subject, body].
	 *
	 * @var array
	 */
	private $mails = array();

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		bogo_tests_setup();

		$this->options = array(
			'bogo_settings' => array( 'notify_schedule_emails' => true ),
			'admin_email'   => 'owner@shop.test',
			'blogname'      => 'Test Shop',
		);
		$this->mails   = array();

		Functions\when( 'get_option' )->alias(
			function ( $name, $default_value = false ) {
				return $this->options[ $name ] ?? $default_value;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'wp_mail' )->alias(
			function ( $to, $subject, $body ) {
				$this->mails[] = array( $to, $subject, $body );
				return true;
			}
		);
		Functions\when( 'admin_url' )->alias(
			static function ( $path = '' ) {
				return 'https://shop.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'wp_specialchars_decode' )->returnArg();
		Functions\when( 'date_i18n' )->alias(
			static function ( $format, $timestamp ) {
				return gmdate( 'Y-m-d H:i', $timestamp );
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
	 * A rule with a schedule.
	 *
	 * @param int         $id     Rule ID.
	 * @param string|null $start  Start (store time).
	 * @param string|null $end    End (store time).
	 * @param string      $status Status.
	 *
	 * @return Rule
	 */
	private function rule( $id, $start, $end, $status = Rule::STATUS_ACTIVE ) {
		$rule             = new Rule();
		$rule->id         = $id;
		$rule->title      = "Promo $id";
		$rule->status     = $status;
		$rule->start_date = $start;
		$rule->end_date   = $end;

		return $rule;
	}

	/**
	 * A notifier over the given rules.
	 *
	 * @param Rule[] $rules Rules.
	 *
	 * @return ScheduleNotifier
	 */
	private function notifier( array $rules ) {
		$repository = $this->createMock( RuleRepository::class );
		$repository->method( 'get_all' )->willReturn( $rules );

		return new ScheduleNotifier( $repository );
	}

	/**
	 * Starts and ends in (since, now] are found; boundaries, inactive rules and other times aren't.
	 */
	public function test_transitions_in_the_window() {
		$since = '2026-12-11 09:00:00';
		$now   = '2026-12-11 10:00:00';

		$found = ScheduleNotifier::transitions(
			array(
				$this->rule( 1, '2026-12-11 09:30:00', null ),
				$this->rule( 2, null, '2026-12-11 10:00:00' ),
				$this->rule( 3, '2026-12-11 09:00:00', null ),
				$this->rule( 4, '2026-12-11 10:00:01', null ),
				$this->rule( 5, '2026-12-11 09:15:00', '2026-12-11 09:45:00' ),
				$this->rule( 6, '2026-12-11 09:30:00', null, Rule::STATUS_INACTIVE ),
				$this->rule( 7, null, null ),
			),
			$since,
			$now
		);

		$this->assertSame( array( 1, 5 ), array_map( 'intval', array_column( array_map( 'get_object_vars', $found['started'] ), 'id' ) ) );
		$this->assertSame( array( 2, 5 ), array_map( 'intval', array_column( array_map( 'get_object_vars', $found['ended'] ), 'id' ) ) );
	}

	/**
	 * The first run only records the time; nothing in the past is emailed.
	 */
	public function test_first_run_sends_nothing() {
		Functions\when( 'current_time' )->justReturn( '2026-12-11 10:00:00' );

		$this->notifier( array( $this->rule( 1, '2026-12-01 00:00:00', null ) ) )->check();

		$this->assertSame( array(), $this->mails );
		$this->assertSame( '2026-12-11 10:00:00', $this->options[ ScheduleNotifier::LAST_CHECK_OPTION ] );
	}

	/**
	 * One email lists every start and end since the last check, then the window moves on.
	 */
	public function test_sends_one_summary_and_only_once() {
		$this->options[ ScheduleNotifier::LAST_CHECK_OPTION ] = '2026-12-11 09:00:00';
		Functions\when( 'current_time' )->justReturn( '2026-12-11 10:00:00' );

		$notifier = $this->notifier(
			array(
				$this->rule( 1, '2026-12-11 09:30:00', null ),
				$this->rule( 2, null, '2026-12-11 09:59:00' ),
			)
		);
		$notifier->check();
		$notifier->check();

		$this->assertCount( 1, $this->mails );
		list( $to, $subject, $body ) = $this->mails[0];
		$this->assertSame( 'owner@shop.test', $to );
		$this->assertStringContainsString( '1 started, 1 ended', $subject );
		$this->assertStringContainsString( 'Started: Promo 1', $body );
		$this->assertStringContainsString( 'Ended: Promo 2', $body );
		$this->assertStringContainsString( 'page=bogofy&tab=rules&action=edit&rule_id=1', $body );
		$this->assertSame( '2026-12-11 10:00:00', $this->options[ ScheduleNotifier::LAST_CHECK_OPTION ] );
	}

	/**
	 * With the setting off nothing is sent, but the window still moves on.
	 */
	public function test_setting_off_sends_nothing_but_advances() {
		$this->options['bogo_settings']                       = array( 'notify_schedule_emails' => false );
		$this->options[ ScheduleNotifier::LAST_CHECK_OPTION ] = '2026-12-11 09:00:00';
		Functions\when( 'current_time' )->justReturn( '2026-12-11 10:00:00' );

		$this->notifier( array( $this->rule( 1, '2026-12-11 09:30:00', null ) ) )->check();

		$this->assertSame( array(), $this->mails );
		$this->assertSame( '2026-12-11 10:00:00', $this->options[ ScheduleNotifier::LAST_CHECK_OPTION ] );
	}

	/**
	 * No email when nothing started or ended.
	 */
	public function test_quiet_hour_sends_nothing() {
		$this->options[ ScheduleNotifier::LAST_CHECK_OPTION ] = '2026-12-11 09:00:00';
		Functions\when( 'current_time' )->justReturn( '2026-12-11 10:00:00' );

		$this->notifier( array( $this->rule( 1, '2026-12-20 00:00:00', null ) ) )->check();

		$this->assertSame( array(), $this->mails );
	}
}
