<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;
use Royal_MCP\MCP\Support\Test_Email_Quota;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * GoSMTP: sending status, a rate-limited test email, and the email log where
 * the installed edition has one.
 *
 * Settings are read from GoSMTP's option with an allowlist of keys: mailer
 * credentials (passwords, API keys, client secrets, tokens) are never read
 * into a reply. Administrators only.
 */
class GoSMTP {

	/** GoSMTP's settings option. */
	const OPTION = 'gosmtp_options';

	/** Longest error text returned. */
	const MAX_ERROR_CHARS = 1000;

	/** Largest page size for the email log. */
	const MAX_PER_PAGE = 100;

	/** Highest page number accepted for the email log. */
	const MAX_PAGE = 100000;

	/** Most extra connections listed. */
	const MAX_CONNECTIONS = 50;

	/** Arguments each tool accepts. */
	const ALLOWED_ARGS = [
		'gosmtp_get_status'      => [],
		'gosmtp_send_test_email' => [ 'to' ],
		'gosmtp_get_email_log'   => [ 'page', 'per_page' ],
	];

	public static function is_available() {
		return defined( 'GOSMTP_VERSION' ) && function_exists( 'gosmtp_get_mailer_list' );
	}

	public static function get_tools() {
		$admins = ' Administrators only.';
		return [
			[
				'name'        => 'gosmtp_get_status',
				'description' => 'Read GoSMTP\'s sending setup: the primary connection\'s mailer (slug and name) and whether its settings are filled in, any other connections (id, mailer, nickname) and which one is the backup that GoSMTP retries through when the primary fails, the From email and From name and whether GoSMTP forces them, the return path setting, whether GoSMTP\'s own AI abilities are switched on, and the plugin version and edition (free or paid). GoSMTP keeps no record of sending errors in its free version. Passwords, API keys, client secrets and tokens are never returned. Makes no request to the mail provider. Read-only.' . $admins,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'gosmtp_send_test_email',
				'description' => 'Send one GoSMTP test email to the single address given in "to", through GoSMTP\'s primary connection (fixed content; no subject or body can be supplied). When that fails and a backup connection is set, GoSMTP sends it through the backup instead. This sends a real email through the site\'s mail provider and cannot be undone. Refused when the primary connection\'s mailer is not available or its settings are not filled in, and in read-only mode. ' . Test_Email_Quota::shared_note() . ' Returns sent (true or false), the mailer used, and the error text when sending failed.' . $admins,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'to' => [ 'type' => 'string', 'format' => 'email', 'maxLength' => 150, 'description' => 'The one email address to send the test to.' ],
					],
					'required'             => [ 'to' ],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'gosmtp_get_email_log',
				'description' => 'Read GoSMTP\'s email log. The free version of GoSMTP has no email log, so there this returns available: false with the reason and no entries. Where GoSMTP\'s paid version keeps a log, this tool does not read it either and says so; use the Email Logs screen in GoSMTP. Accepts page and per_page (up to ' . self::MAX_PER_PAGE . ') and always returns total and has_more. Read-only.' . $admins,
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

	/** Refuses anyone who is not an administrator of this site. GoSMTP's own screens need manage_options. */
	public static function check_access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'You do not have permission to use GoSMTP tools.' );
		}
		if ( is_multisite() && ! is_super_admin() && ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
			throw new \Exception( 'You do not have permission to use GoSMTP tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'GoSMTP is not active' );
		}
	}

	public static function execute_tool( $name, $args ) {
		self::check_access();
		$args = Test_Email_Quota::args( $args, self::ALLOWED_ARGS[ $name ] ?? [] );

		switch ( $name ) {
			case 'gosmtp_get_status':
				return self::get_status();
			case 'gosmtp_send_test_email':
				return self::send_test_email( $args );
			case 'gosmtp_get_email_log':
				return self::get_email_log( $args );
		}
		throw new \Exception( 'Unknown GoSMTP tool: ' . esc_html( $name ) );
	}

	// ============ Settings ============

	/** GoSMTP's stored settings, read fresh from the table. */
	public static function options() {
		wp_cache_delete( self::OPTION, 'options' );
		$o = get_option( self::OPTION, [] );
		return is_array( $o ) ? $o : [];
	}

	public static function is_paid() {
		return defined( 'GOSMTP_PREMIUM' );
	}

