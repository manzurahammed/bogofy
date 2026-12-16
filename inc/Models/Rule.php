<?php
/**
 * BOGO Rule data model.
 *
 * @package Bogofy\Models
 */

namespace Bogofy\Models;

/**
 * Class Rule
 *
 * Represents a BOGO rule.
 */
class Rule {

	/**
	 * Rule types.
	 */
	const TYPE_BUY_X_GET_X            = 'buy_x_get_x';
	const TYPE_BUY_X_GET_Y            = 'buy_x_get_y';
	const TYPE_BUY_CAT_GET_FREE       = 'buy_cat_get_free';
	const TYPE_BUY_X_GET_X_DISCOUNTED = 'buy_x_get_x_discounted';
	const TYPE_BUY_MIX_MATCH          = 'buy_mix_match';
	const TYPE_SPEND_GET_GIFT         = 'spend_get_gift';

	/**
	 * Discount types.
	 */
	const DISCOUNT_FREE       = 'free';
	const DISCOUNT_PERCENTAGE = 'percentage';
	const DISCOUNT_FIXED      = 'fixed';

	/**
	 * Apply to types.
	 */
	const APPLY_SPECIFIC_PRODUCTS   = 'specific_products';
	const APPLY_SPECIFIC_CATEGORIES = 'specific_categories';
	const APPLY_ALL_PRODUCTS        = 'all_products';

	/**
	 * Status types.
	 */
	const STATUS_ACTIVE   = 'active';
	const STATUS_INACTIVE = 'inactive';

	/**
	 * Rule ID.
	 *
	 * @var int
	 */
	public $id = 0;

	/**
	 * Rule title.
	 *
	 * @var string
	 */
	public $title = '';

	/**
	 * Rule type.
	 *
	 * @var string
	 */
	public $rule_type = self::TYPE_BUY_X_GET_X;

	/**
	 * Rule status.
	 *
	 * @var string
	 */
	public $status = self::STATUS_ACTIVE;

	/**
	 * Buy quantity.
	 *
	 * @var int
	 */
	public $buy_quantity = 1;

	/**
	 * Free quantity.
	 *
	 * @var int
	 */
	public $free_quantity = 1;

	/**
	 * Discount type.
	 *
	 * @var string
	 */
	public $discount_type = self::DISCOUNT_FREE;

	/**
	 * Discount value: a percentage, or a fixed amount off each unit.
	 *
	 * @var float
	 */
	public $discount_value = 100.00;

	/**
	 * Apply to.
	 *
	 * @var string
	 */
	public $apply_to = self::APPLY_SPECIFIC_PRODUCTS;

	/**
	 * Buy product IDs.
	 *
	 * @var array
	 */
	public $buy_product_ids = array();

	/**
	 * Free product IDs.
	 *
	 * @var array
	 */
	public $free_product_ids = array();

	/**
	 * Category IDs.
	 *
	 * @var array
	 */
	public $category_ids = array();

	/**
	 * Max free quantity.
	 *
	 * @var int|null
	 */
	public $max_free_qty = null;

	/**
	 * Message template.
	 *
	 * @var string
	 */
	public $message_template = '';

	/**
	 * Priority.
	 *
	 * @var int
	 */
	public $priority = 10;

	/**
	 * Most completed orders the rule may apply to in total; null for no limit.
	 *
	 * @since 2.3.0
	 *
	 * @var int|null
	 */
	public $usage_limit = null;

	/**
	 * Most completed orders the rule may apply to per customer; null for no limit.
	 *
	 * @since 2.3.0
	 *
	 * @var int|null
	 */
	public $usage_limit_per_customer = null;

	/**
	 * Whether the rule stops lower-priority rules once it grants something.
	 *
	 * @since 2.3.0
	 *
	 * @var bool
	 */
	public $exclusive = false;

	/**
	 * Start date.
	 *
	 * @var string|null
	 */
	public $start_date = null;

	/**
	 * End date.
	 *
	 * @var string|null
	 */
	public $end_date = null;

	/**
	 * Created at.
	 *
	 * @var string
	 */
	public $created_at = '';

	/**
	 * Updated at.
	 *
	 * @var string
	 */
	public $updated_at = '';

	/**
	 * Number of completed orders that used this rule.
	 *
	 * Running total maintained on order completion; not set from request data.
	 *
	 * @var int
	 */
	public $orders_count = 0;

