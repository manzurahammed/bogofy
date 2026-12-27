<?php
/**
 * Main Plugin class.
 *
 * @package Bogofy\Core
 */

namespace Bogofy\Core;

use Bogofy\Admin\Admin;
use Bogofy\Admin\RestApi;
use Bogofy\Admin\ScheduleNotifier;
use Bogofy\Cart\CartHandler;
use Bogofy\Cart\CouponStacking;
use Bogofy\Cart\DiscountApplier;
use Bogofy\Cart\EligibilityChecker;
use Bogofy\Cart\FreeItemManager;
use Bogofy\Frontend\ProductPage;
use Bogofy\Frontend\Assets;
use Bogofy\Frontend\CartDisplay;
use Bogofy\Frontend\CartNudges;
use Bogofy\Frontend\OffersList;
use Bogofy\Frontend\StoreApi;
use Bogofy\Integrations\StringTranslation;
use Bogofy\Models\RuleRepository;
use Bogofy\Models\RuleStatsRepository;
use Bogofy\Orders\OrderDisplay;
use Bogofy\Orders\OrderTracker;
use Bogofy\Orders\UsageLimits;
use Bogofy\Database\Migrator;

/**
 * Class Plugin
 *
 * Main plugin singleton class that initializes all components.
 */
class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Loader instance.
	 *
	 * @var Loader
	 */
	private $loader;

	/**
	 * Service container.
	 *
	 * @var Container
	 */
	private $container;

	/**
	 * Get plugin instance.
	 *
	 * @return Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Plugin constructor.
	 */
	private function __construct() {
		$this->loader    = new Loader();
		$this->container = new Container();

		$this->register_services();
		Migrator::run();
		$this->define_admin_hooks();
		$this->define_public_hooks();
		$this->loader->run();
	}

	/**
	 * Register all plugin services in the container.
	 *
	 * @return void
	 */
	private function register_services() {
		$this->container->set(
			RuleRepository::class,
			function () {
				return new RuleRepository();
			}
		);

		$this->container->set(
			OrderTracker::class,
			function ( Container $c ) {
				return new OrderTracker( $c->get( RuleRepository::class ), new RuleStatsRepository() );
			}
		);

		$this->container->set(
			EligibilityChecker::class,
			function () {
				return new EligibilityChecker();
			}
		);

		$this->container->set(
			FreeItemManager::class,
			function () {
				return new FreeItemManager();
			}
		);

		$this->container->set(
			DiscountApplier::class,
			function ( Container $c ) {
				return new DiscountApplier(
					$c->get( EligibilityChecker::class ),
					$c->get( FreeItemManager::class )
				);
			}
		);

		$this->container->set(
			CartHandler::class,
			function ( Container $c ) {
				return new CartHandler(
					$c->get( RuleRepository::class ),
					$c->get( EligibilityChecker::class ),
					$c->get( DiscountApplier::class ),
					$c->get( FreeItemManager::class )
				);
			}
		);

		$this->container->set(
			Admin::class,
			function () {
				return new Admin();
			}
		);

		$this->container->set(
			RestApi::class,
			function ( Container $c ) {
				return new RestApi( $c->get( RuleRepository::class ), new RuleStatsRepository() );
			}
		);

		$this->container->set(
			ProductPage::class,
			function ( Container $c ) {
				return new ProductPage( $c->get( RuleRepository::class ) );
			}
		);

		$this->container->set(
			StringTranslation::class,
			function ( Container $c ) {
				return new StringTranslation( $c->get( RuleRepository::class ) );
			}
		);

		$this->container->set(
			OffersList::class,
			function ( Container $c ) {
				return new OffersList( $c->get( RuleRepository::class ), $c->get( ProductPage::class ) );
			}
		);

		$this->container->set(
			ScheduleNotifier::class,
			function ( Container $c ) {
				return new ScheduleNotifier( $c->get( RuleRepository::class ) );
			}
		);

		$this->container->set(
			Assets::class,
			function () {
				return new Assets();
			}
		);

		$this->container->set(
			CartDisplay::class,
			function ( Container $c ) {
				return new CartDisplay( $c->get( RuleRepository::class ), $c->get( CartHandler::class ) );
			}
		);

		$this->container->set(
			CartNudges::class,
			function ( Container $c ) {
				return new CartNudges(
					$c->get( RuleRepository::class ),
					$c->get( EligibilityChecker::class ),
					$c->get( FreeItemManager::class )
				);
			}
		);

		$this->container->set(
			StoreApi::class,
			function ( Container $c ) {
				return new StoreApi( $c->get( CartHandler::class ), $c->get( CartNudges::class ) );
			}
		);
	}

	/**
	 * Register all admin-related hooks.
	 *
	 * @return void
	 */
	private function define_admin_hooks() {
		$admin = $this->container->get( Admin::class );

		$this->loader->register_action( 'admin_menu', $admin, 'register_admin_menu' );
		$this->loader->register_action( 'admin_enqueue_scripts', $admin, 'enqueue_scripts' );

		// REST API.
		$rest_api = $this->container->get( RestApi::class );
		$this->loader->register_action( 'rest_api_init', $rest_api, 'register_routes' );

		// WPML / Polylang: keep rule message templates registered for translation.
		$string_translation = $this->container->get( StringTranslation::class );
		$this->loader->register_action( 'bogofy_rule_saved', $string_translation, 'on_rule_saved', 10, 2 );
		$this->loader->register_action( 'bogofy_rule_deleted', $string_translation, 'on_rule_deleted' );
		$this->loader->register_action( 'admin_init', $string_translation, 'sync_strings' );

		// Hourly check that emails the admin when scheduled rules start or end (setting, off by default).
		$schedule_notifier = $this->container->get( ScheduleNotifier::class );
		$this->loader->register_action( 'init', $schedule_notifier, 'schedule' );
		$this->loader->register_action( ScheduleNotifier::CRON_HOOK, $schedule_notifier, 'check' );
	}

	/**
	 * Register all public-facing hooks.
	 *
	 * @return void
	 */
	private function define_public_hooks() {
		// Cart handling.
		$cart_handler = $this->container->get( CartHandler::class );

		// Reconcile free item lines on cart mutations and on each cart load (never during totals calc).
		$this->loader->register_action( 'woocommerce_add_to_cart', $cart_handler, 'on_add_to_cart', 20, 6 );
		$this->loader->register_action( 'woocommerce_cart_item_removed', $cart_handler, 'sync_free_items', 20 );
		$this->loader->register_action( 'woocommerce_cart_item_restored', $cart_handler, 'sync_free_items', 20 );
		$this->loader->register_action( 'woocommerce_after_cart_item_quantity_update', $cart_handler, 'sync_free_items', 20 );
		$this->loader->register_filter( 'woocommerce_update_cart_action_cart_updated', $cart_handler, 'on_cart_updated', 20, 1 );
		$this->loader->register_action( 'woocommerce_cart_loaded_from_session', $cart_handler, 'sync_free_items', 20 );
		// Priority 0 so gifts are reconciled before WooCommerce checks stock at 1.
		$this->loader->register_action( 'woocommerce_check_cart_items', $cart_handler, 'sync_free_items', 0 );

		// Price free/discounted items during totals calculation only.
		$this->loader->register_action( 'woocommerce_before_calculate_totals', $cart_handler, 'apply_bogo_prices', 10, 1 );

		// "Stack with coupon codes" off: coupons skip the lines an offer uses.
		$coupon_stacking = new CouponStacking();
		$this->loader->register_filter( 'woocommerce_coupon_get_items_to_apply', $coupon_stacking, 'filter_items_to_apply', 10, 1 );
		if ( CouponStacking::needs_legacy_filter() ) {
			$this->loader->register_filter( 'woocommerce_coupon_get_discount_amount', $coupon_stacking, 'filter_discount_amount', 10, 3 );
		}

		$this->loader->register_filter( 'woocommerce_cart_item_quantity', $cart_handler, 'filter_cart_item_quantity', 10, 3 );
		$this->loader->register_filter( 'woocommerce_store_api_product_quantity_editable', $cart_handler, 'filter_quantity_editable', 10, 3 );
		$this->loader->register_filter( 'woocommerce_get_cart_item_from_session', $cart_handler, 'clean_session_item', 10, 1 );

		// Order tracking: stamp rule + base price onto BOGO line items at checkout,
		// then record/roll back each rule's totals as the order status changes.
		$order_tracker = $this->container->get( OrderTracker::class );
		$this->loader->register_action( 'woocommerce_checkout_create_order_line_item', $order_tracker, 'persist_line_meta', 20, 3 );
		$this->loader->register_action( 'woocommerce_order_status_changed', $order_tracker, 'on_status_changed', 20, 4 );

		// Usage limits: veto a rule at its total or per-customer limit, and stop
		// checkout when that withdraws an offer the cart was using.
		$usage_limits = new UsageLimits();
		$this->loader->register_filter( 'bogofy_rule_is_eligible', $usage_limits, 'filter_eligibility', 10, 3 );
		$this->loader->register_action( 'woocommerce_after_checkout_validation', $usage_limits, 'checkout_validation', 10, 2 );
		$this->loader->register_action( 'woocommerce_store_api_cart_errors', $usage_limits, 'store_api_validation', 10, 1 );

		// Order display: the gift label in emails and My Account, the rule in the admin.
		$order_display = new OrderDisplay( $this->container->get( RuleRepository::class ) );
		$this->loader->register_filter( 'woocommerce_order_item_get_formatted_meta_data', $order_display, 'add_gift_label', 10, 2 );
		$this->loader->register_action( 'woocommerce_after_order_itemmeta', $order_display, 'render_admin_rule', 10, 2 );

		// Storefront styles + block cart/checkout script.
		$assets = $this->container->get( Assets::class );
		$this->loader->register_action( 'wp_enqueue_scripts', $assets, 'enqueue' );

		// Expose BOGO data to the block cart/checkout via the Store API.
		$store_api = $this->container->get( StoreApi::class );
		$this->loader->register_action( 'woocommerce_blocks_loaded', $store_api, 'register' );

		// Gift note under free cart items (classic + block cart).
		$cart_display = $this->container->get( CartDisplay::class );
		$this->loader->register_filter( 'woocommerce_get_item_data', $cart_display, 'add_item_data', 10, 2 );

		// Gift picker for rules with several gift products (classic cart).
		$this->loader->register_action( 'woocommerce_after_cart_item_name', $cart_display, 'render_gift_picker', 10, 2 );
		$this->loader->register_action( 'wp_loaded', $cart_display, 'handle_gift_switch', 20 );

		// "Add N more" nudges above the classic cart (the block cart reads them from the Store API).
		$cart_nudges = $this->container->get( CartNudges::class );
		$this->loader->register_action( 'woocommerce_before_cart_table', $cart_nudges, 'render' );

		// Product page display.
		$product_page = $this->container->get( ProductPage::class );
		$this->loader->register_action( 'woocommerce_single_product_summary', $product_page, 'display_bogo_message', 25 );
		// Anchor the loop strip to the image base (after the thumbnail, before the title).
		$this->loader->register_action( 'woocommerce_before_shop_loop_item_title', $product_page, 'display_bogo_badge', 15 );

		// [bogofy_offers] shortcode and the Bogofy Offers block (also needed in the editor).
		$offers_list = $this->container->get( OffersList::class );
		$this->loader->register_action( 'init', $offers_list, 'register' );
	}
}
