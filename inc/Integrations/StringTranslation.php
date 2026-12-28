<?php
/**
 * WPML and Polylang string translation for rule messages.
 *
 * @package Bogofy\Integrations
 */

namespace Bogofy\Integrations;

use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;

/**
 * Class StringTranslation
 *
 * Makes each rule's custom message template translatable on multilingual
 * stores. Each template is a string named "Rule {id} message" in the
 * "Bogofy" context (WPML) or group (Polylang). The storefront then shows the
 * translation for the shopper's language; placeholders such as {buy_qty} are
 * filled in afterwards, so translators keep them as they are.
 *
 * - WPML keeps registered strings, so a template is registered when its rule
 *   is saved and dropped when it is cleared or the rule is deleted. Admin
 *   loads also re-register every template when they changed since the last
 *   sync, which covers rules saved before WPML was active.
 * - Polylang only lists strings registered during the current request, so
 *   every template is registered on each admin load.
 *
 * With neither plugin active, nothing is registered and templates are used as
 * written.
 *
 * @since 2.3.0
 */
class StringTranslation {

	/**
	 * WPML string context and Polylang string group.
	 *
	 * @var string
	 */
	const CONTEXT = 'Bogofy';

	/**
	 * Option holding a fingerprint of the templates last registered with WPML.
	 *
	 * @var string
	 */
	const FINGERPRINT_OPTION = 'bogofy_wpml_strings_fingerprint';

	/**
	 * Most rules synced on an admin load.
	 *
	 * @var int
	 */
	const MAX_RULES = 1000;

	/**
	 * Rule repository.
	 *
	 * @var RuleRepository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param RuleRepository $repository Rule repository.
	 */
	public function __construct( RuleRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * A rule's message template in the current language.
	 *
	 * @param Rule $rule Rule.
	 *
	 * @return string The translated template, or the template as written.
	 */
	public static function translate( Rule $rule ) {
		$template = (string) $rule->message_template;

		if ( '' === $template ) {
			return '';
		}

		if ( self::wpml_active() ) {
			return (string) apply_filters( 'wpml_translate_single_string', $template, self::CONTEXT, self::name( (int) $rule->id ) );
		}

		if ( self::polylang_active() ) {
			return (string) pll__( $template );
		}

		return $template;
	}

	/**
	 * The string name of a rule's message.
	 *
	 * @param int $rule_id Rule ID.
	 *
	 * @return string
	 */
	public static function name( $rule_id ) {
		return sprintf( 'Rule %d message', (int) $rule_id );
	}

	/**
	 * Register, or drop, a saved rule's template with WPML.
	 *
	 * Hooked to `bogofy_rule_saved`.
	 *
	 * @param int  $rule_id Rule ID.
	 * @param Rule $rule    Saved rule.
	 *
	 * @return void
	 */
	public function on_rule_saved( $rule_id, $rule ) {
		if ( ! self::wpml_active() || ! $rule instanceof Rule ) {
			return;
		}

		if ( '' === (string) $rule->message_template ) {
			$this->wpml_unregister( (int) $rule_id );
			return;
		}

		do_action( 'wpml_register_single_string', self::CONTEXT, self::name( (int) $rule_id ), (string) $rule->message_template );
	}

	/**
	 * Drop a deleted rule's string from WPML.
	 *
	 * Hooked to `bogofy_rule_deleted`.
	 *
	 * @param int $rule_id Rule ID.
	 *
	 * @return void
	 */
	public function on_rule_deleted( $rule_id ) {
		if ( self::wpml_active() ) {
			$this->wpml_unregister( (int) $rule_id );
		}
	}

	/**
	 * Register every template with the active translation plugin.
	 *
	 * Hooked to `admin_init`.
	 *
	 * @return void
	 */
	public function sync_strings() {
		$wpml     = self::wpml_active();
		$polylang = ! $wpml && self::polylang_active() && function_exists( 'pll_register_string' );

		if ( ! $wpml && ! $polylang ) {
			return;
		}

		$templates = $this->templates();

		if ( $polylang ) {
			foreach ( $templates as $rule_id => $template ) {
				pll_register_string( self::name( $rule_id ), $template, self::CONTEXT, false );
			}

			return;
		}

		$fingerprint = hash( 'sha256', (string) wp_json_encode( $templates ) );

		if ( get_option( self::FINGERPRINT_OPTION ) === $fingerprint ) {
			return;
		}

		foreach ( $templates as $rule_id => $template ) {
			do_action( 'wpml_register_single_string', self::CONTEXT, self::name( $rule_id ), $template );
		}

		update_option( self::FINGERPRINT_OPTION, $fingerprint, false );
	}

	/**
	 * Every rule's non-empty template, by rule ID.
	 *
	 * @return string[]
	 */
	private function templates() {
		$templates = array();
		$rules     = $this->repository->get_all(
			array(
				'per_page' => self::MAX_RULES,
				'orderby'  => 'id',
			)
		);

		foreach ( $rules as $rule ) {
			if ( '' !== (string) $rule->message_template ) {
				$templates[ (int) $rule->id ] = (string) $rule->message_template;
			}
		}

		return $templates;
	}

	/**
	 * Drop a rule's string from WPML.
	 *
	 * @param int $rule_id Rule ID.
	 *
	 * @return void
	 */
	private function wpml_unregister( $rule_id ) {
		if ( function_exists( 'icl_unregister_string' ) ) {
			icl_unregister_string( self::CONTEXT, self::name( $rule_id ) );
		}
	}

	/**
	 * Whether WPML has loaded.
	 *
	 * @return bool
	 */
	private static function wpml_active() {
		return (bool) did_action( 'wpml_loaded' );
	}

	/**
	 * Whether Polylang has loaded.
	 *
	 * @return bool
	 */
	private static function polylang_active() {
		return (bool) did_action( 'pll_init' ) && function_exists( 'pll__' );
	}
}
