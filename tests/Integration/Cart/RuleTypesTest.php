<?php
/**
 * Each rule type in a real WooCommerce cart.
 *
 * @package Bogofy\Tests\Integration\Cart
 */

namespace Bogofy\Tests\Integration\Cart;

use Bogofy\Models\Rule;
use Bogofy\Tests\Integration\IntegrationTestCase;

/**
 * Class RuleTypesTest
 */
class RuleTypesTest extends IntegrationTestCase {

	/**
	 * Buy X, Get same free: one free copy per set, at no cost.
	 */
	public function test_buy_x_get_same_free() {
		$shirt = $this->product( 18 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
			)
		);

		$this->fill_cart( array( $shirt => 2 ) );

		$this->assertSame( array( $shirt => 2 ), $this->gifts() );
		$this->assertSame( 0.0, $this->sum( $this->gift_lines(), 'line_total' ) );
		$this->assertSame( 36.0, $this->cart_total() );
	}

	/**
	 * A cart short of a set gets nothing; reaching it adds the gift.
	 */
	public function test_gift_arrives_only_when_the_set_is_complete() {
		$shirt = $this->product( 18 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
				'buy_quantity'    => 2,
			)
		);

		$this->fill_cart( array( $shirt => 1 ) );
		$this->assertSame( array(), $this->gifts() );

		$this->fill_cart( array( $shirt => 1 ) );
		$this->assertSame( array( $shirt => 1 ), $this->gifts() );
		$this->assertSame( 36.0, $this->cart_total() );
	}

	/**
	 * Removing the product that earned the gift removes the gift.
	 */
	public function test_gift_leaves_with_the_product_that_earned_it() {
		$shirt = $this->product( 18 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
			)
		);

		$this->fill_cart( array( $shirt => 1 ) );
		$paid = $this->paid_lines( $shirt );
		WC()->cart->remove_cart_item( $paid[0]['key'] );
		$this->recalculate();

		$this->assertSame( array(), $this->gifts() );
		$this->assertSame( 0.0, $this->cart_total() );
	}

	/**
	 * Buy X, Get Y free: a different product is added free.
	 */
	public function test_buy_x_get_y_free() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12 );
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
			)
		);

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertSame( array( $cap => 1 ), $this->gifts() );
		$this->assertSame( 18.0, $this->cart_total() );
	}

	/**
	 * The maximum free quantity caps the gifts however many sets the cart has.
	 */
	public function test_max_free_quantity_caps_gifts() {
		$shirt = $this->product( 18 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
				'max_free_qty'    => 2,
			)
		);

		$this->fill_cart( array( $shirt => 5 ) );

		$this->assertSame( array( $shirt => 2 ), $this->gifts() );
	}

	/**
	 * Buy from Category, Get free: any product in the category counts.
	 */
	public function test_buy_from_category_get_free() {
		$hats  = $this->category( 'Hats' );
		$cap   = $this->product( 12, array( 'category_ids' => array( $hats ) ) );
		$other = $this->product( 30 );
		$gift  = $this->product( 5 );
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_CAT_GET_FREE,
				'apply_to'         => Rule::APPLY_SPECIFIC_CATEGORIES,
				'category_ids'     => array( $hats ),
				'free_product_ids' => array( $gift ),
			)
		);

		$this->fill_cart( array( $other => 1 ) );
		$this->assertSame( array(), $this->gifts() );

		$this->fill_cart( array( $cap => 1 ) );
		$this->assertSame( array( $gift => 1 ), $this->gifts() );
		$this->assertSame( 42.0, $this->cart_total() );
	}

	/**
	 * Buy X, Get X discounted: of each set of buy_quantity units, the cheapest
	 * free_quantity get the discount (the set includes them).
	 */
	public function test_buy_x_get_x_discounted_by_percentage() {
		$shirt = $this->product( 20 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X_DISCOUNTED,
				'buy_product_ids' => array( $shirt ),
				'buy_quantity'    => 2,
				'discount_type'   => Rule::DISCOUNT_PERCENTAGE,
				'discount_value'  => 50,
			)
		);

		$this->fill_cart( array( $shirt => 2 ) );

		$this->assertSame( array(), $this->gifts(), 'A discount rule adds no gift lines.' );
		$this->assertSame( 30.0, $this->cart_total() );
	}

	/**
	 * A fixed discount takes that amount off each rewarded unit.
	 */
	public function test_buy_x_get_x_discounted_by_fixed_amount() {
		$shirt = $this->product( 20 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X_DISCOUNTED,
				'buy_product_ids' => array( $shirt ),
				'buy_quantity'    => 2,
				'discount_type'   => Rule::DISCOUNT_FIXED,
				'discount_value'  => 5,
			)
		);

		$this->fill_cart( array( $shirt => 2 ) );

		$this->assertSame( 35.0, $this->cart_total() );
	}

	/**
	 * A fixed discount never takes a unit below zero.
	 */
	public function test_fixed_discount_stops_at_zero() {
		$pin = $this->product( 3 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X_DISCOUNTED,
				'buy_product_ids' => array( $pin ),
				'buy_quantity'    => 2,
				'discount_type'   => Rule::DISCOUNT_FIXED,
				'discount_value'  => 5,
			)
		);

		$this->fill_cart( array( $pin => 2 ) );

		$this->assertSame( 3.0, $this->cart_total() );
	}

	/**
	 * Quantity tiers: the highest tier reached applies, once.
	 */
	public function test_quantity_tiers_apply_the_highest_tier_reached() {
		$shirt = $this->product( 10 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X_DISCOUNTED,
				'buy_product_ids' => array( $shirt ),
				'buy_quantity'    => 2,
				'free_quantity'   => 1,
				'discount_type'   => Rule::DISCOUNT_PERCENTAGE,
				'discount_value'  => 100,
				'tiers'           => array(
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
		);

		$this->fill_cart( array( $shirt => 1 ) );
		$this->assertSame( 10.0, $this->cart_total(), 'Below the first tier nothing is free.' );

		$this->fill_cart( array( $shirt => 2 ) );
		$this->assertSame( 20.0, $this->cart_total(), '3 items reach the first tier: 1 free.' );

		$this->fill_cart( array( $shirt => 3 ) );
		$this->assertSame( 30.0, $this->cart_total(), '6 items reach the second tier: 3 free, once.' );
	}

	/**
	 * Mix & match: any N of the listed products, the cheapest free.
	 */
	public function test_mix_and_match_makes_the_cheapest_free() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12 );
		$belt  = $this->product( 25 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_MIX_MATCH,
				'buy_product_ids' => array( $shirt, $cap, $belt ),
				'buy_quantity'    => 3,
				'free_quantity'   => 1,
			)
		);

		$this->fill_cart( array( $shirt => 1, $cap => 1 ) );
		$this->assertSame( 30.0, $this->cart_total(), 'Two of three: nothing free.' );

		$this->fill_cart( array( $belt => 1 ) );
		$this->assertSame( 43.0, $this->cart_total(), 'The 12.00 cap is free.' );
	}

	/**
	 * Spend X, Get a gift: added at the threshold, removed below it.
	 */
	public function test_spend_x_get_a_gift() {
		$hoodie = $this->product( 45 );
		$gift   = $this->product( 8 );
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_SPEND_GET_GIFT,
				'apply_to'         => Rule::APPLY_ALL_PRODUCTS,
				'free_product_ids' => array( $gift ),
				'conditions'       => array( 'min_subtotal' => 50 ),
			)
		);

		$this->fill_cart( array( $hoodie => 1 ) );
		$this->assertSame( array(), $this->gifts(), '45.00 is below the 50.00 threshold.' );

		$this->fill_cart( array( $hoodie => 1 ) );
		$this->assertSame( array( $gift => 1 ), $this->gifts(), 'One gift, however far past the threshold.' );
		$this->assertSame( 90.0, $this->cart_total() );

		$line = $this->paid_lines( $hoodie )[0];
		WC()->cart->set_quantity( $line['key'], 1 );
		$this->recalculate();
		$this->assertSame( array(), $this->gifts(), 'Dropping below the threshold removes the gift.' );
	}

	/**
	 * Excluded products neither earn nor become gifts.
	 */
	public function test_excluded_products_do_not_count() {
		$shirt    = $this->product( 18 );
		$excluded = $this->product( 18 );
		$this->rule(
			array(
				'rule_type'  => Rule::TYPE_BUY_X_GET_X,
				'apply_to'   => Rule::APPLY_ALL_PRODUCTS,
				'conditions' => array( 'excluded_product_ids' => array( $excluded ) ),
			)
		);

		$this->fill_cart( array( $excluded => 1 ) );
		$this->assertSame( array(), $this->gifts() );

		$this->fill_cart( array( $shirt => 1 ) );
		$this->assertSame( array( $shirt => 1 ), $this->gifts() );
	}

	/**
	 * A gift with no stock is not added, and the paid product keeps its price.
	 */
	public function test_out_of_stock_gift_is_not_added() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12, array( 'stock' => 0 ) );
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
			)
		);

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertSame( array(), $this->gifts() );
		$this->assertSame( 18.0, $this->cart_total() );
	}

	/**
	 * With the plugin turned off, no offer applies.
	 */
	public function test_nothing_applies_when_the_plugin_is_off() {
		$shirt = $this->product( 18 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
			)
		);
		$this->settings( array( 'enabled' => false ) );

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertSame( array(), $this->gifts() );
	}

	/**
	 * Rules outside their dates, or inactive, don't apply.
	 */
	public function test_rules_outside_their_dates_or_inactive_do_not_apply() {
		$shirt = $this->product( 18 );
		$base  = array(
			'rule_type'       => Rule::TYPE_BUY_X_GET_X,
			'buy_product_ids' => array( $shirt ),
		);
		$this->rule( $base + array( 'end_date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		$this->rule( $base + array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
		$this->rule( $base + array( 'status' => Rule::STATUS_INACTIVE ) );

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertSame( array(), $this->gifts() );
	}
}
