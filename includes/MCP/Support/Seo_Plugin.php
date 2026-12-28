<?php
/**
 * Which SEO plugin owns SEO meta on this site — one answer for every tool.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

class Seo_Plugin {

	/** Display names, in the order detect() checks the plugins. */
	const NAMES = [
		'seobolt'  => 'SEObolt',
		'yoast'    => 'Yoast SEO',
		'rankmath' => 'Rank Math',
		'seopress' => 'SEOPress',
		'aioseo'   => 'All in One SEO',
		'siteseo'  => 'SiteSEO',
		'surerank' => 'SureRank',
	];

	/** Prefix of each SEO plugin's own post meta keys. */
	const KEY_PREFIXES = [
		'seobolt'  => '_seobolt_',
		'yoast'    => '_yoast_wpseo_',
		'rankmath' => 'rank_math_',
		'seopress' => '_seopress_',
		'aioseo'   => '_aioseo_',
		'siteseo'  => '_siteseo_',
		'surerank' => 'surerank_settings_',
	];

	/** Main plugin files, free and premium editions. */
	const PLUGIN_FILES = [
		'yoast'    => [ 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ],
		'rankmath' => [ 'seo-by-rank-math/rank-math.php', 'seo-by-rank-math-pro/rank-math-pro.php' ],
		'seopress' => [ 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' ],
		'aioseo'   => [ 'all-in-one-seo-pack/all_in_one_seo_pack.php', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' ],
		'siteseo'  => [ 'siteseo/siteseo.php', 'siteseo-pro/siteseo-pro.php' ],
		'surerank' => [ 'surerank/surerank.php', 'surerank-pro/surerank-pro.php' ],
	];

	/** Post meta key that holds each plugin's noindex flag. */
	const NOINDEX_KEYS = [
		'yoast'    => '_yoast_wpseo_meta-robots-noindex',
		'rankmath' => 'rank_math_robots',
		'aioseo'   => '_aioseo_noindex',
		'seopress' => '_seopress_robots_index',
		'seobolt'  => '_seobolt_robots_noindex',
		'siteseo'  => '_siteseo_robots_index',
		'surerank' => 'surerank_settings_post_no_index',
	];

	/** SureRank's robots settings of a post ('yes', 'no', or '' to follow the site), by flag. */
	const SURERANK_ROBOTS = [
		'noindex'   => 'surerank_settings_post_no_index',
		'nofollow'  => 'surerank_settings_post_no_follow',
		'noarchive' => 'surerank_settings_post_no_archive',
	];

	/** SureRank shows its Facebook fields on X unless this is false. */
	const SURERANK_X_SAME = 'surerank_settings_social[twitter_same_as_facebook]';

	/**
	 * When several SEO plugins are active, the first match wins:
	 * SEObolt, Yoast, Rank Math, SEOPress, AIOSEO, SiteSEO, SureRank.
	 *
	 * @return string A key of NAMES, or 'none'
	 */
	public static function detect() {
		$detected = 'none';
		if ( self::seobolt_active() ) {
			$detected = 'seobolt';
		} elseif ( self::plugin_active( 'yoast', defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' ) ) ) {
			$detected = 'yoast';
		} elseif ( self::plugin_active( 'rankmath', defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) ) {
			$detected = 'rankmath';
		} elseif ( self::plugin_active( 'seopress', defined( 'SEOPRESS_VERSION' ) || function_exists( 'seopress_get_service' ) ) ) {
			$detected = 'seopress';
		} elseif ( self::plugin_active( 'aioseo', defined( 'AIOSEO_VERSION' ) || defined( 'AIOSEO_FILE' ) || function_exists( 'aioseo' ) ) ) {
			$detected = 'aioseo';
		} elseif ( self::plugin_active( 'siteseo', defined( 'SITESEO_VERSION' ) ) ) {
			$detected = 'siteseo';
		} elseif ( self::plugin_active( 'surerank', defined( 'SURERANK_VERSION' ) ) ) {
			$detected = 'surerank';
		}

		/**
		 * Filters the detected SEO plugin.
		 *
		 * @param string $detected Plugin key.
		 */
		$filtered = apply_filters( 'royal_mcp_seo_plugin_detected', $detected );
		return self::is_known( $filtered ) ? $filtered : $detected;
	}

	/** The meta key and, for "key[part]", the entry of the list stored under it (else null). */
	private static function split_key( $key ): array {
		return 1 === preg_match( '/^(surerank_settings_(?:general|social))\\[([a-z_]+)\\]$/', (string) $key, $m ) ? [ $m[1], $m[2] ] : [ (string) $key, null ];
	}

	/** The meta key an SEO field is stored under. */
	public static function base_key( $key ): string {
		return self::split_key( $key )[0];
	}

	/** Whether an SEO field has a stored value. */
	public static function meta_exists( $post_id, $key ): bool {
		list( $key, $part ) = self::split_key( $key );
		if ( null === $part ) {
			return metadata_exists( 'post', (int) $post_id, $key );
		}
		$list = get_post_meta( (int) $post_id, $key, true );
		return is_array( $list ) && array_key_exists( $part, $list );
	}

	/** A stored SEO field, '' when there is none. */
	public static function meta_get( $post_id, $key ) {
		list( $key, $part ) = self::split_key( $key );
		$value = get_post_meta( (int) $post_id, $key, true );
		if ( null === $part ) {
			return $value;
		}
		return is_array( $value ) && isset( $value[ $part ] ) && is_scalar( $value[ $part ] ) ? $value[ $part ] : '';
	}

	/** Store an SEO field (value not slashed); the other entries of a list stay as they are. */
	public static function meta_put( $post_id, $key, $value ) {
		list( $key, $part ) = self::split_key( $key );
		if ( null !== $part ) {
			$list          = get_post_meta( (int) $post_id, $key, true );
			$list          = is_array( $list ) ? $list : [];
			$list[ $part ] = $value;
			$value         = $list;
		}
		return update_post_meta( (int) $post_id, $key, wp_slash( $value ) );
	}

	/** Remove an SEO field; a list left empty is removed too. */
	public static function meta_delete( $post_id, $key ) {
		list( $key, $part ) = self::split_key( $key );
		if ( null === $part ) {
			return delete_post_meta( (int) $post_id, $key );
		}
		$list = get_post_meta( (int) $post_id, $key, true );
		if ( ! is_array( $list ) || ! array_key_exists( $part, $list ) ) {
			return false;
		}
		unset( $list[ $part ] );
		return $list ? update_post_meta( (int) $post_id, $key, wp_slash( $list ) ) : delete_post_meta( (int) $post_id, $key );
	}

	/** An SEO field as the database holds it now, past caches and filters (WriteVerifier::stored_meta()). */
	public static function meta_stored( $post_id, $key ): array {
		list( $key, $part ) = self::split_key( $key );
		$row = WriteVerifier::stored_meta( 'post', (int) $post_id, $key );
		if ( null === $part ) {
			return $row;
		}
		$found = is_array( $row['value'] ) && array_key_exists( $part, $row['value'] );
		return [ 'found' => $found, 'value' => $found ? $row['value'][ $part ] : null ];
	}

	/** Why the current user may not change SEO fields in the active SEO plugin, or ''. */
	public static function write_refusal( $plugin ): string {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- SureRank's own filter for who may change its settings
		return 'surerank' === $plugin && ! apply_filters( 'surerank_content_setting_access', current_user_can( 'manage_options' ) ) ? 'SureRank does not let this user change a page\'s SEO settings.' : '';
	}

	/** Whether a value is one of detect()'s answers. */
	public static function is_known( $key ): bool {
		return 'none' === $key || ( is_string( $key ) && isset( self::NAMES[ $key ] ) );
	}

	/**
	 * Post meta key for each field wp_update_seo_meta routes, per plugin.
	 * noindex and slug are handled separately (NOINDEX_KEYS, post_name).
	 * "key[part]" is one entry of a list stored under that key: read and write
	 * these keys with meta_get(), meta_put() and meta_delete().
	 *
	 * AIOSEO omits og_* (it keeps Open Graph data in its own table). SEObolt has
	 * og_title and og_description only when its social output is loaded.
	 * AIOSEO's authoritative storage is the wp_aioseo_posts table; the post
	 * meta rows below are its import bridge and stay for callers that rely on
	 * them, while its twitter_* fields are left out so they report as
	 * unsupported_fields.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function field_maps() {
		$maps = [
			'yoast'    => [
				'title'               => '_yoast_wpseo_title',
				'description'         => '_yoast_wpseo_metadesc',
				'focus_keyword'       => '_yoast_wpseo_focuskw',
				'og_title'            => '_yoast_wpseo_opengraph-title',
				'og_description'      => '_yoast_wpseo_opengraph-description',
				'twitter_title'       => '_yoast_wpseo_twitter-title',
				'twitter_description' => '_yoast_wpseo_twitter-description',
				'twitter_image'       => '_yoast_wpseo_twitter-image',
			],
			'rankmath' => [
				'title'               => 'rank_math_title',
				'description'         => 'rank_math_description',
				'focus_keyword'       => 'rank_math_focus_keyword',
				'og_title'            => 'rank_math_facebook_title',
				'og_description'      => 'rank_math_facebook_description',
				'twitter_title'       => 'rank_math_twitter_title',
				'twitter_description' => 'rank_math_twitter_description',
				'twitter_image'       => 'rank_math_twitter_image',
			],
			'aioseo'   => [
				'title'               => '_aioseo_title',
				'description'         => '_aioseo_description',
				'focus_keyword'       => '_aioseo_focus_keyphrase',
			],
			'seopress' => [
				'title'               => '_seopress_titles_title',
				'description'         => '_seopress_titles_desc',
				'focus_keyword'       => '_seopress_analysis_target_kw',
				'og_title'            => '_seopress_social_fb_title',
				'og_description'      => '_seopress_social_fb_desc',
				'twitter_title'       => '_seopress_social_twitter_title',
				'twitter_description' => '_seopress_social_twitter_desc',
				'twitter_image'       => '_seopress_social_twitter_img',
			],
			'siteseo'  => [
				'title'               => '_siteseo_titles_title',
				'description'         => '_siteseo_titles_desc',
				'focus_keyword'       => '_siteseo_analysis_target_kw',
				'og_title'            => '_siteseo_social_fb_title',
				'og_description'      => '_siteseo_social_fb_desc',
				'twitter_title'       => '_siteseo_social_twitter_title',
				'twitter_description' => '_siteseo_social_twitter_desc',
				'twitter_image'       => '_siteseo_social_twitter_img',
			],
			'surerank' => [
				'title'               => 'surerank_settings_general[page_title]',
				'description'         => 'surerank_settings_general[page_description]',
				'focus_keyword'       => 'surerank_settings_general[focus_keyword]',
				'og_title'            => 'surerank_settings_social[facebook_title]',
				'og_description'      => 'surerank_settings_social[facebook_description]',
				'twitter_title'       => 'surerank_settings_social[twitter_title]',
				'twitter_description' => 'surerank_settings_social[twitter_description]',
				'twitter_image'       => 'surerank_settings_social[twitter_image_url]',
			],
			'seobolt'  => [
				'title'               => '_seobolt_meta_title',
				'description'         => '_seobolt_meta_description',
				'focus_keyword'       => '_seobolt_focus_keyword',
				'twitter_title'       => '_seobolt_twitter_title',
				'twitter_description' => '_seobolt_twitter_description',
				'twitter_image'       => '_seobolt_twitter_image',
			],
		];
		if ( class_exists( 'SEObolt_Social_Meta' ) ) {
			$maps['seobolt']['og_title']       = '_seobolt_og_title';
			$maps['seobolt']['og_description'] = '_seobolt_og_description';
		}
		return $maps;
	}

	/** Fields beyond the text map: social images by URL or media ID, canonical URL, nofollow and primary category. */
	const EXTRA_FIELDS = [ 'og_image', 'og_image_id', 'twitter_image_id', 'canonical', 'nofollow', 'primary_category' ];

	/**
	 * Where each SEO plugin keeps the extra fields. og / twitter: the image URL key and the
	 * media ID key ('' when the plugin keeps only the URL), the size keys kept beside the image,
	 * and a switch some plugins need before they use the image. A plugin or key missing here
	 * does not support that field (AIOSEO keeps these in its own table).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function extra_keys() {
		return [
			'yoast'    => [
				'og'               => [ 'url' => '_yoast_wpseo_opengraph-image', 'id' => '_yoast_wpseo_opengraph-image-id' ],
				'twitter'          => [ 'url' => '_yoast_wpseo_twitter-image', 'id' => '_yoast_wpseo_twitter-image-id' ],
				'canonical'        => '_yoast_wpseo_canonical',
				'nofollow'         => '_yoast_wpseo_meta-robots-nofollow',
				'primary_category' => '_yoast_wpseo_primary_category',
			],
			'rankmath' => [
				'og'               => [ 'url' => 'rank_math_facebook_image', 'id' => 'rank_math_facebook_image_id' ],
				// Rank Math shows the Facebook image on X unless this switch is off.
				'twitter'          => [ 'url' => 'rank_math_twitter_image', 'id' => 'rank_math_twitter_image_id', 'switch' => [ 'rank_math_twitter_use_facebook', 'off' ] ],
				'canonical'        => 'rank_math_canonical_url',
				'nofollow'         => 'rank_math_robots',
				'primary_category' => 'rank_math_primary_category',
			],
			'seopress' => [
				'og'               => [ 'url' => '_seopress_social_fb_img', 'id' => '_seopress_social_fb_img_attachment_id', 'width' => '_seopress_social_fb_img_width', 'height' => '_seopress_social_fb_img_height' ],
				'twitter'          => [ 'url' => '_seopress_social_twitter_img', 'id' => '_seopress_social_twitter_img_attachment_id', 'width' => '_seopress_social_twitter_img_width', 'height' => '_seopress_social_twitter_img_height' ],
				'canonical'        => '_seopress_robots_canonical',
				'nofollow'         => '_seopress_robots_follow',
				'primary_category' => '_seopress_robots_primary_cat',
			],
			'siteseo'  => [
				'og'               => [ 'url' => '_siteseo_social_fb_img', 'id' => '_siteseo_social_fb_img_attachment_id', 'width' => '_siteseo_social_fb_img_width', 'height' => '_siteseo_social_fb_img_height' ],
				'twitter'          => [ 'url' => '_siteseo_social_twitter_img', 'id' => '_siteseo_social_twitter_img_attachment_id', 'width' => '_siteseo_social_twitter_img_width', 'height' => '_siteseo_social_twitter_img_height' ],
				'canonical'        => '_siteseo_robots_canonical',
				'nofollow'         => '_siteseo_robots_follow',
				'primary_category' => '_siteseo_robots_primary_cat',
			],
			'surerank' => [
				'og'        => [ 'url' => 'surerank_settings_social[facebook_image_url]', 'id' => 'surerank_settings_social[facebook_image_id]', 'width' => 'surerank_settings_social[facebook_image_width]', 'height' => 'surerank_settings_social[facebook_image_height]' ],
				'twitter'   => [ 'url' => 'surerank_settings_social[twitter_image_url]', 'id' => 'surerank_settings_social[twitter_image_id]' ],
				'canonical' => 'surerank_settings_general[canonical_url]',
				'nofollow'  => 'surerank_settings_post_no_follow',
			],
			'seobolt'  => [
				'og'        => [ 'url' => '_seobolt_og_image', 'id' => '' ],
				'twitter'   => [ 'url' => '_seobolt_twitter_image', 'id' => '' ],
				'canonical' => '_seobolt_canonical_url',
				'nofollow'  => '_seobolt_robots_nofollow',
			],
		];
	}

	/**
	 * A wp_get_seo_meta reply with every field wp_update_seo_meta can write: twitter_image and the
	 * extra fields as stored, plus the primary category's name. Fields the plugin does not keep are
	 * null and listed in unsupported_fields.
	 */
	public static function with_read_extras( array $reply ) {
		$plugin      = (string) ( $reply['plugin'] ?? '' );
		$post_id     = (int) ( $reply['post_id'] ?? 0 );
		$unsupported = [];
		$map         = self::field_maps()[ $plugin ] ?? [];
		if ( isset( $map['twitter_image'] ) ) {
			$reply['twitter_image'] = (string) self::meta_get( $post_id, $map['twitter_image'] );
		} else {
			$reply['twitter_image'] = null;
			$unsupported[]          = 'twitter_image';
		}
		foreach ( self::EXTRA_FIELDS as $field ) {
			if ( self::extra_supported( $plugin, $field ) ) {
				$reply[ $field ] = self::read_extra( $plugin, $post_id, $field );
			} else {
				$reply[ $field ] = null;
				$unsupported[]   = $field;
			}
		}
		$reply['primary_category_name'] = null;
		if ( null !== $reply['primary_category'] ) {
			$term = (int) $reply['primary_category'] > 0 ? get_term( (int) $reply['primary_category'], 'category' ) : null;
			$reply['primary_category_name'] = $term instanceof \WP_Term ? (string) $term->name : '';
		}
		if ( $unsupported ) {
			$reply['unsupported_fields'] = array_values( array_unique( array_merge( (array) ( $reply['unsupported_fields'] ?? [] ), $unsupported ) ) );
		}
		return $reply;
	}

	/** Whether SiteSEO or SureRank holds noindex for the post itself. SiteSEO takes any value but '' and '0' as on. */
	public static function own_noindex( $plugin, $post_id ): bool {
		$value = get_post_meta( (int) $post_id, self::NOINDEX_KEYS[ $plugin ], true );
		return 'surerank' === $plugin ? 'yes' === $value : ! empty( $value );
	}

	/** Set or clear SiteSEO's noindex on a post (cleared: the site's own setting applies). SureRank's goes through surerank_robots_writes(). */
	public static function siteseo_set_noindex( $post_id, $on ) {
		if ( $on ) {
			update_post_meta( (int) $post_id, self::NOINDEX_KEYS['siteseo'], 'yes' );
		} else {
			delete_post_meta( (int) $post_id, self::NOINDEX_KEYS['siteseo'] );
		}
	}

	/** One of SureRank's site-wide settings (its own defaults included), or null. */
	public static function surerank_setting( $name ) {
		return is_callable( [ '\SureRank\Inc\Functions\Settings', 'get' ] ) ? \SureRank\Inc\Functions\Settings::get( (string) $name ) : null;
	}

	/** Robots flags SureRank gives the post's type when the post sets none of its own: flag => bool. */
	public static function surerank_type_robots( $post_type ): array {
		$out = [];
		foreach ( [ 'noindex' => 'no_index', 'nofollow' => 'no_follow', 'noarchive' => 'no_archive' ] as $flag => $name ) {
			$out[ $flag ] = in_array( (string) $post_type, (array) self::surerank_setting( $name ), true );
		}
		return $out;
	}

	/**
	 * Meta values that set SureRank robots flags on a post. SureRank uses the post type's flags only
	 * while a post has none of its own, so a flag nobody asked to change is written too when setting
	 * or clearing another one would change it.
	 *
	 * @param array<string, bool|null> $want Flag => on, off, or null to follow the site.
	 * @return array<string, string|null> Meta key => 'yes', 'no', or null to remove.
	 */
	public static function surerank_robots_writes( $post_id, array $want ): array {
		$site = self::surerank_type_robots( get_post_type( (int) $post_id ) );
		$rows = [];
		foreach ( self::SURERANK_ROBOTS as $flag => $key ) {
			$rows[ $flag ] = (string) get_post_meta( (int) $post_id, $key, true );
		}
		$served = static function ( array $rows ) use ( $site ) {
			$own = array_filter( $rows );
			return $own ? array_map( static function ( $row ) {
				return 'yes' === $row;
			}, $rows ) : $site;
		};
		$goal = $served( $rows );
		$new  = $rows;
		foreach ( $want as $flag => $on ) {
			$goal[ $flag ] = null === $on ? $site[ $flag ] : (bool) $on;
			$new[ $flag ]  = $on ? 'yes' : ( false === $on && $site[ $flag ] ? 'no' : '' );
		}
		// The first value written can change what the others mean, so go round until all are as meant.
		for ( $round = 0; $round < 4 && $served( $new ) !== $goal; $round++ ) {
			$now = $served( $new );
			foreach ( $goal as $flag => $on ) {
				if ( $now[ $flag ] !== $on ) {
					$new[ $flag ] = $on ? 'yes' : 'no';
				}
			}
		}
		$out = [];
		foreach ( self::SURERANK_ROBOTS as $flag => $key ) {
			if ( array_key_exists( $flag, $want ) || $new[ $flag ] !== $rows[ $flag ] ) {
				$out[ $key ] = '' === $new[ $flag ] ? null : $new[ $flag ];
			}
		}
		return $out;
	}

	/** SiteSEO's title settings (templates and robots per post type), or an empty list while its Titles feature is off. */
	public static function siteseo_titles(): array {
		$toggles = get_option( 'siteseo_toggle' );
		$titles  = get_option( 'siteseo_titles_option_name' );
		return is_array( $toggles ) && ! empty( $toggles['toggle-titles'] ) && is_array( $titles ) ? $titles : [];
	}

	/** Whether SiteSEO serves the post as noindex: the post's own setting or password, its post type's setting, or the whole site's. */
	public static function siteseo_serves_noindex( \WP_Post $post ): bool {
		$toggles  = get_option( 'siteseo_toggle' );
		$advanced = get_option( 'siteseo_advanced_option_name' );
		// SiteSEO prints no robots tag of its own with its titles module off or this switch on.
		if ( ! is_array( $toggles ) || empty( $toggles['toggle-titles'] ) || ( is_array( $advanced ) && ! empty( $advanced['appearance_adminbar_noindex'] ) ) ) {
			return false;
		}
		$titles = self::siteseo_titles();
		return '' !== (string) $post->post_password || self::own_noindex( 'siteseo', $post->ID ) || ! empty( $titles['titles_noindex'] ) || ! empty( $titles['titles_single_titles'][ $post->post_type ]['noindex'] );
	}

	/**
	 * A SiteSEO title or description template filled in for a post by SiteSEO itself. Returned as
	 * stored when SiteSEO cannot fill it in, or when it asks for a custom field or user field.
	 */
	public static function siteseo_render( $template, \WP_Post $post ): string {
		$template = (string) $template;
		if ( false === strpos( $template, '%%' ) || false !== stripos( $template, '%%_cf_' ) || false !== stripos( $template, '%%_ucf_' ) || ! is_callable( [ '\SiteSEO\TitlesMetas', 'replace_variables' ] ) ) {
			return $template;
		}
		$had_post = array_key_exists( 'post', $GLOBALS );
		$old_post = $had_post ? $GLOBALS['post'] : null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- SiteSEO reads the current post; put back below
		// WordPress makes an excerpt from the text when none is stored; the same here, without running the site's content filters.
		$excerpt = static function ( $text ) use ( $post ) {
			return '' !== trim( (string) $text ) || '' !== (string) $post->post_password ? $text : wp_trim_words( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ), 55 );
		};
		add_filter( 'get_the_excerpt', $excerpt, 1 );
		try {
			$out = \SiteSEO\TitlesMetas::replace_variables( $template, true );
		} finally {
			remove_filter( 'get_the_excerpt', $excerpt, 1 );
			if ( $had_post ) {
				$GLOBALS['post'] = $old_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back as it was
			} else {
				unset( $GLOBALS['post'] );
			}
		}
		return is_string( $out ) && '' !== trim( $out ) ? $out : $template;
	}

	/** Whether SureRank serves the post as noindex: its own robots settings, or its post type's when it has none. */
	public static function surerank_serves_noindex( \WP_Post $post ): bool {
		foreach ( self::SURERANK_ROBOTS as $key ) {
			if ( ! empty( get_post_meta( $post->ID, $key, true ) ) ) {
				return self::own_noindex( 'surerank', $post->ID );
			}
		}
		return self::surerank_type_robots( $post->post_type )['noindex'];
	}

	/** SureRank's title or description template for posts that have none of their own. */
	public static function surerank_template( $field, \WP_Post $post ): string {
		$name = 'title' === $field ? 'page_title' : 'page_description';
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- SureRank's own filter for templates per post type
		$type  = apply_filters( 'surerank_prep_post_meta_extended_values', [], $post->post_type, false, (array) self::surerank_setting( '' ), $post->ID );
		$value = is_array( $type ) && isset( $type[ $name ] ) ? $type[ $name ] : self::surerank_setting( $name );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * A SureRank title or description template filled in for a post by SureRank itself. Returned as
	 * stored when SureRank cannot fill it in, or when it asks for a custom field.
	 */
	public static function surerank_render( $template, \WP_Post $post ): string {
		$template = (string) $template;
		$vars     = '\SureRank\Inc\Functions\Variables';
		$source   = '\SureRank\Inc\Meta_Variables\Post';
		if ( false === strpos( $template, '%' ) || false !== stripos( $template, '%custom_field' ) || ! is_callable( [ $vars, 'replace' ] ) || ! is_callable( [ $source, 'get_instance' ] ) ) {
			return $template;
		}
		// SureRank keeps the post it last filled in a template for; put back below.
		$instance = $source::get_instance();
		$old_post = $instance->post;
		// Page builders run shortcodes and blocks through this filter of SureRank's; the stored text is used instead.
		global $wp_filter;
		$builders = $wp_filter['surerank_meta_variable_post_content'] ?? null;
		unset( $wp_filter['surerank_meta_variable_post_content'] );
		try {
			$out = $vars::replace( [ 'page_title' => $template ], $post->ID );
		} finally {
			$instance->post = $old_post;
			if ( null !== $builders ) {
				$wp_filter['surerank_meta_variable_post_content'] = $builders; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back as it was
			}
		}
		$out = is_array( $out ) && is_string( $out['page_title'] ?? null ) ? $out['page_title'] : '';
		return '' !== trim( $out ) ? $out : $template;
	}

	/** Every meta key the extra fields may write for a plugin (what an undo may put back). */
	public static function extra_meta_keys( $plugin ) {
		$out = [];
		foreach ( self::extra_keys()[ (string) $plugin ] ?? [] as $entry ) {
			if ( is_string( $entry ) ) {
				$out[] = $entry;
				continue;
			}
			foreach ( [ 'url', 'id', 'width', 'height' ] as $part ) {
				if ( ! empty( $entry[ $part ] ) ) {
					$out[] = (string) $entry[ $part ];
				}
			}
			if ( ! empty( $entry['switch'][0] ) ) {
				$out[] = (string) $entry['switch'][0];
			}
		}
		if ( 'seopress' === $plugin ) {
			$out[] = '_seopress_robots_primary_term_category';
		}
		if ( 'surerank' === $plugin ) {
			$map = self::field_maps()['surerank'];
			$out = array_merge( $out, array_values( self::SURERANK_ROBOTS ), [ self::SURERANK_X_SAME, $map['twitter_title'], $map['twitter_description'] ] );
		}
		return array_values( array_unique( $out ) );
	}

	/** Whether the plugin keeps an extra field. */
	public static function extra_supported( $plugin, $field ) {
		$keys = self::extra_keys()[ (string) $plugin ] ?? [];
		switch ( (string) $field ) {
			case 'og_image':
			case 'og_image_id':
				return isset( $keys['og'] );
			case 'twitter_image_id':
				return isset( $keys['twitter'] );
		}
		return isset( $keys[ (string) $field ] );
	}

	/**
	 * An extra field as stored: string for og_image / canonical, int for media and term IDs, bool for nofollow.
	 * A plugin that keeps only the image URL reports the media ID that URL belongs to.
	 *
	 * @return string|int|bool
	 */
	public static function read_extra( $plugin, $post_id, $field ) {
		$post_id = (int) $post_id;
		$keys    = self::extra_keys()[ (string) $plugin ] ?? [];
		switch ( (string) $field ) {
			case 'og_image':
				return isset( $keys['og'] ) ? (string) self::meta_get( $post_id, $keys['og']['url'] ) : '';
			case 'og_image_id':
			case 'twitter_image_id':
				$img = $keys[ 'og_image_id' === $field ? 'og' : 'twitter' ] ?? null;
				if ( ! $img ) {
					return 0;
				}
				if ( '' !== $img['id'] ) {
					return (int) self::meta_get( $post_id, $img['id'] );
				}
				$url = (string) self::meta_get( $post_id, $img['url'] );
				return '' !== $url ? (int) attachment_url_to_postid( $url ) : 0;
			case 'canonical':
				return isset( $keys['canonical'] ) ? (string) self::meta_get( $post_id, $keys['canonical'] ) : '';
			case 'nofollow':
				if ( ! isset( $keys['nofollow'] ) ) {
					return false;
				}
				$value = get_post_meta( $post_id, $keys['nofollow'], true );
				if ( 'rankmath' === $plugin ) {
					return in_array( 'nofollow', (array) $value, true );
				}
				if ( 'siteseo' === $plugin ) {
					return ! empty( $value );
				}
				return in_array( $plugin, [ 'seopress', 'surerank' ], true ) ? 'yes' === $value : '1' === (string) $value;
			case 'primary_category':
				return isset( $keys['primary_category'] ) ? (int) get_post_meta( $post_id, self::primary_category_key( $plugin, $post_id ), true ) : 0;
		}
		return '';
	}

	/** Meta key of the primary category (SEOPress gives category its own key on post types where another taxonomy owns the usual one). */
	private static function primary_category_key( $plugin, $post_id ) {
		$key = (string) ( self::extra_keys()[ (string) $plugin ]['primary_category'] ?? '' );
		if ( 'seopress' === $plugin && class_exists( '\SEOPress\Helpers\Metas\PrimaryTerm' ) && method_exists( '\SEOPress\Helpers\Metas\PrimaryTerm', 'get_meta_key' ) ) {
			$own = (string) \SEOPress\Helpers\Metas\PrimaryTerm::get_meta_key( 'category', (string) get_post_type( (int) $post_id ) );
			$key = in_array( $own, [ $key, '_seopress_robots_primary_term_category' ], true ) ? $own : $key;
		}
		return $key;
	}

	/**
	 * An http or https URL as it will be stored, or '' to clear.
	 *
	 * @throws Tool_Refusal When the value is not an absolute http(s) URL.
	 */
	public static function clean_url( $value, $field ) {
		if ( null === $value || ( is_string( $value ) && '' === trim( $value ) ) ) {
			return '';
		}
		$raw    = is_string( $value ) ? trim( $value ) : '';
		$scheme = '' !== $raw ? strtolower( (string) wp_parse_url( $raw, PHP_URL_SCHEME ) ) : '';
		$clean  = in_array( $scheme, [ 'http', 'https' ], true ) ? esc_url_raw( $raw, [ 'http', 'https' ] ) : '';
		if ( '' === $clean || '' === (string) wp_parse_url( $clean, PHP_URL_HOST ) ) {
			throw new Tool_Refusal( 'invalid_url', sprintf( 'Nothing was written. %s must be an absolute http or https URL (or empty to clear it).', $field ), [ 'field' => $field ] );
		}
		return $clean;
	}

	/** A whole number of 0 or more, or null. */
	private static function whole_number( $value ) {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}
		if ( is_string( $value ) && 1 === preg_match( '/^\d{1,18}$/', trim( $value ) ) ) {
			return (int) trim( $value );
		}
		return null;
	}

	/**
	 * A media ID the caller may use as a social image (0 clears).
	 *
	 * @throws Tool_Refusal When it is not an image this user can view.
	 */
	public static function clean_image_id( $value, $field ) {
		$id = self::whole_number( $value );
		if ( null === $id ) {
			throw new Tool_Refusal( 'invalid_value', sprintf( 'Nothing was written. %s must be a media ID (a whole number; 0 clears it).', $field ), [ 'field' => $field ] );
		}
		if ( 0 === $id ) {
			return 0;
		}
		$att = get_post( $id );
		if ( ! $att instanceof \WP_Post || 'attachment' !== $att->post_type || ! Post_Access::can_read( $att ) ) {
			throw new Tool_Refusal( 'attachment_unavailable', sprintf( 'Nothing was written. %1$s %2$d is not a media item you can use on this site.', $field, $id ), [ 'field' => $field ] );
		}
		if ( ! wp_attachment_is_image( $id ) ) {
			throw new Tool_Refusal( 'not_an_image', sprintf( 'Nothing was written. Media %1$d (%2$s) is not an image.', $id, $field ), [ 'field' => $field ] );
		}
		return $id;
	}

	/** The media ID behind an image URL of this site, when it is an image this user can view, else 0. */
	private static function local_image_id( $url ) {
		$id = '' !== (string) $url ? (int) attachment_url_to_postid( (string) $url ) : 0;
		return $id > 0 && wp_attachment_is_image( $id ) && Post_Access::can_read( $id ) ? $id : 0;
	}

	/**
	 * A category of the post to make primary (0 clears).
	 *
	 * @throws Tool_Refusal When it is not a category assigned to the post.
	 */
	public static function clean_primary_category( $post_id, $value ) {
		$id = self::whole_number( $value );
		if ( null === $id ) {
			throw new Tool_Refusal( 'invalid_value', 'Nothing was written. primary_category must be a category term ID (a whole number; 0 clears it).', [ 'field' => 'primary_category' ] );
		}
		if ( 0 === $id ) {
			return 0;
		}
		$type = (string) get_post_type( (int) $post_id );
		if ( ! is_object_in_taxonomy( $type, 'category' ) ) {
			throw new Tool_Refusal( 'term_not_on_post', sprintf( 'Nothing was written. Posts of type %s have no categories, so they have no primary category.', $type ), [ 'field' => 'primary_category' ] );
		}
		$term = get_term( $id, 'category' );
		if ( ! $term instanceof \WP_Term ) {
			throw new Tool_Refusal( 'term_not_on_post', sprintf( 'Nothing was written. %d is not a category on this site.', $id ), [ 'field' => 'primary_category' ] );
		}
		if ( ! has_term( $id, 'category', (int) $post_id ) ) {
			throw new Tool_Refusal( 'term_not_on_post', sprintf( 'Nothing was written. Category %1$d is not assigned to post %2$d. Add it to the post first (wp_add_post_terms), then make it primary.', $id, (int) $post_id ), [ 'field' => 'primary_category' ] );
		}
		return $id;
	}

	/**
	 * Check the extra fields sent and work out every meta write they need. A media ID also
	 * stores the image URL; an image URL of this site's media also stores its ID (and any other
	 * URL clears a stored ID, so the plugin does not keep showing the old image).
	 *
	 * @param string $plugin  Detected plugin.
	 * @param int    $post_id Post ID.
	 * @param array  $args    Tool arguments.
	 * @return array{requested: array<string, mixed>, unsupported: string[], writes: array<string, array<string, mixed>>}
	 * @throws Tool_Refusal When a value is refused; nothing has been written then.
	 */
	public static function prepare_extra( $plugin, $post_id, array $args ) {
		$plugin      = (string) $plugin;
		$post_id     = (int) $post_id;
		$keys        = self::extra_keys()[ $plugin ] ?? [];
		$requested   = [];
		$unsupported = [];
		foreach ( self::EXTRA_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $args ) ) {
				continue;
			}
			if ( ! self::extra_supported( $plugin, $field ) ) {
				$unsupported[] = $field;
				continue;
			}
			switch ( $field ) {
				case 'og_image':
				case 'canonical':
					$requested[ $field ] = self::clean_url( $args[ $field ], $field );
					break;
				case 'og_image_id':
				case 'twitter_image_id':
					$requested[ $field ] = self::clean_image_id( $args[ $field ], $field );
					break;
				case 'nofollow':
					$requested[ $field ] = filter_var( $args[ $field ], FILTER_VALIDATE_BOOLEAN );
					break;
				case 'primary_category':
					$requested[ $field ] = self::clean_primary_category( $post_id, $args[ $field ] );
					break;
			}
		}

		$writes = [];
		$set    = static function ( $key, $value ) use ( &$writes ) {
			if ( '' !== (string) $key ) {
				$writes[ (string) $key ] = ( '' === $value || 0 === $value || null === $value ) ? [ 'op' => 'delete' ] : [ 'op' => 'set', 'value' => (string) $value ];
			}
		};
		if ( array_key_exists( 'canonical', $requested ) ) {
			$set( $keys['canonical'], $requested['canonical'] );
		}
		if ( array_key_exists( 'nofollow', $requested ) ) {
			$on = (bool) $requested['nofollow'];
			if ( 'rankmath' === $plugin ) {
				$writes[ $keys['nofollow'] ] = [ 'op' => 'robots_flag', 'flag' => 'nofollow', 'on' => $on ];
			} elseif ( 'surerank' !== $plugin ) {
				$set( $keys['nofollow'], $on ? ( in_array( $plugin, [ 'seopress', 'siteseo' ], true ) ? 'yes' : '1' ) : '' );
			}
		}
		if ( 'surerank' === $plugin ) {
			$robots = array_key_exists( 'nofollow', $requested ) ? [ 'nofollow' => (bool) $requested['nofollow'] ] : [];
			if ( array_key_exists( 'noindex', $args ) ) {
				$robots['noindex'] = filter_var( $args['noindex'], FILTER_VALIDATE_BOOLEAN );
			}
			foreach ( $robots ? self::surerank_robots_writes( $post_id, $robots ) : [] as $key => $value ) {
				$set( $key, $value );
			}
		}
		if ( array_key_exists( 'primary_category', $requested ) ) {
			$set( self::primary_category_key( $plugin, $post_id ), $requested['primary_category'] );
		}

		// twitter_image itself is a text-map field the caller writes; only its companions are worked out here.
		foreach ( [ 'og' => [ 'og_image', 'og_image_id' ], 'twitter' => [ 'twitter_image', 'twitter_image_id' ] ] as $net => $pair ) {
			list( $url_field, $id_field ) = $pair;
			if ( ! isset( $keys[ $net ] ) ) {
				continue;
			}
			$img      = $keys[ $net ];
			$url_sent = array_key_exists( $url_field, $args );
			$id_sent  = array_key_exists( $id_field, $requested );
			if ( ! $url_sent && ! $id_sent ) {
				continue;
			}
			$url      = $url_sent ? self::clean_url( $args[ $url_field ], $url_field ) : null;
			$image_id = $id_sent ? (int) $requested[ $id_field ] : ( '' === $url ? 0 : self::local_image_id( $url ) );
			$url_value = null;
			if ( 'og' === $net && $url_sent ) {
				$url_value = $url;
			} elseif ( null === $url ) {
				$url_value = $image_id > 0 ? (string) wp_get_attachment_url( $image_id ) : '';
			}
			if ( null !== $url_value ) {
				$set( $img['url'], $url_value );
			}
			$set( $img['id'], $image_id );
			if ( ! empty( $img['width'] ) ) {
				$meta = $image_id > 0 ? wp_get_attachment_metadata( $image_id ) : [];
				$set( $img['width'], is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0 );
				$set( $img['height'], is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0 );
			}
			$final_url = null !== $url_value ? $url_value : (string) $url;
			if ( ! empty( $img['switch'] ) && ( $image_id > 0 || '' !== $final_url ) ) {
				$set( $img['switch'][0], $img['switch'][1] );
			}
		}

		if ( 'surerank' === $plugin ) {
			$writes += self::surerank_x_writes( $post_id, $args, $writes );
		}
		return [ 'requested' => $requested, 'unsupported' => $unsupported, 'writes' => $writes ];
	}

	/**
	 * SureRank shows the Facebook fields on X until told otherwise. When a call sets an X field, that
	 * switch goes off, and what X showed from Facebook so far is kept in the X fields the call leaves out.
	 *
	 * @param array $args   Tool arguments.
	 * @param array $writes Writes worked out so far.
	 * @return array<string, array<string, mixed>>
	 */
	private static function surerank_x_writes( $post_id, array $args, array $writes ): array {
		$sent = false;
		foreach ( [ 'twitter_title', 'twitter_description', 'twitter_image', 'twitter_image_id' ] as $field ) {
			$sent = $sent || ( isset( $args[ $field ] ) && is_scalar( $args[ $field ] ) && ! in_array( trim( (string) $args[ $field ] ), [ '', '0' ], true ) );
		}
		$same = self::meta_exists( $post_id, self::SURERANK_X_SAME ) ? self::meta_get( $post_id, self::SURERANK_X_SAME ) : self::surerank_setting( 'twitter_same_as_facebook' );
		if ( ! $sent || ! $same ) {
			return [];
		}
		$out  = [ self::SURERANK_X_SAME => [ 'op' => 'set', 'value' => false ] ];
		$map  = self::field_maps()['surerank'];
		$keys = self::extra_keys()['surerank'];
		foreach ( [ 'title', 'description' ] as $part ) {
			$from = array_key_exists( 'og_' . $part, $args ) ? self::clean_text( $args[ 'og_' . $part ] ) : (string) self::meta_get( $post_id, $map[ 'og_' . $part ] );
			if ( ! array_key_exists( 'twitter_' . $part, $args ) ) {
				$out[ $map[ 'twitter_' . $part ] ] = '' !== $from ? [ 'op' => 'set', 'value' => $from ] : [ 'op' => 'delete' ];
			}
		}
		if ( ! array_key_exists( 'twitter_image', $args ) && ! array_key_exists( 'twitter_image_id', $args ) ) {
			foreach ( [ 'url', 'id' ] as $part ) {
				$from = isset( $writes[ $keys['og'][ $part ] ] ) ? ( $writes[ $keys['og'][ $part ] ]['value'] ?? '' ) : self::meta_get( $post_id, $keys['og'][ $part ] );
				$out[ $keys['twitter'][ $part ] ] = ! empty( $from ) ? [ 'op' => 'set', 'value' => (string) $from ] : [ 'op' => 'delete' ];
			}
		}
		return $out;
	}

	/**
	 * Stored state of meta keys (for an exact undo).
	 *
	 * @return array<string, array{exists: bool, value: mixed}>
	 */
	public static function raw_state( $post_id, array $keys ) {
		$out = [];
		foreach ( $keys as $key ) {
			$exists      = self::meta_exists( $post_id, $key );
			$out[ $key ] = [ 'exists' => $exists, 'value' => $exists ? self::meta_get( $post_id, $key ) : null ];
		}
		return $out;
	}

	/** Apply the writes prepare_extra() worked out. */
	public static function apply_extra_writes( $post_id, array $writes ) {
		$post_id = (int) $post_id;
		foreach ( $writes as $key => $write ) {
			$key = (string) $key;
			$op  = (string) ( $write['op'] ?? '' );
			if ( 'robots_flag' === $op ) {
				$robots = get_post_meta( $post_id, $key, true );
				$robots = array_values( array_diff( is_array( $robots ) ? $robots : [], [ (string) $write['flag'], '' ] ) );
				if ( ! empty( $write['on'] ) ) {
					$robots[] = (string) $write['flag'];
				}
				if ( $robots ) {
					update_post_meta( $post_id, $key, $robots );
				} else {
					delete_post_meta( $post_id, $key );
				}
			} elseif ( 'set' === $op ) {
				$value = is_bool( $write['value'] ) ? $write['value'] : (string) $write['value'];
				// SureRank keeps image ids and sizes as numbers.
				self::meta_put( $post_id, $key, 1 === preg_match( '/_(?:id|width|height)\]$/', (string) $key ) ? (int) $value : $value );
			} else {
				self::meta_delete( $post_id, $key );
			}
		}
	}

	/** Put meta keys back as raw_state() saw them; only keys in $allowed are touched. */
	public static function restore_raw( $post_id, array $state, array $allowed ) {
		foreach ( $state as $key => $prior ) {
			if ( ! in_array( (string) $key, $allowed, true ) || ! is_array( $prior ) ) {
				continue;
			}
			if ( empty( $prior['exists'] ) ) {
				self::meta_delete( $post_id, $key );
			} else {
				self::meta_put( $post_id, $key, $prior['value'] );
			}
		}
	}

	/** Robots columns of AIOSEO's table that a noindex write may set. */
	const AIOSEO_ROBOTS = [ 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noodp', 'notranslate', 'noimageindex' ];

	/** Columns of AIOSEO's row that the tools change and undo puts back. */
	const AIOSEO_COLUMNS = [ 'title', 'description', 'focus_keyword', 'keyphrases', 'robots_default', 'robots_noindex', 'robots_nofollow', 'robots_noarchive', 'robots_nosnippet', 'robots_noodp', 'robots_notranslate', 'robots_noimageindex' ];

	/** Whether AIOSEO's own post model (its wp_aioseo_posts table) can be used. */
	public static function aioseo_model_available() {
		return function_exists( 'aioseo' ) && class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) && method_exists( '\AIOSEO\Plugin\Common\Models\Post', 'savePost' );
	}

	/**
	 * Whether this AIOSEO can be written safely: version 5.0 or later saves only the fields
	 * sent and keeps the focus keyword in its own column.
	 */
	public static function aioseo_supported() {
		return self::aioseo_model_available() && defined( 'AIOSEO_VERSION' ) && version_compare( (string) AIOSEO_VERSION, '5.0.0', '>=' );
	}

	/** Why AIOSEO cannot be written here, or ''. */
	public static function aioseo_refusal() {
		if ( ! self::aioseo_model_available() ) {
			return 'All in One SEO is not fully loaded, so its SEO fields cannot be written.';
		}
		if ( ! self::aioseo_supported() ) {
			return 'All in One SEO ' . ( defined( 'AIOSEO_VERSION' ) ? (string) AIOSEO_VERSION : '' ) . ' is too old to be written safely: update it to 5.0 or later.';
		}
		if ( isset( aioseo()->access ) && is_object( aioseo()->access ) && method_exists( aioseo()->access, 'hasCapability' ) && ! aioseo()->access->hasCapability( 'aioseo_page_general_settings' ) ) {
			return 'All in One SEO does not let this user change a page\'s SEO settings.';
		}
		return '';
	}

	/**
	 * AIOSEO's stored row for a post, as stored (for an exact undo).
	 *
	 * @return array{exists: bool, columns: array<string, mixed>}
	 */
	public static function aioseo_row_state( $post_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- AIOSEO's own table, read for an exact snapshot
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE post_id = %d", (int) $post_id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return [ 'exists' => false, 'columns' => [] ];
		}
		return [ 'exists' => true, 'columns' => array_intersect_key( $row, array_flip( self::AIOSEO_COLUMNS ) ) ];
	}

	/**
	 * Robots flags AIOSEO gives a post that follows the site default (its post type settings).
	 *
	 * @return array<string, bool> noindex, nofollow, ... => on
	 */
	private static function aioseo_default_robots( $post_id ) {
		$out = array_fill_keys( self::AIOSEO_ROBOTS, false );
		$robots = isset( aioseo()->meta->robots ) ? aioseo()->meta->robots : null;
		$type   = (string) get_post_type( (int) $post_id );
		if ( ! is_object( $robots ) || ! method_exists( $robots, 'globalValues' ) || '' === $type ) {
			return $out;
		}
		try {
			$prop = new \ReflectionProperty( $robots, 'attributes' );
			$prop->setAccessible( true );
			$kept = $prop->getValue( $robots );
			$prop->setValue( $robots, [] );
			$robots->globalValues( [ 'postTypes', $type ], true );
			$attrs = (array) $prop->getValue( $robots );
			$prop->setValue( $robots, $kept );
		} catch ( \Throwable $e ) {
			return $out;
		}
		foreach ( self::AIOSEO_ROBOTS as $flag ) {
			$out[ $flag ] = ! empty( $attrs[ $flag ] );
		}
		return $out;
	}

	/** Whether AIOSEO serves the post as noindex (per-post settings, or the site default). */
	public static function aioseo_noindex( $post_id ) {
		$state = self::aioseo_row_state( $post_id );
		if ( $state['exists'] && empty( $state['columns']['robots_default'] ) ) {
			return ! empty( $state['columns']['robots_noindex'] ) || '' !== (string) get_post_field( 'post_password', (int) $post_id );
		}
		return self::aioseo_default_robots( $post_id )['noindex'];
	}

	/**
	 * A field as AIOSEO itself serves it, or null when AIOSEO's model is not available.
	 *
	 * @return string|bool|null
	 */
	public static function aioseo_value( $post_id, $field ) {
		if ( ! self::aioseo_model_available() ) {
			return null;
		}
		if ( 'noindex' === $field ) {
			return self::aioseo_noindex( $post_id );
		}
		if ( ! in_array( $field, [ 'title', 'description', 'focus_keyword' ], true ) ) {
			return null;
		}
		$p = \AIOSEO\Plugin\Common\Models\Post::getPost( (int) $post_id );
		return (string) ( $p->$field ?? '' );
	}

	/** The post type's default title / description format in AIOSEO (what an empty field means). */
	public static function aioseo_default_format( $post_id, $field ) {
		$type = (string) get_post_type( (int) $post_id );
		if ( 'title' === $field && isset( aioseo()->meta->title ) && method_exists( aioseo()->meta->title, 'getPostTypeTitle' ) ) {
			return trim( (string) aioseo()->meta->title->getPostTypeTitle( $type ) );
		}
		if ( 'description' === $field && isset( aioseo()->meta->description ) && method_exists( aioseo()->meta->description, 'getPostTypeDescription' ) ) {
			return trim( (string) aioseo()->meta->description->getPostTypeDescription( $type ) );
		}
		return '';
	}

	/**
	 * Write fields to AIOSEO's own table through its save routine (only these fields change).
	 * A noindex change takes the post off the site default only when it has to, keeping every
	 * other robots setting the post had.
	 *
	 * @param array $values title | description | focus_keyword => string; noindex => bool.
	 * @return true|string True, or the reason nothing was written.
	 */
	public static function aioseo_write( $post_id, array $values ) {
		$refusal = self::aioseo_refusal();
		if ( '' !== $refusal ) {
			return $refusal;
		}
		$post_id = (int) $post_id;
		$model   = '\AIOSEO\Plugin\Common\Models\Post';
		$current = $model::getPost( $post_id );
		$data    = [];
		foreach ( [ 'title', 'description' ] as $field ) {
			if ( array_key_exists( $field, $values ) ) {
				$data[ $field ] = (string) $values[ $field ];
			}
		}
		if ( array_key_exists( 'focus_keyword', $values ) ) {
			$focus                 = (string) $values['focus_keyword'];
			$data['focus_keyword'] = $focus;
			// AIOSEO's older features still read the focus keyword from its keyphrases column.
			if ( method_exists( $model, 'getKeyphrasesFromKeywordColumns' ) ) {
				$data['keyphrases'] = $model::getKeyphrasesFromKeywordColumns( $focus, $current->additional_keywords ?? null, $current->keyphrases ?? null, $current->truseo ?? null );
			}
		}
		if ( array_key_exists( 'noindex', $values ) ) {
			$want  = (bool) $values['noindex'];
			$state = self::aioseo_row_state( $post_id );
			$own   = $state['exists'] && empty( $state['columns']['robots_default'] );
			if ( $own ) {
				$data['noindex'] = $want;
			} elseif ( self::aioseo_default_robots( $post_id )['noindex'] !== $want ) {
				// Leave the site default only to change noindex; carry every other default flag over.
				$data['default'] = false;
				foreach ( self::aioseo_default_robots( $post_id ) as $flag => $on ) {
					$data[ $flag ] = 'noindex' === $flag ? $want : $on;
				}
			}
		}
		if ( ! $data ) {
			return true;
		}
		$res = $model::savePost( $post_id, $data );
		self::aioseo_bust( $post_id );
		return is_string( $res ) && '' !== $res ? 'All in One SEO did not save: ' . $res : true;
	}

	/** Put AIOSEO's row back exactly as aioseo_row_state() saw it (or remove a row that did not exist). */
	public static function aioseo_restore( $post_id, array $state ) {
		global $wpdb;
		$post_id = (int) $post_id;
		$table   = $wpdb->prefix . 'aioseo_posts';
		if ( empty( $state['exists'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO's own table; the row did not exist before the write
			$wpdb->delete( $table, [ 'post_id' => $post_id ], [ '%d' ] );
		} else {
			$cols = array_intersect_key( (array) ( $state['columns'] ?? [] ), array_flip( self::AIOSEO_COLUMNS ) );
			if ( $cols ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO's own table; exact earlier values
				$wpdb->update( $table, $cols, [ 'post_id' => $post_id ] );
			}
		}
		self::aioseo_bust( $post_id );
	}

	private static function aioseo_bust( $post_id ) {
		if ( ! function_exists( 'aioseo' ) ) {
			return;
		}
		// AIOSEO keeps the rows it read during this request; a direct table write must clear that too.
		if ( isset( aioseo()->core->db ) && is_object( aioseo()->core->db ) && method_exists( aioseo()->core->db, 'bustCache' ) ) {
			aioseo()->core->db->bustCache( 'aioseo_posts' );
		}
		if ( isset( aioseo()->meta->metaData ) && method_exists( aioseo()->meta->metaData, 'bustPostCache' ) ) {
			aioseo()->meta->metaData->bustPostCache( (int) $post_id );
		}
		wp_cache_delete( (int) $post_id, 'post_meta' );
	}

	/**
	 * The SEO plugin a post meta key belongs to, and the wp_update_seo_meta
	 * field that writes it (null when no field covers that key).
	 *
	 * @param string $key Post meta key.
	 * @return array{plugin:string, name:string, field:?string}|null
	 */
	public static function owner_of_meta_key( $key ) {
		$key  = (string) $key;
		$maps = self::field_maps();
		foreach ( self::KEY_PREFIXES as $plugin => $prefix ) {
			if ( 0 !== strpos( $key, $prefix ) ) {
				continue;
			}
			$field = array_search( $key, $maps[ $plugin ] ?? [], true );
			if ( false === $field ) {
				$field = self::extra_field_of_key( $plugin, $key );
			}
			if ( false === $field && ( self::NOINDEX_KEYS[ $plugin ] ?? '' ) === $key ) {
				$field = 'noindex';
			}
			return [
				'plugin' => $plugin,
				'name'   => self::NAMES[ $plugin ],
				'field'  => false === $field ? null : (string) $field,
			];
		}
		return null;
	}

	/** The extra field whose value a meta key holds (its own key, not a companion), or false. */
	private static function extra_field_of_key( $plugin, $key ) {
		$keys = self::extra_keys()[ (string) $plugin ] ?? [];
		foreach ( [ 'canonical', 'nofollow', 'primary_category' ] as $field ) {
			if ( isset( $keys[ $field ] ) && $keys[ $field ] === $key ) {
				return $field;
			}
		}
		if ( isset( $keys['og'] ) && $keys['og']['url'] === $key ) {
			return 'og_image';
		}
		foreach ( [ 'og' => 'og_image_id', 'twitter' => 'twitter_image_id' ] as $net => $field ) {
			if ( isset( $keys[ $net ] ) && '' !== $keys[ $net ]['id'] && $keys[ $net ]['id'] === $key ) {
				return $field;
			}
		}
		return false;
	}

	/**
	 * Message for a refused write to a protected SEO plugin key: names the
	 * plugin and the tool and field that write it. Null when the key does not
	 * belong to an SEO plugin, so the caller keeps its permission message.
	 *
	 * @param string $key    Post meta key.
	 * @param string $action 'edit' | 'add' | 'delete'.
	 * @return string|null
	 */
	public static function protected_meta_message( $key, $action ) {
		$owner = self::owner_of_meta_key( $key );
		if ( null === $owner ) {
			return null;
		}
		$name   = $owner['name'];
		$field  = $owner['field'];
		$active = self::detect();

		if ( $active !== $owner['plugin'] ) {
			if ( 'none' === $active ) {
				return sprintf( '%1$s belongs to %2$s, which is not active on this site, so Royal MCP does not write it.', $key, $name );
			}
			$message = sprintf( '%1$s belongs to %2$s, but Royal MCP writes SEO fields to %3$s on this site.', $key, $name, self::NAMES[ $active ] );
			$active_fields = array_merge( array_keys( self::field_maps()[ $active ] ?? [] ), [ 'noindex' ], array_values( array_filter( self::EXTRA_FIELDS, static function ( $f ) use ( $active ) { return self::extra_supported( $active, $f ); } ) ) );
			if ( null !== $field && in_array( $field, $active_fields, true ) ) {
				$message .= sprintf( ' Use wp_update_seo_meta (field: %1$s) to set it in %2$s.', $field, self::NAMES[ $active ] );
			}
			return $message;
		}

		if ( null === $field ) {
			$fields = array_merge( array_keys( self::field_maps()[ $owner['plugin'] ] ?? [] ), [ 'noindex' ], array_values( array_filter( self::EXTRA_FIELDS, static function ( $f ) use ( $owner ) { return self::extra_supported( $owner['plugin'], $f ); } ) ) );
			return sprintf(
				'%1$s is managed by %2$s and is protected. wp_update_seo_meta covers these %2$s fields: %3$s. Other %2$s fields cannot be changed through Royal MCP.',
				$key,
				$name,
				implode( ', ', $fields )
			);
		}

		if ( 'delete' === $action ) {
			$how = in_array( $field, [ 'noindex', 'nofollow' ], true )
				? sprintf( 'Use wp_update_seo_meta (field: %s) with false to clear it.', $field )
				: sprintf( 'Use wp_update_seo_meta (field: %s) with an empty value to clear it.', $field );
		} else {
			$how = sprintf( 'Use wp_update_seo_meta (field: %s).', $field );
		}
		return sprintf( '%1$s is managed by %2$s. %3$s', $key, $name, $how );
	}

	/**
	 * Whether any active SEO plugin marks the post noindex.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_noindex( $post_id ) {
		$post_id = (int) $post_id;
		foreach ( self::NOINDEX_KEYS as $plugin => $key ) {
			if ( ! self::is_active( $plugin ) ) {
				continue;
			}
			if ( 'aioseo' === $plugin && self::aioseo_model_available() ) {
				if ( self::aioseo_noindex( $post_id ) ) {
					return true;
				}
				continue;
			}
			if ( 'siteseo' === $plugin || 'surerank' === $plugin ) {
				$post = get_post( $post_id );
				if ( $post && ( 'siteseo' === $plugin ? self::siteseo_serves_noindex( $post ) : self::surerank_serves_noindex( $post ) ) ) {
					return true;
				}
				continue;
			}
			$value = get_post_meta( $post_id, $key, true );
			if ( 'rankmath' === $plugin ? in_array( 'noindex', (array) $value, true ) : ( 'seopress' === $plugin ? 'yes' === $value : ( 'yoast' === $plugin ? '1' === (string) $value : (bool) $value ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether one SEO plugin is active, whichever plugin detect() picks as the
	 * primary one when several are active.
	 *
	 * @param string $key A key of NAMES.
	 * @return bool
	 */
	public static function is_active( $key ) {
		switch ( (string) $key ) {
			case 'seobolt':
				return self::seobolt_active();
			case 'yoast':
				return self::plugin_active( 'yoast', defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' ) );
			case 'rankmath':
				return self::plugin_active( 'rankmath', defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) );
			case 'seopress':
				return self::plugin_active( 'seopress', defined( 'SEOPRESS_VERSION' ) || function_exists( 'seopress_get_service' ) );
			case 'aioseo':
				return self::plugin_active( 'aioseo', defined( 'AIOSEO_VERSION' ) || defined( 'AIOSEO_FILE' ) || function_exists( 'aioseo' ) );
			case 'siteseo':
				return self::plugin_active( 'siteseo', defined( 'SITESEO_VERSION' ) );
			case 'surerank':
				return self::plugin_active( 'surerank', defined( 'SURERANK_VERSION' ) );
		}
		return false;
	}

	/**
	 * Active by the plugin list first. A constant or class alone counts only
	 * when the plugin is not installed under its usual folder (must-use or
	 * renamed install): a constant can linger from a plugin deactivated
	 * earlier in the same request.
	 *
	 * @param string $key    Key in PLUGIN_FILES.
	 * @param bool   $loaded Whether the plugin's constant or class is present.
	 * @return bool
	 */
	private static function plugin_active( $key, $loaded ) {
		if ( ! function_exists( 'is_plugin_active' ) && defined( 'ABSPATH' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			return (bool) $loaded;
		}
		$installed = false;
		foreach ( self::PLUGIN_FILES[ $key ] ?? [] as $file ) {
			if ( is_plugin_active( $file ) ) {
				return true;
			}
			if ( defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				$installed = true;
			}
		}
		return $installed ? false : (bool) $loaded;
	}

	/**
	 * SEObolt Pro or Lite active (plugin list first; a constant alone can
	 * linger from a plugin deactivated earlier in the same request).
	 *
	 * @return bool
	 */
	private static function seobolt_active() {
		if ( ! function_exists( 'is_plugin_active' ) && defined( 'ABSPATH' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( function_exists( 'is_plugin_active' ) ) {
			foreach ( [ 'seobolt-pro/seobolt-pro.php', 'seobolt/seobolt.php' ] as $slug ) {
				if ( is_plugin_active( $slug ) ) {
					return true;
				}
			}
			return false;
		}
		return defined( 'SEOBOLT_VERSION' );
	}
	/** Fields whose stored value can be an SEO plugin template (not slug or image URLs). */
	const TEMPLATE_FIELDS = [ 'title', 'description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ];

	/**
	 * Whether a title or description holds SEO template variables: %%var%% (Yoast, SEOPress, SiteSEO),
	 * %var% or %var(arg)% (Rank Math, SureRank) and #tags (AIOSEO). Percent-encoded bytes (%20, %c3%a9)
	 * are not variables.
	 */
	public static function has_template( $value, $plugin = '' ): bool {
		if ( ! is_string( $value ) || '' === $value ) {
			return false;
		}
		if ( 1 === preg_match( '/%%[a-z0-9_-]+%%|%(?![a-f]{2}%)[a-z_]{2,}(?:\([^)]*\))?%|%custom_field\.[^%\s]+%|%%_u?cf_[^%]+%%/', $value ) ) {
			return true;
		}
		// #tag variables belong to All in One SEO only; for another SEO plugin they are plain hashtags.
		if ( '' !== (string) $plugin && 'aioseo' !== $plugin ) {
			return false;
		}
		return 1 === preg_match( '/#(?:post_(?:title|excerpt|content|date|day|month|year|link)|site_(?:title|link)|separator_sa|tagline|taxonomy_(?:title|name)|author_(?:name|first_name|last_name|bio|url)|categories|current_(?:date|day|month|year)|permalink|page_number|archive_(?:title|date)|parent_title|search_term|attachment_caption|custom_field-[a-z0-9_-]+|tax_name-[a-z0-9_-]+)(?![a-z0-9_])/', $value );
	}

	/** Refuse a list or an object where a field takes one value, before anything is written. */
	public static function refuse_lists( array $args, array $fields ) {
		foreach ( $fields as $field ) {
			if ( isset( $args[ $field ] ) && ! is_scalar( $args[ $field ] ) ) {
				throw new Tool_Refusal( 'invalid_value', sprintf( 'Nothing was written. %s takes one value, not a list or an object. Send an empty text to clear the field.', $field ) );
			}
		}
	}

	/**
	 * Text for an SEO title or description, cleaned like sanitize_text_field() but keeping every "%".
	 * sanitize_text_field() removes "%" followed by two hex digits, which breaks template variables
	 * such as %category%, %%date%% or %date%. With $meta_key, the result is also what the SEO plugin's
	 * own save filter for that key stores, so a read-back matches what was asked for.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $meta_key Post meta key the value is written to, or ''.
	 * @return string
	 */
	public static function clean_text( $value, $meta_key = '' ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$mark = "\u{E000}";
		$text = (string) $value;
		while ( false !== strpos( $text, $mark ) ) {
			$text = str_replace( $mark, '', $text );
		}
		$text = str_replace( $mark, '%', sanitize_text_field( str_replace( '%', $mark, $text ) ) );
		if ( '' !== (string) $meta_key ) {
			$text = (string) sanitize_meta( (string) $meta_key, $text, 'post' );
		}
		return $text;
	}

}
