<?php
/**
 * 301 Redirects output schemas.
 */

namespace Royal_MCP\Abilities\Output_Schemas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Redirects301 {

	public static function get( string $tool_name ): ?array {
		$object = static function ( array $properties ): array {
			return array( 'type' => 'object', 'additionalProperties' => true, 'properties' => $properties );
		};
		$whole  = array( 'type' => 'integer' );
		$text   = array( 'type' => 'string' );
		switch ( $tool_name ) {
			case 'eps301_list_redirects':
				return $object( array( 'redirects' => array( 'type' => 'array', 'items' => $object( array(
					'id'          => $whole,
					'source_url'  => $text,
					'target_url'  => $text,
					'status_code' => array( 'type' => array( 'integer', 'null' ) ),
					'enabled'     => array( 'type' => 'boolean' ),
					'hits'        => $whole,
				) ) ), 'total' => $whole ) );
			case 'eps301_create_redirect':
				return $object( array( 'id' => $whole, 'source_url' => $text, 'target_url' => $text, 'status_code' => $whole, 'message' => $text ) );
			case 'eps301_update_redirect':
				return $object( array( 'id' => $whole, 'updated' => array( 'type' => 'array', 'items' => $text ), 'message' => $text ) );
			case 'eps301_list_404s':
				return $object( array( 'addresses' => array( 'type' => 'array', 'items' => $object( array(
					'path'         => $text,
					'query_fields' => array( 'type' => 'array', 'items' => $text ),
					'requests'     => $whole,
					'last_seen'    => array( 'type' => array( 'string', 'null' ) ),
					'redirect_id'  => array( 'type' => array( 'integer', 'null' ) ),
				) ) ), 'total' => $whole, 'requests_logged' => $whole ) );
		}
		return null;
	}
}
