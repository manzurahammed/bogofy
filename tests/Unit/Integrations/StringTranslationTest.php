<?php
/**
 * StringTranslation tests.
 *
 * @package Bogofy\Tests\Unit\Integrations
 */

namespace Bogofy\Tests\Unit\Integrations;

use Bogofy\Integrations\StringTranslation;
use Bogofy\Models\Rule;
use Bogofy\Models\RuleRepository;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Class StringTranslationTest
 */
class StringTranslationTest extends TestCase {

	/**
	 * Options written during the test.
	 *
	 * @var array
	 */
	private $options = array();

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		bogo_tests_setup();

		$this->options = array();
		Functions\when( 'get_option' )->alias(
			function ( $name, $default_value = false ) {
				return $this->options[ $name ] ?? $default_value;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->options[ $name ] = $value;
				return true;
			}
		);
	}

	/**
	 * Tear down test fixtures.
	 */
	protected function tearDown(): void {
		// Hook and function expectations are assertions too.
		$this->addToAssertionCount( \Mockery::getContainer()->mockery_getExpectationCount() );
		bogo_tests_teardown();
		parent::tearDown();
	}

	/**
	 * A rule with a message template.
	 *
	 * @param int    $id       Rule ID.
	 * @param string $template Message template.
	 *
	 * @return Rule
	 */
	private function rule( $id, $template ) {
		$rule                   = new Rule();
		$rule->id               = $id;
		$rule->message_template = $template;

		return $rule;
	}

	/**
	 * A repository whose rules are the given ones.
	 *
	 * @param Rule[] $rules Rules.
	 *
	 * @return RuleRepository
	 */
	private function repository( array $rules = array() ) {
		$repository = $this->createMock( RuleRepository::class );
		$repository->method( 'get_all' )->willReturn( $rules );

		return $repository;
	}

	/**
	 * Without WPML or Polylang the template is used as is and nothing is registered.
	 */
	public function test_nothing_changes_without_a_translation_plugin() {
		Actions\expectDone( 'wpml_register_single_string' )->never();

		$translation = new StringTranslation( $this->repository( array( $this->rule( 3, 'Buy {buy_qty}!' ) ) ) );
		$translation->on_rule_saved( 3, $this->rule( 3, 'Buy {buy_qty}!' ) );
		$translation->sync_strings();

		$this->assertSame( 'Buy {buy_qty}!', StringTranslation::translate( $this->rule( 3, 'Buy {buy_qty}!' ) ) );
		$this->assertSame( array(), $this->options );
	}

	/**
	 * With WPML, a saved rule's template is registered under its own name.
	 */
	public function test_wpml_registers_on_save() {
		do_action( 'wpml_loaded' );

		Actions\expectDone( 'wpml_register_single_string' )
			->once()
			->with( 'Bogofy', 'Rule 3 message', 'Buy {buy_qty}, get one free!' );

		( new StringTranslation( $this->repository() ) )->on_rule_saved( 3, $this->rule( 3, 'Buy {buy_qty}, get one free!' ) );
	}

	/**
	 * With WPML, clearing or deleting a rule's template drops its string.
	 */
	public function test_wpml_unregisters_cleared_and_deleted_templates() {
		do_action( 'wpml_loaded' );
		Functions\expect( 'icl_unregister_string' )->twice()->with( 'Bogofy', 'Rule 3 message' );

		$translation = new StringTranslation( $this->repository() );
		$translation->on_rule_saved( 3, $this->rule( 3, '' ) );
		$translation->on_rule_deleted( 3 );
	}

	/**
	 * With WPML, the storefront uses the translation for the current language.
	 */
	public function test_wpml_translation_is_used() {
		do_action( 'wpml_loaded' );

		Filters\expectApplied( 'wpml_translate_single_string' )
			->once()
			->with( 'Buy {buy_qty}!', 'Bogofy', 'Rule 3 message' )
			->andReturn( '¡Compra {buy_qty}!' );

		$this->assertSame( '¡Compra {buy_qty}!', StringTranslation::translate( $this->rule( 3, 'Buy {buy_qty}!' ) ) );
	}

	/**
	 * WPML strings are re-registered in the admin only when the templates changed.
	 */
	public function test_wpml_sync_registers_existing_rules_once() {
		do_action( 'wpml_loaded' );

		Actions\expectDone( 'wpml_register_single_string' )->twice();

		$translation = new StringTranslation(
			$this->repository(
				array(
					$this->rule( 1, 'One' ),
					$this->rule( 2, '' ),
					$this->rule( 4, 'Four' ),
				)
			)
		);
		$translation->sync_strings();
		$translation->sync_strings();

		$this->assertNotEmpty( $this->options[ StringTranslation::FINGERPRINT_OPTION ] );
	}

	/**
	 * With Polylang, every template is registered on each admin load.
	 */
	public function test_polylang_registers_every_admin_load() {
		do_action( 'pll_init' );
		Functions\when( 'pll__' )->returnArg();
		Functions\expect( 'pll_register_string' )->times( 4 )->withAnyArgs();

		$translation = new StringTranslation(
			$this->repository(
				array(
					$this->rule( 1, 'One' ),
					$this->rule( 2, '' ),
					$this->rule( 4, 'Four' ),
				)
			)
		);
		$translation->sync_strings();
		$translation->sync_strings();
	}

	/**
	 * With Polylang, the storefront uses pll__() for the current language.
	 */
	public function test_polylang_translation_is_used() {
		do_action( 'pll_init' );
		Functions\expect( 'pll__' )->once()->with( 'Buy {buy_qty}!' )->andReturn( 'Achetez {buy_qty} !' );

		$this->assertSame( 'Achetez {buy_qty} !', StringTranslation::translate( $this->rule( 3, 'Buy {buy_qty}!' ) ) );
	}

	/**
	 * An empty template stays empty, so the default message is used.
	 */
	public function test_empty_template_is_not_translated() {
		do_action( 'pll_init' );
		Functions\expect( 'pll__' )->never();

		$this->assertSame( '', StringTranslation::translate( $this->rule( 3, '' ) ) );
	}
}
