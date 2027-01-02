<?php
/**
 * BeBuilder output schemas. The settings of an element vary by its type, so they
 * stay loose; the fields every reply carries are named.
 */

namespace Royal_MCP\Abilities\Output_Schemas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BeBuilder {

	public static function get( string $tool_name ): ?array {
		$map = self::map();
		return $map[ $tool_name ] ?? null;
	}

	private static function map(): array {
		$int     = array( 'type' => 'integer' );
		$bool    = array( 'type' => 'boolean' );
		$text    = array( 'type' => 'string' );
		$texts   = array( 'type' => 'array', 'items' => $text );
		$object  = static function ( array $properties ): array {
			return array( 'type' => 'object', 'properties' => $properties, 'additionalProperties' => true );
		};
		$list    = static function ( array $properties ) use ( $object ): array {
			return array( 'type' => 'array', 'items' => $object( $properties ) );
		};
		$replace = array(
			'post_id'                 => $int,
			'matches'                 => $int,
			'written'                 => $bool,
			'dry_run'                 => $bool,
			'shared_parts_left_alone' => $list( array( 'uid' => $text, 'template_id' => $int ) ),
			'styles_refreshed'        => $bool,
			'selectors_repaired'      => $int,
			'warnings'                => $texts,
		);

		return array(
			'bebuilder_get_page_outline' => $object( array(
				'post_id'             => $int,
				'post_title'          => $text,
				'post_type'           => $text,
				'counts'              => $object( array( 'sections' => $int, 'wraps' => $int, 'items' => $int ) ),
				'outline'             => $list( array(
					'uid'                  => $text,
					'kind'                 => $text,
					'label'                => $text,
					'shared_from_template' => $int,
					'wraps'                => array( 'type' => 'array' ),
				) ),
				'truncated'           => $bool,
				'selectors_to_repair' => $int,
				'old_format'          => $bool,
				'notes'               => $texts,
				'content_hash'        => $text,
			) ),
			'bebuilder_get_element'      => $object( array(
				'post_id'              => $int,
				'uid'                  => $text,
				'kind'                 => $text,
				'type'                 => $text,
				'parent_uid'           => $text,
				'children'             => $texts,
				'settings'             => array( 'type' => 'object', 'additionalProperties' => true ),
				'layout'               => array( 'type' => 'object', 'additionalProperties' => true ),
				'shared_from_template' => $int,
			) ),
			'bebuilder_replace_text'     => $object( $replace + array(
				'samples' => $list( array( 'uid' => $text, 'setting' => $text, 'before' => $text, 'after' => $text ) ),
			) ),
			'bebuilder_replace_image'    => $object( $replace + array(
				'samples'        => $list( array(
					'uid'     => $text,
					'setting' => $text,
					'path'    => $text,
					'place'   => $text,
					'matches' => $int,
					'skipped' => $bool,
				) ),
				'places'         => array( 'type' => 'object', 'additionalProperties' => $int ),
				'links_skipped'  => $int,
				'other_mentions' => $int,
			) ),
			'bebuilder_clone_page'       => $object( array(
				'source_post_id'   => $int,
				'new_post_id'      => $int,
				'status'           => $text,
				'parts'            => $int,
				'styles_refreshed' => $bool,
				'edit_url'         => $text,
				'warnings'         => $texts,
			) ),
		);
	}
}
