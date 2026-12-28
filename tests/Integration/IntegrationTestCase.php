<?php
/**
 * Base class for integration tests.
 *
 * @package Bogofy\Tests\Integration
 */

namespace Bogofy\Tests\Integration;

use Bogofy\Admin\Settings;
use Bogofy\Cart\CartHandler;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use WC_Coupon;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Real WordPress, WooCommerce and Bogofy, with helpers to build stores and carts.
 *
 * Each test runs in a database transaction that is rolled back afterwards, so
 * products, rules, coupons and orders don't leak between tests.
 */
abstract class IntegrationTestCase extends WP_UnitTestCase {

	/**
	 * Set up a guest with an empty cart, and the default settings.
	 */
	public function set_up() {
		parent::set_up();

		Settings::reset();

		// Every test starts as a new guest on a fresh page load.
		wp_set_current_user( 0 );
		$this->new_request();

		if ( ! WC()->cart ) {
			wc_load_cart();
		}

		WC()->customer = new \WC_Customer( 0, true );
		WC()->cart->empty_cart();
		WC()->cart->remove_coupons();
		wc_clear_notices();
	}

	/**
	 * Empty the cart so the next test starts clean.
	 */
	public function tear_down() {
		WC()->cart->empty_cart();
		WC()->cart->remove_coupons();
		wc_clear_notices();

		parent::tear_down();
	}

	/**
	 * Create a published simple product.
	 *
	 * @param float $price Regular price.
	 * @param array $args  Optional: name, category_ids, stock (int, managed), sale_price.
	 *
	 * @return int Product ID.
	 */
	protected function product( $price, array $args = array() ) {
		$product = new WC_Product_Simple();
		$product->set_name( $args['name'] ?? 'Product ' . wp_rand() );
		$product->set_regular_price( (string) $price );
		$product->set_status( 'publish' );

		if ( isset( $args['sale_price'] ) ) {
			$product->set_sale_price( (string) $args['sale_price'] );
		}

		if ( isset( $args['category_ids'] ) ) {
			$product->set_category_ids( $args['category_ids'] );
		}

		if ( isset( $args['stock'] ) ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (int) $args['stock'] );
		}

