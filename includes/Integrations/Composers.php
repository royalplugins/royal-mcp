<?php
/**
 * Royal MCP — Cross-plugin composer tools.
 *
 * Best-effort composition: post creation is the anchor; downstream steps
 * (featured image, taxonomy, SEO meta) surface as warnings on failure.
 *
 * Tools:
 *   wp_publish_and_promote  upload_media → create_post → set_featured → add_terms → SEO meta
 */

namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Envelope;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Composers {

	public static function get_tools() {
		return [
			[
				'name'        => 'wp_publish_and_promote',
				'description' => 'Publish a WordPress post in one call: optional featured image sideload, post creation, optional category (created if missing), optional tags (created if missing), optional SEO meta write (Yoast / Rank Math / SEOPress / SiteSEO / SureRank / AIOSEO / SEObolt auto-detected). Best-effort composition — the post is the anchor step; if any downstream step (featured image, taxonomy, SEO) fails, the post is still created and the failure surfaces as a warning. Status defaults to "draft"; pass status="publish" to publish the post live. Supports scheduling via publish_date (future date auto-converts status to "future"). Note: payloads with backslash escape sequences (JSON unicode escapes, embedded JSON-LD, Divi loop field bindings) may not survive the MCP → REST → write pipeline as literal backslashes — decode client-side before sending or verify rendered output.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'title'              => [ 'type' => 'string',  'description' => 'Post title. Required.' ],
						'content'            => [ 'type' => 'string',  'description' => 'Post content (HTML). Required.' ],
						'status'             => [ 'type' => 'string',  'enum' => [ 'draft', 'publish', 'pending', 'private', 'future' ], 'description' => 'Default "draft". Pass "publish" to publish live.' ],
						'publish_date'       => [ 'type' => 'string',  'description' => 'Optional. Format YYYY-MM-DD HH:MM:SS in the site timezone. If in the future and status=publish, post_status auto-becomes "future".' ],
						'featured_image_url' => [ 'type' => 'string',  'description' => 'Optional. Publicly-fetchable image URL to sideload as the featured image.' ],
						'category'           => [ 'type' => 'string',  'description' => 'Optional. Category name. Created if it does not exist.' ],
						'tags'               => [ 'type' => 'array',   'items' => [ 'type' => 'string' ], 'description' => 'Optional. Array of tag names. Created if they do not exist.' ],
						'seo_title'          => [ 'type' => 'string',  'description' => 'Optional. Written to the auto-detected SEO plugin (Yoast, Rank Math, SEOPress, SiteSEO, SureRank, AIOSEO or SEObolt).' ],
						'seo_description'    => [ 'type' => 'string',  'description' => 'Optional. Written to the auto-detected SEO plugin.' ],
						'seo_focus_keyword'  => [ 'type' => 'string',  'description' => 'Optional. Written to the auto-detected SEO plugin.' ],
					],
					'required'   => [ 'title', 'content' ],
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		switch ( $name ) {
			case 'wp_publish_and_promote':
				return self::handle_publish_and_promote( $args );

			default:
				return Envelope::error(
					'unknown_tool',
					sprintf( 'Unknown composer tool: %s', $name ),
					[ 'name' => $name ]
				);
		}
	}

	/**
	 * Handler for wp_publish_and_promote.
	 *
	 * Step order (matches Pro's handle_publish_and_promote_pro):
	 *   1. upload_featured_image (if featured_image_url)
	 *   2. create_post (anchor step — fails whole tool on failure)
	 *   3. set_featured_image (if attachment_id from step 1)
	 *   4. assign_category (creates term if missing)
	 *   5. assign_tags (creates terms if missing)
	 *   6. write_seo_meta (auto-detected SEO plugin)
	 *
	 * Best-effort mode: any step after create_post that fails surfaces as
	 * a warning in the response but does not undo the post. Pro's version
	 * adds compose_mode=strict (with full rollback) + pre_backup +
	 * post_purge_cache on top; Free stays at best-effort per scope.
	 */
	public static function handle_publish_and_promote( array $args ) {
		if ( ! current_user_can( 'publish_posts' ) ) {
			return Envelope::error(
				'insufficient_caps',
				'publish_posts capability required.'
			);
		}

		$title   = isset( $args['title'] )   ? sanitize_text_field( (string) $args['title'] )   : '';
		$content = isset( $args['content'] ) ? (string) $args['content']                        : '';
		if ( '' === $title ) {
			return Envelope::error( 'invalid_args', 'title is required.' );
		}
		if ( '' === $content ) {
			return Envelope::error( 'invalid_args', 'content is required.' );
		}

		$status_explicit = isset( $args['status'] );
		$status          = $status_explicit ? sanitize_key( (string) $args['status'] ) : 'draft';
		if ( ! in_array( $status, [ 'draft', 'publish', 'pending', 'private', 'future' ], true ) ) {
			$status = 'draft';
		}
		$publish_date = isset( $args['publish_date'] )       ? sanitize_text_field( (string) $args['publish_date'] )       : '';
		$featured_url = isset( $args['featured_image_url'] ) ? esc_url_raw( (string) $args['featured_image_url'] )         : '';
		$category     = isset( $args['category'] )           ? sanitize_text_field( (string) $args['category'] )           : '';
		$tags         = ( isset( $args['tags'] ) && is_array( $args['tags'] ) )
			? array_map( 'sanitize_text_field', $args['tags'] )
			: [];
		$seo_title    = isset( $args['seo_title'] )          ? \Royal_MCP\MCP\Support\Seo_Plugin::clean_text( $args['seo_title'] )          : '';
		$seo_desc     = isset( $args['seo_description'] )    ? \Royal_MCP\MCP\Support\Seo_Plugin::clean_text( $args['seo_description'] )    : '';
		$seo_focus_kw = isset( $args['seo_focus_keyword'] )  ? \Royal_MCP\MCP\Support\Seo_Plugin::clean_text( $args['seo_focus_keyword'] )  : '';

		$steps    = [];
		$warnings = [];

		// Step 1: sideload featured image (best-effort)
		$attachment_id = 0;
		if ( '' !== $featured_url && ! current_user_can( 'upload_files' ) ) {
			$steps[]    = [ 'name' => 'upload_featured_image', 'status' => 'skipped', 'message' => 'You do not have permission to upload files.' ];
			$warnings[] = [ 'step' => 'upload_featured_image', 'message' => 'You do not have permission to upload files.' ];
		} elseif ( '' !== $featured_url ) {
			$sideload = self::sideload_media( $featured_url );
			if ( is_wp_error( $sideload ) ) {
				$msg = $sideload->get_error_message();
				$steps[]    = [ 'name' => 'upload_featured_image', 'status' => 'error', 'message' => $msg ];
				$warnings[] = [ 'step' => 'upload_featured_image', 'message' => $msg ];
			} else {
				$attachment_id = (int) $sideload;
				$steps[] = [ 'name' => 'upload_featured_image', 'status' => 'ok', 'data' => [ 'attachment_id' => $attachment_id ] ];
			}
		}

		// Step 2: create post (ANCHOR — whole tool fails if this fails)
		$insert = [
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => $status,
			'post_type'    => 'post',
			'post_author'  => get_current_user_id() ?: 0,
		];
		if ( '' !== $publish_date ) {
			// Validate parseability before feeding to wp_insert_post — otherwise
			// garbage input can create posts with invalid date fields that
			// break sorting and archive queries downstream.
			$parsed_date = date_create_immutable( $publish_date, wp_timezone() );
			$parsed      = $parsed_date ? $parsed_date->getTimestamp() : false;
			if ( false === $parsed ) {
				$warnings[] = [ 'step' => 'publish_date', 'message' => sprintf( 'publish_date "%s" could not be parsed; using current time.', $publish_date ) ];
			} else {
				$insert['post_date']     = $publish_date;
				$insert['post_date_gmt'] = get_gmt_from_date( $publish_date );
				if ( 'publish' === $status && $parsed > time() ) {
					$insert['post_status'] = 'future';
				}
			}
		}
		if ( $attachment_id > 0 ) {
			// Set with the insert so save_post handlers see the featured image.
			$insert['meta_input'] = [ '_thumbnail_id' => (int) $attachment_id ];
		}
		$post_id = wp_insert_post( wp_slash( $insert ), true );
		if ( is_wp_error( $post_id ) ) {
			$steps[] = [ 'name' => 'create_post', 'status' => 'error', 'message' => $post_id->get_error_message() ];
			// The image was downloaded for this post only: without the post it would be left unused.
			if ( $attachment_id > 0 ) {
				wp_delete_attachment( $attachment_id, true );
				$steps[] = [ 'name' => 'remove_featured_image', 'status' => 'ok', 'message' => sprintf( 'Media item %d downloaded for the post was deleted again.', $attachment_id ) ];
			}
			return Envelope::error(
				'post_create_failed',
				$post_id->get_error_message(),
				[ 'steps' => $steps ]
			);
		}
		$post_id = (int) $post_id;
		$steps[] = [ 'name' => 'create_post', 'status' => 'ok', 'data' => [ 'post_id' => $post_id ] ];

		// Step 3: set featured image (only if step 1 succeeded)
		if ( $attachment_id > 0 ) {
			set_post_thumbnail( $post_id, $attachment_id );
			// Attached to the post, so the library shows where the image is used.
			if ( 0 === (int) get_post_field( 'post_parent', $attachment_id ) ) {
				wp_update_post( [ 'ID' => $attachment_id, 'post_parent' => $post_id ] );
			}
			$steps[] = [ 'name' => 'set_featured_image', 'status' => 'ok' ];
		}

		// Step 4: assign category (create-if-missing)
		$created_terms = [];
		$category_id = null;
		if ( '' !== $category ) {
			$term = term_exists( $category, 'category' );
			$cat_new = ! $term;
			if ( ! $term ) {
				$cat_tax = get_taxonomy( 'category' );
				$term    = ( $cat_tax && current_user_can( $cat_tax->cap->edit_terms ) )
					? wp_insert_term( $category, 'category' )
					: new \WP_Error( 'insufficient_caps', sprintf( 'Category "%s" does not exist and you do not have permission to create categories.', $category ) );
			}
			if ( is_wp_error( $term ) ) {
				$msg = $term->get_error_message();
				$steps[]    = [ 'name' => 'assign_category', 'status' => 'error', 'message' => $msg ];
				$warnings[] = [ 'step' => 'assign_category', 'message' => $msg ];
			} else {
				$category_id = (int) $term['term_id'];
				if ( $cat_new ) {
					$created_terms[] = [ 'op' => 'delete_term', 'id' => $category_id, 'tax' => 'category' ];
				}
				wp_set_object_terms( $post_id, $category_id, 'category', false );
				$steps[] = [ 'name' => 'assign_category', 'status' => 'ok', 'data' => [ 'term_id' => $category_id ] ];
			}
		}

		// Step 5: assign tags (create-if-missing via wp_set_post_tags)
		$tag_ids = [];
		if ( ! empty( $tags ) ) {
			$tags_before = [];
			foreach ( $tags as $tag_name ) {
				$tags_before[ (string) $tag_name ] = (bool) term_exists( (string) $tag_name, 'post_tag' );
			}
			$tag_result = wp_set_post_tags( $post_id, $tags, false );
			if ( is_wp_error( $tag_result ) ) {
				$msg = $tag_result->get_error_message();
				$steps[]    = [ 'name' => 'assign_tags', 'status' => 'error', 'message' => $msg ];
				$warnings[] = [ 'step' => 'assign_tags', 'message' => $msg ];
			} elseif ( ! is_array( $tag_result ) ) {
				// wp_set_post_tags can return false on invalid post_id;
				// shouldn't happen since we just created it, but guarding
				// against silent [0] tag_ids from array-casting false.
				$steps[]    = [ 'name' => 'assign_tags', 'status' => 'error', 'message' => 'wp_set_post_tags returned false; tags not assigned.' ];
				$warnings[] = [ 'step' => 'assign_tags', 'message' => 'wp_set_post_tags returned false; tags not assigned.' ];
			} else {
				$tag_ids = array_map( 'intval', $tag_result );
				foreach ( $tags_before as $tag_name => $existed ) {
					$made_tag = $existed ? null : term_exists( $tag_name, 'post_tag' );
					if ( $made_tag ) {
						$created_terms[] = [ 'op' => 'delete_term', 'id' => (int) ( is_array( $made_tag ) ? $made_tag['term_id'] : $made_tag ), 'tax' => 'post_tag' ];
					}
				}
				$steps[] = [ 'name' => 'assign_tags', 'status' => 'ok', 'data' => [ 'count' => count( $tag_ids ) ] ];
			}
		}

		// Step 6: write SEO meta (auto-detect plugin)
		$seo_plugin = 'none';
		if ( '' !== $seo_title || '' !== $seo_desc || '' !== $seo_focus_kw ) {
			$seo = self::write_seo_meta( $post_id, $seo_title, $seo_desc, $seo_focus_kw );
			$seo_plugin = (string) $seo['plugin'];
			if ( ! $seo['ok'] ) {
				$steps[]    = [ 'name' => 'write_seo_meta', 'status' => 'skipped', 'message' => $seo['message'] ];
				$warnings[] = [ 'step' => 'write_seo_meta', 'message' => $seo['message'] ];
			} else {
				$steps[] = [ 'name' => 'write_seo_meta', 'status' => 'ok', 'data' => [ 'plugin' => $seo_plugin, 'fields_written' => $seo['fields_written'] ] ];
			}
		}

		// Status-default note (the envelope mirror carries it to clients that
		// drop structuredContent).
		if ( ! $status_explicit ) {
			$warnings[] = [
				'step'    => 'status_default',
				'message' => 'status defaulted to "draft": the post is saved as a draft and is not live. Pass status="publish" to publish it.',
			];
		}

		$post_obj = get_post( $post_id );

		$structured = [
			'post_id'           => $post_id,
			'url'               => (string) get_permalink( $post_id ),
			'featured_media_id' => $attachment_id ?: null,
			'seo_plugin'        => $seo_plugin,
			'category_id'       => $category_id,
			'tag_ids'           => $tag_ids,
			'published_at'      => $post_obj ? (string) $post_obj->post_date_gmt : null,
			'post_status'       => $post_obj ? (string) $post_obj->post_status : $status,
			'steps'             => $steps,
		];
		if ( ! empty( $warnings ) ) {
			$structured['warnings'] = $warnings;
		}

		$summary = sprintf(
			'Post "%s" created (id=%d, status=%s%s%s). View: %s',
			$title,
			$post_id,
			$structured['post_status'],
			$attachment_id ? sprintf( ', featured=%d', $attachment_id ) : '',
			! empty( $warnings ) ? sprintf( ', %d warning(s)', count( $warnings ) ) : '',
			$structured['url'] ?: '(no permalink)'
		);

		// One undo removes what this call created: the post, the image and new categories / tags.
		$undo = class_exists( '\\Royal_MCP\\Integrations\\LaunchTools' ) && method_exists( '\\Royal_MCP\\Integrations\\LaunchTools', 'created_post_undo' )
			? \Royal_MCP\Integrations\LaunchTools::created_post_undo( $post_id, $attachment_id, $created_terms )
			: null;
		return Envelope::success( $summary, $structured, $undo );
	}

	// ----------------------------------------------------------------------
	// Internal helpers
	// ----------------------------------------------------------------------

	/**
	 * Bring a remote image into the media library, under the same address, redirect and
	 * file checks as wp_upload_media_from_url.
	 *
	 * @return int|\WP_Error attachment_id on success, WP_Error on failure.
	 */
	private static function sideload_media( $url ) {
		return \Royal_MCP\MCP\Server::sideload_public_image( $url );
	}

	/**
	 * The SEO plugin that owns SEO meta writes (same answer as every other tool).
	 *
	 * @return string A key of Seo_Plugin::NAMES, or 'none'
	 */
	private static function detect_seo_plugin() {
		return \Royal_MCP\MCP\Support\Seo_Plugin::detect();
	}

	/**
	 * Dispatch SEO meta write to the detected plugin's postmeta keys.
	 * Only writes non-empty fields.
	 *
	 * AIOSEO also gets the fields in its own table (what it serves).
	 *
	 * @return array{ok: bool, plugin: string, message?: string, fields_written?: array<int, string>}
	 */
	private static function write_seo_meta( $post_id, $title, $desc, $focus_kw ) {
		$plugin = self::detect_seo_plugin();
		if ( 'none' === $plugin ) {
			return [ 'ok' => false, 'plugin' => 'none', 'message' => 'No SEO plugin detected.' ];
		}

		$fields = [];
		$map    = [];
		switch ( $plugin ) {
			case 'yoast':
				$map = [
					'title'         => '_yoast_wpseo_title',
					'description'   => '_yoast_wpseo_metadesc',
					'focus_keyword' => '_yoast_wpseo_focuskw',
				];
				break;
			case 'rankmath':
				$map = [
					'title'         => 'rank_math_title',
					'description'   => 'rank_math_description',
					'focus_keyword' => 'rank_math_focus_keyword',
				];
				break;
			case 'seobolt':
				$map = [
					'title'         => '_seobolt_meta_title',
					'description'   => '_seobolt_meta_description',
					'focus_keyword' => '_seobolt_focus_keyword',
				];
				break;
			case 'seopress':
				$map = [
					'title'         => '_seopress_titles_title',
					'description'   => '_seopress_titles_desc',
					'focus_keyword' => '_seopress_analysis_target_kw',
				];
				break;
			case 'siteseo':
			case 'surerank':
				$refusal = \Royal_MCP\MCP\Support\Seo_Plugin::write_refusal( $plugin );
				if ( '' !== $refusal ) {
					return [ 'ok' => false, 'plugin' => $plugin, 'message' => $refusal ];
				}
				$map = \Royal_MCP\MCP\Support\Seo_Plugin::field_maps()[ $plugin ];
				break;
			case 'aioseo':
				$aio_refusal = \Royal_MCP\MCP\Support\Seo_Plugin::aioseo_refusal();
				if ( '' !== $aio_refusal ) {
					return [ 'ok' => false, 'plugin' => 'aioseo', 'message' => $aio_refusal ];
				}
				$map = \Royal_MCP\MCP\Support\Seo_Plugin::field_maps()['aioseo'];
				break;
		}

		if ( '' !== $title ) {
			\Royal_MCP\MCP\Support\Seo_Plugin::meta_put( $post_id, $map['title'], $title );
			$fields[] = 'title';
		}
		if ( '' !== $desc ) {
			\Royal_MCP\MCP\Support\Seo_Plugin::meta_put( $post_id, $map['description'], $desc );
			$fields[] = 'description';
		}
		if ( '' !== $focus_kw ) {
			\Royal_MCP\MCP\Support\Seo_Plugin::meta_put( $post_id, $map['focus_keyword'], $focus_kw );
			$fields[] = 'focus_keyword';
		}
		// AIOSEO serves from its own table: copy the fields there through its save routine.
		if ( 'aioseo' === $plugin && $fields ) {
			$aio = \Royal_MCP\MCP\Support\Seo_Plugin::aioseo_write( $post_id, array_filter( [ 'title' => $title, 'description' => $desc, 'focus_keyword' => $focus_kw ], 'strlen' ) );
			if ( true !== $aio ) {
				return [ 'ok' => false, 'plugin' => 'aioseo', 'message' => (string) $aio, 'fields_written' => [] ];
			}
		}

		return [ 'ok' => true, 'plugin' => $plugin, 'fields_written' => $fields ];
	}
}
