<?php
/**
 * Stand-ins for the WooCommerce order objects the order tests touch.
 *
 * @package Bogofy\Tests\Unit\Orders
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Generic.Classes.OpeningBraceSameLine.ContentAfterBrace

if ( ! class_exists( 'Bogo_Test_Order_Item' ) ) {
	class Bogo_Test_Order_Item {
		public $meta = array();
		private $quantity;

		public function __construct( $quantity = 1 ) {
			$this->quantity = $quantity;
		}

		public function add_meta_data( $key, $value, $unique = false ) {
			$this->meta[ $key ] = $value;
		}

		public function get_meta( $key ) {
			return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
		}

		public function get_quantity() {
			return $this->quantity;
		}
	}
}

if ( ! class_exists( 'WC_Order' ) ) {
	class WC_Order {
		public $items = array();
		public $meta  = array();
		public $saves = 0;

		public function get_items() {
			return $this->items;
		}

		public function get_meta( $key ) {
			return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
		}

		public function update_meta_data( $key, $value ) {
			$this->meta[ $key ] = $value;
		}

		public function delete_meta_data( $key ) {
			unset( $this->meta[ $key ] );
		}

		public function save() {
			++$this->saves;
		}
	}
}

if ( ! class_exists( 'WC_DateTime' ) ) {
	/**
	 * Minimal WooCommerce date.
	 */
	class WC_DateTime extends DateTime {
		/**
		 * Format like WC_DateTime::date().
		 *
		 * @param string $format Format.
		 *
		 * @return string
		 */
		public function date( $format ) {
			return $this->format( $format );
		}
	}
}