	/**
	 * Total base-price revenue attributed to this rule across completed orders.
	 *
	 * @var float
	 */
	public $revenue_total = 0.0;

	/**
	 * Cart conditions the rule needs before it applies.
	 *
	 * Keys: min_subtotal (float), min_items (int), excluded_product_ids (int[]),
	 * excluded_category_ids (int[]), exclude_sale_items (bool). Stored as one
	 * JSON column so later conditions don't need schema changes.
	 *
	 * @var array
	 */
	public $conditions = array(
		'min_subtotal'          => 0.0,
		'min_items'             => 0,
		'excluded_product_ids'  => array(),
		'excluded_category_ids' => array(),
		'exclude_sale_items'    => false,
	);

	/**
	 * Quantity tiers, in increasing buy order; empty for a single repeating set.
	 *
	 * Each tier is array{buy:int,free:int}. The highest tier the cart reaches
	 * grants its free quantity once. The first tier is also the rule's
	 * buy_quantity and free_quantity, which older code and messages read.
	 *
	 * @since 2.3.0
	 *
	 * @var array<int,array{buy:int,free:int}>
	 */
	public $tiers = array();

	/**
	 * Create Rule from database row.
	 *
	 * @param object|array $data Database row.
	 *
	 * @return Rule
	 */
	public static function from_db( $data ) {
		$data = (array) $data;
		$rule = new self();

		$rule->id               = absint( $data['id'] ?? 0 );
		$rule->title            = $data['title'] ?? '';
		$rule->rule_type        = $data['rule_type'] ?? self::TYPE_BUY_X_GET_X;
		$rule->status           = $data['status'] ?? self::STATUS_ACTIVE;
		$rule->buy_quantity     = absint( $data['buy_quantity'] ?? 1 );
		$rule->free_quantity    = absint( $data['free_quantity'] ?? 1 );
		$rule->discount_type    = $data['discount_type'] ?? self::DISCOUNT_FREE;
		$rule->discount_value   = floatval( $data['discount_value'] ?? 100.00 );
		$rule->apply_to         = $data['apply_to'] ?? self::APPLY_SPECIFIC_PRODUCTS;
		$rule->buy_product_ids  = self::decode_json( $data['buy_product_ids'] ?? '' );
		$rule->free_product_ids = self::decode_json( $data['free_product_ids'] ?? '' );
		$rule->category_ids     = self::decode_json( $data['category_ids'] ?? '' );
		$rule->max_free_qty     = isset( $data['max_free_qty'] ) ? absint( $data['max_free_qty'] ) : null;
		$rule->message_template = $data['message_template'] ?? '';
		$rule->priority         = absint( $data['priority'] ?? 10 );
		$rule->usage_limit      = self::limit_value( $data['usage_limit'] ?? null );
		$rule->exclusive        = ! empty( $data['exclusive'] );
		$rule->start_date       = $data['start_date'] ?? null;
		$rule->end_date         = $data['end_date'] ?? null;
		$rule->created_at       = $data['created_at'] ?? '';
		$rule->updated_at       = $data['updated_at'] ?? '';
		$rule->orders_count     = absint( $data['orders_count'] ?? 0 );
		$rule->revenue_total    = floatval( $data['revenue_total'] ?? 0 );
		$rule->conditions       = self::normalize_conditions( self::decode_json( $data['conditions'] ?? '' ) );
		$rule->tiers            = self::normalize_tiers( self::decode_json( $data['tiers'] ?? '' ) );

		$rule->usage_limit_per_customer = self::limit_value( $data['usage_limit_per_customer'] ?? null );

		return $rule;
	}

