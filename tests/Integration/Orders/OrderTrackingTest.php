<?php
/**
 * Order stats from real checkouts and status changes.
 *
 * @package Bogofy\Tests\Integration\Orders
 */

namespace Bogofy\Tests\Integration\Orders;

use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Bogofy\Models\RuleStatsRepository;
use Bogofy\Orders\OrderTracker;
use Bogofy\Tests\Integration\IntegrationTestCase;

/**
 * Class OrderTrackingTest
 */
class OrderTrackingTest extends IntegrationTestCase {

	/**
	 * Today's orders and revenue across all rules.
	 *
	 * @return array{date:string,orders:int,revenue:float}
	 */
	private function today() {
		$daily = ( new RuleStatsRepository() )->get_daily( current_time( 'Y-m-d' ), 1 );

		return $daily[0];
	}

	/**
	 * Two rules in one cart.
	 *
	 * @return Rule[]
	 */
	private function two_offer_cart() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12 );
		$rules = array(
			$this->rule(
				array(
					'rule_type'       => Rule::TYPE_BUY_X_GET_X,
					'buy_product_ids' => array( $shirt ),
				)
			),
			$this->rule(
				array(
					'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
					'buy_product_ids'  => array( $shirt ),
					'free_product_ids' => array( $cap ),
				)
			),
		);

		$this->fill_cart( array( $shirt => 1 ) );

		return $rules;
	}

	/**
	 * The order storage under test matches BOGOFY_TEST_HPOS, so both really run.
	 */
	public function test_runs_on_the_requested_order_storage() {
		$this->assertSame(
			(bool) getenv( 'BOGOFY_TEST_HPOS' ),
			\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
		);
	}

	/**
	 * The gift line is stamped with its rule, base price and gift flag.
	 */
	public function test_gift_lines_carry_their_rule_into_the_order() {
		$rules = $this->two_offer_cart();
		$order = $this->checkout();

		$gifts = array_filter(
			$order->get_items(),
			static function ( $item ) {
				return (bool) $item->get_meta( OrderTracker::GIFT_ITEM_META );
			}
		);

		$this->assertCount( 2, $gifts );
		$rule_ids = array_map(
			static function ( $item ) {
				return (int) $item->get_meta( OrderTracker::RULE_ITEM_META );
			},
			array_values( $gifts )
		);
		sort( $rule_ids );
		$this->assertSame( array( $rules[0]->id, $rules[1]->id ), $rule_ids );
		$this->assertSame( 18.0, (float) $order->get_total() );
	}

	/**
	 * Completing the order credits each rule, and counts the order once in the day.
	 */
	public function test_completed_order_is_counted_once_however_many_rules() {
		$rules = $this->two_offer_cart();
		$order = $this->checkout();

		$order->update_status( 'completed' );
		wp_cache_flush();

		$repository = new RuleRepository();
		$this->assertSame( 1, (int) $repository->get( $rules[0]->id )->orders_count );
		$this->assertSame( 18.0, (float) $repository->get( $rules[0]->id )->revenue_total );
		$this->assertSame( 1, (int) $repository->get( $rules[1]->id )->orders_count );
		$this->assertSame( 12.0, (float) $repository->get( $rules[1]->id )->revenue_total );

		$this->assertSame( 1, (int) $this->today()['orders'] );
		$this->assertSame( 30.0, (float) $this->today()['revenue'] );
		$this->assertSame( 1, OrderTracker::count_recorded_orders() );
	}

	/**
	 * Completing twice doesn't count twice; leaving completed takes it back off.
	 */
	public function test_order_leaving_completed_is_rolled_back() {
		$rules = $this->two_offer_cart();
		$order = $this->checkout();

		$order->update_status( 'completed' );
		$order->update_status( 'processing' );
		$order->update_status( 'completed' );
		$order->update_status( 'refunded' );
		wp_cache_flush();

		$this->assertSame( 0, (int) ( new RuleRepository() )->get( $rules[0]->id )->orders_count );
		$this->assertSame( 0, (int) $this->today()['orders'] );
		$this->assertSame( 0.0, (float) $this->today()['revenue'] );
	}

	/**
	 * An order without an offer leaves the stats alone.
	 */
	public function test_order_without_an_offer_is_not_counted() {
		$this->fill_cart( array( $this->product( 30 ) => 1 ) );
		$this->checkout()->update_status( 'completed' );

		$this->assertSame( 0, (int) $this->today()['orders'] );
		$this->assertSame( 0, OrderTracker::count_recorded_orders() );
	}
}
