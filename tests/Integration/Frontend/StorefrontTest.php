<?php
/**
 * Cart nudges and the offers list against a real store.
 *
 * @package Bogofy\Tests\Integration\Frontend
 */

namespace Bogofy\Tests\Integration\Frontend;

use Bogofy\Cart\EligibilityChecker;
use Bogofy\Cart\FreeItemManager;
use Bogofy\Frontend\CartNudges;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Bogofy\Tests\Integration\IntegrationTestCase;

/**
 * Class StorefrontTest
 */
class StorefrontTest extends IntegrationTestCase {

	/**
	 * Nudge messages for the current cart.
	 *
	 * @return string[]
	 */
	private function nudges() {
		return ( new CartNudges( new RuleRepository(), new EligibilityChecker(), new FreeItemManager() ) )->get_messages();
	}

	/**
	 * A cart one item short of a set is told how many to add.
	 */
	public function test_nudge_says_how_many_more_items() {
		$shirt = $this->product( 18 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
				'buy_quantity'    => 2,
			)
		);
		$this->settings( array( 'show_cart_nudges' => true ) );

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertCount( 1, $this->nudges() );
		$this->assertStringContainsString( '1 more', $this->nudges()[0] );
	}

	/**
	 * A spend rule's nudge says how much more to spend.
	 */
	public function test_nudge_says_how_much_more_to_spend() {
		$hoodie = $this->product( 40 );
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_SPEND_GET_GIFT,
				'apply_to'         => Rule::APPLY_ALL_PRODUCTS,
				'free_product_ids' => array( $this->product( 8 ) ),
				'conditions'       => array( 'min_subtotal' => 50 ),
			)
		);
		$this->settings( array( 'show_cart_nudges' => true ) );

		$this->fill_cart( array( $hoodie => 1 ) );

		$this->assertCount( 1, $this->nudges() );
		$this->assertStringContainsString( '10.00', wp_strip_all_tags( html_entity_decode( $this->nudges()[0] ) ) );
	}

	/**
	 * Nudges never promise more free items than are in stock.
	 */
	public function test_nudge_promises_no_more_than_the_stock() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12, array( 'stock' => 0 ) );
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
				'buy_quantity'     => 2,
			)
		);
		$this->settings( array( 'show_cart_nudges' => true ) );

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertSame( array(), $this->nudges() );
	}

	/**
	 * With nudges turned off, there are none.
	 */
	public function test_no_nudges_when_turned_off() {
		$shirt = $this->product( 18 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
				'buy_quantity'    => 2,
			)
		);
		$this->settings( array( 'show_cart_nudges' => false ) );

		$this->fill_cart( array( $shirt => 1 ) );

		$this->assertSame( array(), $this->nudges() );
	}

	/**
	 * The offers shortcode lists offers running now, by their shopper message,
	 * not ended or inactive ones.
	 */
	public function test_offers_shortcode_lists_only_running_offers() {
		$shirt = $this->product( 18 );
		$this->rule(
			array(
				'message_template' => 'Running offer',
				'buy_product_ids' => array( $shirt ),
			)
		);
		$this->rule(
			array(
				'message_template' => 'Ended offer',
				'buy_product_ids' => array( $shirt ),
				'end_date'        => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
			)
		);
		$this->rule(
			array(
				'message_template' => 'Paused offer',
				'buy_product_ids' => array( $shirt ),
				'status'          => Rule::STATUS_INACTIVE,
			)
		);

		$html = do_shortcode( '[bogofy_offers]' );

		$this->assertStringContainsString( 'Running offer', $html );
		$this->assertStringNotContainsString( 'Ended offer', $html );
		$this->assertStringNotContainsString( 'Paused offer', $html );
	}

	/**
	 * The shortcode's limit caps how many offers are listed.
	 */
	public function test_offers_shortcode_limit() {
		$shirt = $this->product( 18 );
		foreach ( array( 'Offer A', 'Offer B', 'Offer C' ) as $title ) {
			$this->rule(
				array(
					'message_template' => $title,
					'buy_product_ids' => array( $shirt ),
				)
			);
		}

		$html = do_shortcode( '[bogofy_offers limit="2"]' );

		$this->assertSame( 2, substr_count( $html, 'bogo-offers__item' ) );
	}
}