	/**
	 * Create Rule from request data.
	 *
	 * @param array $data Request data.
	 *
	 * @return Rule
	 */
	public static function from_request( $data ) {
		$rule = new self();

		if ( isset( $data['id'] ) ) {
			$rule->id = absint( $data['id'] );
		}

		$rule->title            = sanitize_text_field( $data['title'] ?? '' );
		$rule->rule_type        = sanitize_text_field( $data['rule_type'] ?? self::TYPE_BUY_X_GET_X );
		$rule->status           = sanitize_text_field( $data['status'] ?? self::STATUS_ACTIVE );
		$rule->buy_quantity     = absint( $data['buy_quantity'] ?? 1 );
		$rule->free_quantity    = absint( $data['free_quantity'] ?? 1 );
		$rule->discount_type    = sanitize_text_field( $data['discount_type'] ?? self::DISCOUNT_FREE );
		$rule->discount_value   = floatval( $data['discount_value'] ?? 100.00 );
		$rule->apply_to         = sanitize_text_field( $data['apply_to'] ?? self::APPLY_SPECIFIC_PRODUCTS );
		$rule->buy_product_ids  = array_map( 'absint', (array) ( $data['buy_product_ids'] ?? array() ) );
		$rule->free_product_ids = array_map( 'absint', (array) ( $data['free_product_ids'] ?? array() ) );
		$rule->category_ids     = array_map( 'absint', (array) ( $data['category_ids'] ?? array() ) );
		$rule->max_free_qty     = isset( $data['max_free_qty'] ) && '' !== $data['max_free_qty'] ? absint( $data['max_free_qty'] ) : null;
		$rule->message_template = sanitize_text_field( $data['message_template'] ?? '' );
		$rule->priority         = absint( $data['priority'] ?? 10 );
		$rule->usage_limit      = self::limit_value( $data['usage_limit'] ?? null );
		$rule->exclusive        = (bool) filter_var( $data['exclusive'] ?? false, FILTER_VALIDATE_BOOLEAN );
		$rule->start_date       = ! empty( $data['start_date'] ) ? sanitize_text_field( $data['start_date'] ) : null;
		$rule->end_date         = ! empty( $data['end_date'] ) ? sanitize_text_field( $data['end_date'] ) : null;
		$rule->conditions       = self::normalize_conditions( (array) ( $data['conditions'] ?? array() ) );
		$rule->tiers            = self::normalize_tiers( (array) ( $data['tiers'] ?? array() ) );

		// The first tier is the rule's base set.
		if ( $rule->tiers ) {
			$rule->buy_quantity  = $rule->tiers[0]['buy'];
			$rule->free_quantity = $rule->tiers[0]['free'];
		}

		$rule->usage_limit_per_customer = self::limit_value( $data['usage_limit_per_customer'] ?? null );

		// A spend rule has no trigger product: every paid line counts toward
		// its threshold (conditions.min_subtotal), except excluded products.
		if ( self::TYPE_SPEND_GET_GIFT === $rule->rule_type ) {
			$rule->apply_to        = self::APPLY_ALL_PRODUCTS;
			$rule->buy_product_ids = array();
			$rule->category_ids    = array();
			$rule->buy_quantity    = 1;
			$rule->discount_type   = self::DISCOUNT_FREE;
		}

		return $rule;
	}

	/**
	 * Build an unsaved copy of this rule.
	 *
	 * The copy starts inactive so it can't stack with the original on a live
	 * store before the merchant edits it. Order stats stay with the original.
	 *
	 * @since 2.2.0
	 *
	 * @return Rule
	 */
	public function duplicate() {
		$copy = clone $this;

		$copy->id            = 0;
		$copy->status        = self::STATUS_INACTIVE;
		$copy->orders_count  = 0;
		$copy->revenue_total = 0.0;
		$copy->created_at    = '';
		$copy->updated_at    = '';

		/* translators: %s: title of the rule being duplicated */
		$format = __( '%s (copy)', 'bogofy' );

		// The title column is VARCHAR(255). Shorten the original rather than the
		// result so the copy marker always survives. WordPress polyfills mb_*.
		$room        = max( 0, 255 - mb_strlen( sprintf( $format, '' ) ) );
		$copy->title = sprintf( $format, mb_substr( $this->title, 0, $room ) );

		return $copy;
	}

	/**
	 * Convert rule to array for database storage.
	 *
	 * @return array
	 */
	public function to_db_array() {
		$data = array(
			'title'            => $this->title,
			'rule_type'        => $this->rule_type,
			'status'           => $this->status,
			'buy_quantity'     => $this->buy_quantity,
			'free_quantity'    => $this->free_quantity,
			'discount_type'    => $this->discount_type,
			'discount_value'   => $this->discount_value,
			'apply_to'         => $this->apply_to,
			'buy_product_ids'  => wp_json_encode( $this->buy_product_ids ),
			'free_product_ids' => wp_json_encode( $this->free_product_ids ),
			'category_ids'     => wp_json_encode( $this->category_ids ),
			'max_free_qty'     => $this->max_free_qty,
			'message_template' => $this->message_template,
			'priority'         => $this->priority,
			'start_date'       => $this->start_date,
			'end_date'         => $this->end_date,
			'conditions'       => wp_json_encode( $this->conditions ),
			'tiers'            => $this->tiers ? wp_json_encode( $this->tiers ) : null,
			'usage_limit'      => $this->usage_limit,
			'exclusive'        => $this->exclusive ? 1 : 0,
		);

		$data['usage_limit_per_customer'] = $this->usage_limit_per_customer;

		return $data;
	}

