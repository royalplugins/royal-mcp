<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Antispam Bee: which checks are on, and what it caught.
 *
 * Settings are read through Antispam_Bee::get_options(). The settings rules
 * (the switches each setting needs, country lists, the daily cleanup) mirror
 * Antispam Bee's own settings screen, so a change made here stores the same
 * values that screen would.
 */
class AntispamBee {

	const PLUGIN = 'Antispam Bee';

	/** On/off settings, by the name the tools use => Antispam Bee's option key. */
	const SWITCHES = [
		'trust_approved_commenters' => 'already_commented',
		'trust_gravatar'            => 'gravatar_check',
		'check_comment_time'        => 'time_check',
		'bbcode_check'              => 'bbcode_check',
		'regexp_check'              => 'regexp_check',
		'local_spam_db'             => 'spam_ip',
		'country_check'             => 'country_code',
		'language_check'            => 'translate_api',
		'mark_as_spam'              => 'flag_spam',
		'email_notify'              => 'email_notify',
		'no_notice'                 => 'no_notice',
		'ignore_pings'              => 'ignore_pings',
		'delete_spam_daily'         => 'cronjob_enable',
		'ignore_filter'             => 'ignore_filter',
		'show_reasons'              => 'reasons_enable',
		'dashboard_count'           => 'dashboard_count',
		'dashboard_chart'           => 'dashboard_chart',
	];

	/** Spam reasons Antispam Bee records, by its own keys. */
	const REASONS = [ 'css', 'time', 'empty', 'localdb', 'server', 'country', 'bbcode', 'lang', 'regexp', 'title_is_name', 'manually' ];

	/** Languages its language check takes. */
	const LANGUAGES = [ 'de', 'en', 'fr', 'it', 'es' ];

	public static function is_available() {
		return class_exists( '\\Antispam_Bee' ) && is_callable( [ '\\Antispam_Bee', 'get_options' ] );
	}

	public static function get_tools() {
		return [
			[
				'name'        => 'antispambee_get_status',
				'description' => 'Antispam Bee settings: which spam checks are on (trusted commenters, Gravatar, comment time, BBCode, regular expressions, local spam database, country and language checks), what happens to spam (mark as spam or delete, email notice, daily cleanup after delete_after_days), the country and language lists, the reasons left alone, and its spam counter (counted only while dashboard_count is on). Read-only. Administrators only.',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'antispambee_get_spam_stats',
				'description' => 'What Antispam Bee caught: spam comments now in the spam folder, how many of those it marked in the last days (default 30, max 90) by reason (css, time, empty, localdb, server, country, bbcode, lang, regexp, title_is_name, manually), and its own per-day counts when its dashboard chart is on. No comment text, authors or addresses are returned. Read-only. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'days' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 90, 'description' => 'Days back for the per-reason counts (default 30).' ],
					],
					'additionalProperties' => false,
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have permission to use Antispam Bee tools: they need an administrator.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Antispam Bee is not active' );
		}
		$args = is_array( $args ) ? $args : [];
		switch ( $name ) {
			case 'antispambee_get_status':
				CachePlugins::check_args( $args, [] );
				return self::status();
			case 'antispambee_get_spam_stats':
				CachePlugins::check_args( $args, [ 'days' ] );
				$days = 30;
				if ( array_key_exists( 'days', $args ) ) {
					if ( ! is_numeric( $args['days'] ) || (int) $args['days'] != $args['days'] || (int) $args['days'] < 1 || (int) $args['days'] > 90 ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- "30" and 30 are the same whole number
						throw new Tool_Refusal( 'invalid_argument', 'days must be a whole number from 1 to 90.' );
					}
					$days = (int) $args['days'];
				}
				return self::spam_stats( $days );
			default:
				throw new \Exception( 'Unknown Antispam Bee tool: ' . esc_html( $name ) );
		}
	}

	/** Antispam Bee's stored settings, merged with its defaults. */
	public static function options() {
		$o = \Antispam_Bee::get_options();
		return is_array( $o ) ? $o : [];
	}

