<?php
/**
 * RuleTransfer tests.
 *
 * @package Bogofy\Tests\Unit\Admin
 */

namespace Bogofy\Tests\Unit\Admin;

use Bogofy\Admin\RuleTransfer;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Class RuleTransferTest
 */
class RuleTransferTest extends TestCase {

	/**
	 * Rules the repository was asked to create.
	 *
	 * @var Rule[]
	 */
	private $created = array();

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		bogo_tests_setup();

		$this->created = array();

		// Products 10, 11 and 50 and category 7 exist on this store.
		Functions\when( 'wc_get_product' )->alias(
			static function ( $id ) {
				return in_array( (int) $id, array( 10, 11, 50 ), true ) ? (object) array( 'id' => $id ) : false;
			}
		);
		Functions\when( 'term_exists' )->alias(
			static function ( $id, $taxonomy ) {
				return 7 === (int) $id && 'product_cat' === $taxonomy ? array( 'term_id' => '7' ) : null;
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
	 * A transfer whose repository records created rules and numbers them from 100.
	 *
	 * @return RuleTransfer
	 */
	private function transfer() {
		$repository = $this->createMock( RuleRepository::class );
		$repository->method( 'create' )->willReturnCallback(
			function ( Rule $rule ) {
				$this->created[] = $rule;

				return 99 + count( $this->created );
			}
		);

		return new RuleTransfer( $repository );
	}

	/**
	 * A valid rule as it appears in an export file.
	 *
	 * @param array $overrides Fields to change.
	 *
	 * @return array
	 */
	private function exported_rule( array $overrides = array() ) {
		return array_merge(
			array(
				'title'           => 'Buy 2 tees get 1',
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_quantity'    => 2,
				'free_quantity'   => 1,
				'discount_type'   => Rule::DISCOUNT_FREE,
				'discount_value'  => 100,
				'apply_to'        => Rule::APPLY_SPECIFIC_PRODUCTS,
				'buy_product_ids' => array( 10, 11 ),
				'priority'        => 5,
			),
			$overrides
		);
	}

	/**
	 * Export keeps the rule's settings and drops its ID, status, dates and stats.
	 */
	public function test_export_strips_store_specific_fields() {
		$rule                = Rule::from_request( $this->exported_rule( array( 'max_free_qty' => 3 ) ) );
		$rule->id            = 42;
		$rule->orders_count  = 9;
		$rule->revenue_total = 120.5;
		$rule->created_at    = '2026-01-01 00:00:00';

		$file = $this->transfer()->export( array( $rule ) );

		$this->assertSame( RuleTransfer::FORMAT, $file['format'] );
		$this->assertSame( RuleTransfer::FORMAT_VERSION, $file['version'] );
		$this->assertCount( 1, $file['rules'] );

		$exported = $file['rules'][0];
		foreach ( array( 'id', 'status', 'created_at', 'updated_at', 'orders_count', 'revenue' ) as $key ) {
			$this->assertArrayNotHasKey( $key, $exported, $key );
		}
		$this->assertSame( 'Buy 2 tees get 1', $exported['title'] );
		$this->assertSame( array( 10, 11 ), $exported['buy_product_ids'] );
		$this->assertSame( 3, $exported['max_free_qty'] );
	}

	/**
	 * An exported file imports back as equivalent, inactive rules.
	 */
	public function test_export_then_import_round_trips_as_inactive() {
		$rule     = Rule::from_request( $this->exported_rule() );
		$rule->id = 42;

		$transfer = $this->transfer();
		$result   = $transfer->import( $transfer->export( array( $rule ) ) );

		$this->assertSame( array(), $result['failed'] );
		$this->assertCount( 1, $result['imported'] );
		$this->assertSame( 100, $result['imported'][0]['id'] );

		$created = $this->created[0];
		$this->assertSame( Rule::STATUS_INACTIVE, $created->status );
		$this->assertSame( 0, $created->id );
		$this->assertSame( $rule->buy_product_ids, $created->buy_product_ids );
		$this->assertSame( $rule->priority, $created->priority );
	}

	/**
	 * Exclusivity, usage limits and tiers travel with the rule; usage so far does not.
	 */
	public function test_rule_settings_round_trip_without_usage() {
		$rule = Rule::from_request(
			$this->exported_rule(
				array(
					'rule_type'                => Rule::TYPE_BUY_X_GET_X,
					'exclusive'                => true,
					'usage_limit'              => 50,
					'usage_limit_per_customer' => 1,
					'tiers'                    => array(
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
			)
		);
		$rule->orders_count = 7;

		$transfer = $this->transfer();
		$file     = $transfer->export( array( $rule ) );

		$this->assertArrayNotHasKey( 'orders_count', $file['rules'][0] );

		$result = $transfer->import( $file );

		$this->assertSame( array(), $result['failed'] );
		$created = $this->created[0];
		$this->assertTrue( $created->exclusive );
		$this->assertSame( 50, $created->usage_limit );
		$this->assertSame( 1, $created->usage_limit_per_customer );
		$this->assertSame( $rule->tiers, $created->tiers );
		$this->assertSame( 0, (int) $created->orders_count );
	}

	/**
	 * Active status and IDs in the file are ignored.
	 */
	public function test_imported_rules_start_inactive_with_new_ids() {
		$this->transfer()->import(
			array(
				'format'  => RuleTransfer::FORMAT,
				'version' => 1,
				'rules'   => array(
					$this->exported_rule(
						array(
							'id'     => 7,
							'status' => Rule::STATUS_ACTIVE,
						)
					),
				),
			)
		);

		$this->assertSame( Rule::STATUS_INACTIVE, $this->created[0]->status );
		$this->assertSame( 0, $this->created[0]->id );
	}

	/**
	 * Every rule is validated; failures are reported per rule and the rest import.
	 */
	public function test_invalid_rules_are_reported_and_skipped() {
		$result = $this->transfer()->import(
			array(
				'format'  => RuleTransfer::FORMAT,
				'version' => 1,
				'rules'   => array(
					$this->exported_rule( array( 'title' => '' ) ),
					$this->exported_rule( array( 'title' => 'Fine' ) ),
					$this->exported_rule(
						array(
							'title'     => 'Bad type',
							'rule_type' => 'nonsense',
						)
					),
					'not a rule',
				),
			)
		);

		$this->assertCount( 1, $this->created );
		$this->assertSame( array( 1 ), array_column( $result['imported'], 'index' ) );
		$this->assertSame( array( 0, 2, 3 ), array_column( $result['failed'], 'index' ) );
		$this->assertSame( array( 'invalid_title', 'invalid_rule_type', 'invalid_rule' ), array_column( $result['failed'], 'code' ) );
		$this->assertSame( 'Bad type', $result['failed'][1]['title'] );
		$this->assertNotEmpty( $result['failed'][1]['message'] );
	}

	/**
	 * Product and category IDs missing on this store are flagged; the rule still imports.
	 */
	public function test_missing_products_and_categories_are_flagged() {
		$result = $this->transfer()->import(
			array(
				'format'  => RuleTransfer::FORMAT,
				'version' => 1,
				'rules'   => array(
					$this->exported_rule(
						array(
							'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
							'buy_product_ids'  => array( 10, 404 ),
							'free_product_ids' => array( 50, 405 ),
							'conditions'       => array(
								'excluded_product_ids'  => array( 406 ),
								'excluded_category_ids' => array( 7, 8 ),
							),
						)
					),
					$this->exported_rule(
						array(
							'title'        => 'By category',
							'rule_type'    => Rule::TYPE_BUY_CAT_GET_FREE,
							'apply_to'     => Rule::APPLY_SPECIFIC_CATEGORIES,
							'category_ids' => array( 9 ),
							'free_product_ids' => array( 50 ),
						)
					),
					$this->exported_rule( array( 'title' => 'All present' ) ),
				),
			)
		);

		$this->assertCount( 3, $result['imported'] );
		$this->assertSame( array( 404, 405, 406 ), $result['imported'][0]['missing_products'] );
		$this->assertSame( array( 8 ), $result['imported'][0]['missing_categories'] );
		$this->assertSame( array( 9 ), $result['imported'][1]['missing_categories'] );
		$this->assertSame( array(), $result['imported'][2]['missing_products'] );
		$this->assertSame( array(), $result['imported'][2]['missing_categories'] );
	}

	/**
	 * A file that isn't a Bogofy export is refused before anything is created.
	 */
	public function test_foreign_or_newer_files_are_refused() {
		$transfer = $this->transfer();

		$this->assertInstanceOf( \WP_Error::class, $transfer->import( array( 'rules' => array( $this->exported_rule() ) ) ) );
		$this->assertInstanceOf(
			\WP_Error::class,
			$transfer->import(
				array(
					'format'  => RuleTransfer::FORMAT,
					'version' => RuleTransfer::FORMAT_VERSION + 1,
					'rules'   => array( $this->exported_rule() ),
				)
			)
		);
		$this->assertInstanceOf(
			\WP_Error::class,
			$transfer->import(
				array(
					'format'  => RuleTransfer::FORMAT,
					'version' => 1,
					'rules'   => 'nope',
				)
			)
		);
		$this->assertInstanceOf(
			\WP_Error::class,
			$transfer->import(
				array(
					'format'  => RuleTransfer::FORMAT,
					'version' => 1,
					'rules'   => array_fill( 0, RuleTransfer::MAX_RULES + 1, $this->exported_rule() ),
				)
			)
		);
		$this->assertSame( array(), $this->created );
	}

	/**
	 * A rule the database refuses is reported as failed.
	 */
	public function test_database_failure_is_reported() {
		$repository = $this->createMock( RuleRepository::class );
		$repository->method( 'create' )->willReturn( false );

		$result = ( new RuleTransfer( $repository ) )->import(
			array(
				'format'  => RuleTransfer::FORMAT,
				'version' => 1,
				'rules'   => array( $this->exported_rule() ),
			)
		);

		$this->assertSame( array(), $result['imported'] );
		$this->assertSame( 'create_failed', $result['failed'][0]['code'] );
	}
}
