<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;
use Royal_MCP\MCP\Support\Test_Email_Quota;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Easy WP SMTP: sending status, a rate-limited test email, and the email log
 * where the installed edition has one.
 *
 * Reads go through Easy WP SMTP's own classes (Options, the connections
 * manager, the provider loader and the per-connection sending-error record).
 * The test email uses Easy WP SMTP's own test-email class when present.
 * Passwords, API keys, OAuth tokens, debug events and SMTP conversation logs
 * are never returned. Administrators only.
 */
class EasyWPSMTP {

	/** Longest error text returned. */
	const MAX_ERROR_CHARS = 1000;

	/** Largest page size for the email log. */
	const MAX_PER_PAGE = 100;

	/** Highest page number accepted for the email log. */
	const MAX_PAGE = 100000;

	/** Arguments each tool accepts. */
	const ALLOWED_ARGS = [
		'easywpsmtp_get_status'      => [],
		'easywpsmtp_send_test_email' => [ 'to', 'plain_text' ],
		'easywpsmtp_get_email_log'   => [ 'page', 'per_page' ],
	];

	public static function is_available() {
		return function_exists( 'easy_wp_smtp' ) && class_exists( '\EasyWPSMTP\Core' ) && class_exists( '\EasyWPSMTP\Options' );
	}

