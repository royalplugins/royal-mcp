<?php
namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs term work in the term's own language on multilingual sites.
 *
 * A translation plugin answers term lookups for the language the request is
 * in. A term that belongs to another language is then looked up as its
 * translation, and saving it can be refused because its slug is seen as taken.
 * Switching to the term's language for the duration of the work avoids both.
 * Uses the language hooks translation plugins share; without such a plugin
 * nothing happens.
 */
final class Term_Language {

	/** @var string|null Language to go back to, or null when nothing was switched. */
	private $back = null;

	/**
	 * False when the term exists in the taxonomy and the current user lacks $cap on it. Callers
	 * check this before enter(), so a caller without the right never causes a language switch;
	 * a missing term answers true; the caller's own not-found check handles it.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @param string $cap      edit_term or delete_term.
	 * @return bool
	 */
	public static function allowed( $term_id, $taxonomy, $cap ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed read, must not be translated
		$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s", (int) $term_id, (string) $taxonomy ) );
		return ! $exists || current_user_can( (string) $cap, (int) $term_id );
	}

	/**
	 * Switch to the language of a term. Keep the returned object in a local
	 * variable: the earlier language is restored when it goes out of scope, or
	 * when leave() is called.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @return self
	 */
	public static function enter( $term_id, $taxonomy ) {
		$guard = new self();
		if ( ! has_filter( 'wpml_current_language' ) || ! has_action( 'wpml_switch_language' ) ) {
			return $guard;
		}
		global $wpdb;
		// The row is read directly: a term lookup may already answer with the translation.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed read, must not be translated
		$tt_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s", (int) $term_id, (string) $taxonomy ) );
		if ( ! $tt_id ) {
			return $guard;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by WPML
		$current = apply_filters( 'wpml_current_language', null );
		$own     = apply_filters(
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by WPML
			'wpml_element_language_code',
			null,
			[
				'element_id'   => $tt_id,
				'element_type' => (string) $taxonomy,
			]
		);
		if ( ! is_string( $own ) || '' === $own || ! is_string( $current ) || '' === $current || $own === $current ) {
			return $guard;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by WPML
		do_action( 'wpml_switch_language', $own );
		clean_term_cache( (int) $term_id, (string) $taxonomy );
		$guard->back = $current;
		return $guard;
	}

	/** Go back to the language the request was in. Safe to call more than once. */
	public function leave() {
		if ( null !== $this->back ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by WPML
			do_action( 'wpml_switch_language', $this->back );
			$this->back = null;
		}
	}

	public function __destruct() {
		$this->leave();
	}
}
