<?php
/**
 * REST API endpoints.
 *
 * @package Bogofy\Admin
 */

namespace Bogofy\Admin;

use Bogofy\Cart\CartSimulator;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Bogofy\Models\RuleStatsRepository;
use Bogofy\Orders\OrderTracker;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

/**
 * Class RestApi
 *
 * Handles REST API endpoint registration and callbacks.
 */
class RestApi {

	/**
	 * API namespace.
	 *
	 * @var string
	 */
	const NAMESPACE = 'bogofy/v1';

	/**
	 * Rule repository.
	 *
	 * @var RuleRepository
	 */
	private $repository;

	/**
	 * Daily per-rule stats.
	 *
	 * @var RuleStatsRepository
	 */
	private $daily_stats;

	/**
	 * Constructor.
	 *
	 * @param RuleRepository           $repository Rule repository.
	 * @param RuleStatsRepository|null $daily_stats Daily per-rule stats; a default one is built when omitted.
	 */
	public function __construct( RuleRepository $repository, ?RuleStatsRepository $daily_stats = null ) {
		$this->repository  = $repository;
		$this->daily_stats = $daily_stats ? $daily_stats : new RuleStatsRepository();
	}

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		// Rules endpoints.
		register_rest_route(
			self::NAMESPACE,
			'/rules',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_rules' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => $this->get_rules_collection_params(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_rule' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rules/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_rule' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_rule' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_rule' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rules/(?P<id>\d+)/status',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_rule_status' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rules/(?P<id>\d+)/duplicate',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'duplicate_rule' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rules/bulk',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk_action' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Settings endpoints.
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Rule export and import.
		register_rest_route(
			self::NAMESPACE,
			'/rules/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export_rules' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'ids' => array(
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);

		// Cart preview: run the real rule engine on a test cart.
		register_rest_route(
			self::NAMESPACE,
			'/simulate',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'simulate_cart' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'items' => array(
							'required'          => true,
							'type'              => 'array',
							'maxItems'          => CartSimulator::MAX_LINES,
							'items'             => array(
								'type'       => 'object',
								'properties' => array(
									'product_id' => array(
										'type'     => 'integer',
										'minimum'  => 1,
										'required' => true,
									),
									'quantity'   => array(
										'type'     => 'integer',
										'minimum'  => 1,
										'maximum'  => 999,
										'required' => true,
									),
								),
							),
							'validate_callback' => 'rest_validate_request_arg',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rules/import',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_rules' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Stats endpoint.
		register_rest_route(
			self::NAMESPACE,
			'/stats',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_stats' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Rule performance over time (dashboard trend chart).
		register_rest_route(
			self::NAMESPACE,
			'/stats/trends',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_stats_trends' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'days' => array(
							'required' => false,
							'default'  => 30,
							'type'     => 'integer',
							'enum'     => RuleStatsRepository::RANGES,
						),
					),
				),
			)
		);

		// Product search endpoint.
		register_rest_route(
			self::NAMESPACE,
			'/products/search',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_products' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'q'       => array(
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'include' => array(
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);

		// Category search endpoint.
		register_rest_route(
			self::NAMESPACE,
			'/categories/search',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_categories' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'q'       => array(
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'include' => array(
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Check user permission.
	 *
	 * @return bool|WP_Error
	 */
	public function check_permission() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to access this resource.', 'bogofy' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * Get rules collection parameters.
	 *
	 * @return array
	 */
	private function get_rules_collection_params() {
		return array(
			'page'     => array(
				'default'           => 1,
				'type'              => 'integer',
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'per_page' => array(
				'default'           => 20,
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => 100,
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'status'   => array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'search'   => array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby'  => array(
				'default'           => 'priority',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'order'    => array(
				'default'           => 'ASC',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * Get all rules.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response
	 */
	public function get_rules( WP_REST_Request $request ) {
		$args = array(
			'page'     => $request->get_param( 'page' ),
			'per_page' => $request->get_param( 'per_page' ),
			'status'   => $request->get_param( 'status' ),
			'search'   => $request->get_param( 'search' ),
			'orderby'  => $request->get_param( 'orderby' ),
			'order'    => $request->get_param( 'order' ),
		);

		$rules = $this->repository->get_all( $args );
		$total = $this->repository->get_count( $args );

		// orders_count / revenue are read straight off each rule row.
		$data = array();
		foreach ( $rules as $rule ) {
			// Live on the store's clock, so the admin doesn't judge dates in the browser's timezone.
			$data[] = $rule->to_array() + array( 'is_live' => $rule->is_live() );
		}

		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'X-WP-Total', $total );
		$response->header( 'X-WP-TotalPages', ceil( $total / $args['per_page'] ) );

		return $response;
	}

	/**
	 * Get a single rule.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_rule( WP_REST_Request $request ) {
		$id   = absint( $request->get_param( 'id' ) );
		$rule = $this->repository->get( $id );

		if ( ! $rule ) {
			return new WP_Error(
				'rule_not_found',
				__( 'Rule not found.', 'bogofy' ),
				array( 'status' => 404 )
			);
		}

		return new WP_REST_Response( $rule->to_array(), 200 );
	}

	/**
	 * Create a new rule.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_rule( WP_REST_Request $request ) {
		$data = $request->get_json_params();
		$rule = Rule::from_request( $data );

		$validation = $rule->validate();
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$id = $this->repository->create( $rule );

		if ( false === $id ) {
			return new WP_Error(
				'create_failed',
				__( 'Failed to create rule.', 'bogofy' ),
				array( 'status' => 500 )
			);
		}

		$created_rule = $this->repository->get( $id );
		return new WP_REST_Response( $created_rule->to_array(), 201 );
	}

	/**
	 * Update an existing rule.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_rule( WP_REST_Request $request ) {
		$id = absint( $request->get_param( 'id' ) );

		$existing = $this->repository->get( $id );
		if ( ! $existing ) {
			return new WP_Error(
				'rule_not_found',
				__( 'Rule not found.', 'bogofy' ),
				array( 'status' => 404 )
			);
		}

		$data       = $request->get_json_params();
		$data['id'] = $id;
		$rule       = Rule::from_request( $data );

		$validation = $rule->validate();
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$success = $this->repository->update( $rule );

		if ( ! $success ) {
			return new WP_Error(
				'update_failed',
				__( 'Failed to update rule.', 'bogofy' ),
				array( 'status' => 500 )
			);
		}

		$updated_rule = $this->repository->get( $id );
		return new WP_REST_Response( $updated_rule->to_array(), 200 );
	}

	/**
	 * Delete a rule.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_rule( WP_REST_Request $request ) {
		$id = absint( $request->get_param( 'id' ) );

		$existing = $this->repository->get( $id );
		if ( ! $existing ) {
			return new WP_Error(
				'rule_not_found',
				__( 'Rule not found.', 'bogofy' ),
				array( 'status' => 404 )
			);
		}

		$success = $this->repository->delete( $id );

		if ( ! $success ) {
			return new WP_Error(
				'delete_failed',
				__( 'Failed to delete rule.', 'bogofy' ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Duplicate a rule as a new, inactive rule.
	 *
	 * @since 2.2.0
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function duplicate_rule( WP_REST_Request $request ) {
		$id = absint( $request->get_param( 'id' ) );

		$existing = $this->repository->get( $id );
		if ( ! $existing ) {
			return new WP_Error(
				'rule_not_found',
				__( 'Rule not found.', 'bogofy' ),
				array( 'status' => 404 )
			);
		}

		$new_id = $this->repository->create( $existing->duplicate() );

		if ( false === $new_id ) {
			return new WP_Error(
				'duplicate_failed',
				__( 'Failed to duplicate rule.', 'bogofy' ),
				array( 'status' => 500 )
			);
		}

		$created_rule = $this->repository->get( $new_id );
		return new WP_REST_Response( $created_rule->to_array(), 201 );
	}

	/**
	 * Update rule status.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_rule_status( WP_REST_Request $request ) {
		$id   = absint( $request->get_param( 'id' ) );
		$data = $request->get_json_params();

		$existing = $this->repository->get( $id );
		if ( ! $existing ) {
			return new WP_Error(
				'rule_not_found',
				__( 'Rule not found.', 'bogofy' ),
				array( 'status' => 404 )
			);
		}

		$status = sanitize_text_field( $data['status'] ?? '' );
		if ( ! in_array( $status, array( Rule::STATUS_ACTIVE, Rule::STATUS_INACTIVE ), true ) ) {
			return new WP_Error(
				'invalid_status',
				__( 'Invalid status.', 'bogofy' ),
				array( 'status' => 400 )
			);
		}

		$success = $this->repository->update_status( $id, $status );

		if ( ! $success ) {
			return new WP_Error(
				'update_failed',
				__( 'Failed to update status.', 'bogofy' ),
				array( 'status' => 500 )
			);
		}

		$updated_rule = $this->repository->get( $id );
		return new WP_REST_Response( $updated_rule->to_array(), 200 );
	}

	/**
	 * Bulk action on rules.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulk_action( WP_REST_Request $request ) {
		$data   = $request->get_json_params();
		$action = sanitize_text_field( $data['action'] ?? '' );
		$ids    = array_map( 'absint', (array) ( $data['ids'] ?? array() ) );

		if ( empty( $ids ) ) {
			return new WP_Error(
				'no_ids',
				__( 'No rule IDs provided.', 'bogofy' ),
				array( 'status' => 400 )
			);
		}

		$affected = 0;

		switch ( $action ) {
			case 'delete':
				$affected = $this->repository->bulk_delete( $ids );
				break;

			case 'activate':
				$affected = $this->repository->bulk_update_status( $ids, Rule::STATUS_ACTIVE );
				break;

			case 'deactivate':
				$affected = $this->repository->bulk_update_status( $ids, Rule::STATUS_INACTIVE );
				break;

			default:
				return new WP_Error(
					'invalid_action',
					__( 'Invalid bulk action.', 'bogofy' ),
					array( 'status' => 400 )
				);
		}

		return new WP_REST_Response(
			array(
				'success'  => true,
				'affected' => $affected,
			),
			200
		);
	}

	/**
	 * Get plugin settings.
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings() {
		return new WP_REST_Response( Settings::get_all(), 200 );
	}

	/**
	 * Update plugin settings.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_settings( WP_REST_Request $request ) {
		$data    = $request->get_json_params();
		$success = Settings::update( $data );

		if ( ! $success ) {
			return new WP_Error(
				'update_failed',
				__( 'Failed to update settings.', 'bogofy' ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response( Settings::get_all(), 200 );
	}

	/**
	 * Export rules as a JSON document.
	 *
	 * @since 2.3.0
	 *
	 * @param WP_REST_Request $request Request with optional `ids`, comma-separated; all rules when empty.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function export_rules( WP_REST_Request $request ) {
		$ids   = array_unique( array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'ids' ) ) ) ) );
		$count = $ids ? count( $ids ) : $this->repository->get_count();

		// An import takes at most MAX_RULES, so a bigger export couldn't be
		// imported; say so rather than leave rules out of the file.
		if ( $count > RuleTransfer::MAX_RULES ) {
			return new WP_Error(
				'too_many_rules',
				sprintf(
					/* translators: 1: number of rules, 2: most rules one export may hold */
					__( 'You have %1$d rules, and one export holds at most %2$d. Select up to %2$d rules and use "Export selected", in batches.', 'bogofy' ),
					$count,
					RuleTransfer::MAX_RULES
				),
				array( 'status' => 400 )
			);
		}

		if ( $ids ) {
			$rules = array_values( array_filter( array_map( array( $this->repository, 'get' ), $ids ) ) );
		} else {
			$rules = $this->repository->get_all(
				array(
					'per_page' => RuleTransfer::MAX_RULES,
					'orderby'  => 'priority',
					'order'    => 'ASC',
				)
			);
		}

		return new WP_REST_Response( ( new RuleTransfer( $this->repository ) )->export( $rules ), 200 );
	}

	/**
	 * Import rules from an export document. Imported rules start inactive.
	 *
	 * @since 2.3.0
	 *
	 * @param WP_REST_Request $request Request whose JSON body is the export document.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_rules( WP_REST_Request $request ) {
		$result = ( new RuleTransfer( $this->repository ) )->import( $request->get_json_params() );

		if ( $result instanceof WP_Error ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Run the rule engine on a test cart and report what it would contain.
	 *
	 * Uses the same eligibility and discount code as the storefront cart, on an
	 * in-memory cart, so the shopper's cart and session are never touched.
	 *
	 * @since 2.3.0
	 *
	 * @param WP_REST_Request $request Request with `items`: product_id and quantity pairs.
	 *
	 * @return WP_REST_Response
	 */
	public function simulate_cart( WP_REST_Request $request ) {
		$simulator = new CartSimulator( $this->repository );

		return new WP_REST_Response( $simulator->run( (array) $request->get_param( 'items' ) ), 200 );
	}

	/**
	 * Get dashboard stats.
	 *
	 * @return WP_REST_Response
	 */
	public function get_stats() {
		// Live: what the cart applies right now, so ended and used-up rules don't count.
		$active_rules = $this->repository->get_count( array( 'status' => RuleRepository::STATUS_LIVE ) );
		$total_rules  = $this->repository->get_count();

		// Usage totals rolled up from the per-rule counters maintained on order completion.
		$totals = $this->repository->get_totals();

		return new WP_REST_Response(
			array(
				'active_rules'   => $active_rules,
				'total_rules'    => $total_rules,
				'bogo_orders'    => OrderTracker::count_recorded_orders(),
				'total_discount' => $totals['revenue'],
			),
			200
		);
	}

	/**
	 * Orders and revenue per day for the last N days, and the top rules in that range.
	 *
	 * Days are store-local and end today. History starts when daily stats were
	 * added; earlier orders are only in the all-time totals.
	 *
	 * @since 2.3.0
	 *
	 * @param WP_REST_Request $request Request with `days`: 7, 30 or 90.
	 *
	 * @return WP_REST_Response
	 */
	public function get_stats_trends( WP_REST_Request $request ) {
		$days   = (int) $request->get_param( 'days' );
		$days   = in_array( $days, RuleStatsRepository::RANGES, true ) ? $days : 30;
		$to     = current_time( 'Y-m-d' );
		$from   = RuleStatsRepository::add_days( $to, 1 - $days );
		$series = $this->daily_stats->get_daily( $from, $days );

		return new WP_REST_Response(
			array(
				'days'      => $days,
				'from'      => $from,
				'to'        => $to,
				'series'    => $series,
				'totals'    => array(
					'orders'  => array_sum( array_column( $series, 'orders' ) ),
					'revenue' => round( array_sum( array_column( $series, 'revenue' ) ), 2 ),
				),
				'top_rules' => $this->daily_stats->get_top_rules( $from, $days, 5 ),
			),
			200
		);
	}

	/**
	 * Search products.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response
	 */
	public function search_products( WP_REST_Request $request ) {
		$search  = $request->get_param( 'q' );
		$include = array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'include' ) ) ) );

		$args = array(
			'status'  => 'publish',
			'limit'   => 20,
			'orderby' => 'title',
			'order'   => 'ASC',
		);

		if ( ! empty( $include ) ) {
			$args['include'] = $include;
		} else {
			$args['s'] = $search;
		}

		$products = wc_get_products( $args );
		$results  = array();

		foreach ( $products as $product ) {
			$results[] = array(
				'id'    => $product->get_id(),
				'name'  => $product->get_name(),
				'sku'   => $product->get_sku(),
				'price' => $product->get_price(),
				'image' => wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ),
				'type'  => $product->get_type(),
			);
		}

		return new WP_REST_Response( $results, 200 );
	}

	/**
	 * Search categories.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response
	 */
	public function search_categories( WP_REST_Request $request ) {
		$search  = $request->get_param( 'q' );
		$include = array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'include' ) ) ) );

		$args = array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'number'     => 20,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		if ( ! empty( $include ) ) {
			$args['include'] = $include;
		} elseif ( ! empty( $search ) ) {
			$args['search'] = $search;
		}

		$categories = get_terms( $args );
		$results    = array();

		if ( ! is_wp_error( $categories ) ) {
			foreach ( $categories as $category ) {
				$results[] = array(
					'id'    => $category->term_id,
					'name'  => $category->name,
					'slug'  => $category->slug,
					'count' => $category->count,
				);
			}
		}

		return new WP_REST_Response( $results, 200 );
	}
}
