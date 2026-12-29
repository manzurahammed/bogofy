<?php
/**
 * The admin REST API against a real store.
 *
 * @package Bogofy\Tests\Integration\Admin
 */

namespace Bogofy\Tests\Integration\Admin;

use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Bogofy\Tests\Integration\IntegrationTestCase;
use WP_REST_Request;

/**
 * Class RestApiTest
 */
class RestApiTest extends IntegrationTestCase {

	/**
	 * Log in as a shop manager.
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	/**
	 * Send a request to the Bogofy API.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route under bogofy/v1.
	 * @param array  $body   JSON body or query parameters.
	 *
	 * @return \WP_REST_Response
	 */
	private function api( $method, $route, array $body = array() ) {
		$request = new WP_REST_Request( $method, '/bogofy/v1' . $route );

		if ( 'GET' === $method ) {
			$request->set_query_params( $body );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}

		return rest_do_request( $request );
	}

	/**
	 * Only shop staff can use the API.
	 */
	public function test_customers_are_refused() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		$this->assertSame( 403, $this->api( 'GET', '/rules' )->get_status() );
	}

	/**
	 * A rule saved through the API applies in the cart.
	 */
	public function test_rule_created_through_the_api_applies_in_the_cart() {
		$shirt    = $this->product( 18 );
		$response = $this->api(
			'POST',
			'/rules',
			array(
				'title'           => 'Shirt BOGO',
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
			)
		);

		$this->assertSame( 201, $response->get_status() );

		$this->fill_cart( array( $shirt => 1 ) );
		$this->assertSame( array( $shirt => 1 ), $this->gifts() );
	}

	/**
	 * Invalid rules are refused with a reason.
	 */
	public function test_invalid_rule_is_refused() {
		$response = $this->api(
			'POST',
			'/rules',
			array(
				'title'           => 'Bad mix',
				'rule_type'       => Rule::TYPE_BUY_MIX_MATCH,
				'buy_product_ids' => array( $this->product( 10 ) ),
				'buy_quantity'    => 2,
				'free_quantity'   => 2,
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_free_quantity', $response->get_data()['code'] );
	}

	/**
	 * Clearing the usage limit saves it as "no limit".
	 */
	public function test_usage_limit_can_be_cleared() {
		$rule = $this->rule(
			array(
				'buy_product_ids' => array( $this->product( 18 ) ),
				'usage_limit'     => 5,
			)
		);

		$data                = $rule->to_array();
		$data['usage_limit'] = '';
		$response            = $this->api( 'PUT', '/rules/' . $rule->id, $data );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( ( new RuleRepository() )->get( $rule->id )->usage_limit );
	}

	/**
	 * Export then import gives inactive copies with the same settings.
	 */
	public function test_export_then_import_round_trips_rules() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12 );
		$rule  = $this->rule(
			array(
				'title'            => 'Shirt gets cap',
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
				'buy_quantity'     => 2,
				'priority'         => 3,
				'exclusive'        => true,
				'conditions'       => array( 'min_subtotal' => 25 ),
			)
		);

		$export = $this->api( 'GET', '/rules/export', array( 'ids' => (string) $rule->id ) )->get_data();
		$this->assertCount( 1, $export['rules'] );

		$result = $this->api( 'POST', '/rules/import', $export )->get_data();
		$this->assertCount( 1, $result['imported'] );
		$this->assertSame( array(), $result['failed'] );

		$copy = ( new RuleRepository() )->get( $result['imported'][0]['id'] );
		$this->assertSame( Rule::STATUS_INACTIVE, $copy->status );
		$this->assertSame( 'Shirt gets cap', $copy->title );
		$this->assertSame( array( $shirt ), array_map( 'intval', $copy->buy_product_ids ) );
		$this->assertSame( array( $cap ), array_map( 'intval', $copy->free_product_ids ) );
		$this->assertSame( 2, (int) $copy->buy_quantity );
		$this->assertSame( 3, (int) $copy->priority );
		$this->assertTrue( (bool) $copy->exclusive );
		$this->assertSame( 25.0, (float) $copy->conditions['min_subtotal'] );
	}

	/**
	 * A file that isn't an export is refused.
	 */
	public function test_import_refuses_other_files() {
		$response = $this->api( 'POST', '/rules/import', array( 'hello' => 'world' ) );

		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * Test a cart gives the real cart's result without touching the real cart.
	 */
	public function test_simulator_matches_the_real_cart_and_leaves_it_alone() {
		$shirt  = $this->product( 18 );
		$hoodie = $this->product( 45 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
			)
		);

		$result = $this->api(
			'POST',
			'/simulate',
			array(
				'items' => array(
					array(
						'product_id' => $shirt,
						'quantity'   => 1,
					),
					array(
						'product_id' => $hoodie,
						'quantity'   => 1,
					),
				),
			)
		)->get_data();

		$this->assertTrue( WC()->cart->is_empty(), 'The real cart is untouched.' );

		$gifts = array_values( array_filter( array_column( $result['lines'], 'is_gift' ) ) );
		$this->assertCount( 1, $gifts );
		$this->assertTrue( $result['rules'][0]['applied'] );

		$this->fill_cart(
			array(
				$shirt  => 1,
				$hoodie => 1,
			)
		);
		$this->assertStringContainsString( number_format( $this->cart_total(), 2 ), wp_strip_all_tags( $result['totals']['after'] ) );
	}

	/**
	 * Dashboard stats: only rules that apply now are "active", and an order
	 * using two rules counts once.
	 */
	public function test_dashboard_stats() {
		$shirt = $this->product( 18 );
		$cap   = $this->product( 12 );
		$this->rule(
			array(
				'rule_type'       => Rule::TYPE_BUY_X_GET_X,
				'buy_product_ids' => array( $shirt ),
			)
		);
		$this->rule(
			array(
				'rule_type'        => Rule::TYPE_BUY_X_GET_Y,
				'buy_product_ids'  => array( $shirt ),
				'free_product_ids' => array( $cap ),
			)
		);
		$this->rule(
			array(
				'buy_product_ids' => array( $shirt ),
				'end_date'        => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
			)
		);

		$this->fill_cart( array( $shirt => 1 ) );
		$this->checkout()->update_status( 'completed' );
		wp_cache_flush();

		$stats = $this->api( 'GET', '/stats' )->get_data();

		$this->assertSame( 2, (int) $stats['active_rules'] );
		$this->assertSame( 3, (int) $stats['total_rules'] );
		$this->assertSame( 1, (int) $stats['bogo_orders'] );
	}

	/**
	 * More rules than one export can hold: refused with a reason, not cut short.
	 */
	public function test_export_all_refuses_more_rules_than_an_import_takes() {
		global $wpdb;

		$table = \Bogofy\Database\Schema::get_table_name( \Bogofy\Database\Schema::RULES_TABLE );
		$row   = ( new Rule() )->to_db_array();
		for ( $i = 0; $i <= \Bogofy\Admin\RuleTransfer::MAX_RULES; $i++ ) {
			$wpdb->insert( $table, array( 'title' => 'Rule ' . $i ) + $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		}

		$response = $this->api( 'GET', '/rules/export' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'too_many_rules', $response->get_data()['code'] );
	}
}
