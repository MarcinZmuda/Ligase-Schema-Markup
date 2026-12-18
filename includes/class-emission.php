<?php
/**
 * Ligase - emission status (does Ligase print its JSON-LD graph, and why not).
 *
 * One source of truth for the decision used by the front-end output, the admin
 * notice and the dashboard. In default mode Ligase stays silent whenever it
 * detects another plugin that may emit schema. It detects that the plugin is
 * ACTIVE, not that it actually prints JSON-LD: when that plugin has its schema
 * switched off (setting or filter), the site ends up with no graph at all.
 * The notice says exactly that instead of guessing what the other plugin does.
 *
 * @package Ligase
 */

defined( 'ABSPATH' ) || exit;

class Ligase_Emission {

	const REASON_FORCE        = 'force_output';
	const REASON_STANDALONE   = 'standalone';
	const REASON_OTHER_PLUGIN = 'other_plugin_active';
	const REASON_NO_CONFLICT  = 'no_conflict';

	/** User meta key holding the plugin-set signature the notice was dismissed for. */
	const DISMISS_META = 'ligase_emission_notice_dismissed';

	/**
	 * Pure decision. No WordPress calls, so it can be unit-tested.
	 *
	 * @param array $opts   Ligase options (ligase_options).
	 * @param array $active Result of Ligase_Suppressor::get_active_seo_plugins().
	 * @return array{emit: bool, reason: string, plugins: string[]}
	 */
	public static function decide( array $opts, array $active ): array {
		if ( ! empty( $opts['force_output'] ) ) {
			return array( 'emit' => true, 'reason' => self::REASON_FORCE, 'plugins' => array() );
		}
		if ( ! empty( $opts['standalone_mode'] ) ) {
			return array( 'emit' => true, 'reason' => self::REASON_STANDALONE, 'plugins' => array() );
		}
		if ( ! empty( $active ) ) {
			$names = array();
			foreach ( $active as $info ) {
				if ( is_array( $info ) && ! empty( $info['name'] ) ) {
					$names[] = (string) $info['name'];
				}
			}
			return array( 'emit' => false, 'reason' => self::REASON_OTHER_PLUGIN, 'plugins' => $names );
		}
		return array( 'emit' => true, 'reason' => self::REASON_NO_CONFLICT, 'plugins' => array() );
	}

	/**
	 * Live status for the current request.
	 *
	 * @return array{emit: bool, reason: string, plugins: string[]}
	 */
	public static function status(): array {
		$opts   = (array) get_option( 'ligase_options', array() );
		$active = class_exists( 'Ligase_Suppressor' ) ? ( new Ligase_Suppressor() )->get_active_seo_plugins() : array();
		return self::decide( $opts, $active );
	}

	/**
	 * Stable signature of the detected plugin set. A dismissed notice comes back
	 * when the set changes (e.g. a new SEO plugin is activated).
	 *
	 * @param array $status Result of decide()/status().
	 */
	public static function signature( array $status ): string {
		$plugins = $status['plugins'] ?? array();
		sort( $plugins );
		return md5( implode( '|', $plugins ) );
	}

	/**
	 * Notice markup for a silent Ligase. Empty string when Ligase emits.
	 *
	 * @param array  $status       Result of decide()/status().
	 * @param string $settings_url URL of the Behaviour tab with the standalone switch.
	 * @param string $dismiss_url  Optional "do not show again" URL (with nonce). Empty = no link.
	 */
	public static function notice_html( array $status, string $settings_url, string $dismiss_url = '' ): string {
		if ( ! empty( $status['emit'] ) ) {
			return '';
		}

		$plugins = implode( ', ', $status['plugins'] ?? array() );

		$html  = '<div class="notice notice-warning ligase-emission-notice">';
		$html .= '<p><strong>' . esc_html__( 'Ligase nie wypisuje danych strukturalnych (JSON-LD).', 'ligase' ) . '</strong> ';
		$html .= esc_html__( 'Powód: wykryto aktywną wtyczkę, która może mieć własną schemę:', 'ligase' ) . ' ' . esc_html( $plugins ) . '.</p>';
		$html .= '<p>' . esc_html__( 'Ligase sprawdza tylko, czy ta wtyczka jest włączona. Nie sprawdza, czy faktycznie wypisuje schemę. Jeśli ma ją wyłączoną w ustawieniach albo filtrem, strony zostają bez żadnych danych strukturalnych.', 'ligase' ) . '</p>';
		$html .= '<p>' . esc_html__( 'Co zrobić: otwórz źródło dowolnej strony i poszukaj „application/ld+json”. Jeśli go nie ma, włącz schemę w tamtej wtyczce albo włącz w Ligase tryb samodzielny (standalone) - wtedy Ligase wyłączy schemę tamtej wtyczki i wypisze własny graf.', 'ligase' ) . '</p>';
		$html .= '<p><a class="button button-primary" href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Ustawienia: tryb samodzielny', 'ligase' ) . '</a>';
		if ( '' !== $dismiss_url ) {
			$html .= ' <a class="button" href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Sprawdziłem, nie pokazuj ponownie', 'ligase' ) . '</a>';
		}
		$html .= '</p></div>';

		return $html;
	}
}
