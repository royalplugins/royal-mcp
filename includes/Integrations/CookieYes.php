<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Undo_Store;
use Royal_MCP\MCP\Support\Envelope;
use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * CookieYes (GDPR Cookie Consent) MCP integration: read the consent setup and
 * edit three kinds of visitor-facing text (banner texts, cookie descriptions,
 * category descriptions) with dry run and undo.
 *
 * Banners, cookies and categories are read through CookieYes's own objects and
 * banners are saved through them. A cookie or category text is written for the
 * one language changed, cleaned as the plugin cleans it, and the plugin's
 * update actions then clear its caches and the page caches as after its own
 * save. Only a site whose banner is stored on the site is edited: when the
 * banner is managed in the CookieYes web app, or the site still runs the
 * plugin's old data format, only the status read is offered.
 *
 * Not offered: switching a banner off or changing which banner is active, the
 * law, regions, consent lifetime or consent behaviour, category consent
 * settings, moving or deleting cookies, Google Consent Mode, consent logs and
 * the web app connection. Account details and the API token are never returned.
 */
class CookieYes {

	const PLUGIN = 'CookieYes';

	/** Banner text fields: argument => [ path in the banner contents, kind ]. */
	const BANNER_FIELDS = [
		'notice_title'              => [ 'notice.elements.title', 'text' ],
		'notice_description'        => [ 'notice.elements.description', 'html' ],
		'button_accept'             => [ 'notice.elements.buttons.elements.accept', 'text' ],
		'button_reject'             => [ 'notice.elements.buttons.elements.reject', 'text' ],
		'button_settings'           => [ 'notice.elements.buttons.elements.settings', 'text' ],
		'button_read_more'          => [ 'notice.elements.buttons.elements.readMore', 'text' ],
		'button_do_not_sell'        => [ 'notice.elements.buttons.elements.donotSell', 'text' ],
		'notice_close_button'       => [ 'notice.elements.closeButton', 'text' ],
		'category_preview_save'     => [ 'categoryPreview.elements.buttons.elements.save', 'text' ],
		'preference_title'          => [ 'preferenceCenter.elements.title', 'text' ],
		'preference_description'    => [ 'preferenceCenter.elements.description', 'html' ],
		'preference_show_more'      => [ 'preferenceCenter.elements.showMore', 'text' ],
		'preference_show_less'      => [ 'preferenceCenter.elements.showLess', 'text' ],
		'category_always_enabled'   => [ 'preferenceCenter.elements.category.elements.alwaysEnabled', 'text' ],
		'category_enable'           => [ 'preferenceCenter.elements.category.elements.enable', 'text' ],
		'category_disable'          => [ 'preferenceCenter.elements.category.elements.disable', 'text' ],
		'preference_accept'         => [ 'preferenceCenter.elements.buttons.elements.accept', 'text' ],
		'preference_save'           => [ 'preferenceCenter.elements.buttons.elements.save', 'text' ],
		'preference_reject'         => [ 'preferenceCenter.elements.buttons.elements.reject', 'text' ],
		'preference_close_button'   => [ 'preferenceCenter.elements.closeButton', 'text' ],
		'optout_title'              => [ 'optoutPopup.elements.title', 'text' ],
		'optout_description'        => [ 'optoutPopup.elements.description', 'html' ],
		'optout_option_title'       => [ 'optoutPopup.elements.optOption.elements.title', 'text' ],
		'optout_option_enable'      => [ 'optoutPopup.elements.optOption.elements.enable', 'text' ],
		'optout_option_disable'     => [ 'optoutPopup.elements.optOption.elements.disable', 'text' ],
		'optout_gpc_description'    => [ 'optoutPopup.elements.gpcOption.elements.description', 'html' ],
		'optout_show_more'          => [ 'optoutPopup.elements.showMore', 'text' ],
		'optout_show_less'          => [ 'optoutPopup.elements.showLess', 'text' ],
		'optout_cancel'             => [ 'optoutPopup.elements.buttons.elements.cancel', 'text' ],
		'optout_confirm'            => [ 'optoutPopup.elements.buttons.elements.confirm', 'text' ],
		'optout_success_text'       => [ 'optoutPopup.elements.optoutSuccess.elements.text', 'text' ],
		'optout_success_subtext'    => [ 'optoutPopup.elements.optoutSuccess.elements.subtext', 'html' ],
		'optout_close_button'       => [ 'optoutPopup.elements.closeButton', 'text' ],
		'revisit_title'             => [ 'revisitConsent.elements.title', 'text' ],
		'audit_header_id'           => [ 'auditTable.elements.headers.elements.id', 'text' ],
		'audit_header_duration'     => [ 'auditTable.elements.headers.elements.duration', 'text' ],
		'audit_header_description'  => [ 'auditTable.elements.headers.elements.description', 'text' ],
		'audit_message'             => [ 'auditTable.elements.message', 'text' ],
		'video_placeholder_title'   => [ 'videoPlaceholder.elements.title', 'text' ],
	];

	/** Labels that must stay filled in: refusing must stay as easy as accepting. */
	const REQUIRED_LABELS = [ 'button_reject', 'button_settings', 'preference_reject' ];

	const TOOL_ARGS = [
		'cookieyes_status'                      => [],
		'cookieyes_get_banner'                  => [ 'banner_id', 'language' ],
		'cookieyes_list_cookies'                => [ 'language', 'category', 'missing_description', 'search', 'page', 'per_page' ],
		'cookieyes_list_categories'             => [ 'language' ],
		'cookieyes_update_banner_text'          => [ 'banner_id', 'language', 'dry_run' ],
		'cookieyes_update_cookie_description'   => [ 'cookie_id', 'description', 'duration', 'language', 'dry_run' ],
		'cookieyes_update_category_description' => [ 'category_id', 'description', 'language', 'dry_run' ],
	];

	public static function is_available() {
		return defined( 'CLI_VERSION' ) && function_exists( 'cky_is_legacy' );
	}

