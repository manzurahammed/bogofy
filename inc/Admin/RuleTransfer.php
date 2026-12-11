<?php
/**
 * Export and import rules as JSON.
 *
 * @package Bogofy\Admin
 */

namespace Bogofy\Admin;

use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use WP_Error;

/**
 * Class RuleTransfer
 *
 * Exports rules as a portable JSON document and imports such a document on
 * another store. An export carries each rule's settings, without its ID,
 * status, dates or order stats. An import validates every rule, creates the
 * valid ones inactive so nothing goes live before the merchant checks it, and
 * flags product and category IDs that don't exist on this store.
 *
 * @since 2.3.0
 */
class RuleTransfer {

	/**
	 * Identifies a Bogofy rules export.
	 *
	 * @var string
	 */
	const FORMAT = 'bogofy-rules';

	/**
	 * Version of the export format. Files from a newer version are refused.
	 *
	 * @var int
	 */
	const FORMAT_VERSION = 1;

	/**
	 * Most rules one import may hold.
	 *
	 * @var int
	 */
	const MAX_RULES = 1000;

	/**
	 * Rule fields that belong to one store and are left out of an export.
	 *
	 * @var string[]
	 */
	const STORE_FIELDS = array( 'id', 'status', 'created_at', 'updated_at', 'orders_count', 'revenue' );

	/**
	 * Rule repository.
	 *
	 * @var RuleRepository
	 */
	private $repository;

	/**
	 * Products already looked up, by ID: whether each exists.
	 *
	 * @var bool[]
	 */
	private $products = array();

	/**
	 * Categories already looked up, by ID: whether each exists.
	 *
	 * @var bool[]
	 */
	private $categories = array();

	/**
	 * Constructor.
	 *
	 * @param RuleRepository $repository Rule repository.
	 */
	public function __construct( RuleRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Build an export document.
	 *
	 * @param Rule[] $rules Rules to export.
	 *
	 * @return array{format:string,version:int,exported_at:string,rules:array}
	 */
	public function export( array $rules ) {
		$exported = array();

		foreach ( $rules as $rule ) {
			$exported[] = array_diff_key( $rule->to_array(), array_flip( self::STORE_FIELDS ) );
		}

		return array(
			'format'      => self::FORMAT,
			'version'     => self::FORMAT_VERSION,
			'exported_at' => gmdate( 'c' ),
			'rules'       => $exported,
		);
	}

	/**
	 * Import an export document.
	 *
	 * Each valid rule is created inactive. Invalid rules are skipped and
	 * reported; the others still import.
	 *
	 * @param mixed $document Decoded export document.
	 *
	 * @return array{imported:array,failed:array}|WP_Error Per-rule results, or an error when the document isn't a usable export.
	 */
	public function import( $document ) {
		$error = $this->check_document( $document );

		if ( $error ) {
			return $error;
		}

		$imported = array();
		$failed   = array();

		foreach ( array_values( $document['rules'] ) as $index => $data ) {
			$result = $this->import_rule( $data );

			if ( is_array( $result ) ) {
				$imported[] = array( 'index' => $index ) + $result;
				continue;
			}

			$failed[] = array(
				'index'   => $index,
				'title'   => is_array( $data ) ? sanitize_text_field( (string) ( $data['title'] ?? '' ) ) : '',
				'code'    => $result->get_error_code(),
				'message' => $result->get_error_message(),
			);
		}

		return array(
			'imported' => $imported,
			'failed'   => $failed,
		);
	}

	/**
	 * Why a document can't be imported, if it can't.
	 *
	 * @param mixed $document Decoded export document.
	 *
	 * @return WP_Error|null
	 */
	private function check_document( $document ) {
		if ( ! is_array( $document ) || self::FORMAT !== ( $document['format'] ?? '' ) ) {
			return new WP_Error( 'invalid_import_file', __( 'This file is not a Bogofy rules export.', 'bogofy' ), array( 'status' => 400 ) );
		}

		if ( (int) ( $document['version'] ?? 0 ) > self::FORMAT_VERSION ) {
			return new WP_Error( 'unsupported_import_version', __( 'This file was exported by a newer version of Bogofy. Update Bogofy on this store, then import it again.', 'bogofy' ), array( 'status' => 400 ) );
		}

		if ( ! isset( $document['rules'] ) || ! is_array( $document['rules'] ) ) {
			return new WP_Error( 'invalid_import_file', __( 'This file has no rules in it.', 'bogofy' ), array( 'status' => 400 ) );
		}

		if ( count( $document['rules'] ) > self::MAX_RULES ) {
			return new WP_Error(
				'too_many_rules',
				/* translators: %d: most rules one import may hold */
				sprintf( __( 'A file may hold at most %d rules. Split it and import each part.', 'bogofy' ), self::MAX_RULES ),
				array( 'status' => 400 )
			);
		}

		return null;
	}

	/**
	 * Validate and create one rule.
	 *
	 * @param mixed $data Exported rule.
	 *
	 * @return array{id:int,title:string,missing_products:int[],missing_categories:int[]}|WP_Error
	 */
	private function import_rule( $data ) {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'invalid_rule', __( 'This entry is not a rule.', 'bogofy' ) );
		}

		unset( $data['id'] );

		$rule         = Rule::from_request( $data );
		$rule->status = Rule::STATUS_INACTIVE;
		$valid        = $rule->validate();

		if ( $valid instanceof WP_Error ) {
			return $valid;
		}

		$id = $this->repository->create( $rule );

		if ( false === $id ) {
			return new WP_Error( 'create_failed', __( 'The rule could not be saved.', 'bogofy' ) );
		}

		$conditions = (array) $rule->conditions;

		return array(
			'id'                 => (int) $id,
			'title'              => $rule->title,
			'missing_products'   => $this->missing(
				array_merge( (array) $rule->buy_product_ids, (array) $rule->free_product_ids, (array) ( $conditions['excluded_product_ids'] ?? array() ) ),
				array( $this, 'product_exists' )
			),
			'missing_categories' => $this->missing(
				array_merge( (array) $rule->category_ids, (array) ( $conditions['excluded_category_ids'] ?? array() ) ),
				array( $this, 'category_exists' )
			),
		);
	}

	/**
	 * The IDs that don't exist, each once, in the order given.
	 *
	 * @param int[]    $ids    IDs.
	 * @param callable $exists Whether one ID exists.
	 *
	 * @return int[]
	 */
	private function missing( array $ids, callable $exists ) {
		$missing = array();

		foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
			if ( ! $exists( $id ) ) {
				$missing[] = $id;
			}
		}

		return $missing;
	}

	/**
	 * Whether a product or variation exists on this store.
	 *
	 * @param int $id Product ID.
	 *
	 * @return bool
	 */
	private function product_exists( $id ) {
		if ( ! isset( $this->products[ $id ] ) ) {
			$this->products[ $id ] = (bool) wc_get_product( $id );
		}

		return $this->products[ $id ];
	}

	/**
	 * Whether a product category exists on this store.
	 *
	 * @param int $id Term ID.
	 *
	 * @return bool
	 */
	private function category_exists( $id ) {
		if ( ! isset( $this->categories[ $id ] ) ) {
			$this->categories[ $id ] = (bool) term_exists( $id, 'product_cat' );
		}

		return $this->categories[ $id ];
	}
}
