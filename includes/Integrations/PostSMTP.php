<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;
use Royal_MCP\MCP\Support\Test_Email_Quota;
use Royal_MCP\MCP\Support\Form_Entry_Privacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Post SMTP: sending status, a rate-limited test email, and the email log.
 *
 * Settings are read through Post SMTP's own option class, key by key: no
 * password, API key, client secret or token is read into a reply. The email
 * log is read with an explicit column list; the message body, the original
 * headers and the SMTP conversation are never read. Recipients come back
 * masked. Administrators only, with Post SMTP's own capabilities.
 */
class PostSMTP {

	/** Post SMTP's settings option. */
	const OPTION = 'postman_options';

	/** Post SMTP's network settings option (multisite). */
	const NETWORK_OPTION = 'postman_network_options';

	/** Post SMTP's capability for settings and test emails. */
	const CAP_SETTINGS = 'manage_postman_smtp';

	/** Post SMTP's capability for the email log. */
	const CAP_LOGS = 'manage_postman_logs';

	/** Longest error text returned. */
	const MAX_ERROR_CHARS = 1000;

	/** Longest subject returned. */
	const MAX_SUBJECT_CHARS = 300;

	/** Largest page size for the email log. */
	const MAX_PER_PAGE = 100;

	/** Highest page number accepted for the email log. */
	const MAX_PAGE = 100000;

	/** Recipients listed per log entry. */
	const MAX_RECIPIENTS = 20;

	/** Run modes Post SMTP knows. */
	const RUN_MODES = [ 'production', 'log_only', 'ignore' ];

	/** Arguments each tool accepts. */
	const ALLOWED_ARGS = [
		'postsmtp_get_status'      => [],
		'postsmtp_send_test_email' => [ 'to' ],
		'postsmtp_get_email_log'   => [ 'page', 'per_page', 'status' ],
	];

	public static function is_available() {
		return defined( 'POST_SMTP_VER' ) && class_exists( '\PostmanOptions' );
	}

