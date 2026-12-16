<?php
/**
 * Marks BOGO lines on orders: the gift label for customers, the rule for admins.
 *
 * @package Bogofy\Orders
 */

namespace Bogofy\Orders;

use Bogofy\Admin\Settings;
use Bogofy\Models\RuleRepository;

/**
 * Class OrderDisplay
 *
 * @since 2.3.0
 */
class OrderDisplay {

	/**
	 * Rule repository.
	 *
	 * @var RuleRepository
	 */
	private $rules;

	/**
	 * Constructor.
	 *
	 * @param RuleRepository $rules Rule repository.
	 */
	public function __construct( RuleRepository $rules ) {
		$this->rules = $rules;
	}

	/**
	 * Add the free item label to a gift line's displayed meta.
	 *
	 * WooCommerce prints this meta in order emails, the My Account order view
	 * and the admin order screen. Hooked to `woocommerce_order_item_get_formatted_meta_data`.
	 *
	 * @param array                  $formatted_meta Displayed meta, keyed by meta ID.
	 * @param \WC_Order_Item_Product $item           Order line item.
	 *
	 * @return array
	 */
	public function add_gift_label( $formatted_meta, $item ) {
		if ( ! $this->is_gift( $item ) ) {
			return $formatted_meta;
		}

		$label = (string) Settings::get( 'free_item_label' );

		// Like WooCommerce's own meta, plain text here: it is escaped where it is
		// printed, and HTML entities would show up in plain-text emails.
		$formatted_meta['bogo_gift'] = (object) array(
			'key'           => OrderTracker::GIFT_ITEM_META,
			'value'         => $label,
			'display_key'   => __( 'Gift', 'bogofy' ),
			'display_value' => $label,
		);

		return $formatted_meta;
	}

	/**
	 * Name the rule that granted or discounted a line on the admin order screen.
	 *
	 * Hooked to `woocommerce_after_order_itemmeta`.
	 *
	 * @param int                    $item_id Order item ID.
	 * @param \WC_Order_Item_Product $item    Order line item.
	 *
	 * @return void
	 */
	public function render_admin_rule( $item_id, $item ) {
		$rule_id = is_object( $item ) && method_exists( $item, 'get_meta' ) ? (int) $item->get_meta( OrderTracker::RULE_ITEM_META ) : 0;
		if ( ! $rule_id ) {
			return;
		}

		$rule = $this->rules->get( $rule_id );

		if ( $rule ) {
			$name = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'admin.php?page=bogofy&tab=rules&action=edit&rule_id=' . $rule_id ) ),
				esc_html( $rule->title )
			);
		} else {
			/* translators: %d: rule ID */
			$name = esc_html( sprintf( __( 'Rule #%d (deleted)', 'bogofy' ), $rule_id ) );
		}

		printf(
			'<div class="bogo-order-item-rule">%1$s %2$s</div>',
			esc_html__( 'Bogofy rule:', 'bogofy' ),
			$name // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		);
	}

	/**
	 * Whether an order line is a free gift.
	 *
	 * Orders placed before gift lines were flagged have only the rule ID; a
	 * free line there is a gift, since a discounted paid line costs something.
	 *
	 * @param \WC_Order_Item_Product $item Order line item.
	 *
	 * @return bool
	 */
	private function is_gift( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) || ! $item->get_meta( OrderTracker::RULE_ITEM_META ) ) {
			return false;
		}

		if ( $item->get_meta( OrderTracker::GIFT_ITEM_META ) ) {
			return true;
		}

		return method_exists( $item, 'get_subtotal' ) && 0.0 === (float) $item->get_subtotal();
	}
}
