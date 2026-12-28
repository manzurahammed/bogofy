<?php
/**
 * Bootstrap for the integration tests: real WordPress, WooCommerce and Bogofy.
 *
 * Needs the WordPress test suite (bin/install-wp-tests.sh) and WooCommerce in
 * its plugins folder (bin/install-wc-tests.sh). WP_TESTS_DIR points at the
 * suite; it defaults to the system temp folder, as the installer does.
 *
 * @package Bogofy\Tests\Integration
 */

$bogofy_root      = dirname( __DIR__, 2 );
$bogofy_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $bogofy_tests_dir ) {
	$bogofy_tests_dir = rtrim( getenv( 'TMPDIR' ) ? getenv( 'TMPDIR' ) : sys_get_temp_dir(), '/' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $bogofy_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test suite not found in {$bogofy_tests_dir}. Run bin/install-wp-tests.sh, or set WP_TESTS_DIR.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $bogofy_root . '/vendor/yoast/phpunit-polyfills' );

require_once $bogofy_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $bogofy_root ) {
		$woocommerce = WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';

		if ( ! file_exists( $woocommerce ) ) {
			fwrite( STDERR, "WooCommerce not found in {$woocommerce}. Run bin/install-wc-tests.sh.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			exit( 1 );
		}

		require $woocommerce;
		require $bogofy_root . '/bogofy.php';
	}
);

// Create WooCommerce's and Bogofy's tables once, before any test runs.
tests_add_filter(
	'setup_theme',
	static function () {
		WC_Install::install();
		\Bogofy\Core\Activator::activate();

		// Orders in WooCommerce's own tables (HPOS) when BOGOFY_TEST_HPOS=1,
		// otherwise in posts. Stores use either, so CI runs both.
		$hpos = (bool) getenv( 'BOGOFY_TEST_HPOS' );
		if ( $hpos ) {
			wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
		}
		update_option( 'woocommerce_custom_orders_table_enabled', wc_bool_to_string( $hpos ) );
		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
		update_option( 'woocommerce_feature_custom_order_tables_enabled', wc_bool_to_string( $hpos ) );

		// WC_Install adds roles and capabilities; reload them.
		$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_roles();
	}
);

require $bogofy_tests_dir . '/includes/bootstrap.php';
require __DIR__ . '/IntegrationTestCase.php';
