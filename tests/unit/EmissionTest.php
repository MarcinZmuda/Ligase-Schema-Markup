<?php
/**
 * Ligase - emission decision and the "Ligase is silent" notice (2.4.31).
 *
 * Regression for the real case: Yoast active with its schema switched off,
 * Ligase in default mode -> no JSON-LD on the site and nothing in the panel.
 *
 * @package Ligase\Tests
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class EmissionTest extends TestCase {

	private const YOAST = array( 'yoast' => array( 'name' => 'Yoast SEO', 'version' => '27.0' ) );

	protected function setUp(): void {
		MockData::reset();
	}

	public function test_no_options_no_plugins_emits(): void {
		$s = Ligase_Emission::decide( array(), array() );

		$this->assertTrue( $s['emit'] );
		$this->assertSame( Ligase_Emission::REASON_NO_CONFLICT, $s['reason'] );
	}

	public function test_default_mode_with_active_yoast_is_silent_and_names_it(): void {
		$s = Ligase_Emission::decide( array( 'standalone_mode' => '', 'force_output' => '' ), self::YOAST );

		$this->assertFalse( $s['emit'] );
		$this->assertSame( Ligase_Emission::REASON_OTHER_PLUGIN, $s['reason'] );
		$this->assertSame( array( 'Yoast SEO' ), $s['plugins'] );
	}

	public function test_standalone_emits_despite_active_plugin(): void {
		$s = Ligase_Emission::decide( array( 'standalone_mode' => '1' ), self::YOAST );

		$this->assertTrue( $s['emit'] );
		$this->assertSame( Ligase_Emission::REASON_STANDALONE, $s['reason'] );
	}

	public function test_force_output_emits_and_wins_over_standalone(): void {
		$s = Ligase_Emission::decide( array( 'force_output' => '1', 'standalone_mode' => '1' ), self::YOAST );

		$this->assertTrue( $s['emit'] );
		$this->assertSame( Ligase_Emission::REASON_FORCE, $s['reason'] );
	}

	/**
	 * Characterisation, not a design statement: WooCommerce counts as a schema
	 * plugin, so a shop in default mode gets no Ligase graph. The notice must
	 * at least say so.
	 */
	public function test_woocommerce_alone_also_silences_default_mode(): void {
		$wc = array( 'woocommerce_core' => array( 'name' => 'WooCommerce (core JSON-LD)', 'version' => '9.0' ) );
		$s  = Ligase_Emission::decide( array(), $wc );

		$this->assertFalse( $s['emit'] );
		$this->assertSame( array( 'WooCommerce (core JSON-LD)' ), $s['plugins'] );
	}

	public function test_decision_matches_real_suppressor_list(): void {
		// Every KNOWN_PLUGINS entry has a name, so a detected plugin is always named in the notice.
		foreach ( Ligase_Suppressor::KNOWN_PLUGINS as $id => $plugin ) {
			$s = Ligase_Emission::decide( array(), array( $id => array( 'name' => $plugin['name'], 'version' => 'x' ) ) );
			$this->assertFalse( $s['emit'], $id );
			$this->assertSame( array( $plugin['name'] ), $s['plugins'], $id );
		}
	}

	public function test_notice_is_empty_when_ligase_emits(): void {
		$this->assertSame( '', Ligase_Emission::notice_html( Ligase_Emission::decide( array(), array() ), 'https://example.com/s' ) );
		$this->assertSame( '', Ligase_Emission::notice_html( Ligase_Emission::decide( array( 'standalone_mode' => '1' ), self::YOAST ), 'https://example.com/s' ) );
	}

	public function test_notice_names_plugin_and_says_what_is_not_checked(): void {
		$html = Ligase_Emission::notice_html(
			Ligase_Emission::decide( array(), self::YOAST ),
			'https://example.com/wp-admin/admin.php?page=ligase-ustawienia&tab=behavior'
		);

		$this->assertStringContainsString( 'Ligase nie wypisuje danych strukturalnych', $html );
		$this->assertStringContainsString( 'Yoast SEO', $html );
		$this->assertStringContainsString( 'Nie sprawdza, czy faktycznie wypisuje schemę', $html );
		$this->assertStringContainsString( 'application/ld+json', $html );
		$this->assertStringContainsString( 'page=ligase-ustawienia', $html );
		$this->assertStringNotContainsString( 'nie pokazuj ponownie', $html );
	}

	public function test_notice_has_dismiss_link_only_when_given(): void {
		$html = Ligase_Emission::notice_html(
			Ligase_Emission::decide( array(), self::YOAST ),
			'https://example.com/s',
			'https://example.com/wp-admin/admin-post.php?action=ligase_dismiss_emission&_wpnonce=abc'
		);

		$this->assertStringContainsString( 'nie pokazuj ponownie', $html );
		$this->assertStringContainsString( 'action=ligase_dismiss_emission', $html );
	}

	public function test_notice_escapes_plugin_names(): void {
		$s    = Ligase_Emission::decide( array(), array( 'x' => array( 'name' => '<script>alert(1)</script>' ) ) );
		$html = Ligase_Emission::notice_html( $s, 'https://example.com/s' );

		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_signature_ignores_order_and_changes_with_plugin_set(): void {
		$a = array( 'emit' => false, 'plugins' => array( 'Yoast SEO', 'WooCommerce (core JSON-LD)' ) );
		$b = array( 'emit' => false, 'plugins' => array( 'WooCommerce (core JSON-LD)', 'Yoast SEO' ) );
		$c = array( 'emit' => false, 'plugins' => array( 'Yoast SEO' ) );

		$this->assertSame( Ligase_Emission::signature( $a ), Ligase_Emission::signature( $b ) );
		$this->assertNotSame( Ligase_Emission::signature( $a ), Ligase_Emission::signature( $c ) );
	}

	public function test_output_should_render_follows_emission_status(): void {
		$m = new ReflectionMethod( Ligase_Output::class, 'should_render' );
		$m->setAccessible( true );

		// Other tests may define plugin markers (AuditorTest defines WPSEO_VERSION),
		// so compare with the live status instead of assuming a clean environment.
		$this->assertSame( Ligase_Emission::status()['emit'], $m->invoke( null ) );

		MockData::set_option( 'ligase_options', array( 'force_output' => '1' ) );
		$this->assertTrue( $m->invoke( null ) );

		MockData::set_option( 'ligase_options', array( 'standalone_mode' => '1' ) );
		$this->assertTrue( $m->invoke( null ) );
	}
}
