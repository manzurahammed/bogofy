<?php
/**
 * Rule priority and exclusive rules in a real cart.
 *
 * @package Bogofy\Tests\Integration\Cart
 */

namespace Bogofy\Tests\Integration\Cart;

use Bogofy\Models\Rule;
use Bogofy\Tests\Integration\IntegrationTestCase;

/**
 * Class PriorityTest
 */
class PriorityTest extends IntegrationTestCase {

	/**
	 * Without the exclusive flag, offers on the same product stack.
	 */
	public function test_offers_stack_without_the_exclusive_flag() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
				'priority'        => 1,
			)
		);
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
				'priority'         => 2,
			)
		);

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertSame(
			array(
				$shirt => 1,
				$cap   => 1,
			),
			$this->gifts()
		);
	}

	/**
	 * An exclusive rule that applies turns off the lower-priority ones.
	 */
	public function test_exclusive_rule_turns_off_lower_priority_offers() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
				'priority'        => 1,
				'exclusive'       => true,
			)
		);
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
				'priority'         => 2,
			)
		);

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertSame( array( $shirt => 1 ), $this->gifts() );
	}

	/**
	 * An exclusive rule whose gift is out of stock gives nothing, so it doesn't
	 * turn the other offers off.
	 */
	public function test_exclusive_rule_without_gift_stock_leaves_other_offers_on() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12, array( 'stock' => 0 ) );
		$belt  = $this->product( 25 );
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
				'priority'         => 1,
				'exclusive'        => true,
			)
		);
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $belt ),
				'priority'         => 2,
			)
		);

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertSame( array( $belt => 1 ), $this->gifts() );
	}

	/**
	 * Two discount rules on the same line: the higher priority one wins, they
	 * never both discount it.
	 */
	public function test_higher_priority_discount_claims_the_line() {
		$shirt = $this->product( 20 );
		$base  = array(
			'rule_type'       => Rule::TYPE_BUY_X_GET_X_DISCOUNTED,
			'buy_product_ids' => array( $shirt ),
			'buy_quantity'    => 2,
			'discount_type'   => Rule::DISCOUNT_PERCENTAGE,
		);
		$this->rule( $base + array( 'discount_value' => 50, 'priority' => 1 ) );
		$this->rule( $base + array( 'discount_value' => 25, 'priority' => 2 ) );

		$this->fill_cart( array( $shirt => 2 ) );

		$this->assertSame( 30.0, $this->cart_total() );
	}

	/**
	 * When an exclusive rule takes over and wants the last unit a lower rule's
	 * gift holds, the old gift makes way and the new one arrives.
	 */
	public function test_exclusive_rule_can_take_the_last_unit_from_a_suppressed_gift() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12, array( 'stock' => 1 ) );
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
				'buy_quantity'     => 2,
				'priority'         => 1,
				'exclusive'        => true,
			)
		);
		$lower = $this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
				'priority'         => 2,
			)
		);

		$this->fill_cart( array( $shirt => 1 ) );
		$this->assertSame( array( $cap => 1 ), $this->gifts(), 'The lower rule gives the only cap.' );
		$this->assertSame( $lower->id, (int) $this->gift_lines()[0]['_bogo_rule_id'] );

		// A quantity change in the cart, which syncs the gifts once.
		WC()->cart->set_quantity( $this->paid_lines( $shirt )[0]['key'], 2 );
		$this->recalculate();

		$this->assertSame( array( $cap => 1 ), $this->gifts(), 'The exclusive rule now gives the cap.' );
		$this->assertNotSame( $lower->id, (int) $this->gift_lines()[0]['_bogo_rule_id'] );
	}

	/**
	 * An exclusive discount rule whose lines a higher rule already discounts
	 * gives nothing, so it must not take other offers away.
	 */
	public function test_exclusive_discount_rule_with_every_line_claimed_leaves_other_offers_on() {
		$shirt  = $this->product( 20 );
		$hoodie = $this->product( 45 );
		$cap    = $this->product( 12 );
		$base   = array(
			'rule_type'       => Rule::TYPE_BUY_X_GET_X_DISCOUNTED,
			'buy_product_ids' => array( $shirt ),
			'buy_quantity'    => 2,
			'discount_type'   => Rule::DISCOUNT_PERCENTAGE,
		);
		$this->rule(
			$base + array(
				'discount_value' => 50,
				'priority'       => 1,
			)
		);
		$this->rule(
			$base + array(
				'discount_value' => 25,
				'priority'       => 2,
				'exclusive'      => true,
			)
		);
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $hoodie ),
				'free_product_ids' => array( $cap ),
				'priority'         => 3,
			)
		);

		$this->fill_cart(
			array(
				$shirt  => 2,
				$hoodie => 1,
			)
		);

		$this->assertSame( array( $cap => 1 ), $this->gifts() );
		$this->assertSame( 75.0, $this->cart_total() );
	}
}
