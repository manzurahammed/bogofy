<?php
/**
 * Tracks BOGO rule usage on orders.
 *
 * @package Bogofy\Orders
 */

namespace Bogofy\Orders;

use Bogofy\Cart\CartHandler;
use Bogofy\Models\RuleRepository;
use Bogofy\Models\RuleStatsRepository;

/**
 * Class OrderTracker
 */
class OrderTracker {

	/**
	 * Order-item meta key holding the owning rule ID.
	 *
	 * @var string
	 */
	const RULE_ITEM_META = CartHandler::BOGO_RULE_KEY;

	/**
	 * Order-item meta key holding the unit base (regular) price of the item.
	 *
	 * @var string
	 */
	const BASE_ITEM_META = '_bogo_base_price';

	/**
	 * Order-item meta key holding the gift product the shopper chose.
	 *
	 * @since 2.2.0
	 *
	 * @var string
	 */
	const GIFT_CHOICE_ITEM_META = CartHandler::BOGO_GIFT_CHOICE_KEY;

	/**
	 * Order-item meta flag marking a free gift line, as opposed to a discounted paid line.
	 *
	 * @since 2.3.0
	 *
	 * @var string
	 */
	const GIFT_ITEM_META = '_bogo_gift';

	/**
	 * Order meta marking that stats have been recorded for the order: the
	 * store-local day (Y-m-d) they were added to, or `1` for orders recorded
	 * before daily stats existed.
	 *
	 * @var string
	 */
	const RECORDED_META = '_bogo_stats_recorded';

	/**
	 * Rule repository.
	 *
	 * @var RuleRepository
	 */
	private $rules;

	/**
	 * Daily per-rule stats; none are kept without it.
	 *
	 * @var RuleStatsRepository|null
	 */
	private $daily;

	/**
	 * Constructor.
	 *
	 * @param RuleRepository           $rules Rule repository.
	 * @param RuleStatsRepository|null $daily Daily per-rule stats.
	 */
	public function __construct( RuleRepository $rules, ?RuleStatsRepository $daily = null ) {
		$this->rules = $rules;
		$this->daily = $daily;
	}

	/**
	 * Stamp the owning rule, base price, gift flag and chosen gift onto a BOGO order line item.
	 *
	 * @param \WC_Order_Item_Product $item          Order line item.
	 * @param string                 $cart_item_key Cart item key.
	 * @param array                  $values        Cart item data.
	 *
	 * @return void
	 */
	public function persist_line_meta( $item, $cart_item_key, $values ) {
		if ( empty( $values[ CartHandler::BOGO_RULE_KEY ] ) || empty( $values['data'] ) ) {
			return;
		}

		$product    = $values['data'];
		$base_price = (float) $product->get_regular_price();
		if ( $base_price <= 0 ) {
			$base_price = (float) $product->get_price();
		}

		$item->add_meta_data( self::RULE_ITEM_META, (int) $values[ CartHandler::BOGO_RULE_KEY ], true );
		$item->add_meta_data( self::BASE_ITEM_META, $base_price, true );

		if ( CartHandler::is_bogo_item( $values ) ) {
			$item->add_meta_data( self::GIFT_ITEM_META, 1, true );
		}

		if ( ! empty( $values[ CartHandler::BOGO_GIFT_CHOICE_KEY ] ) ) {
			$item->add_meta_data( self::GIFT_CHOICE_ITEM_META, (int) $values[ CartHandler::BOGO_GIFT_CHOICE_KEY ], true );
		}
	}

	/**
	 * Record or roll back rule stats as the order status changes.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $from     Previous status.
	 * @param string    $to       New status.
	 * @param \WC_Order $order    Order object.
	 *
	 * @return void
	 */
	public function on_status_changed( $order_id, $from, $to, $order ) {
		if ( 'completed' === $to ) {
			$this->record_order( $order );
		} elseif ( 'completed' === $from ) {
			$this->rollback_order( $order );
		}
	}