	public static function get_tools() {
		$admins = ' Administrators only.';
		return [
			[
				'name'        => 'easywpsmtp_get_status',
				'description' => 'Read Easy WP SMTP\'s sending setup: the active mailer (slug and name) and whether its settings are complete, the From email and From name and whether Easy WP SMTP forces them on every email, whether settings come from wp-config.php constants or from the network on multisite, whether "Do Not Send" is blocking all email, the plugin version and edition (free or paid), and the last sending error Easy WP SMTP recorded (time, mailer, error code and message, with email addresses hidden). Passwords, API keys, OAuth tokens, debug events and SMTP conversation logs are never returned. Makes no request to the mail provider. Read-only.' . $admins,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'easywpsmtp_send_test_email',
				'description' => 'Send one Easy WP SMTP test email to the single address given in "to", through the mailer Easy WP SMTP is set up with, using Easy WP SMTP\'s own test email (fixed content; no subject or body can be supplied). This sends a real email through the site\'s mail provider and cannot be undone. Refused when the mailer\'s settings are incomplete and in read-only mode. ' . Test_Email_Quota::shared_note() . ' Returns sent (true or false), the mailer used, and the error text when sending failed.' . $admins,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'to'         => [ 'type' => 'string', 'format' => 'email', 'maxLength' => 150, 'description' => 'The one email address to send the test to.' ],
						'plain_text' => [ 'type' => 'boolean', 'description' => 'Send the plain-text version instead of the HTML one. Default false.' ],
					],
					'required'             => [ 'to' ],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'easywpsmtp_get_email_log',
				'description' => 'Read Easy WP SMTP\'s email log. The free version of Easy WP SMTP has no email log and keeps no record of sent emails, so there this returns available: false with the reason and no entries. Where Easy WP SMTP does keep an email log, this tool does not read it either and says so; use the Email Log screen in Easy WP SMTP. For the last sending error, use easywpsmtp_get_status. Accepts page and per_page (up to ' . self::MAX_PER_PAGE . ') and always returns total and has_more. Read-only.' . $admins,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'page'     => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PAGE, 'description' => 'Page number, from 1. Default 1.' ],
						'per_page' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PER_PAGE, 'description' => 'Entries per page, 1 to ' . self::MAX_PER_PAGE . '. Default 20.' ],
					],
					'additionalProperties' => false,
				],
			],
		];
	}

	/**
	 * Easy WP SMTP's own management capability, which a site can change through its filter.
	 * With one set of settings for the whole network, Easy WP SMTP lets only network managers use them.
	 */
	public static function plugin_cap() {
		$cap = 'manage_options';
		if ( self::is_available() && method_exists( easy_wp_smtp(), 'get_capability_manage_options' ) ) {
			$cap = (string) easy_wp_smtp()->get_capability_manage_options();
		}
		if ( self::network_wide() ) {
			$cap = self::is_available() && method_exists( easy_wp_smtp(), 'get_capability_manage_global_options' ) ? (string) easy_wp_smtp()->get_capability_manage_global_options() : 'manage_network_options';
		}
		return $cap;
	}

	/** Refuses anyone who is not an administrator of this site with Easy WP SMTP's own capability. */
	public static function check_access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'You do not have permission to use Easy WP SMTP tools.' );
		}
		if ( is_multisite() && ! is_super_admin() && ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
			throw new \Exception( 'You do not have permission to use Easy WP SMTP tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Easy WP SMTP is not active' );
		}
		$cap = self::plugin_cap();
		if ( '' === $cap || ! current_user_can( $cap ) ) {
			throw new \Exception( 'You do not have permission to use Easy WP SMTP tools.' );
		}
	}

	public static function execute_tool( $name, $args ) {
		self::check_access();
		$args = Test_Email_Quota::args( $args, self::ALLOWED_ARGS[ $name ] ?? [] );

		switch ( $name ) {
			case 'easywpsmtp_get_status':
				return self::get_status();
			case 'easywpsmtp_send_test_email':
				return self::send_test_email( $args );
			case 'easywpsmtp_get_email_log':
				return self::get_email_log( $args );
		}
		throw new \Exception( 'Unknown Easy WP SMTP tool: ' . esc_html( $name ) );
	}

	// ============ Status ============

	/** Whether settings are stored once for the whole network (multisite only). */
	public static function network_wide() {
		return is_multisite() && class_exists( '\EasyWPSMTP\WP' ) && method_exists( '\EasyWPSMTP\WP', 'use_global_plugin_settings' ) && \EasyWPSMTP\WP::use_global_plugin_settings();
	}

	private static function get_status() {
		$options    = \EasyWPSMTP\Options::init();
		$mailer     = (string) $options->get( 'mail', 'mailer' );
		$setup      = self::mailer_setup( $mailer );
		$last_error = self::last_error();

		$status = [
			'plugin'                  => [
				'name'    => 'Easy WP SMTP',
				'version' => defined( 'EasyWPSMTP_PLUGIN_VERSION' ) ? (string) EasyWPSMTP_PLUGIN_VERSION : '',
				'edition' => self::is_pro() ? 'paid' : 'free',
			],
			'mailer'                  => [
				'slug'           => $mailer,
				'name'           => $setup['title'],
				'setup_complete' => $setup['complete'],
			],
			'from_email'              => (string) $options->get( 'mail', 'from_email' ),
			'from_email_forced'       => (bool) $options->get( 'mail', 'from_email_force' ),
			'from_name'               => (string) $options->get( 'mail', 'from_name' ),
			'from_name_forced'        => (bool) $options->get( 'mail', 'from_name_force' ),
			'settings_from_constants' => method_exists( $options, 'is_const_enabled' ) ? (bool) $options->is_const_enabled() : false,
			'settings_network_wide'   => self::network_wide(),
			'emails_blocked'          => method_exists( easy_wp_smtp(), 'is_blocked' ) ? (bool) easy_wp_smtp()->is_blocked() : false,
			'last_error'              => $last_error,
		];
		if ( '' !== $setup['note'] ) {
			$status['mailer']['note'] = $setup['note'];
		}
		if ( $status['emails_blocked'] ) {
			$status['emails_blocked_note'] = 'Easy WP SMTP\'s "Do Not Send" setting is on: the site sends no email except Easy WP SMTP test emails.';
		}
		if ( ! $last_error ) {
			$status['last_error_note'] = 'Easy WP SMTP has no sending error on record.';
		}
		return $status;
	}

	private static function is_pro() {
		return method_exists( easy_wp_smtp(), 'is_pro' ) && (bool) easy_wp_smtp()->is_pro();
	}

	/**
	 * The mailer's display name and whether its settings are complete, using
	 * the mailer's own check. Null when the mailer has no sending class in the
	 * installed edition.
	 */
	private static function mailer_setup( $mailer ) {
		$out = [ 'title' => $mailer, 'complete' => null, 'note' => '' ];
		if ( '' === $mailer ) {
			$out['complete'] = false;
			$out['note']     = 'No mailer is chosen.';
			return $out;
		}
		$providers = easy_wp_smtp()->get_providers();
		try {
			$opts = $providers->get_options( $mailer );
			if ( $opts && method_exists( $opts, 'get_title' ) ) {
				$out['title'] = wp_strip_all_tags( (string) $opts->get_title() );
			}
		} catch ( \Throwable $e ) {
			// The slug stays as the name.
			unset( $e );
		}

		// Only ask for the mailer when its class exists, so a missing one does not add a debug event.
		$path = method_exists( $providers, 'get_provider_path' ) ? (string) $providers->get_provider_path( $mailer ) : '';
		if ( '' === $path || ! class_exists( $path . 'Mailer' ) ) {
			$out['note'] = 'This mailer is not available in the installed edition of Easy WP SMTP.';
			return $out;
		}

		try {
			$connection = easy_wp_smtp()->get_connections_manager()->get_primary_connection();
			$object     = $connection->get_mailer();
			if ( $object && method_exists( $object, 'is_mailer_complete' ) ) {
				$out['complete'] = (bool) $object->is_mailer_complete();
				if ( ! $out['complete'] ) {
					$out['note'] = 'The mailer\'s settings are incomplete; finish them in Easy WP SMTP\'s settings.';
				}
			}
		} catch ( \Throwable $e ) {
			$out['note'] = 'Easy WP SMTP could not check this mailer\'s settings.';
		}
		return $out;
	}

	/**
	 * The most recent failure Easy WP SMTP recorded for any connection, with
	 * only the fields that carry no settings, debug output or conversation data.
	 */
	private static function last_error() {
		if ( ! class_exists( '\EasyWPSMTP\EmailSendingDebug' ) ) {
			return null;
		}
		$records = \EasyWPSMTP\EmailSendingDebug::get();
		if ( ! is_array( $records ) ) {
			return null;
		}
		$latest    = null;
		$latest_id = '';
		foreach ( $records as $id => $record ) {
			if ( ! is_array( $record ) || empty( $record['error_message'] ) ) {
				continue;
			}
			if ( null === $latest || (int) ( $record['occurred_at'] ?? 0 ) > (int) ( $latest['occurred_at'] ?? 0 ) ) {
				$latest    = $record;
				$latest_id = (string) $id;
			}
		}
		if ( null === $latest ) {
			return null;
		}
		$when = (int) ( $latest['occurred_at'] ?? 0 );
		return [
			'connection'  => sanitize_key( $latest_id ),
			'occurred_at' => $when > 0 ? gmdate( 'c', $when ) : null,
			'context'     => in_array( $latest['context'] ?? '', [ 'test', 'regular' ], true ) ? $latest['context'] : 'unknown',
			'mailer'      => sanitize_key( (string) ( $latest['mailer'] ?? '' ) ),
			'error_code'  => Test_Email_Quota::clean_text( (string) ( $latest['error_code'] ?? '' ), 100 ),
			'message'     => Test_Email_Quota::clean_text( (string) $latest['error_message'], self::MAX_ERROR_CHARS ),
		];
	}

	// ============ Test email ============

	private static function send_test_email( array $args ) {
		if ( \Royal_MCP\MCP\Server::read_only_mode() ) {
			throw new Tool_Refusal( 'read_only_mode', 'This site is in read-only mode: tools that change the site are switched off.' );
		}
		$to    = Test_Email_Quota::recipient( $args );
		$plain = false;
		if ( array_key_exists( 'plain_text', $args ) && null !== $args['plain_text'] ) {
			if ( ! is_bool( $args['plain_text'] ) ) {
				throw new \Exception( 'plain_text must be true or false.' );
			}
			$plain = $args['plain_text'];
		}

		$mailer = (string) \EasyWPSMTP\Options::init()->get( 'mail', 'mailer' );
		$setup  = self::mailer_setup( $mailer );
		if ( true !== $setup['complete'] ) {
			throw new Tool_Refusal( 'mailer_not_set_up', 'Easy WP SMTP\'s mailer is not set up, so no test email was sent. ' . ( '' !== $setup['note'] ? $setup['note'] : 'Check the mailer settings in Easy WP SMTP.' ) );
		}

		$left = Test_Email_Quota::take_mail_test( 'Easy WP SMTP' );

		$failure = null;
		$catch   = static function ( $error ) use ( &$failure ) {
			$failure = $error;
		};
		add_action( 'wp_mail_failed', $catch );
		try {
			if ( class_exists( '\EasyWPSMTP\TestEmail\TestEmail' ) ) {
				$test = ( new \EasyWPSMTP\TestEmail\TestEmail() )->as_html( ! $plain )->with_domain_check( false );
				$test->send( $to );
				$sent = $test->is_successful();
			} else {
				// Without Easy WP SMTP's test-email class: its test header marks the email as a test, which "Do Not Send" lets through.
				$sent = (bool) wp_mail(
					$to,
					sprintf( 'Easy WP SMTP: Test email to %s', $to ),
					"This is a test email sent through Easy WP SMTP.\n",
					[ 'X-Mailer-Type:EasyWPSMTP/Admin/Test' ]
				);
			}
		} catch ( \Throwable $e ) {
			$sent    = false;
			$failure = $e->getMessage();
		} finally {
			remove_action( 'wp_mail_failed', $catch );
		}

		$error = null;
		if ( ! $sent ) {
			if ( $failure instanceof \WP_Error ) {
				$error = $failure->get_error_message();
			} elseif ( is_string( $failure ) && '' !== $failure ) {
				$error = $failure;
			} else {
				$error = 'The email was not sent and Easy WP SMTP gave no further detail.';
			}
			$error = Test_Email_Quota::clean_text( $error, self::MAX_ERROR_CHARS );
		}

		return [
			'sent'                 => (bool) $sent,
			'to'                   => Test_Email_Quota::mask( $to ),
			'mailer'               => $mailer,
			'format'               => $plain ? 'plain_text' : 'html',
			'error'                => $error,
			'test_sends_left_hour' => $left,
			'undo'                 => 'A sent email cannot be undone.',
		];
	}

	// ============ Email log ============

	private static function get_email_log( array $args ) {
		$page     = Test_Email_Quota::int_arg( $args, 'page', 1, 1, self::MAX_PAGE );
		$per_page = Test_Email_Quota::int_arg( $args, 'per_page', 20, 1, self::MAX_PER_PAGE );
		$paid     = self::is_pro();
		return [
			'available' => false,
			'reason'    => $paid
				? 'This tool does not read Easy WP SMTP\'s email log. Use the Email Log screen in Easy WP SMTP.'
				: 'The free version of Easy WP SMTP has no email log and keeps no record of sent emails.',
			'edition'   => $paid ? 'paid' : 'free',
			'hint'      => 'easywpsmtp_get_status returns the last sending error Easy WP SMTP recorded.',
			'entries'   => [],
			'total'     => 0,
			'page'      => $page,
			'per_page'  => $per_page,
			'has_more'  => false,
		];
	}
}