		return $product->save();
	}

	/**
	 * Create a product category.
	 *
	 * @param string $name Name.
	 *
	 * @return int Term ID.
	 */
	protected function category( $name ) {
		return (int) self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => $name,
			)
		);
	}

	/**
	 * Create an active rule.
	 *
	 * @param array $props Rule properties, by name.
	 *
	 * @return Rule The saved rule.
	 */
	protected function rule( array $props ) {
		$rule        = new Rule();
		$rule->title = 'Test rule ' . wp_rand();

		foreach ( $props as $key => $value ) {
			$rule->$key = $value;
		}

		$repository = new RuleRepository();
		$rule->id   = (int) $repository->create( $rule );

		$this->assertGreaterThan( 0, $rule->id, 'The rule was not saved.' );

		return $repository->get( $rule->id );
	}

	/**
	 * Create a coupon.
	 *
	 * @param string $type   Discount type: percent, fixed_product or fixed_cart.
	 * @param float  $amount Amount.
	 *
	 * @return string Coupon code.
	 */
	protected function coupon( $type, $amount ) {
		$code   = 'test' . wp_rand();
		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( $type );
		$coupon->set_amount( $amount );
		$coupon->save();

		return $code;
	}

	/**
	 * Change plugin settings.
	 *
	 * @param array $settings Settings to change.
	 *
	 * @return void
	 */
	protected function settings( array $settings ) {
		Settings::update( array_merge( Settings::get_all(), $settings ) );
	}

	/**
	 * Add products to the cart and calculate totals.
	 *
	 * @param array<int,int> $quantities Quantities by product ID.
	 * @param string[]       $coupons    Coupon codes to apply.
	 *
	 * @return void
	 */
	protected function fill_cart( array $quantities, array $coupons = array() ) {
		foreach ( $quantities as $product_id => $quantity ) {
			WC()->cart->add_to_cart( $product_id, $quantity );
		}

		foreach ( $coupons as $code ) {
			WC()->cart->apply_coupon( $code );
		}

		WC()->cart->calculate_totals();
	}

	/**
	 * Recalculate the cart after a change outside add_to_cart.
	 *
	 * @return void
	 */
	protected function recalculate() {
		WC()->cart->calculate_totals();
	}

	/**
	 * The paid (non-gift) lines for a product.
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return array[]
	 */
	protected function paid_lines( $product_id ) {
		return array_values(
			array_filter(
				WC()->cart->get_cart(),
				static function ( $line ) use ( $product_id ) {
					return (int) $line['product_id'] === (int) $product_id && ! CartHandler::is_bogo_item( $line );
				}
			)
		);
	}

	/**
	 * The gift lines in the cart.
	 *
	 * @return array[]
	 */
	protected function gift_lines() {
		return array_values( array_filter( WC()->cart->get_cart(), array( CartHandler::class, 'is_bogo_item' ) ) );
	}

	/**
	 * Gift quantities by product ID.
	 *
	 * @return array<int,int>
	 */
	protected function gifts() {
		$gifts = array();

		foreach ( $this->gift_lines() as $line ) {
			$gifts[ (int) $line['product_id'] ] = ( $gifts[ (int) $line['product_id'] ] ?? 0 ) + (int) $line['quantity'];
		}

		return $gifts;
	}

	/**
	 * Sum of a column over lines.
	 *
	 * @param array[] $lines Cart lines.
	 * @param string  $key   line_subtotal or line_total.
	 *
	 * @return float
	 */
	protected function sum( array $lines, $key ) {
		return round( array_sum( array_column( $lines, $key ) ), 2 );
	}

	/**
	 * The coupon discount on a set of lines.
	 *
	 * @param array[] $lines Cart lines.
	 *
	 * @return float
	 */
	protected function coupon_discount( array $lines ) {
		return round( $this->sum( $lines, 'line_subtotal' ) - $this->sum( $lines, 'line_total' ), 2 );
	}

	/**
	 * The cart total before tax and shipping, after all discounts.
	 *
	 * @return float
	 */
	protected function cart_total() {
		return round( (float) WC()->cart->get_total( 'edit' ), 2 );
	}

	/**
	 * Start a new page load: drop what Bogofy remembers within one request.
	 *
	 * The usage limit checker caches each customer's past orders for the
	 * request; a real shopper's next page load starts without that cache.
	 *
	 * @return void
	 */
	protected function new_request() {
		global $wp_filter;

		wp_cache_flush();

		foreach ( $wp_filter['bogofy_rule_is_eligible']->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$object = is_array( $callback['function'] ) ? $callback['function'][0] : null;

				if ( $object instanceof \Bogofy\Orders\UsageLimits ) {
					foreach ( array( 'customer_usage', 'withdrawn' ) as $property ) {
						$reflection = new \ReflectionProperty( $object, $property );
						$reflection->setAccessible( true );
						$reflection->setValue( $object, array() );
					}
				}
			}
		}
	}

	/**
	 * Log a customer in, for WordPress and the WooCommerce session.
	 *
	 * @return int User ID.
	 */
	protected function log_in_customer() {
		$user_id = self::factory()->user->create(
			array(
				'role'       => 'customer',
				'user_email' => 'customer' . wp_rand() . '@example.com',
			)
		);

		wp_set_current_user( $user_id );
		WC()->customer = new \WC_Customer( $user_id );

		return $user_id;
	}

	/**
	 * Place an order from the current cart, as checkout does.
	 *
	 * @param int $customer_id Logged-in customer's user ID (see log_in_customer()), or 0 for a guest.
	 *
	 * @return \WC_Order
	 */
	protected function checkout( $customer_id = 0 ) {
		if ( ! $customer_id ) {
			WC()->customer->set_billing_email( 'guest@example.com' );
		}

		$email    = $customer_id ? get_userdata( $customer_id )->user_email : 'guest@example.com';
		$order_id = WC()->checkout()->create_order(
			array(
				'payment_method' => 'cod',
				'billing_email'  => $email,
			)
		);

		$this->assertIsInt( $order_id, 'The order was not created.' );

		return wc_get_order( $order_id );
	}
}