	/**
	 * Convert rule to array for API response.
	 *
	 * @return array
	 */
	public function to_array() {
		$data = array(
			'id'               => $this->id,
			'title'            => $this->title,
			'rule_type'        => $this->rule_type,
			'status'           => $this->status,
			'buy_quantity'     => $this->buy_quantity,
			'free_quantity'    => $this->free_quantity,
			'discount_type'    => $this->discount_type,
			'discount_value'   => $this->discount_value,
			'apply_to'         => $this->apply_to,
			'buy_product_ids'  => $this->buy_product_ids,
			'free_product_ids' => $this->free_product_ids,
			'category_ids'     => $this->category_ids,
			'max_free_qty'     => $this->max_free_qty,
			'message_template' => $this->message_template,
			'priority'         => $this->priority,
			'start_date'       => $this->start_date,
			'end_date'         => $this->end_date,
			'created_at'       => $this->created_at,
			'updated_at'       => $this->updated_at,
			'orders_count'     => (int) $this->orders_count,
			'revenue'          => (float) $this->revenue_total,
			'conditions'       => $this->conditions,
			'tiers'            => $this->tiers,
			'usage_limit'      => $this->usage_limit,
			'exclusive'        => (bool) $this->exclusive,
		);

		$data['usage_limit_per_customer'] = $this->usage_limit_per_customer;

		return $data;
	}