	/** legacy (old data format), web_app (banner managed in the CookieYes web app) or local. */
	public static function mode() {
		if ( cky_is_legacy() || ! class_exists( '\CookieYes\Lite\Admin\Modules\Banners\Includes\Controller' ) || ! function_exists( 'cky_selected_languages' ) ) {
			return 'legacy';
		}
		$settings = class_exists( '\CookieYes\Lite\Admin\Modules\Settings\Includes\Settings' ) ? \CookieYes\Lite\Admin\Modules\Settings\Includes\Settings::get_instance() : null;
		return is_object( $settings ) && true === (bool) $settings->is_connected() ? 'web_app' : 'local';
	}

	public static function get_tools() {
		$language = [ 'type' => 'string', 'description' => 'Language code such as en or de (default: the banner\'s default language). Only languages selected in CookieYes.' ];
		$dry_run  = [ 'type' => 'boolean', 'description' => 'true returns the planned before and after and changes nothing (no undo token). Default false.' ];
		$text_props = [];
		foreach ( self::BANNER_FIELDS as $arg => $def ) {
			$label    = ucfirst( str_replace( '_', ' ', $arg ) );
			$required = in_array( $arg, self::REQUIRED_LABELS, true ) ? ' Cannot be empty.' : '';
			$text_props[ $arg ] = 'html' === $def[1]
				? [ 'type' => 'string', 'description' => $label . ' (up to 5,000 characters). Links, bold, italic, paragraphs and line breaks are kept; other HTML is removed.' . $required ]
				: [ 'type' => 'string', 'description' => $label . ' (plain text, up to 500 characters; HTML is removed).' . $required ];
		}
		return [
			[
				'name'        => 'cookieyes_status',
				'description' => 'CookieYes consent setup at a glance: where the banner is managed (on this site, in the CookieYes web app, or the plugin\'s old data format), whether a banner shows to visitors, the active banner (law, layout, position), regions, consent lifetime, languages, whether Global Privacy Control and Google Consent Mode are on, cookie and category counts (and how many cookies lack a description), and whether consent is logged (logs are kept in the CookieYes web app, so no counts). Account details and the API token are never returned. Read-only.',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'cookieyes_get_banner',
				'description' => 'Read a CookieYes banner\'s texts as stored for one language (or all): notice title and message, button labels, preference centre, opt-out popup, revisit and cookie table texts, plus the list of banners and which one is active. The text field names are the ones cookieyes_update_banner_text takes. Only while the banner is stored on this site. Read-only.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => [
						'banner_id' => [ 'type' => 'integer', 'description' => 'Banner ID (default: the active banner).' ],
						'language'  => [ 'type' => 'string', 'description' => 'Language code, or all (default: the default language).' ],
					],
				],
			],
			[
				'name'        => 'cookieyes_list_cookies',
				'description' => 'List the cookies CookieYes knows about: ID, name, domain, category, description and duration in one language, type and whether it was found by a scan. Paged: {cookies, page, per_page, total, total_pages}. Only while the banner is stored on this site. Read-only.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => [
						'language'            => $language,
						'category'            => [ 'type' => 'string', 'description' => 'Only cookies of this category (slug such as analytics, or its ID).' ],
						'missing_description' => [ 'type' => 'boolean', 'description' => 'Only cookies with no description in that language.' ],
						'search'              => [ 'type' => 'string', 'description' => 'Only cookies whose name contains this text.' ],
						'page'                => [ 'type' => 'integer', 'description' => 'Page number, 1-indexed (default 1).' ],
						'per_page'            => [ 'type' => 'integer', 'description' => 'Cookies per page (default 50, max 100).' ],
					],
				],
			],
			[
				'name'        => 'cookieyes_list_categories',
				'description' => 'List the CookieYes cookie categories: ID, slug, name and description in one language, whether it is necessary (always on), shown on the banner, marked as selling personal data, and its cookie count. Only while the banner is stored on this site. Read-only.',
				'inputSchema' => [ 'type' => 'object', 'additionalProperties' => false, 'properties' => [ 'language' => $language ] ],
			],
			[
				'name'        => 'cookieyes_update_banner_text',
				'description' => 'Change texts on a CookieYes banner in one language: notice title and message, button labels, preference centre, opt-out popup, revisit and cookie table texts. Pass only the fields to change (names from cookieyes_get_banner). The reject and customise labels cannot be left empty. Layout, colours, law, regions and which buttons show are not changed. Only while the banner is stored on this site (refused when it is managed in the CookieYes web app). dry_run true previews. Returns an undo token; the undo is refused when the texts changed again since.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array_merge(
						[
							'banner_id' => [ 'type' => 'integer', 'description' => 'Banner ID from cookieyes_get_banner (default: the active banner).' ],
							'language'  => $language,
							'dry_run'   => $dry_run,
						],
						$text_props
					),
				],
			],
			[
				'name'        => 'cookieyes_update_cookie_description',
				'description' => 'Change how one cookie is described to visitors in one language: its description and duration text (for example 1 year). The cookie\'s category, domain and script blocking are not changed. Only while the banner is stored on this site. dry_run true previews. Returns an undo token; the undo is refused when the text changed again since.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'cookie_id' ],
					'properties'           => [
						'cookie_id'   => [ 'type' => 'integer', 'description' => 'Cookie ID from cookieyes_list_cookies.' ],
						'description' => [ 'type' => 'string', 'description' => 'What the cookie does. Links, bold and italic are kept; other HTML is removed.' ],
						'duration'    => [ 'type' => 'string', 'description' => 'How long the cookie lasts, for example 1 year or session.' ],
						'language'    => $language,
						'dry_run'     => $dry_run,
					],
				],
			],
			[
				'name'        => 'cookieyes_update_category_description',
				'description' => 'Change the description of one CookieYes cookie category in one language, as shown in the preference centre. Whether the category is necessary, shown, or sells personal data is not changed. Only while the banner is stored on this site. dry_run true previews. Returns an undo token; the undo is refused when the text changed again since.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'category_id', 'description' ],
					'properties'           => [
						'category_id' => [ 'type' => 'integer', 'description' => 'Category ID from cookieyes_list_categories.' ],
						'description' => [ 'type' => 'string', 'description' => 'Links, bold, italic and paragraphs are kept; other HTML is removed.' ],
						'language'    => $language,
						'dry_run'     => $dry_run,
					],
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		// The capability check comes first, so callers who could never use these
		// tools are not told whether CookieYes is installed.
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have permission to use CookieYes tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'CookieYes is not active' );
		}
		if ( ! isset( self::TOOL_ARGS[ $name ] ) ) {
			throw new \Exception( 'Unknown CookieYes tool: ' . esc_html( (string) $name ) );
		}
		$args = is_array( $args ) ? $args : [];
		$allowed = self::TOOL_ARGS[ $name ];
		if ( 'cookieyes_update_banner_text' === $name ) {
			$allowed = array_merge( $allowed, array_keys( self::BANNER_FIELDS ) );
		}
		CachePlugins::check_args( $args, $allowed );

		if ( 'cookieyes_status' === $name ) {
			return self::status();
		}
		self::require_local_mode();
		switch ( $name ) {
			case 'cookieyes_get_banner':
				return self::get_banner( $args );
			case 'cookieyes_list_cookies':
				return self::list_cookies( $args );
			case 'cookieyes_list_categories':
				return self::list_categories( $args );
			case 'cookieyes_update_banner_text':
				return self::update_banner_text( $args );
			case 'cookieyes_update_cookie_description':
				return self::update_cookie_description( $args );
			default:
				return self::update_category_description( $args );
		}
	}

	/** Refuses while the banner is not stored on this site. */
	private static function require_local_mode() {
		$mode = self::mode();
		if ( 'legacy' === $mode ) {
			throw new Tool_Refusal( 'cookieyes_legacy_mode', 'This site still uses CookieYes\'s old data format. Open CookieYes in wp-admin and update its data first; until then only cookieyes_status is available. Nothing was changed.' );
		}
		if ( 'web_app' === $mode ) {
			throw new Tool_Refusal( 'cookieyes_managed_in_web_app', 'This site\'s banner is managed in the CookieYes web app, so the copy stored on the site is not what visitors see and changes here would not reach them. Edit it in the CookieYes web app; only cookieyes_status is available here. Nothing was changed.' );
		}
	}

	// ============ Reads ============

	private static function status() {
		$mode = self::mode();
		$out  = [
			'mode'           => $mode,
			'plugin_version' => (string) CLI_VERSION,
		];
		if ( 'legacy' === $mode ) {
			$out['banner_shown'] = null;
			$out['note']         = 'The site still uses CookieYes\'s old data format; open CookieYes in wp-admin to update it. Only this status read is available until then.';
			return $out;
		}
		$settings = \CookieYes\Lite\Admin\Modules\Settings\Includes\Settings::get_instance();
		$plan     = $settings->get( 'account', 'plan' );
		$out['web_app'] = [
			'connected' => 'web_app' === $mode,
			'plan'      => 'web_app' === $mode && is_string( $plan ) && '' !== $plan ? sanitize_key( $plan ) : null,
		];
		$out['consent_logs'] = [
			'enabled' => (bool) $settings->get( 'consent_logs', 'status' ),
			'counts'  => null,
			'reason'  => 'Consent logs are stored in the CookieYes web app, not on this site.',
		];
		$out['languages'] = [
			'default'  => (string) cky_default_language(),
			'selected' => array_values( array_map( 'strval', (array) cky_selected_languages() ) ),
		];
		$gcm = get_option( 'cky_gcm_settings', [] );
		$out['google_consent_mode'] = is_array( $gcm ) && ! empty( $gcm['status'] );
		if ( 'web_app' === $mode ) {
			$out['banner_shown'] = null;
			$out['note']         = 'The banner is managed in the CookieYes web app; the copy stored on this site is not used. Only this status read is available.';
			return $out;
		}

		$active = self::active_banner();
		$out['banner_shown']  = null !== $active;
		$out['active_banner'] = null;
		if ( null !== $active ) {
			$cfg = (array) $active->get_settings();
			$s   = isset( $cfg['settings'] ) && is_array( $cfg['settings'] ) ? $cfg['settings'] : [];
			$beh = isset( $cfg['behaviours'] ) && is_array( $cfg['behaviours'] ) ? $cfg['behaviours'] : [];
			$out['active_banner'] = [
				'id'       => (int) $active->get_id(),
				'name'     => (string) $active->get_name(),
				'law'      => (string) $active->get_law(),
				'type'     => (string) $active->get_type(),
				'position' => isset( $s['position'] ) ? (string) $s['position'] : null,
			];
			$regions = [];
			foreach ( (array) ( $s['ruleSet'] ?? [] ) as $rule ) {
				if ( is_array( $rule ) ) {
					$regions[] = [ 'code' => (string) ( $rule['code'] ?? '' ), 'regions' => array_values( array_map( 'strval', (array) ( $rule['regions'] ?? [] ) ) ) ];
				}
			}
			$out['regions']             = $regions;
			$expiry                     = isset( $s['consentExpiry'] ) && is_array( $s['consentExpiry'] ) ? $s['consentExpiry'] : [];
			$out['consent_expiry_days'] = ! empty( $expiry['status'] ) && isset( $expiry['value'] ) ? (int) $expiry['value'] : null;
			$out['respect_gpc']         = ! empty( $beh['respectGPC']['status'] );
		}
		$cookies   = self::cookie_items();
		$lang      = (string) cky_default_language();
		$undescribed = 0;
		foreach ( $cookies as $item ) {
			$c = new \CookieYes\Lite\Admin\Modules\Cookies\Includes\Cookie( $item );
			$c->set_context( 'edit' );
			if ( '' === trim( wp_strip_all_tags( (string) $c->get_description( $lang ) ) ) ) {
				$undescribed++;
			}
		}
		$out['counts'] = [
			'cookies'                     => count( $cookies ),
			'categories'                  => count( self::category_items() ),
			'cookies_without_description' => $undescribed,
		];
		return $out;
	}

	private static function get_banner( array $args ) {
		$id     = self::banner_id( $args );
		$banner = new \CookieYes\Lite\Admin\Modules\Banners\Includes\Banner( $id );
		$lang   = isset( $args['language'] ) && is_string( $args['language'] ) && 'all' === strtolower( trim( $args['language'] ) ) ? 'all' : self::language( $args );
		$out    = [
			'banner_id' => $id,
			'name'      => (string) $banner->get_name(),
			'law'       => (string) $banner->get_law(),
			'active'    => (bool) $banner->get_status(),
		];
		if ( 'all' === $lang ) {
			$out['texts_by_language'] = [];
			foreach ( (array) $banner->get_contents() as $code => $contents ) {
				$out['texts_by_language'][ (string) $code ] = self::banner_values( (array) $contents, array_keys( self::BANNER_FIELDS ) );
			}
		} else {
			$out['language'] = $lang;
			$out['texts']    = self::banner_values( (array) $banner->get_contents( $lang ), array_keys( self::BANNER_FIELDS ) );
		}
		$out['banners'] = [];
		foreach ( self::banner_items() as $item ) {
			$b = new \CookieYes\Lite\Admin\Modules\Banners\Includes\Banner( (int) $item->banner_id );
			$out['banners'][] = [ 'id' => (int) $item->banner_id, 'name' => (string) $b->get_name(), 'law' => (string) $b->get_law(), 'active' => (bool) $b->get_status(), 'default' => (bool) $b->get_default() ];
		}
		return $out;
	}

	private static function list_cookies( array $args ) {
		$lang = self::language( $args );
		list( $page, $per_page ) = self::paging( $args );
		$cats = [];
		foreach ( self::category_items() as $item ) {
			$cat = new \CookieYes\Lite\Admin\Modules\Cookies\Includes\Cookie_Categories( $item );
			$cats[ (int) $cat->get_id() ] = [ 'id' => (int) $cat->get_id(), 'slug' => (string) $cat->get_slug(), 'name' => (string) $cat->get_name( $lang ) ];
		}
		$filter_cat = null;
		if ( isset( $args['category'] ) && '' !== trim( (string) ( is_scalar( $args['category'] ) ? $args['category'] : '' ) ) ) {
			$want = strtolower( trim( (string) $args['category'] ) );
			foreach ( $cats as $cid => $c ) {
				if ( (string) $cid === $want || strtolower( $c['slug'] ) === $want ) {
					$filter_cat = $cid;
				}
			}
			if ( null === $filter_cat ) {
				throw new Tool_Refusal( 'unknown_category', 'No CookieYes category with that slug or ID (see cookieyes_list_categories).' );
			}
		}
		$search  = isset( $args['search'] ) && is_string( $args['search'] ) ? strtolower( trim( sanitize_text_field( $args['search'] ) ) ) : '';
		$missing = ! empty( $args['missing_description'] ) && CachePlugins::flag( $args, 'missing_description' );
		$rows    = [];
		foreach ( self::cookie_items() as $item ) {
			$c = new \CookieYes\Lite\Admin\Modules\Cookies\Includes\Cookie( $item );
			$c->set_context( 'edit' );
			if ( null !== $filter_cat && (int) $c->get_category() !== $filter_cat ) {
				continue;
			}
			if ( '' !== $search && false === strpos( strtolower( (string) $c->get_name() ), $search ) ) {
				continue;
			}
			$row = self::cookie_row( $c, $lang, $cats );
			if ( $missing && '' !== trim( wp_strip_all_tags( $row['description'] ) ) ) {
				continue;
			}
			$rows[] = $row;
		}
		usort( $rows, static function ( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] ) ?: ( $a['id'] <=> $b['id'] );
		} );
		$total = count( $rows );
		return [
			'language'    => $lang,
			'cookies'     => array_slice( $rows, ( $page - 1 ) * $per_page, $per_page ),
			'page'        => $page,
			'per_page'    => $per_page,
			'total'       => $total,
			'total_pages' => (int) max( 1, ceil( $total / $per_page ) ),
		];
	}

	private static function list_categories( array $args ) {
		$lang   = self::language( $args );
		$counts = [];
		foreach ( self::cookie_items() as $item ) {
			$cid            = (int) ( $item->category ?? 0 );
			$counts[ $cid ] = ( $counts[ $cid ] ?? 0 ) + 1;
		}
		$out = [];
		foreach ( self::category_items() as $item ) {
			$cat   = new \CookieYes\Lite\Admin\Modules\Cookies\Includes\Cookie_Categories( $item );
			$cat->set_context( 'edit' );
			$out[] = self::category_row( $cat, $lang, $counts );
		}
		return [ 'language' => $lang, 'categories' => $out ];
	}

	// ============ Writes ============

	private static function update_banner_text( array $args ) {
		$id     = self::banner_id( $args );
		$lang   = self::language( $args );
		$fields = self::banner_fields( $args );
		if ( [] === $fields ) {
			throw new Tool_Refusal( 'missing_argument', 'Pass at least one banner text field, for example notice_title or button_accept (see cookieyes_get_banner).' );
		}
		$banner   = new \CookieYes\Lite\Admin\Modules\Banners\Includes\Banner( $id );
		$all      = (array) $banner->get_contents();
		$contents = isset( $all[ $lang ] ) && is_array( $all[ $lang ] ) ? $all[ $lang ] : [];
		$before   = self::banner_values( $contents, array_keys( $fields ) );
		foreach ( $fields as $arg => $value ) {
			self::set_path( $contents, self::BANNER_FIELDS[ $arg ][0], $value );
		}
		if ( self::dry_run( $args ) ) {
			$planned = self::banner_values( (array) $banner->sanitize_contents( $contents, $banner->get_translations( $lang ) ), array_keys( $fields ) );
			return Envelope::success(
				sprintf( '[dry-run] %d text field(s) on CookieYes banner %d (%s) would change. Nothing was changed.', count( array_diff_assoc( $planned, $before ) ), $id, $lang ),
				[ 'dry_run' => true, 'banner_id' => $id, 'language' => $lang, 'changed' => $planned !== $before, 'before' => $before, 'after' => $planned ]
			);
		}
		$all[ $lang ] = $contents;
		$banner->set_contents( $all );
		$banner->save();
		$after = self::current_banner_values( $id, $lang, array_keys( $fields ) );
		if ( $after === $before ) {
			return Envelope::success( sprintf( 'CookieYes banner %d already had these texts; nothing changed.', $id ), [ 'dry_run' => false, 'banner_id' => $id, 'language' => $lang, 'changed' => false, 'texts' => $after ] );
		}
		$undo = Undo_Store::store( [
			'op'           => 'cookieyes_update_banner_text',
			'summary'      => sprintf( 'Restore the %s texts of CookieYes banner %d', $lang, $id ),
			'target'       => [ 'banner_id' => $id, 'language' => $lang ],
			'pre_op_state' => [ 'prior_values' => $before, 'applied_values' => $after ],
		] );
		return Envelope::success(
			sprintf( 'Updated %d text field(s) on CookieYes banner %d (%s). Visitors see the change on their next page load; a CDN may need clearing first.', count( array_diff_assoc( $after, $before ) ), $id, $lang ),
			[ 'dry_run' => false, 'banner_id' => $id, 'language' => $lang, 'changed' => true, 'before' => $before, 'after' => $after ],
			$undo ?: null
		);
	}

	private static function update_cookie_description( array $args ) {
		$id   = self::positive_int( $args['cookie_id'] ?? null );
		$lang = self::language( $args );
		if ( $id <= 0 || ! isset( self::cookie_items()[ $id ] ) ) {
			throw new Tool_Refusal( 'unknown_cookie', 'No CookieYes cookie with that ID (see cookieyes_list_cookies).' );
		}
		$changes = [];
		if ( array_key_exists( 'description', $args ) ) {
			$changes['description'] = self::rich_text( 'description', $args['description'], 2000 );
		}
		if ( array_key_exists( 'duration', $args ) ) {
			$changes['duration'] = self::plain_text( 'duration', $args['duration'], 100 );
		}
		if ( [] === $changes ) {
			throw new Tool_Refusal( 'missing_argument', 'Pass description, duration or both.' );
		}
		$cookie = self::cookie_object( $id );
		$before = self::raw_values( 'cookie', $id, $lang, array_keys( $changes ) );
		$name   = (string) $cookie->get_name();
		if ( self::dry_run( $args ) ) {
			$planned = [];
			foreach ( $changes as $k => $v ) {
				$planned[ $k ] = self::stored_form( $v );
			}
			return Envelope::success(
				sprintf( '[dry-run] The %s text of cookie %d (%s) would change. Nothing was changed.', $lang, $id, $name ),
				[ 'dry_run' => true, 'cookie_id' => $id, 'name' => $name, 'language' => $lang, 'changed' => $planned !== $before, 'before' => $before, 'after' => $planned ]
			);
		}
		self::write_raw( 'cookie', $id, $lang, $changes );
		$after = self::raw_values( 'cookie', $id, $lang, array_keys( $changes ) );
		if ( $after === $before ) {
			return Envelope::success( sprintf( 'Cookie %d (%s) already had this text; nothing changed.', $id, $name ), [ 'dry_run' => false, 'cookie_id' => $id, 'name' => $name, 'language' => $lang, 'changed' => false ] );
		}
		$undo = Undo_Store::store( [
			'op'           => 'cookieyes_update_cookie_description',
			'summary'      => sprintf( 'Restore the %s description of CookieYes cookie %d (%s)', $lang, $id, \Royal_MCP\MCP\Support\Change_View::clean_label( $name ) ),
			'target'       => [ 'cookie_id' => $id, 'language' => $lang ],
			'pre_op_state' => [ 'prior_values' => $before, 'applied_values' => $after ],
		] );
		return Envelope::success(
			sprintf( 'Updated the %s description of cookie %d (%s).', $lang, $id, $name ),
			[ 'dry_run' => false, 'cookie_id' => $id, 'name' => $name, 'language' => $lang, 'changed' => true, 'before' => $before, 'after' => $after ],
			$undo ?: null
		);
	}

	private static function update_category_description( array $args ) {
		$id   = self::positive_int( $args['category_id'] ?? null );
		$lang = self::language( $args );
		if ( $id <= 0 || ! isset( self::category_items()[ $id ] ) ) {
			throw new Tool_Refusal( 'unknown_category', 'No CookieYes category with that ID (see cookieyes_list_categories).' );
		}
		if ( ! array_key_exists( 'description', $args ) ) {
			throw new Tool_Refusal( 'missing_argument', 'Pass description.' );
		}
		$text   = self::rich_text( 'description', $args['description'], 2000 );
		$cat    = self::category_object( $id );
		$before = self::raw_values( 'category', $id, $lang, [ 'description' ] );
		$slug   = (string) $cat->get_slug();
		if ( self::dry_run( $args ) ) {
			$planned = [ 'description' => self::stored_form( $text ) ];
			return Envelope::success(
				sprintf( '[dry-run] The %s description of category %s would change. Nothing was changed.', $lang, $slug ),
				[ 'dry_run' => true, 'category_id' => $id, 'slug' => $slug, 'language' => $lang, 'changed' => $planned !== $before, 'before' => $before, 'after' => $planned ]
			);
		}
		self::write_raw( 'category', $id, $lang, [ 'description' => $text ] );
		$after = self::raw_values( 'category', $id, $lang, [ 'description' ] );
		if ( $after === $before ) {
			return Envelope::success( sprintf( 'Category %s already had this description; nothing changed.', $slug ), [ 'dry_run' => false, 'category_id' => $id, 'slug' => $slug, 'language' => $lang, 'changed' => false ] );
		}
		$undo = Undo_Store::store( [
			'op'           => 'cookieyes_update_category_description',
			'summary'      => sprintf( 'Restore the %s description of CookieYes category %s', $lang, $slug ),
			'target'       => [ 'category_id' => $id, 'language' => $lang ],
			'pre_op_state' => [ 'prior_values' => $before, 'applied_values' => $after ],
		] );
		return Envelope::success(
			sprintf( 'Updated the %s description of cookie category %s.', $lang, $slug ),
			[ 'dry_run' => false, 'category_id' => $id, 'slug' => $slug, 'language' => $lang, 'changed' => true, 'before' => $before, 'after' => $after ],
			$undo ?: null
		);
	}

	/** Undo of a banner text, cookie or category description change; refused when it changed again since. */
	public static function undo( array $snapshot ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have permission to change CookieYes settings.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'CookieYes is no longer active, so this change cannot be undone.' );
		}
		self::require_local_mode();
		$op      = (string) ( $snapshot['op'] ?? '' );
		$target  = (array) ( $snapshot['target'] ?? [] );
		$pre     = (array) ( $snapshot['pre_op_state'] ?? [] );
		$prior   = (array) ( $pre['prior_values'] ?? [] );
		$applied = (array) ( $pre['applied_values'] ?? [] );
		$lang    = (string) ( $target['language'] ?? '' );
		if ( ! in_array( $lang, array_map( 'strval', (array) cky_selected_languages() ), true ) ) {
			throw new \Exception( 'That language is no longer selected in CookieYes, so this change cannot be undone.' );
		}

		if ( 'cookieyes_update_banner_text' === $op ) {
			$id = (int) ( $target['banner_id'] ?? 0 );
			if ( ! isset( self::banner_items()[ $id ] ) ) {
				throw new \Exception( 'CookieYes banner ' . (int) $id . ' no longer exists, so there is nothing to undo.' );
			}
			$keys = array_values( array_intersect( array_keys( $applied ), array_keys( self::BANNER_FIELDS ) ) );
			if ( self::current_banner_values( $id, $lang, $keys ) !== array_intersect_key( $applied, array_flip( $keys ) ) ) {
				throw new Tool_Refusal( 'edited_since_write', 'Cannot undo: the texts of CookieYes banner ' . (int) $id . ' changed after the tracked change. Nothing was changed.' );
			}
			$banner = new \CookieYes\Lite\Admin\Modules\Banners\Includes\Banner( $id );
			$all    = (array) $banner->get_contents();
			$contents = isset( $all[ $lang ] ) && is_array( $all[ $lang ] ) ? $all[ $lang ] : [];
			foreach ( $keys as $arg ) {
				if ( array_key_exists( $arg, $prior ) ) {
					self::set_path( $contents, self::BANNER_FIELDS[ $arg ][0], (string) $prior[ $arg ] );
				}
			}
			$all[ $lang ] = $contents;
			$banner->set_contents( $all );
			$banner->save();
			return Envelope::success( sprintf( 'Restored the %s texts of CookieYes banner %d.', $lang, $id ), [ 'undone' => true, 'op' => $op, 'banner_id' => $id, 'language' => $lang ] );
		}

		if ( 'cookieyes_update_cookie_description' === $op ) {
			$id = (int) ( $target['cookie_id'] ?? 0 );
			if ( ! isset( self::cookie_items()[ $id ] ) ) {
				throw new \Exception( 'CookieYes cookie ' . (int) $id . ' no longer exists, so there is nothing to undo.' );
			}
			$keys = array_values( array_intersect( array_keys( $applied ), [ 'description', 'duration' ] ) );
			if ( self::raw_values( 'cookie', $id, $lang, $keys ) !== array_intersect_key( $applied, array_flip( $keys ) ) ) {
				throw new Tool_Refusal( 'edited_since_write', 'Cannot undo: the description of CookieYes cookie ' . (int) $id . ' changed after the tracked change. Nothing was changed.' );
			}
			self::write_raw( 'cookie', $id, $lang, array_map( 'strval', array_intersect_key( $prior, array_flip( $keys ) ) ), true );
			return Envelope::success( sprintf( 'Restored the %s description of CookieYes cookie %d.', $lang, $id ), [ 'undone' => true, 'op' => $op, 'cookie_id' => $id, 'language' => $lang ] );
		}

		if ( 'cookieyes_update_category_description' === $op ) {
			$id = (int) ( $target['category_id'] ?? 0 );
			if ( ! isset( self::category_items()[ $id ] ) ) {
				throw new \Exception( 'CookieYes category ' . (int) $id . ' no longer exists, so there is nothing to undo.' );
			}
			if ( self::raw_values( 'category', $id, $lang, [ 'description' ] ) !== [ 'description' => (string) ( $applied['description'] ?? '' ) ] ) {
				throw new Tool_Refusal( 'edited_since_write', 'Cannot undo: the description of CookieYes category ' . (int) $id . ' changed after the tracked change. Nothing was changed.' );
			}
			self::write_raw( 'category', $id, $lang, [ 'description' => (string) ( $prior['description'] ?? '' ) ], true );
			return Envelope::success( sprintf( 'Restored the %s description of CookieYes category %d.', $lang, $id ), [ 'undone' => true, 'op' => $op, 'category_id' => $id, 'language' => $lang ] );
		}

		throw new \Exception( 'Unsupported CookieYes undo.' );
	}

	/**
	 * One cookie as cookieyes_list_cookies shows it, for checks that compare a
	 * write with what the read showed. Null when there is no such cookie.
	 */
	public static function cookie_view( $id, $lang ) {
		if ( ! self::is_available() || 'local' !== self::mode() || ! isset( self::cookie_items()[ (int) $id ] ) ) {
			return null;
		}
		return [ 'cookies' => [ self::cookie_row( self::cookie_object( (int) $id ), (string) $lang, [] ) ] ];
	}

	/** One category as cookieyes_list_categories shows it, or null. */
	public static function category_view( $id, $lang ) {
		if ( ! self::is_available() || 'local' !== self::mode() || ! isset( self::category_items()[ (int) $id ] ) ) {
			return null;
		}
		return [ 'categories' => [ self::category_row( self::category_object( (int) $id ), (string) $lang, [] ) ] ];
	}

	/** The language a write or read applies to, from the arguments (default: the default language). */
	public static function language( array $args ) {
		$default = (string) cky_default_language();
		if ( ! array_key_exists( 'language', $args ) || null === $args['language'] || '' === $args['language'] ) {
			return $default;
		}
		$lang = is_string( $args['language'] ) ? trim( $args['language'] ) : '';
		if ( ! preg_match( '/^[A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,4})?$/', $lang ) ) {
			throw new Tool_Refusal( 'invalid_language', 'language must be a language code such as en or de.' );
		}
		$selected = array_map( 'strval', (array) cky_selected_languages() );
		if ( ! in_array( $lang, $selected, true ) ) {
			throw new Tool_Refusal( 'language_not_selected', sprintf( 'Language %s is not selected in CookieYes. Selected: %s.', $lang, implode( ', ', $selected ) ) );
		}
		return $lang;
	}

	// ============ Helpers ============

	private static function dry_run( array $args ) {
		return array_key_exists( 'dry_run', $args ) && CachePlugins::flag( $args, 'dry_run' );
	}

	private static function banner_fields( array $args ) {
		$fields = [];
		foreach ( self::BANNER_FIELDS as $arg => $def ) {
			if ( ! array_key_exists( $arg, $args ) ) {
				continue;
			}
			$fields[ $arg ] = 'html' === $def[1] ? self::rich_text( $arg, $args[ $arg ], 5000 ) : self::plain_text( $arg, $args[ $arg ], 500 );
			if ( in_array( $arg, self::REQUIRED_LABELS, true ) && '' === trim( wp_strip_all_tags( $fields[ $arg ] ) ) ) {
				throw new Tool_Refusal( 'reject_button_required', sprintf( '%s cannot be left empty through Royal MCP: consent laws expect refusing to be as easy as accepting. Change its text instead. Nothing was changed.', $arg ) );
			}
		}
		return $fields;
	}

	private static function plain_text( $field, $value, $max ) {
		if ( ! is_string( $value ) || strlen( $value ) > $max ) {
			throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be text of at most %d characters.', esc_html( $field ), (int) $max ) );
		}
		return sanitize_text_field( $value );
	}

	/** Text with links and simple formatting; script and style blocks are dropped with their contents. */
	private static function rich_text( $field, $value, $max ) {
		if ( ! is_string( $value ) || strlen( $value ) > $max ) {
			throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be text of at most %d characters.', esc_html( $field ), (int) $max ) );
		}
		$value = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $value );
		return trim( wp_kses( $value, [
			'a'      => [ 'href' => true, 'target' => true, 'rel' => true ],
			'strong' => [],
			'b'      => [],
			'em'     => [],
			'i'      => [],
			'br'     => [],
			'p'      => [],
		] ) );
	}

	/** The stored values of the given banner fields from one language's contents. */
	private static function banner_values( array $contents, array $fields ) {
		$out = [];
		foreach ( $fields as $arg ) {
			if ( isset( self::BANNER_FIELDS[ $arg ] ) ) {
				$v           = self::get_path( $contents, self::BANNER_FIELDS[ $arg ][0] );
				$out[ $arg ] = is_scalar( $v ) ? (string) $v : '';
			}
		}
		return $out;
	}

	private static function current_banner_values( $id, $lang, array $fields ) {
		$banner = new \CookieYes\Lite\Admin\Modules\Banners\Includes\Banner( (int) $id );
		return self::banner_values( (array) $banner->get_contents( $lang ), $fields );
	}

	private static function get_path( array $data, $path ) {
		foreach ( explode( '.', $path ) as $k ) {
			if ( ! is_array( $data ) || ! array_key_exists( $k, $data ) ) {
				return null;
			}
			$data = $data[ $k ];
		}
		return $data;
	}

	private static function set_path( array &$data, $path, $value ) {
		$ref = &$data;
		foreach ( explode( '.', $path ) as $k ) {
			if ( ! isset( $ref[ $k ] ) || ! is_array( $ref[ $k ] ) ) {
				$ref[ $k ] = [];
			}
			$ref = &$ref[ $k ];
		}
		$ref = $value;
	}

	/** Banner rows keyed by ID. */
	private static function banner_items() {
		$out = [];
		foreach ( (array) \CookieYes\Lite\Admin\Modules\Banners\Includes\Controller::get_instance()->get_items() as $item ) {
			if ( is_object( $item ) && ! empty( $item->banner_id ) ) {
				$out[ (int) $item->banner_id ] = $item;
			}
		}
		ksort( $out );
		return $out;
	}

	/** The banner visitors get: the first one switched on. */
	private static function active_banner() {
		foreach ( self::banner_items() as $id => $item ) {
			$banner = new \CookieYes\Lite\Admin\Modules\Banners\Includes\Banner( (int) $id );
			if ( true === $banner->get_status() ) {
				return $banner;
			}
		}
		return null;
	}

	private static function banner_id( array $args ) {
		$items = self::banner_items();
		if ( array_key_exists( 'banner_id', $args ) && null !== $args['banner_id'] ) {
			$id = self::positive_int( $args['banner_id'] );
			if ( $id <= 0 || ! isset( $items[ $id ] ) ) {
				throw new Tool_Refusal( 'unknown_banner', 'No CookieYes banner with that ID (see cookieyes_get_banner).' );
			}
			return $id;
		}
		$active = self::active_banner();
		if ( null !== $active ) {
			return (int) $active->get_id();
		}
		if ( [] === $items ) {
			throw new Tool_Refusal( 'no_banner', 'CookieYes has no banner yet; open CookieYes in wp-admin once.' );
		}
		return (int) array_key_first( $items );
	}

	/** Cookie rows keyed by ID. */
	private static function cookie_items() {
		$out = [];
		foreach ( (array) \CookieYes\Lite\Admin\Modules\Cookies\Includes\Cookie_Controller::get_instance()->get_items() as $item ) {
			if ( is_object( $item ) && ! empty( $item->cookie_id ) ) {
				$out[ (int) $item->cookie_id ] = $item;
			}
		}
		return $out;
	}

	/** Category rows keyed by ID. */
	private static function category_items() {
		$out = [];
		foreach ( (array) \CookieYes\Lite\Admin\Modules\Cookies\Includes\Category_Controller::get_instance()->get_items() as $item ) {
			if ( is_object( $item ) && ! empty( $item->category_id ) ) {
				$out[ (int) $item->category_id ] = $item;
			}
		}
		ksort( $out );
		return $out;
	}

	private static function cookie_object( $id ) {
		$cookie = new \CookieYes\Lite\Admin\Modules\Cookies\Includes\Cookie( (int) $id );
		$cookie->set_context( 'edit' );
		return $cookie;
	}

	private static function category_object( $id ) {
		$cat = new \CookieYes\Lite\Admin\Modules\Cookies\Includes\Cookie_Categories( (int) $id );
		$cat->set_context( 'edit' );
		return $cat;
	}

	/** Table, ID column and update action of the rows whose texts are edited. */
	const TEXT_ROWS = [
		'cookie'   => [ 'cky_cookies', 'cookie_id', 'cky_after_update_cookie' ],
		'category' => [ 'cky_cookie_categories', 'category_id', 'cky_after_update_cookie_category' ],
	];

	/**
	 * The texts of one row as stored, per language, without the default
	 * translations the plugin's getters fill in for empty languages.
	 */
	private static function raw_texts( $kind, $id ) {
		global $wpdb;
		list( $table, $col ) = self::TEXT_ROWS[ $kind ];
		$cols = 'cookie' === $kind ? 'description, duration' : 'description';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed table and column names
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT {$cols} FROM {$wpdb->prefix}{$table} WHERE {$col} = %d", (int) $id ), ARRAY_A );
		$out = [];
		foreach ( (array) $row as $field => $json ) {
			$decoded       = is_string( $json ) ? json_decode( $json, true ) : null;
			$out[ $field ] = is_array( $decoded ) ? array_map( static function ( $v ) { return is_scalar( $v ) ? (string) $v : ''; }, $decoded ) : [];
		}
		return $out;
	}

	private static function raw_values( $kind, $id, $lang, array $keys ) {
		$raw = self::raw_texts( $kind, $id );
		$out = [];
		foreach ( $keys as $k ) {
			$out[ $k ] = (string) ( $raw[ $k ][ $lang ] ?? '' );
		}
		return $out;
	}

	/** A text as the plugin stores it: its setter's filter, then its getter's cleaning. */
	private static function stored_form( $value ) {
		return stripslashes( wp_kses_post( wp_filter_post_kses( wp_slash( (string) $value ) ) ) );
	}

	/**
	 * Write the given language's texts of one row and leave every other
	 * language exactly as stored (the plugin's own save would also store the
	 * default translations of empty languages). The plugin's update action
	 * then clears its caches and the page caches as after its own save.
	 * An undo passes the stored values back as they were ($as_stored).
	 */
	private static function write_raw( $kind, $id, $lang, array $changes, $as_stored = false ) {
		global $wpdb;
		list( $table, $col, $action ) = self::TEXT_ROWS[ $kind ];
		$raw  = self::raw_texts( $kind, $id );
		$data = [];
		foreach ( $changes as $field => $value ) {
			if ( ! array_key_exists( $field, $raw ) ) {
				continue;
			}
			$texts          = $raw[ $field ];
			$texts[ $lang ] = $as_stored ? (string) $value : self::stored_form( $value );
			$data[ $field ] = (string) wp_json_encode( $texts );
		}
		if ( [] === $data ) {
			return;
		}
		$data['date_modified'] = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$written = $wpdb->update( $wpdb->prefix . $table, $data, [ $col => (int) $id ], array_fill( 0, count( $data ), '%s' ), [ '%d' ] );
		if ( false === $written ) {
			throw new \Exception( 'CookieYes did not store the change.' );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- CookieYes's own update action, taken from the fixed TEXT_ROWS map
		do_action( $action );
		\CookieYes\Lite\Admin\Modules\Cookies\Includes\Cookie_Controller::get_instance()->delete_cache();
		\CookieYes\Lite\Admin\Modules\Cookies\Includes\Category_Controller::get_instance()->delete_cache();
	}

	private static function cookie_row( $c, $lang, array $cats ) {
		$cid  = (int) $c->get_category();
		$desc = (array) $c->get_description();
		$dur  = (array) $c->get_duration();
		return [
			'id'          => (int) $c->get_id(),
			'name'        => (string) $c->get_name(),
			'domain'      => (string) $c->get_domain(),
			'category'    => isset( $cats[ $cid ] ) ? $cats[ $cid ] : ( $cid > 0 ? [ 'id' => $cid ] : null ),
			'description' => isset( $desc[ $lang ] ) ? (string) $desc[ $lang ] : '',
			'duration'    => isset( $dur[ $lang ] ) ? (string) $dur[ $lang ] : '',
			'type'        => (int) $c->get_type(),
			'discovered'  => (bool) $c->is_discovered(),
		];
	}

	private static function category_row( $cat, $lang, array $counts ) {
		$id = (int) $cat->get_id();
		return [
			'id'                  => $id,
			'slug'                => (string) $cat->get_slug(),
			'name'                => (string) $cat->get_name( $lang ),
			'description'         => (string) $cat->get_description( $lang ),
			'necessary'           => (bool) $cat->get_prior_consent(),
			'visible'             => (bool) $cat->get_visibility(),
			'sells_personal_data' => (bool) $cat->get_sell_personal_data(),
			'cookie_count'        => (int) ( $counts[ $id ] ?? 0 ),
		];
	}

	private static function paging( array $args ) {
		$per_page = (int) max( 1, min( is_scalar( $args['per_page'] ?? null ) ? (float) $args['per_page'] : 50, 100 ) );
		$page     = (int) max( 1, min( is_scalar( $args['page'] ?? null ) ? (float) $args['page'] : 1, 1000000 ) );
		return [ $page, $per_page ];
	}

	private static function positive_int( $v ) {
		if ( is_int( $v ) ) {
			return $v;
		}
		return is_string( $v ) && ctype_digit( $v ) ? (int) $v : 0;
	}
}