	/** A list stored as "DE, FR;US" as upper-case two-letter codes. */
	private static function country_list( $v ) {
		$codes = preg_split( '/[\s,;]+/', strtoupper( (string) $v ), -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_unique( array_filter( (array) $codes, static function ( $c ) {
			return 1 === preg_match( '/^[A-Z]{2}$/', $c );
		} ) ) );
	}

	/** The settings in the shape the tools use. */
	public static function settings_view( array $o ) {
		$out = [];
		foreach ( self::SWITCHES as $label => $key ) {
			$out[ $label ] = ! empty( $o[ $key ] );
		}
		$out['delete_after_days'] = isset( $o['cronjob_interval'] ) ? (int) $o['cronjob_interval'] : 0;
		$out['countries_denied']  = self::country_list( $o['country_denied'] ?? '' );
		$out['countries_allowed'] = self::country_list( $o['country_allowed'] ?? '' );
		$out['languages']         = array_values( array_intersect( (array) ( $o['translate_lang'] ?? [] ), self::LANGUAGES ) );
		$out['ignored_reasons']   = array_values( array_intersect( (array) ( $o['ignore_reasons'] ?? [] ), self::REASONS ) );
		$type                     = (int) ( $o['ignore_type'] ?? 0 );
		$out['ignore_filter_type'] = 1 === $type ? 'comments' : ( 2 === $type ? 'pings' : null );
		return $out;
	}

	private static function status() {
		$o = self::options();
		return [
			'plugin_version'   => CachePlugins::header_version( WP_PLUGIN_DIR . '/antispam-bee/antispam_bee.php' ),
			'settings'         => self::settings_view( $o ),
			'spam_counter'     => ! empty( $o['dashboard_count'] ) ? (int) ( $o['spam_count'] ?? 0 ) : null,
			'next_daily_cleanup' => ( $next = wp_next_scheduled( 'antispam_bee_daily_cronjob' ) ) ? gmdate( 'c', (int) $next ) : null,
		];
	}

	private static function spam_stats( $days ) {
		global $wpdb;
		$from = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a count by reason; no API gives it
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS reason, COUNT(*) AS n FROM {$wpdb->comments} c JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = %s WHERE c.comment_approved = 'spam' AND c.comment_date_gmt >= %s GROUP BY m.meta_value", 'antispam_bee_reason', $from ), ARRAY_A );
		$by   = [];
		foreach ( (array) $rows as $r ) {
			$reason = sanitize_key( (string) $r['reason'] );
			$key    = in_array( $reason, self::REASONS, true ) ? $reason : 'other';
			$by[ $key ] = ( $by[ $key ] ?? 0 ) + (int) $r['n'];
		}
		arsort( $by );
		$o     = self::options();
		$daily = [];
		if ( ! empty( $o['dashboard_chart'] ) && is_array( $o['daily_stats'] ?? null ) ) {
			foreach ( $o['daily_stats'] as $day => $n ) {
				if ( is_numeric( $day ) && is_numeric( $n ) ) {
					$daily[] = [ 'date' => wp_date( 'Y-m-d', (int) $day ), 'spam' => (int) $n ];
				}
			}
		}
		$counts = wp_count_comments();
		return [
			'spam_in_folder'    => (int) ( $counts->spam ?? 0 ),
			'days'              => $days,
			'marked_by_reason'  => $by,
			'marked_total'      => array_sum( $by ),
			'daily'             => $daily,
			'daily_note'        => $daily ? null : 'Antispam Bee keeps per-day counts only while its dashboard chart is on.',
		];
	}

