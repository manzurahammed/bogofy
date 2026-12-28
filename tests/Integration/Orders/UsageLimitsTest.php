<?php
/**
 * Usage limits across real orders.
 *
 * @package Bogofy\Tests\Integration\Orders
 */

namespace Bogofy\Tests\Integration\Orders;

use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Bogofy\Tests\Integration\IntegrationTestCase;
use WP_Error;

/**
 * Class UsageLimitsTest
 */
class UsageLimitsTest extends IntegrationTestCase {

	/**
	 * T-shirt.
	 *
	 * @var int
	 */
	private $shirt;

	/**
	 * Set up the product.
	 */
	public function set_up() {
		parent::set_up();
		$this->shirt = $this->product( 18 );
	}

	/**
	 * Buy 1 T-shirt, get 1 free, with extra properties.
	 *
	 * @param array $props Rule properties.
	 *
	 * @return Rule
	 */
	private function offer( array $props ) {
		return $this->rule(
			$props + array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $this->shirt ),
			)
		);
	}

	/**
	 * Place and complete an order for one T-shirt.
	 *
	 * @param int $customer_id Logged-in customer, or 0 for a guest.
	 *
	 * @return void
	 */
	private function complete_order( $customer_id = 0 ) {
		$this->fill_cart( array( $this->shirt => 1 ) );
		$this->assertSame( array( $this->shirt => 1 ), $this->gifts(), 'The offer should apply to this order.' );
		$this->checkout( $customer_id )->update_status( 'completed' );
		WC()->cart->empty_cart();
		$this->new_request();
	}

	/**
	 * Checkout validation errors, as classic checkout collects them.
	 *
	 * @return WP_Error
	 */
	private function checkout_errors() {
		$errors = new WP_Error();
		do_action( 'woocommerce_after_checkout_validation', array(), $errors );

		return $errors;
	}

	/**
	 * Once the total limit is used, the offer stops applying.
	 */
	public function test_total_usage_limit_stops_the_offer() {
		$this->offer( array( 'usage_limit' => 1 ) );

		$this->complete_order();

		$this->fill_cart( array( $this->shirt => 1 ) );
		$this->assertSame( array(), $this->gifts() );
		$this->assertSame( 18.0, $this->cart_total() );
	}

	/**
	 * The per-customer limit stops that customer only.
	 */
	public function test_per_customer_limit_stops_only_that_customer() {
		$this->offer( array( 'usage_limit_per_customer' => 1 ) );

		$first = $this->log_in_customer();
		$this->complete_order( $first );

		$this->fill_cart( array( $this->shirt => 1 ) );
		$this->assertSame( array(), $this->gifts(), 'The same customer has used their one go.' );
		WC()->cart->empty_cart();
		$this->new_request();

		$this->log_in_customer();
		$this->fill_cart( array( $this->shirt => 1 ) );
		$this->assertSame( array( $this->shirt => 1 ), $this->gifts(), 'Another customer still gets it.' );
	}

	/**
	 * A limit reached while the shopper is checking out stops checkout with an
	 * error, instead of quietly charging full price.
	 */
	public function test_limit_reached_during_checkout_stops_checkout() {
		$rule = $this->offer( array( 'usage_limit' => 1 ) );

		$this->fill_cart( array( $this->shirt => 1 ) );
		$this->assertSame( array( $this->shirt => 1 ), $this->gifts() );

		// Another shopper's order uses the last go.
		( new RuleRepository() )->add_order_stats( $rule->id, 18 );
		$this->new_request();

		$this->recalculate();
		$errors = $this->checkout_errors();

		$this->assertSame( array(), $this->gifts() );
		$this->assertContains( 'bogofy_usage_limit', $errors->get_error_codes() );

		// The shopper places the order again, on a new page load, at full price.
		$this->new_request();
		$this->recalculate();

		$this->assertSame( array(), $this->checkout_errors()->get_error_codes(), 'Placing the order again goes through.' );
		$this->assertSame( 18.0, (float) $this->checkout()->get_total() );
	}
}
