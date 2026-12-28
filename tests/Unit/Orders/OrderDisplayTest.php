<?php
/**
 * OrderDisplay tests.
 *
 * @package Bogofy\Tests\Unit\Orders
 */

namespace Bogofy\Tests\Unit\Orders;

use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Bogofy\Orders\OrderDisplay;
use Bogofy\Orders\OrderTracker;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Class OrderDisplayTest
 */
class OrderDisplayTest extends TestCase {

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		bogo_tests_setup();
		Functions\when( 'get_option' )->justReturn( array( 'free_item_label' => 'FREE gift' ) );
		Functions\when( 'admin_url' )->alias(
			function ( $path ) {
				return 'https://shop.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'esc_url' )->returnArg();
	}

	/**
	 * Tear down test fixtures.
	 */
	protected function tearDown(): void {
		bogo_tests_teardown();
		parent::tearDown();
	}

	/**
	 * An order line with the given meta and subtotal.
	 *
	 * @param array $meta     Item meta.
	 * @param float $subtotal Line subtotal.
	 *
	 * @return object
	 */
	private function item( array $meta, $subtotal = 0.0 ) {
		return new class( $meta, $subtotal ) {
			private $meta;
			private $subtotal;

			public function __construct( $meta, $subtotal ) {
				$this->meta     = $meta;
				$this->subtotal = $subtotal;
			}

			public function get_meta( $key ) {
				return $this->meta[ $key ] ?? '';
			}

			public function get_subtotal() {
				return $this->subtotal;
			}
		};
	}

	/**
	 * A repository that knows one rule, ID 7.
	 *
	 * @return RuleRepository
	 */
	private function repository() {
		$rule        = new Rule();
		$rule->id    = 7;
		$rule->title = 'Summer <gift>';

		$repository = $this->createMock( RuleRepository::class );
		$repository->method( 'get' )->willReturnCallback(
			static function ( $id ) use ( $rule ) {
				return 7 === (int) $id ? $rule : null;
			}
		);

		return $repository;
	}

	/**
	 * A gift line gets the free item label in emails and the customer's order view.
	 */
	public function test_gift_line_gets_the_free_item_label() {
		$display = new OrderDisplay( $this->repository() );
		$item    = $this->item(
			array(
				OrderTracker::RULE_ITEM_META => 7,
				OrderTracker::GIFT_ITEM_META => 1,
			)
		);

		$meta = $display->add_gift_label( array( 'existing' => (object) array( 'key' => 'Size' ) ), $item );

		$this->assertCount( 2, $meta );
		$label = end( $meta );
		$this->assertSame( 'Gift', $label->display_key );
		$this->assertSame( 'FREE gift', $label->display_value );
	}

	/**
	 * Orders placed before gift lines were flagged: a free rule line is a gift.
	 */
	public function test_older_free_rule_line_counts_as_a_gift() {
		$display = new OrderDisplay( $this->repository() );

		$meta = $display->add_gift_label( array(), $this->item( array( OrderTracker::RULE_ITEM_META => 7 ), 0.0 ) );

		$this->assertCount( 1, $meta );
	}

	/**
	 * Discounted paid lines and ordinary lines get no gift label.
	 */
	public function test_paid_lines_get_no_label() {
		$display = new OrderDisplay( $this->repository() );

		$this->assertSame( array(), $display->add_gift_label( array(), $this->item( array( OrderTracker::RULE_ITEM_META => 7 ), 22.5 ) ) );
		$this->assertSame( array(), $display->add_gift_label( array(), $this->item( array(), 0.0 ) ) );
	}

	/**
	 * The admin order screen names the rule that granted the line, linked to it.
	 */
	public function test_admin_line_names_the_rule() {
		$display = new OrderDisplay( $this->repository() );

		ob_start();
		$display->render_admin_rule( 12, $this->item( array( OrderTracker::RULE_ITEM_META => 7 ), 22.5 ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'admin.php?page=bogofy&tab=rules&action=edit&rule_id=7', $html );
		$this->assertStringContainsString( 'Summer &lt;gift&gt;', $html );
		$this->assertStringContainsString( 'bogo-order-item-rule', $html );
	}

	/**
	 * A deleted rule is still identified by its ID.
	 */
	public function test_admin_line_for_a_deleted_rule() {
		$display = new OrderDisplay( $this->repository() );

		ob_start();
		$display->render_admin_rule( 12, $this->item( array( OrderTracker::RULE_ITEM_META => 9 ) ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( '#9', $html );
		$this->assertStringNotContainsString( '<a ', $html );
	}

	/**
	 * Lines no rule touched print nothing in the admin.
	 */
	public function test_admin_ignores_ordinary_lines() {
		$display = new OrderDisplay( $this->repository() );

		ob_start();
		$display->render_admin_rule( 12, $this->item( array() ) );

		$this->assertSame( '', ob_get_clean() );
	}
}