	/**
	 * Validate rule data.
	 *
	 * @return true|\WP_Error
	 */
	public function validate() {
		if ( empty( $this->title ) ) {
			return self::invalid( 'invalid_title', __( 'Rule title is required.', 'bogofy' ) );
		}

		$valid_types = array(
			self::TYPE_BUY_X_GET_X,
			self::TYPE_BUY_X_GET_Y,
			self::TYPE_BUY_CAT_GET_FREE,
			self::TYPE_BUY_X_GET_X_DISCOUNTED,
			self::TYPE_BUY_MIX_MATCH,
			self::TYPE_SPEND_GET_GIFT,
		);

		if ( ! in_array( $this->rule_type, $valid_types, true ) ) {
			return self::invalid( 'invalid_rule_type', __( 'Invalid rule type.', 'bogofy' ) );
		}

		if ( ! in_array( $this->status, array( self::STATUS_ACTIVE, self::STATUS_INACTIVE ), true ) ) {
			return self::invalid( 'invalid_status', __( 'Invalid status.', 'bogofy' ) );
		}

		if ( ! in_array( $this->discount_type, array( self::DISCOUNT_FREE, self::DISCOUNT_PERCENTAGE, self::DISCOUNT_FIXED ), true ) ) {
			return self::invalid( 'invalid_discount_type', __( 'Invalid discount type.', 'bogofy' ) );
		}

		$valid_targets = array(
			self::APPLY_SPECIFIC_PRODUCTS,
			self::APPLY_SPECIFIC_CATEGORIES,
			self::APPLY_ALL_PRODUCTS,
		);

		if ( ! in_array( $this->apply_to, $valid_targets, true ) ) {
			return self::invalid( 'invalid_apply_to', __( 'Invalid product target.', 'bogofy' ) );
		}

		// Tiers first: the first tier is also the base quantities checked below.
		$tiers_valid = $this->validate_tiers();
		if ( true !== $tiers_valid ) {
			return $tiers_valid;
		}

		if ( $this->buy_quantity < 1 ) {
			return self::invalid( 'invalid_buy_quantity', __( 'Buy quantity must be at least 1.', 'bogofy' ) );
		}

		if ( $this->free_quantity < 1 ) {
			return self::invalid( 'invalid_free_quantity', __( 'Free quantity must be at least 1.', 'bogofy' ) );
		}

		// Mix & match: the free items come out of each set, so a set needs room for a paid one.
		if ( self::TYPE_BUY_MIX_MATCH === $this->rule_type ) {
			if ( $this->buy_quantity < 2 ) {
				return self::invalid( 'invalid_buy_quantity', __( 'A mix & match set needs at least 2 items.', 'bogofy' ) );
			}

			if ( $this->free_quantity >= $this->buy_quantity ) {
				return self::invalid( 'invalid_free_quantity', __( 'Free items must be fewer than the items in a set.', 'bogofy' ) );
			}
		}

		if ( self::DISCOUNT_PERCENTAGE === $this->discount_type ) {
			if ( $this->discount_value <= 0 || $this->discount_value > 100 ) {
				return self::invalid( 'invalid_discount', __( 'Discount percentage must be between 1 and 100.', 'bogofy' ) );
			}
		}

		foreach ( array( $this->usage_limit, $this->usage_limit_per_customer ) as $limit ) {
			if ( null !== $limit && $limit < 1 ) {
				return self::invalid( 'invalid_usage_limit', __( 'A usage limit must be at least 1, or empty for no limit.', 'bogofy' ) );
			}
		}

		if ( self::DISCOUNT_FIXED === $this->discount_type ) {
			if ( self::TYPE_BUY_X_GET_X_DISCOUNTED !== $this->rule_type ) {
				return self::invalid( 'invalid_discount_type', __( 'A fixed amount off is only available for Buy X Get X Discounted rules.', 'bogofy' ) );
			}

			if ( $this->discount_value <= 0 ) {
				return self::invalid( 'invalid_discount', __( 'Discount amount must be greater than zero.', 'bogofy' ) );
			}
		}

		$start = $this->start_date ? self::parse_date( $this->start_date ) : null;
		$end   = $this->end_date ? self::parse_date( $this->end_date ) : null;

		if ( false === $start || false === $end ) {
			return self::invalid( 'invalid_date', __( 'Invalid start or end date.', 'bogofy' ) );
		}

		if ( $start && $end && $end < $start ) {
			return self::invalid( 'invalid_date_range', __( 'End date must be after the start date.', 'bogofy' ) );
		}

		if ( $this->conditions['min_subtotal'] < 0 ) {
			return self::invalid( 'invalid_min_subtotal', __( 'Minimum subtotal cannot be negative.', 'bogofy' ) );
		}

		if ( $this->conditions['min_items'] < 0 ) {
			return self::invalid( 'invalid_min_items', __( 'Minimum items cannot be negative.', 'bogofy' ) );
		}

		if ( self::TYPE_SPEND_GET_GIFT === $this->rule_type ) {
			if ( $this->conditions['min_subtotal'] <= 0 ) {
				return self::invalid( 'invalid_spend_threshold', __( 'Enter the amount customers must spend to get the gift.', 'bogofy' ) );
			}

			if ( empty( $this->free_product_ids ) ) {
				return self::invalid( 'invalid_gift_products', __( 'Choose at least one gift product.', 'bogofy' ) );
			}
		}

		return true;
	}

	/**
	 * Parse a date the DATETIME columns can store.
	 *
	 * Formatting the result back rejects overflow dates like 2026-02-30, and the
	 * fixed formats reject relative text like "tomorrow" that strtotime() allows.
	 *
	 * @param string $value Date from the admin form or the database.
	 *
	 * @return int|false Timestamp, or false when the date is invalid.
	 */
	private static function parse_date( $value ) {
		foreach ( array( 'Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s', 'Y-m-d' ) as $format ) {
			$date = \DateTime::createFromFormat( '!' . $format, $value, new \DateTimeZone( 'UTC' ) );

			if ( $date && $date->format( $format ) === $value ) {
				return $date->getTimestamp();
			}
		}

		return false;
	}

	/**
	 * Build a validation error the REST API reports as a 400, not a 500.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 *
	 * @return \WP_Error
	 */
	private static function invalid( $code, $message ) {
		return new \WP_Error( $code, $message, array( 'status' => 400 ) );
	}

	/**
	 * Whether the cart applies the rule right now: active, within its dates
	 * (store time) and under its total usage limit.
	 *
	 * Matches RuleRepository::STATUS_LIVE.
	 *
	 * @since 2.3.0
	 *
	 * @return bool
	 */
	public function is_live() {
		return $this->is_active() && ( null === $this->usage_limit || (int) $this->orders_count < (int) $this->usage_limit );
	}