	/**
	 * Sum the base-price revenue each rule earned in an order, from its line items.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return array Map of rule_id => base-price revenue.
	 */
	public function revenue_by_rule( $order ) {
		$revenue = array();

		if ( ! $order instanceof \WC_Order ) {
			return $revenue;
		}

		foreach ( $order->get_items() as $item ) {
			$rule_id = (int) $item->get_meta( self::RULE_ITEM_META );
			if ( ! $rule_id ) {
				continue;
			}

			$base_price = (float) $item->get_meta( self::BASE_ITEM_META );
			$quantity   = (int) $item->get_quantity();

			if ( ! isset( $revenue[ $rule_id ] ) ) {
				$revenue[ $rule_id ] = 0.0;
			}
			$revenue[ $rule_id ] += $base_price * $quantity;
		}

		return $revenue;
	}

	/**
	 * Number of orders whose Bogofy stats are recorded, each counted once.
	 *
	 * The per-rule counters count an order once per rule it used; this counts
	 * the order itself. The marker is removed when an order is rolled back.
	 *
	 * @since 2.3.0
	 *
	 * @return int
	 */
	public static function count_recorded_orders() {
		$result = wc_get_orders(
			array(
				'limit'      => 1,
				'paginate'   => true,
				'return'     => 'ids',
				'status'     => 'any',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::RECORDED_META,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		return is_object( $result ) ? (int) $result->total : 0;
	}

	/**
	 * Fold an order's per-rule base-price revenue into each rule's running totals.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return void
	 */
	private function record_order( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// Avoid double counting if the completed hook fires more than once.
		if ( $order->get_meta( self::RECORDED_META ) ) {
			return;
		}

		$revenue = $this->revenue_by_rule( $order );
		if ( empty( $revenue ) ) {
			return;
		}

		// The store-local day the order counts towards; kept in the guard meta so
		// a later rollback comes off the same day.
		$day = current_time( 'Y-m-d' );

		foreach ( $revenue as $rule_id => $amount ) {
			$this->rules->add_order_stats( (int) $rule_id, (float) $amount );

			if ( $this->daily ) {
				$this->daily->add( (int) $rule_id, $day, (float) $amount );
			}
		}

		// The order once in the day's all-rules total, however many rules it used.
		if ( $this->daily ) {
			$this->daily->add( RuleStatsRepository::ALL_RULES, $day, (float) array_sum( $revenue ) );
		}

		$order->update_meta_data( self::RECORDED_META, $day );
		$order->save();
	}

	/**
	 * Subtract a previously-recorded order from each rule's running totals.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return void
	 */
	private function rollback_order( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// Only roll back what was actually recorded.
		if ( ! $order->get_meta( self::RECORDED_META ) ) {
			return;
		}

		$day = $this->recorded_day( $order );

		$revenue = $this->revenue_by_rule( $order );

		foreach ( $revenue as $rule_id => $amount ) {
			$this->rules->remove_order_stats( (int) $rule_id, (float) $amount );

			if ( $this->daily && $day ) {
				$this->daily->remove( (int) $rule_id, $day, (float) $amount );
			}
		}

		if ( $this->daily && $day && $revenue ) {
			$this->daily->remove( RuleStatsRepository::ALL_RULES, $day, (float) array_sum( $revenue ) );
		}

		$order->delete_meta_data( self::RECORDED_META );
		$order->save();
	}

	/**
	 * The store-local day an order's stats were added to.
	 *
	 * Orders recorded before daily stats stored `1` in the guard meta; for those
	 * the day is read from the order's completion, payment or creation date.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return string|null Y-m-d, or null when unknown.
	 */
	private function recorded_day( $order ) {
		$recorded = (string) $order->get_meta( self::RECORDED_META );

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $recorded ) ) {
			return $recorded;
		}

		foreach ( array( 'get_date_completed', 'get_date_paid', 'get_date_created' ) as $getter ) {
			$date = method_exists( $order, $getter ) ? $order->$getter() : null;

			if ( $date instanceof \WC_DateTime ) {
				return $date->date( 'Y-m-d' );
			}
		}

		return null;
	}
}