	/** Mailer slug => display name, from GoSMTP's own list. */
	private static function mailer_list() {
		$list = function_exists( 'gosmtp_get_mailer_list' ) ? (array) gosmtp_get_mailer_list() : [];
		return is_array( $list ) ? $list : [];
	}

	/** A connection's mailer slug, name, whether GoSMTP can send with it, and whether its settings are filled in. */
	public static function describe_mailer( $conn ) {
		$list  = self::mailer_list();
		$slug  = is_array( $conn ) && isset( $conn['mail_type'] ) && is_string( $conn['mail_type'] ) && '' !== $conn['mail_type'] ? sanitize_key( $conn['mail_type'] ) : 'mail';
		$entry = isset( $list[ $slug ] ) && is_array( $list[ $slug ] ) ? $list[ $slug ] : null;
		$out   = [
			'slug'           => $slug,
			'name'           => $entry && isset( $entry['title'] ) ? wp_strip_all_tags( (string) $entry['title'] ) : $slug,
			'available'      => $entry && isset( $entry['class'] ) && class_exists( (string) $entry['class'] ),
			'setup_complete' => null,
		];
		if ( ! $out['available'] ) {
			$out['setup_complete'] = false;
			$out['note']           = 'This mailer is not available in the installed edition of GoSMTP; GoSMTP sends with PHP mail instead.';
			return $out;
		}
		if ( 'mail' === $slug ) {
			$out['setup_complete'] = true;
		} elseif ( 'smtp' === $slug ) {
			$filled = static function ( $k ) use ( $conn ) {
				return isset( $conn[ $k ] ) && is_scalar( $conn[ $k ] ) && '' !== trim( (string) $conn[ $k ] );
			};
			$complete = $filled( 'smtp_host' ) && $filled( 'smtp_port' );
			if ( $complete && 'Yes' === ( $conn['smtp_auth'] ?? '' ) ) {
				$complete = $filled( 'smtp_username' ) && $filled( 'smtp_password' );
			}
			$out['setup_complete'] = $complete;
			if ( ! $complete ) {
				$out['note'] = 'The SMTP host, port, user name or password is empty; finish the connection in GoSMTP\'s settings.';
			}
		} else {
			$out['note'] = 'GoSMTP has no settings check for this mailer; send a test email to confirm it works.';
		}
		return $out;
	}

	/** Plain text from a stored nickname or name, cut to $max. */
	private static function label( $v, $max = 100 ) {
		return is_scalar( $v ) ? Test_Email_Quota::clean_text( (string) $v, $max ) : '';
	}

	/** The id GoSMTP uses as backup connection, or null. */
	public static function backup_id( array $o ) {
		$b = $o['mailer'][0]['backup_connection'] ?? null;
		return ( is_string( $b ) || is_int( $b ) ) && '' !== (string) $b ? (string) $b : null;
	}

	/** Extra connections, without credentials. */
	public static function connections( array $o ) {
		$out    = [];
		$backup = self::backup_id( $o );
		foreach ( (array) ( $o['mailer'] ?? [] ) as $id => $conn ) {
			if ( 0 === $id || '0' === (string) $id || ! is_array( $conn ) ) {
				continue;
			}
			if ( count( $out ) >= self::MAX_CONNECTIONS ) {
				break;
			}
			$m     = self::describe_mailer( $conn );
			$out[] = [
				'id'             => self::label( $id, 64 ),
				'nickname'       => self::label( $conn['nickname'] ?? '' ),
				'mailer'         => $m['slug'],
				'mailer_name'    => $m['name'],
				'available'      => $m['available'],
				'setup_complete' => $m['setup_complete'],
				'is_backup'      => null !== $backup && (string) $id === $backup,
			];
		}
		return $out;
	}

	// ============ Status ============