	/**
	 * Check if rule is currently active (considering dates).
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( self::STATUS_ACTIVE !== $this->status ) {
			return false;
		}

		$now = current_time( 'mysql' );

		if ( $this->start_date && $now < $this->start_date ) {
			return false;
		}

		if ( $this->end_date && $now > $this->end_date ) {
			return false;
		}

		return true;
	}

	/**
	 * Check whether the rule's exclusions rule out a product.
	 *
	 * Excluded products never count toward the offer or receive it.
	 *
	 * @since 2.2.0
	 *
	 * @param int[] $product_ids  The product ID and, for variations, its parent ID.
	 * @param int[] $category_ids The product's category IDs.
	 * @param bool  $on_sale      Whether the product is on sale.
	 *
	 * @return bool
	 */
	public function excludes_product( array $product_ids, array $category_ids, $on_sale ) {
		if ( $on_sale && $this->conditions['exclude_sale_items'] ) {
			return true;
		}

		$product_ids  = array_map( 'absint', $product_ids );
		$category_ids = array_map( 'absint', $category_ids );

		return ! empty( array_intersect( $product_ids, $this->conditions['excluded_product_ids'] ) ) ||
			! empty( array_intersect( $category_ids, $this->conditions['excluded_category_ids'] ) );
	}

	/**
	 * A stored or submitted usage limit: null when empty, otherwise an integer.
	 *
	 * Negative values are kept so validate() can reject them.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int|null
	 */
	private static function limit_value( $value ) {
		if ( null === $value || '' === $value ) {
			return null;
		}

		return (int) $value;
	}

	/**
	 * The discount this rule takes off one unit at the given price.
	 *
	 * A fixed amount never exceeds the price, so a line can't go below zero.
	 * Buy X Get X Discounted rules apply their value as a percentage unless it
	 * is a fixed amount, even when stored as "free": rules saved that way by
	 * the edit form have always been priced from their value.
	 *
	 * @since 2.3.0
	 *
	 * @param float $price Unit price before the discount.
	 *
	 * @return float
	 */
	public function discount_amount( $price ) {
		$price = max( 0.0, (float) $price );

		if ( self::DISCOUNT_FIXED === $this->discount_type ) {
			return min( (float) $this->discount_value, $price );
		}

		if ( self::DISCOUNT_FREE === $this->discount_type && self::TYPE_BUY_X_GET_X_DISCOUNTED !== $this->rule_type ) {
			return $price;
		}

		return ( $price * (float) $this->discount_value ) / 100;
	}

	/**
	 * Whether the rule excludes anything, so callers can skip product lookups.
	 *
	 * @since 2.2.0
	 *
	 * @return bool
	 */
	public function has_exclusions() {
		return $this->conditions['exclude_sale_items'] ||
			! empty( $this->conditions['excluded_product_ids'] ) ||
			! empty( $this->conditions['excluded_category_ids'] );
	}

	/**
	 * Fill in and type the conditions, so legacy rows with no conditions work.
	 *
	 * Negative minimums are kept so validate() can reject them.
	 *
	 * @param array $raw Conditions from the database or the request.
	 *
	 * @return array
	 */
	private static function normalize_conditions( array $raw ) {
		return array(
			'min_subtotal'          => isset( $raw['min_subtotal'] ) && '' !== $raw['min_subtotal'] ? round( (float) $raw['min_subtotal'], 2 ) : 0.0,
			'min_items'             => isset( $raw['min_items'] ) && '' !== $raw['min_items'] ? (int) $raw['min_items'] : 0,
			'excluded_product_ids'  => array_values( array_filter( array_map( 'absint', (array) ( $raw['excluded_product_ids'] ?? array() ) ) ) ),
			'excluded_category_ids' => array_values( array_filter( array_map( 'absint', (array) ( $raw['excluded_category_ids'] ?? array() ) ) ) ),
			'exclude_sale_items'    => ! empty( $raw['exclude_sale_items'] ) && 'false' !== $raw['exclude_sale_items'],
		);
	}

