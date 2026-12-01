<?php
namespace Royal_MCP\Discovery;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Agent Skills discovery index served at /.well-known/agent-skills/index.json
 * (Agent Skills Discovery, schema 0.2.0), plus the skill files it links to at
 * /.well-known/agent-skills/<skill>/SKILL.md and .../workflows/<workflow>.md.
 *
 * Only the skills whose text is published openly are listed, and every site
 * lists the same ones (minus any the owner switched off), whatever plugins
 * are active, so the index says nothing about the site's plugins.
 */
class Agent_Skills_Index {

    const CACHE_KEY = 'royal_mcp_agent_skills_index_json';
    const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

    const SCHEMA = 'https://schemas.agentskills.io/discovery/0.2.0/schema.json';

    /** Skills whose text is published openly and may be served from every site. */
    const PUBLISHED = [ 'elementor', 'divi', 'woocommerce', 'sitevault' ];

    public static function handle_request( $request ) {
        return Server_Card::cacheable_response( self::build_or_cached(), $request, 'application/json; charset=utf-8' );
    }

    /** REST callback serving one file of a published skill as markdown. */
    public static function handle_file_request( $request ) {
        $skill = $request instanceof \WP_REST_Request ? (string) $request->get_param( 'skill' ) : '';
        $file  = $request instanceof \WP_REST_Request ? (string) $request->get_param( 'file' ) : '';
        $files = self::skill_files( $skill );
        if ( ! isset( $files[ $file ] ) ) {
            return new \WP_Error( 'royal_mcp_skill_not_found', 'Not found.', [ 'status' => 404 ] );
        }
        return Server_Card::cacheable_response( $files[ $file ], $request, 'text/markdown; charset=utf-8' );
    }

    public static function build_or_cached(): array {
        return self::build();
    }

    /** The served files of a published, switched-on skill: path below the skill folder => exact bytes. */
    public static function skill_files( string $skill ): array {
        if ( ! in_array( $skill, self::PUBLISHED, true )
            || ! class_exists( '\Royal_MCP\MCP\Support\Skills' ) || ! class_exists( '\Royal_MCP\MCP\Support\Skill_Files' )
            || ! \Royal_MCP\MCP\Support\Skills::is_bundled( $skill ) || ! \Royal_MCP\MCP\Support\Skills::is_switched_on( $skill ) ) {
            return [];
        }
        $prefix = \Royal_MCP\MCP\Support\Skill_Files::SCHEME . $skill . '/';
        $out    = [];
        foreach ( \Royal_MCP\MCP\Support\Skill_Files::files( $skill ) as $uri => $bytes ) {
            if ( 0 === strpos( (string) $uri, $prefix ) ) {
                $out[ substr( (string) $uri, strlen( $prefix ) ) ] = (string) $bytes;
            }
        }
        return isset( $out['SKILL.md'] ) ? $out : [];
    }

    /** Public URL of a skill file (its REST address when pretty permalinks are off). */
    public static function file_url( string $skill, string $file ): string {
        if ( '' === (string) get_option( 'permalink_structure' ) ) {
            return rest_url( 'royal-mcp/v1/discovery/agent-skills/' . $skill . '/' . $file );
        }
        return home_url( '/.well-known/agent-skills/' . $skill . '/' . $file );
    }

    public static function build(): array {
        $skills = [];
        foreach ( self::PUBLISHED as $skill ) {
            $files = self::skill_files( $skill );
            if ( ! $files ) {
                continue;
            }
            $front = \Royal_MCP\MCP\Support\Skill_Files::parse_frontmatter( \Royal_MCP\MCP\Support\Skills::parts( $skill )['frontmatter'] );
            $desc  = is_array( $front ) && isset( $front['description'] ) && is_string( $front['description'] ) ? $front['description'] : '';
            if ( '' === $desc ) {
                continue;
            }
            $skills[] = [
                'name'        => $skill,
                'type'        => 'skill-md',
                'description' => function_exists( 'mb_substr' ) ? mb_substr( $desc, 0, 1024 ) : substr( $desc, 0, 1024 ),
                'url'         => self::file_url( $skill, 'SKILL.md' ),
                'digest'      => 'sha256:' . hash( 'sha256', $files['SKILL.md'] ),
            ];
        }

        $doc = [
            '$schema' => self::SCHEMA,
            'skills'  => $skills,
        ];

        /**
         * Filter the agent-skills index.
         * @param array $doc Index contents.
         */
        return (array) apply_filters( 'royal_mcp_agent_skills_index', $doc );
    }
}