	public static function get_tools() {
		$admins = ' Administrators only, with Post SMTP\'s own permission.';
		return [
			[
				'name'        => 'postsmtp_get_status',
				'description' => 'Read Post SMTP\'s sending setup: the chosen mailer (slug and name) and whether Post SMTP counts it as set up, the run mode (production sends email; log_only and ignore send nothing) and whether a wp-config.php constant sets it, the From email and From name and whether Post SMTP forces them, whether the fallback SMTP server is on and filled in, whether the email log is on and how many entries it keeps, whether settings come from the network on multisite, the plugin version, and the last failed email in the log (time in UTC, subject, recipient count and the error, with email addresses hidden). Passwords, API keys, client secrets, tokens and SMTP conversations are never returned. Makes no request to the mail provider. Read-only.' . $admins,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'postsmtp_send_test_email',
				'description' => 'Send one Post SMTP test email to the single address given in "to", through the mailer Post SMTP is set up with (fixed content; no subject or body can be supplied). When it fails and Post SMTP\'s fallback SMTP server is on, Post SMTP sends it through the fallback instead. This sends a real email through the site\'s mail provider and cannot be undone. Refused when Post SMTP is not set up, when its run mode sends nothing (log_only or ignore), and in read-only mode. ' . Test_Email_Quota::shared_note() . ' Returns sent (true or false), the mailer used, and the error text when sending failed.' . $admins,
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
				'name'        => 'postsmtp_get_email_log',
				'description' => 'Read Post SMTP\'s email log, newest first: for each entry the log id, the time in UTC, the subject, the number of recipients with each address masked (j***@e***.com), the status (sent, sent_fallback, sent_with_warning, queued or failed) and, for failed emails, the error with email addresses hidden. Message bodies, headers, attachments and SMTP conversations are never returned. status filters to sent or failed entries. Accepts page and per_page (up to ' . self::MAX_PER_PAGE . ') and returns total and has_more. Read-only.' . $admins,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'page'     => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PAGE, 'description' => 'Page number, from 1. Default 1.' ],
						'per_page' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PER_PAGE, 'description' => 'Entries per page, 1 to ' . self::MAX_PER_PAGE . '. Default 20.' ],
						'status'   => [ 'type' => 'string', 'enum' => [ 'all', 'sent', 'failed' ], 'description' => 'all (default), sent (sent, also through the fallback) or failed.' ],
					],
					'additionalProperties' => false,
				],
			],
		];
	}

	/**
	 * Refuses anyone who is not an administrator of this site with Post SMTP's
	 * capability for the task ($cap: CAP_SETTINGS or CAP_LOGS).
	 */
	public static function check_access( $cap ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'You do not have permission to use Post SMTP tools.' );
		}
		if ( is_multisite() && ! is_super_admin() && ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
			throw new \Exception( 'You do not have permission to use Post SMTP tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Post SMTP is not active' );
		}
		if ( ! current_user_can( $cap ) ) {
			throw new \Exception( 'You do not have permission to use Post SMTP tools: Post SMTP\'s own permission for this is missing from your role.' );
		}
	}

	public static function execute_tool( $name, $args ) {
		self::check_access( 'postsmtp_get_email_log' === $name ? self::CAP_LOGS : self::CAP_SETTINGS );
		$args = Test_Email_Quota::args( $args, self::ALLOWED_ARGS[ $name ] ?? [] );

		switch ( $name ) {
			case 'postsmtp_get_status':
				return self::get_status();
			case 'postsmtp_send_test_email':
				return self::send_test_email( $args );
			case 'postsmtp_get_email_log':
				return self::get_email_log( $args );
		}
		throw new \Exception( 'Unknown Post SMTP tool: ' . esc_html( $name ) );
	}

	// ============ Settings ============

	/** Post SMTP's option instance, reloaded so it matches the table. */
	private static function opts() {
		$o = \PostmanOptions::getInstance();
		if ( method_exists( $o, 'reload' ) ) {
			wp_cache_delete( self::OPTION, 'options' );
			$o->reload();
		}
		return $o;
	}

	/** Whether this site follows the network's Post SMTP settings (multisite). */
	public static function network_managed() {
		if ( ! is_multisite() ) {
			return false;
		}
		$n = get_site_option( self::NETWORK_OPTION );
		return is_array( $n ) && isset( $n['post_smtp_global_settings'] );
	}

	/**
	 * The run mode as Post SMTP reads it (an unknown value as stored, cut short), whether it is
	 * one Post SMTP knows, and whether a constant sets it. Only production sends email.
	 */
	public static function run_mode() {
		$raw  = self::opts()->getRunMode();
		$mode = is_scalar( $raw ) ? substr( sanitize_key( (string) $raw ), 0, 40 ) : '';
		return [ 'mode' => '' === $mode ? 'unknown' : $mode, 'known' => in_array( (string) $raw, self::RUN_MODES, true ), 'from_constant' => defined( 'POST_SMTP_RUN_MODE' ) ];
	}

	/** The chosen mailer: slug, name and whether Post SMTP counts it as set up. */
	private static function transport() {
		$out = [ 'slug' => '', 'name' => '', 'setup_complete' => false ];
		if ( ! class_exists( '\PostmanTransportRegistry' ) ) {
			return $out;
		}
		try {
			$t = \PostmanTransportRegistry::getInstance()->getSelectedTransport();
			if ( $t ) {
				$out['slug']           = sanitize_key( (string) $t->getSlug() );
				$out['name']           = wp_strip_all_tags( (string) $t->getName() );
				$out['setup_complete'] = (bool) $t->isConfiguredAndReady() && 'default' !== $out['slug'];
			}
		} catch ( \Throwable $e ) {
			$out['note'] = 'Post SMTP could not report its mailer.';
		}
		if ( 'default' === $out['slug'] ) {
			$out['note'] = 'Post SMTP is not set up and WordPress sends email the default way.';
		}
		return $out;
	}

	// ============ Status ============

	private static function get_status() {
		$o     = self::opts();
		$run   = self::run_mode();
		$fb_on = 'yes' === $o->getFallbackIsEnabled();
		$log   = self::log_table_ready();

		$status = [
			'plugin'                => [
				'name'    => 'Post SMTP',
				'version' => (string) POST_SMTP_VER,
			],
			'mailer'                => self::transport(),
			'run_mode'              => $run['mode'],
			'run_mode_from_constant' => $run['from_constant'],
			'from_email'            => sanitize_email( (string) $o->getMessageSenderEmail() ),
			'from_email_forced'     => (bool) $o->isPluginSenderEmailEnforced(),
			'from_name'             => Test_Email_Quota::clean_text( (string) $o->getMessageSenderName(), 200 ),
			'from_name_forced'      => (bool) $o->isPluginSenderNameEnforced(),
			'fallback'              => [
				'enabled'   => $fb_on,
				'filled_in' => '' !== trim( (string) $o->getFallbackHostname() ),
			],
			'email_log'             => [
				'enabled'     => (bool) $o->isMailLoggingEnabled(),
				'max_entries' => (int) $o->getMailLoggingMaxEntries(),
				'readable'    => $log,
			],
			'settings_network_wide' => self::network_managed(),
			'last_error'            => $log ? self::last_failure() : null,
		];
		if ( ! $run['known'] ) {
			$status['run_mode_note'] = 'Post SMTP\'s run mode holds a value Post SMTP does not know; set it to production, log_only or ignore in Post SMTP.';
		} elseif ( 'production' !== $run['mode'] ) {
			$status['run_mode_note'] = 'log_only' === $run['mode']
				? 'Post SMTP is in log_only mode: emails are written to its log but not sent.'
				: 'Post SMTP is in ignore mode: emails are neither sent nor kept.';
		}
		if ( $fb_on && ! $status['fallback']['filled_in'] ) {
			$status['fallback_note'] = 'The fallback is on but has no SMTP server, so it cannot send.';
		}
		if ( ! $status['last_error'] ) {
			$status['last_error_note'] = $log ? 'Post SMTP\'s log has no failed email.' : 'Post SMTP\'s email log table is not there, so no failed email can be read.';
		}
		return $status;
	}

	// ============ Email log ============

	/** Post SMTP's log table name for this site. */
	public static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'post_smtp_logs';
	}

	/** Post SMTP's log meta table name for this site. */
	public static function log_meta_table() {
		global $wpdb;
		return $wpdb->prefix . 'post_smtp_logmeta';
	}

	/** Whether Post SMTP's log table exists. */
	public static function log_table_ready() {
		global $wpdb;
		$t = self::log_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) );
	}

	/** What Post SMTP stores for a fallback send that went out without a message. */
	const FALLBACK_SENT = 'Sent ( ** Fallback ** )';

	/** What Post SMTP puts before a message when the fallback server was used. */
	const FALLBACK_PREFIX = '( ** Fallback ** ) ';

	/**
	 * How a sent-with-warning entry starts: Post SMTP's "Warning" label, in English and in the
	 * site's translation of Post SMTP, then ": ".
	 */
	private static function warning_prefixes() {
		$out = [ 'Warning: ' ];
		if ( function_exists( 'get_translations_for_domain' ) ) {
			$label = (string) get_translations_for_domain( 'post-smtp' )->translate( 'Warning' );
			if ( '' !== $label ) {
				$out[] = $label . ': ';
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The status Post SMTP itself shows for a stored success value. A fallback entry counts as
	 * sent only when it holds no message or a warning; a fallback entry with an error failed.
	 */
	public static function status_of( $success ) {
		$s = (string) $success;
		if ( '1' === $s ) {
			return 'sent';
		}
		if ( self::FALLBACK_SENT === $s ) {
			return 'sent_fallback';
		}
		if ( 'In Queue' === $s ) {
			return 'queued';
		}
		$fallback = 0 === strpos( $s, self::FALLBACK_PREFIX );
		$rest     = $fallback ? substr( $s, strlen( self::FALLBACK_PREFIX ) ) : $s;
		foreach ( self::warning_prefixes() as $w ) {
			if ( 0 === strpos( $rest, $w ) ) {
				return $fallback ? 'sent_fallback' : 'sent_with_warning';
			}
		}
		return 'failed';
	}

	/** SQL condition matching the entries status_of() counts as sent. */
	private static function sent_where() {
		global $wpdb;
		$parts = [ $wpdb->prepare( 'success = %s OR success = %s', '1', self::FALLBACK_SENT ) ];
		foreach ( self::warning_prefixes() as $w ) {
			$parts[] = $wpdb->prepare( 'success LIKE %s OR success LIKE %s', $wpdb->esc_like( $w ) . '%', $wpdb->esc_like( self::FALLBACK_PREFIX . $w ) . '%' );
		}
		return '( ' . implode( ' OR ', $parts ) . ' )';
	}

	/** SQL condition for a status filter. */
	private static function status_where( $status ) {
		global $wpdb;
		if ( 'sent' === $status ) {
			return self::sent_where();
		}
		if ( 'failed' === $status ) {
			return '( success IS NULL OR ( NOT ' . self::sent_where() . $wpdb->prepare( ' AND success <> %s ) )', 'In Queue' );
		}
		return '1=1';
	}

	/** A masked address: first letter and the domain's first letter, j***@e***.com. */
	public static function mask_email( $address ) {
		return Test_Email_Quota::mask( $address );
	}

	/** Stored recipients as a count and masked addresses. */
	private static function recipients( $value ) {
		$parts = array_values( array_filter( array_map( 'trim', explode( ',', is_scalar( $value ) ? (string) $value : '' ) ), 'strlen' ) );
		return [
			'count'  => count( $parts ),
			'masked' => array_map( [ __CLASS__, 'mask_email' ], array_slice( $parts, 0, self::MAX_RECIPIENTS ) ),
		];
	}

	/** Post SMTP stores log times as site-local timestamps; this returns UTC ISO 8601. */
	public static function utc_time( $local_ts ) {
		$ts = (int) $local_ts;
		return $ts > 0 ? Form_Entry_Privacy::iso_local( gmdate( 'Y-m-d H:i:s', $ts ) ) : null;
	}

	/** One log row as returned: no body, headers or conversation. */
	public static function entry( $row ) {
		$row    = (array) $row;
		$status = self::status_of( $row['success'] ?? null );
		$to     = self::recipients( $row['original_to'] ?? '' );
		$out    = [
			'id'         => (int) $row['id'],
			'time'       => self::utc_time( $row['time'] ?? 0 ),
			'subject'    => Test_Email_Quota::clean_text( (string) ( $row['original_subject'] ?? '' ), self::MAX_SUBJECT_CHARS ),
			'recipients' => $to['count'],
			'to'         => $to['masked'],
			'status'     => $status,
			'error'      => null,
		];
		if ( 'failed' === $status ) {
			$err          = (string) ( $row['success'] ?? '' );
			$out['error'] = '' === $err || '0' === $err ? 'Post SMTP recorded no error text.' : Test_Email_Quota::clean_text( $err, self::MAX_ERROR_CHARS );
		}
		return $out;
	}

	/** Columns read from the log table; never the body, headers or conversation. */
	const LOG_COLUMNS = 'id, time, original_subject, original_to, success';

	private static function last_failure() {
		global $wpdb;
		$t = self::log_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, condition prepared
		$row = $wpdb->get_row( 'SELECT ' . self::LOG_COLUMNS . " FROM `{$t}` WHERE " . self::status_where( 'failed' ) . ' ORDER BY id DESC LIMIT 1' );
		return $row ? self::entry( $row ) : null;
	}

	private static function get_email_log( array $args ) {
		global $wpdb;
		$page     = Test_Email_Quota::int_arg( $args, 'page', 1, 1, self::MAX_PAGE );
		$per_page = Test_Email_Quota::int_arg( $args, 'per_page', 20, 1, self::MAX_PER_PAGE );
		$status   = 'all';
		if ( array_key_exists( 'status', $args ) && null !== $args['status'] ) {
			if ( ! is_string( $args['status'] ) || ! in_array( $args['status'], [ 'all', 'sent', 'failed' ], true ) ) {
				throw new \Exception( 'status must be all, sent or failed.' );
			}
			$status = $args['status'];
		}
		$base = [ 'page' => $page, 'per_page' => $per_page, 'status' => $status ];
		if ( ! self::log_table_ready() ) {
			return $base + [
				'available' => false,
				'reason'    => 'Post SMTP\'s email log table is not there. Open Post SMTP once in the dashboard so it can create it.',
				'entries'   => [],
				'total'     => 0,
				'has_more'  => false,
			];
		}
		$t     = self::log_table();
		$where = self::status_where( $status );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, condition prepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE {$where}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::LOG_COLUMNS . " FROM `{$t}` WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ) );
		// phpcs:enable
		$out = $base + [
			'available' => true,
			'logging'   => (bool) self::opts()->isMailLoggingEnabled(),
			'entries'   => array_map( [ __CLASS__, 'entry' ], (array) $rows ),
			'total'     => $total,
			'has_more'  => $page * $per_page < $total,
		];
		if ( ! $out['logging'] ) {
			$out['logging_note'] = 'Post SMTP\'s email log is off: new emails are not added.';
		}
		return $out;
	}

	// ============ Test email ============

	private static function send_test_email( array $args ) {
		if ( \Royal_MCP\MCP\Server::read_only_mode() ) {
			throw new Tool_Refusal( 'read_only_mode', 'This site is in read-only mode: tools that change the site are switched off.' );
		}
		$to = Test_Email_Quota::recipient( $args );

		$mailer = self::transport();
		if ( ! $mailer['setup_complete'] ) {
			throw new Tool_Refusal( 'mailer_not_set_up', 'Post SMTP is not set up, so no test email was sent. ' . ( $mailer['note'] ?? 'Finish its setup in Post SMTP.' ) );
		}
		$run = self::run_mode();
		if ( 'production' !== $run['mode'] || ! $run['known'] ) {
			throw new Tool_Refusal( 'not_sending', sprintf( 'Post SMTP\'s run mode is %s, so it sends no email and no test email was sent. Set the run mode to production in Post SMTP first.', $run['mode'] ) );
		}

		$left = Test_Email_Quota::take_mail_test( 'Post SMTP' );

		$failure = null;
		$catch   = static function ( $error ) use ( &$failure ) {
			$failure = $error;
		};
		$test = static function () {
			return true;
		};
		add_action( 'wp_mail_failed', $catch );
		add_filter( 'postman_test_email', $test );
		try {
			$sent = (bool) wp_mail(
				$to,
				'Post SMTP: Test email',
				"This is a test email sent through Post SMTP from the site's AI assistant.\n"
			);
			if ( ! $sent && null === $failure ) {
				$result = apply_filters( 'postman_wp_mail_result', null );
				if ( is_array( $result ) && isset( $result['exception'] ) && $result['exception'] instanceof \Throwable ) {
					$failure = $result['exception']->getMessage();
				}
			}
		} catch ( \Throwable $e ) {
			$sent    = false;
			$failure = $e->getMessage();
		} finally {
			remove_filter( 'postman_test_email', $test );
			remove_action( 'wp_mail_failed', $catch );
		}

		$error = null;
		if ( ! $sent ) {
			if ( $failure instanceof \WP_Error ) {
				$error = $failure->get_error_message();
			} elseif ( is_string( $failure ) && '' !== $failure ) {
				$error = $failure;
			} else {
				$error = 'The email was not sent and Post SMTP gave no further detail.';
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
		if ( 'yes' === self::opts()->getFallbackIsEnabled() ) {
			$out['fallback_note'] = 'The fallback SMTP server is on: when the mailer fails, Post SMTP sends through the fallback, so "sent" does not prove the mailer works. Its log entry says which one sent it.';
		}
		return $out;
	}
}