	/**
	 * The distinct gift product IDs, in the order the merchant listed them.
	 *
	 * @since 2.2.0
	 *
	 * @return int[]
	 */
	public function gift_product_ids() {
		return array_values( array_unique( array_filter( array_map( 'intval', (array) $this->free_product_ids ) ) ) );
	}

	/**
	 * Whether the shopper may choose which gift product they receive.
	 *
	 * Only rules that grant a specific gift product, and list more than one.
	 *
	 * @since 2.2.0
	 *
	 * @return bool
	 */
	public function offers_gift_choice() {
		return $this->grants_gift_product() && count( $this->gift_product_ids() ) > 1;
	}

	/**
	 * Whether the rule grants gifts from its own gift product list.
	 *
	 * @since 2.3.0
	 *
	 * @return bool
	 */
	public function grants_gift_product() {
		return in_array( $this->rule_type, array( self::TYPE_BUY_X_GET_Y, self::TYPE_BUY_CAT_GET_FREE, self::TYPE_SPEND_GET_GIFT ), true );
	}

	/**
	 * Whether the rule discounts lines already in the cart instead of adding gift lines.
	 *
	 * @since 2.3.0
	 *
	 * @return bool
	 */
	public function discounts_in_place() {
		return in_array( $this->rule_type, array( self::TYPE_BUY_X_GET_X_DISCOUNTED, self::TYPE_BUY_MIX_MATCH ), true );
	}

	/**
	 * Check the tiers: supported type, a free quantity each, increasing buy quantities.
	 *
	 * @return true|\WP_Error
	 */
	private function validate_tiers() {
		if ( ! $this->tiers ) {
			return true;
		}

		if ( ! in_array( $this->rule_type, array( self::TYPE_BUY_X_GET_X, self::TYPE_BUY_X_GET_X_DISCOUNTED ), true ) ) {
			return self::invalid( 'invalid_tiers', __( 'Tiers are only available for Buy X Get X rules.', 'bogofy' ) );
		}

		$previous_buy = 0;

		foreach ( $this->tiers as $tier ) {
			if ( $tier['buy'] < 1 || $tier['free'] < 1 ) {
				return self::invalid( 'invalid_tiers', __( 'Each tier needs a buy and a free quantity of at least 1.', 'bogofy' ) );
			}

			if ( $tier['buy'] <= $previous_buy ) {
				return self::invalid( 'invalid_tiers', __( 'Each tier must need more items than the one before it.', 'bogofy' ) );
			}

			$previous_buy = $tier['buy'];
		}

		return true;
	}

	/**
	 * Normalise stored or submitted tiers into a list of integer buy/free pairs.
	 *
	 * Order is kept as given, so validate() can reject tiers that aren't increasing.
	 *
	 * @param array $raw Raw tiers.
	 *
	 * @return array<int,array{buy:int,free:int}>
	 */
	private static function normalize_tiers( array $raw ) {
		$tiers = array();

		foreach ( $raw as $tier ) {
			$tier = (array) $tier;

			if ( ! isset( $tier['buy'], $tier['free'] ) ) {
				continue;
			}

			$tiers[] = array(
				'buy'  => absint( $tier['buy'] ),
				'free' => absint( $tier['free'] ),
			);
		}

		return $tiers;
	}

	/**
	 * Decode JSON string to array.
	 *
	 * @param string $json JSON string.
	 *
	 * @return array
	 */
	private static function decode_json( $json ) {
		if ( empty( $json ) ) {
			return array();
		}

		$decoded = json_decode( $json, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Get rule type label.
	 *
	 * @return string
	 */
	public function get_type_label() {
		$labels = array(
			self::TYPE_BUY_X_GET_X            => __( 'Buy X Get X Free', 'bogofy' ),
			self::TYPE_BUY_X_GET_Y            => __( 'Buy X Get Y Free', 'bogofy' ),
			self::TYPE_BUY_CAT_GET_FREE       => __( 'Buy from Category Get Free', 'bogofy' ),
			self::TYPE_BUY_X_GET_X_DISCOUNTED => __( 'Buy X Get X Discounted', 'bogofy' ),
			self::TYPE_BUY_MIX_MATCH          => __( 'Mix & Match', 'bogofy' ),
			self::TYPE_SPEND_GET_GIFT         => __( 'Spend X Get a Gift', 'bogofy' ),
		);

		return $labels[ $this->rule_type ] ?? $this->rule_type;
	}
}