	/**
	 * The stored options after a change, checked and coupled as Antispam Bee's own settings
	 * screen does it. $change uses the tools' names. Throws Tool_Refusal on a bad value.
	 *
	 * @return array [ new options, list of tool-name settings that changed ]
	 */
	public static function plan( array $change ) {
		$o   = self::options();
		$new = $o;
		foreach ( $change as $label => $v ) {
			if ( isset( self::SWITCHES[ $label ] ) ) {
				if ( ! is_bool( $v ) ) {
					throw new Tool_Refusal( 'invalid_argument', $label . ' must be true or false.' );
				}
				$new[ self::SWITCHES[ $label ] ] = $v ? 1 : 0;
				continue;
			}
			switch ( $label ) {
				case 'delete_after_days':
					if ( ! is_int( $v ) || $v < 1 || $v > 365 ) {
						throw new Tool_Refusal( 'invalid_argument', 'delete_after_days must be a whole number from 1 to 365.' );
					}
					$new['cronjob_interval'] = $v;
					break;
				case 'countries_denied':
				case 'countries_allowed':
					if ( ! is_array( $v ) || count( $v ) > 250 ) {
						throw new Tool_Refusal( 'invalid_argument', $label . ' must be a list of two-letter country codes (up to 250).' );
					}
					foreach ( $v as $c ) {
						if ( ! is_string( $c ) || 1 !== preg_match( '/^[A-Za-z]{2}$/', $c ) ) {
							throw new Tool_Refusal( 'invalid_argument', $label . ' must hold two-letter country codes such as DE or US.' );
						}
					}
					$new[ 'countries_denied' === $label ? 'country_denied' : 'country_allowed' ] = implode( ' ', array_values( array_unique( array_map( 'strtoupper', $v ) ) ) );
					break;
				case 'languages':
					if ( ! is_array( $v ) || array_diff( $v, self::LANGUAGES ) ) {
						throw new Tool_Refusal( 'invalid_argument', 'languages must be a list of: ' . implode( ', ', self::LANGUAGES ) . '.' );
					}
					$new['translate_lang'] = array_values( array_unique( $v ) );
					break;
				case 'ignored_reasons':
					if ( ! is_array( $v ) || array_diff( $v, self::REASONS ) ) {
						throw new Tool_Refusal( 'invalid_argument', 'ignored_reasons must be a list of: ' . implode( ', ', self::REASONS ) . '.' );
					}
					$new['ignore_reasons'] = array_values( array_unique( $v ) );
					break;
				case 'ignore_filter_type':
					if ( ! in_array( $v, [ 'comments', 'pings' ], true ) ) {
						throw new Tool_Refusal( 'invalid_argument', 'ignore_filter_type must be comments or pings.' );
					}
					$new['ignore_type'] = 'comments' === $v ? 1 : 2;
					break;
				default:
					throw new Tool_Refusal( 'invalid_argument', 'Unknown setting: ' . sanitize_key( (string) $label ) . '.' );
			}
		}
		// The same couplings Antispam Bee's settings screen applies on save.
		if ( empty( $new['cronjob_interval'] ) ) {
			$new['cronjob_enable'] = 0;
		}
		if ( empty( $new['translate_lang'] ) ) {
			$new['translate_api'] = 0;
		}
		if ( empty( $new['reasons_enable'] ) ) {
			$new['ignore_reasons'] = [];
		}
		if ( '' === trim( (string) ( $new['country_denied'] ?? '' ) ) && '' === trim( (string) ( $new['country_allowed'] ?? '' ) ) ) {
			$new['country_code'] = 0;
		}
		$before  = self::settings_view( $o );
		$after   = self::settings_view( $new );
		$changed = [];
		foreach ( $after as $k => $v ) {
			if ( $before[ $k ] !== $v ) {
				$changed[] = $k;
			}
		}
		return [ $new, $changed ];
	}

	/** Stores options through Antispam Bee and keeps its daily cleanup schedule in step. */
	public static function store( array $new ) {
		$keys = array_merge( array_values( self::SWITCHES ), [ 'cronjob_interval', 'country_denied', 'country_allowed', 'translate_lang', 'ignore_reasons', 'ignore_type' ] );
		\Antispam_Bee::update_options( array_intersect_key( $new, array_flip( $keys ) ) );
		if ( ! empty( $new['cronjob_enable'] ) ) {
			if ( is_callable( [ '\\Antispam_Bee', 'init_scheduled_hook' ] ) ) {
				\Antispam_Bee::init_scheduled_hook();
			}
		} elseif ( is_callable( [ '\\Antispam_Bee', 'clear_scheduled_hook' ] ) ) {
			\Antispam_Bee::clear_scheduled_hook();
		}
	}
}