	private static function get_status() {
		$o       = self::options();
		$primary = isset( $o['mailer'][0] ) && is_array( $o['mailer'][0] ) ? $o['mailer'][0] : [];
		$backup  = self::backup_id( $o );
		$conns   = self::connections( $o );
		$known   = $backup && in_array( $backup, array_column( $conns, 'id' ), true );

		$status = [
			'plugin'                => [
				'name'    => 'GoSMTP',
				'version' => defined( 'GOSMTP_VERSION' ) ? (string) GOSMTP_VERSION : '',
				'edition' => self::is_paid() ? 'paid' : 'free',
			],
			'configured'            => [] !== $o,
			'mailer'                => self::describe_mailer( $primary ),
			'from_email'            => isset( $o['from_email'] ) && is_string( $o['from_email'] ) ? sanitize_email( $o['from_email'] ) : '',
			'from_email_forced'     => ! empty( $o['force_from_email'] ),
			'from_name'             => self::label( $o['from_name'] ?? '' ),
			'from_name_forced'      => ! empty( $o['force_from_name'] ),
			'return_path'           => ! empty( $o['return_path'] ),
			'connections'           => $conns,
			'backup_connection'     => $known ? $backup : null,
			'ai_abilities_enabled'  => ! empty( $o['ai_abilities']['enabled'] ),
			'last_error'            => null,
			'last_error_note'       => 'GoSMTP keeps no record of sending errors outside its paid email log.',
		];
		if ( self::is_paid() ) {
			$status['logs_enabled'] = ! empty( $o['logs']['enable_logs'] );
		}
		if ( $backup && ! $known ) {
			$status['backup_connection_note'] = 'A backup connection is set, but no connection with that id exists, so GoSMTP has nothing to retry through.';
		}
		if ( [] === $o ) {
			$status['configured_note'] = 'GoSMTP has not been set up yet: WordPress sends email the default way.';
		}
		return $status;
	}

	// ============ Test email ============

	private static function send_test_email( array $args ) {
		if ( \Royal_MCP\MCP\Server::read_only_mode() ) {
			throw new Tool_Refusal( 'read_only_mode', 'This site is in read-only mode: tools that change the site are switched off.' );
		}
		$to = Test_Email_Quota::recipient( $args );

		$o = self::options();
		if ( [] === $o ) {
			throw new Tool_Refusal( 'mailer_not_set_up', 'GoSMTP has not been set up yet, so no test email was sent. Set up a connection in GoSMTP\'s settings.' );
		}
		$primary = isset( $o['mailer'][0] ) && is_array( $o['mailer'][0] ) ? $o['mailer'][0] : [];
		$mailer  = self::describe_mailer( $primary );
		if ( false === $mailer['setup_complete'] ) {
			throw new Tool_Refusal( 'mailer_not_set_up', 'GoSMTP\'s primary connection is not ready, so no test email was sent. ' . ( $mailer['note'] ?? '' ) );
		}

		$left = Test_Email_Quota::take_mail_test( 'GoSMTP' );

		$failure = null;
		$catch   = static function ( $error ) use ( &$failure ) {
			$failure = $error;
		};
		add_action( 'wp_mail_failed', $catch );
		try {
			$sent = (bool) wp_mail(
				$to,
				'GoSMTP: Test email',
				"This is a test email sent through GoSMTP from the site's AI assistant.\n"
			);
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
				$error = 'The email was not sent and GoSMTP gave no further detail.';
			}
			$error = Test_Email_Quota::clean_text( $error, self::MAX_ERROR_CHARS );
		}

		$out = [
			'sent'                 => $sent,
			'to'                   => Test_Email_Quota::mask( $to ),
			'mailer'               => $mailer['slug'],
			'error'                => $error,
			'test_sends_left_hour' => $left,
			'undo'                 => 'A sent email cannot be undone.',
		];
		if ( self::backup_id( $o ) ) {
			$out['backup_note'] = 'A backup connection is set: when the primary connection fails, GoSMTP sends through the backup, so "sent" does not prove the primary connection works.';
		}
		return $out;
	}

	// ============ Email log ============

	private static function get_email_log( array $args ) {
		$page     = Test_Email_Quota::int_arg( $args, 'page', 1, 1, self::MAX_PAGE );
		$per_page = Test_Email_Quota::int_arg( $args, 'per_page', 20, 1, self::MAX_PER_PAGE );
		$paid     = self::is_paid();
		return [
			'available' => false,
			'reason'    => $paid
				? 'This tool does not read GoSMTP\'s email log. Use the Email Logs screen in GoSMTP.'
				: 'The free version of GoSMTP has no email log and keeps no record of sent emails.',
			'edition'   => $paid ? 'paid' : 'free',
			'entries'   => [],
			'total'     => 0,
			'page'      => $page,
			'per_page'  => $per_page,
			'has_more'  => false,
		];
	}
}
