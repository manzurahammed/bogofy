<?php
/**
 * Runs the real rule engine on a test cart.
 *
 * @package Bogofy\Cart
 */

namespace Bogofy\Cart;

use Bogofy\Admin\Settings;
use Bogofy\Models\RuleRepository;

/**
 * Class CartSimulator
 *
 * Builds a SimulatedCart from products and quantities, reconciles gifts and
 * prices it with the same CartHandler the storefront uses, and reports what the
 * cart would contain. The shopper's cart and session are never read or written:
 * the cart is in memory, and WooCommerce's session is swapped for an in-memory
 * one while the engine runs, so notices it saves and restores stay there.
 *
 * Coupons and shipping aren't simulated.
 *
 * @since 2.3.0
 */
class CartSimulator {

	/**
	 * Most lines a test cart may have.
	 *
	 * @var int
	 */
	const MAX_LINES = 50;

	/**
	 * Rule repository.
	 *
	 * @var RuleRepository
	 */
	private $repository;

	/**
	 * Cart handler, the same engine the storefront cart runs.
	 *
	 * @var CartHandler
	 */
	private $handler;

	/**
	 * Constructor.
	 *
	 * @param RuleRepository   $repository Rule repository.
	 * @param CartHandler|null $handler    Cart handler; a default one is built when omitted.
	 */
	public function __construct( RuleRepository $repository, ?CartHandler $handler = null ) {
		$this->repository = $repository;

		if ( null === $handler ) {
			$checker = new EligibilityChecker();
			$manager = new FreeItemManager();
			$handler = new CartHandler( $repository, $checker, new DiscountApplier( $checker, $manager ), $manager );
		}

		$this->handler = $handler;
	}

	/**
	 * Simulate a cart.
	 *
	 * @param array $items List of array{product_id:int,quantity:int}.
	 *
	 * @return array{enabled:bool,lines:array,rules:array,totals:array,skipped:int[]}
	 */
	public function run( array $items ) {
		$cart    = new SimulatedCart();
		$skipped = array();

		foreach ( array_slice( $items, 0, self::MAX_LINES ) as $item ) {
			$product_id = absint( $item['product_id'] ?? 0 );
			$quantity   = absint( $item['quantity'] ?? 0 );

			if ( ! $this->add_line( $cart, $product_id, $quantity ) ) {
				$skipped[] = $product_id;
			}
		}

		$this->with_sandboxed_session(
			function () use ( $cart ) {
				$this->handler->sync_cart( $cart );
				$this->handler->apply_bogo_prices( $cart );
			}
		);

		return $this->summarise( $cart, $skipped );
	}

	/**
	 * Add a paid line for a product or variation.
	 *
	 * @param SimulatedCart $cart       Cart.
	 * @param int           $product_id Product or variation ID.
	 * @param int           $quantity   Quantity.
	 *
	 * @return bool Whether the line was added.
	 */
	private function add_line( SimulatedCart $cart, $product_id, $quantity ) {
		$product = $product_id ? wc_get_product( $product_id ) : false;

		if ( ! $product || $quantity < 1 ) {
			return false;
		}

		if ( $product->is_type( 'variation' ) ) {
			return (bool) $cart->add_to_cart( $product->get_parent_id(), $quantity, $product_id, $product->get_variation_attributes() );
		}

		return (bool) $cart->add_to_cart( $product_id, $quantity );
	}

	/**
	 * Run a callback with WooCommerce's session swapped for an in-memory one.
	 *
	 * @param callable $callback Callback.
	 *
	 * @return void
	 */
	private function with_sandboxed_session( callable $callback ) {
		$woocommerce = WC();
		$session     = $woocommerce->session;

		$woocommerce->session = new class() {
			/**
			 * Session values.
			 *
			 * @var array
			 */
			private $data = array();

			/**
			 * Read a value.
			 *
			 * @param string $key           Key.
			 * @param mixed  $default_value Default.
			 *
			 * @return mixed
			 */
			public function get( $key, $default_value = null ) {
				return $this->data[ $key ] ?? $default_value;
			}

			/**
			 * Store a value.
			 *
			 * @param string $key   Key.
			 * @param mixed  $value Value.
			 *
			 * @return void
			 */
			public function set( $key, $value ) {
				$this->data[ $key ] = $value;
			}
		};

		try {
			$callback();
		} finally {
			$woocommerce->session = $session;
		}
	}

	/**
	 * Describe the priced cart: its lines, which rules applied, and the totals.
	 *
	 * @param SimulatedCart $cart    Priced cart.
	 * @param int[]         $skipped Product IDs that couldn't be added.
	 *
	 * @return array
	 */
	private function summarise( SimulatedCart $cart, array $skipped ) {
		$rules   = array();
		$applied = array();
		foreach ( Settings::is_enabled() ? $this->repository->get_active_rules() : array() as $rule ) {
			$rules[ (int) $rule->id ] = $rule;
		}

		$lines  = array();
		$before = 0.0;
		$after  = 0.0;

		foreach ( $cart->get_cart() as $line ) {
			$quantity   = (int) $line['quantity'];
			$is_gift    = CartHandler::is_bogo_item( $line );
			$rule_id    = (int) ( $line[ CartHandler::BOGO_RULE_KEY ] ?? 0 );
			$unit_price = (float) $line['data']->get_price();
			$unit_was   = isset( $line[ CartHandler::BOGO_BASELINE_KEY ] ) ? (float) $line[ CartHandler::BOGO_BASELINE_KEY ] : $unit_price;
			$saving     = max( 0.0, ( $unit_was - $unit_price ) * $quantity );

			// A rule applied to the line if it granted it or took something off it.
			if ( ! $is_gift && $saving <= 0 ) {
				$rule_id = 0;
			}

			if ( $rule_id ) {
				$applied[ $rule_id ] = true;
			}

			$before += $unit_was * $quantity;
			$after  += $unit_price * $quantity;

			$lines[] = array(
				'product_id'   => (int) ( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] ),
				'name'         => $line['data']->get_name(),
				'quantity'     => $quantity,
				'is_gift'      => $is_gift,
				'rule_id'      => $rule_id,
				'rule_title'   => isset( $rules[ $rule_id ] ) ? $rules[ $rule_id ]->title : '',
				'unit_was'     => $this->money( $unit_was ),
				'unit_price'   => $this->money( $unit_price ),
				'saving'       => $this->money( $saving ),
				'saving_value' => round( $saving, 4 ),
			);
		}

		$rule_rows = array();
		foreach ( $rules as $rule ) {
			$rule_rows[] = array(
				'id'       => (int) $rule->id,
				'title'    => $rule->title,
				'type'     => $rule->get_type_label(),
				'priority' => (int) $rule->priority,
				'applied'  => isset( $applied[ (int) $rule->id ] ),
			);
		}

		return array(
			'enabled' => Settings::is_enabled(),
			'lines'   => $lines,
			'rules'   => $rule_rows,
			'totals'  => array(
				'before'  => $this->money( $before ),
				'after'   => $this->money( $after ),
				'savings' => $this->money( $before - $after ),
			),
			'skipped' => $skipped,
		);
	}

	/**
	 * An amount as plain text in the store currency.
	 *
	 * @param float $amount Amount.
	 *
	 * @return string
	 */
	private function money( $amount ) {
		$text = html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );

		return trim( preg_replace( '/(?:^[\s\x{00A0}]+)|(?:[\s\x{00A0}]+$)/u', '', $text ) );
	}
}
