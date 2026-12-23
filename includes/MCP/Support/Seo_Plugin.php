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
	];

	/** Prefix of each SEO plugin's own post meta keys. */
	const KEY_PREFIXES = [
		'seobolt'  => '_seobolt_',
		'yoast'    => '_yoast_wpseo_',
		'rankmath' => 'rank_math_',
		'seopress' => '_seopress_',
		'aioseo'   => '_aioseo_',
	];

	/** Main plugin files, free and premium editions. */
	const PLUGIN_FILES = [
		'yoast'    => [ 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ],
		'rankmath' => [ 'seo-by-rank-math/rank-math.php', 'seo-by-rank-math-pro/rank-math-pro.php' ],
		'seopress' => [ 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' ],
		'aioseo'   => [ 'all-in-one-seo-pack/all_in_one_seo_pack.php', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' ],
	];

	/** Post meta key that holds each plugin's noindex flag. */
	const NOINDEX_KEYS = [
		'yoast'    => '_yoast_wpseo_meta-robots-noindex',
		'rankmath' => 'rank_math_robots',
		'aioseo'   => '_aioseo_noindex',
		'seopress' => '_seopress_robots_index',
		'seobolt'  => '_seobolt_robots_noindex',
	];

	/**
	 * When several SEO plugins are active, the first match wins:
	 * SEObolt, Yoast, Rank Math, SEOPress, AIOSEO.
	 *
	 * @return string 'seobolt' | 'yoast' | 'rankmath' | 'seopress' | 'aioseo' | 'none'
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
		}

		/**
		 * Filters the detected SEO plugin.
		 *
		 * @param string $detected Plugin key.
		 */
		$filtered = apply_filters( 'royal_mcp_seo_plugin_detected', $detected );
		return in_array( $filtered, [ 'seobolt', 'yoast', 'rankmath', 'seopress', 'aioseo', 'none' ], true ) ? $filtered : $detected;
	}

	/**
	 * Post meta key for each field wp_update_seo_meta routes, per plugin.
	 * noindex and slug are handled separately (NOINDEX_KEYS, post_name).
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
			$reply['twitter_image'] = (string) get_post_meta( $post_id, $map['twitter_image'], true );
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
				return isset( $keys['og'] ) ? (string) get_post_meta( $post_id, $keys['og']['url'], true ) : '';
			case 'og_image_id':
			case 'twitter_image_id':
				$img = $keys[ 'og_image_id' === $field ? 'og' : 'twitter' ] ?? null;
				if ( ! $img ) {
					return 0;
				}
				if ( '' !== $img['id'] ) {
					return (int) get_post_meta( $post_id, $img['id'], true );
				}
				$url = (string) get_post_meta( $post_id, $img['url'], true );
				return '' !== $url ? (int) attachment_url_to_postid( $url ) : 0;
			case 'canonical':
				return isset( $keys['canonical'] ) ? (string) get_post_meta( $post_id, $keys['canonical'], true ) : '';
			case 'nofollow':
				if ( ! isset( $keys['nofollow'] ) ) {
					return false;
				}
				$value = get_post_meta( $post_id, $keys['nofollow'], true );
				if ( 'rankmath' === $plugin ) {
					return in_array( 'nofollow', (array) $value, true );
				}
				return 'seopress' === $plugin ? 'yes' === $value : '1' === (string) $value;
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
			} else {
				$set( $keys['nofollow'], $on ? ( 'seopress' === $plugin ? 'yes' : '1' ) : '' );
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

		return [ 'requested' => $requested, 'unsupported' => $unsupported, 'writes' => $writes ];
	}

	/**
	 * Stored state of meta keys (for an exact undo).
	 *
	 * @return array<string, array{exists: bool, value: mixed}>
	 */
	public static function raw_state( $post_id, array $keys ) {
		$out = [];
		foreach ( $keys as $key ) {
			$exists      = metadata_exists( 'post', (int) $post_id, (string) $key );
			$out[ $key ] = [ 'exists' => $exists, 'value' => $exists ? get_post_meta( (int) $post_id, (string) $key, true ) : null ];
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
				update_post_meta( $post_id, $key, wp_slash( (string) $write['value'] ) );
			} else {
				delete_post_meta( $post_id, $key );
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
				delete_post_meta( (int) $post_id, (string) $key );
			} else {
				update_post_meta( (int) $post_id, (string) $key, wp_slash( $prior['value'] ) );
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
	 * @param string $key seobolt | yoast | rankmath | seopress | aioseo.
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
	 * Whether a title or description holds SEO template variables: %%var%% (Yoast, SEOPress),
	 * %var% or %var(arg)% (Rank Math) and #tags (AIOSEO). Percent-encoded bytes (%20, %c3%a9)
	 * are not variables.
	 */
	public static function has_template( $value, $plugin = '' ): bool {
		if ( ! is_string( $value ) || '' === $value ) {
			return false;
		}
		if ( 1 === preg_match( '/%%[a-z0-9_-]+%%|%(?![a-f]{2}%)[a-z_]{2,}(?:\([^)]*\))?%/', $value ) ) {
			return true;
		}
		// #tag variables belong to All in One SEO only; for another SEO plugin they are plain hashtags.
		if ( '' !== (string) $plugin && 'aioseo' !== $plugin ) {
			return false;
		}
		return 1 === preg_match( '/#(?:post_(?:title|excerpt|content|date|day|month|year|link)|site_(?:title|link)|separator_sa|tagline|taxonomy_(?:title|name)|author_(?:name|first_name|last_name|bio|url)|categories|current_(?:date|day|month|year)|permalink|page_number|archive_(?:title|date)|parent_title|search_term|attachment_caption|custom_field-[a-z0-9_-]+|tax_name-[a-z0-9_-]+)(?![a-z0-9_])/', $value );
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
