<?php
/**
 * RuleStatsRepository tests.
 *
 * @package Bogofy\Tests\Unit\Models
 */

namespace Bogofy\Tests\Unit\Models;

use Bogofy\Models\RuleStatsRepository;
use PHPUnit\Framework\TestCase;

/**
 * Class RuleStatsRepositoryTest
 */
class RuleStatsRepositoryTest extends TestCase {

	/**
	 * Every day of the range is present, zero where there was no row.
	 */
	public function test_fill_days_includes_every_day() {
		$series = RuleStatsRepository::fill_days(
			array(
				array(
					'stat_date' => '2026-12-09',
					'orders'    => '3',
					'revenue'   => '45.50',
				),
				(object) array(
					'stat_date' => '2026-12-11',
					'orders'    => '1',
					'revenue'   => '10',
				),
			),
			'2026-12-08',
			4
		);

		$this->assertSame(
			array(
				array(
					'date'    => '2026-12-08',
					'orders'  => 0,
					'revenue' => 0.0,
				),
				array(
					'date'    => '2026-12-09',
					'orders'  => 3,
					'revenue' => 45.5,
				),
				array(
					'date'    => '2026-12-10',
					'orders'  => 0,
					'revenue' => 0.0,
				),
				array(
					'date'    => '2026-12-11',
					'orders'  => 1,
					'revenue' => 10.0,
				),
			),
			$series
		);
	}

	/**
	 * Day arithmetic crosses month and year ends and ignores DST.
	 */
	public function test_add_days() {
		$this->assertSame( '2027-01-01', RuleStatsRepository::add_days( '2026-12-31', 1 ) );
		$this->assertSame( '2026-12-02', RuleStatsRepository::add_days( '2026-12-31', -29 ) );
		$this->assertSame( '2026-03-30', RuleStatsRepository::add_days( '2026-03-28', 2 ) );
	}
}
