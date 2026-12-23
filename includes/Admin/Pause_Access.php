<?php
/**
 * Pause all AI access: the emergency stop on the Safety screen. While paused, every
 * Royal MCP screen shows a red banner with a Resume button; MCP, OAuth and abilities
 * routes all refuse (they read the same `enabled` setting).
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pause_Access {

	const ACTION = 'royal_mcp_pause_access';

	public function __construct() {
		add_action( 'admin_post_' . self::ACTION, [ $this, 'handle' ] );
		add_action( 'admin_notices', [ $this, 'render_banner' ], 1 );
	}

	/** Whether AI access is paused (a site saved as off stays off). */
	public static function is_paused() {
		$settings = get_option( 'royal_mcp_settings', [] );
		return ! is_array( $settings ) || empty( $settings['enabled'] );
	}

	/** Royal MCP's own admin screens (Free and Pro). */
	private static function on_own_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && false !== strpos( (string) $screen->id, 'royal-mcp' );
	}

	/** One button that pauses or resumes, as its own small form. */
	public static function button( $resume, $primary = true ) {
		$label = $resume ? __( 'Resume AI access', 'royal-mcp' ) : __( 'Pause all AI access', 'royal-mcp' );
		$style = $resume ? '' : 'background:#b32d2e;border-color:#b32d2e;color:#fff;';
		ob_start();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin:0;">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="state" value="<?php echo esc_attr( $resume ? 'resume' : 'pause' ); ?>">
			<?php wp_nonce_field( self::ACTION ); ?>
			<button type="submit" class="button<?php echo $primary ? ' button-primary' : ''; ?>" style="<?php echo esc_attr( $style ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	public function render_banner() {
		if ( ! self::is_paused() || ! self::on_own_screen() || ! current_user_can( Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- per-site royal_mcp_settings only
			return;
		}
		?>
		<div class="notice notice-error royal-mcp-paused-banner" style="border-left-color:#b32d2e;">
			<p style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
				<strong><?php esc_html_e( 'AI access is paused.', 'royal-mcp' ); ?></strong>
				<span><?php esc_html_e( 'No AI client, API key or browser agent can use this site through Royal MCP until you resume. Connections and settings are kept.', 'royal-mcp' ); ?></span>
				<?php echo self::button( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above ?>
			</p>
		</div>
		<?php
	}

	/** The Safety screen box: state, what pausing does, the button. */
	public static function render_box() {
		$paused = self::is_paused();
		?>
		<div class="postbox royal-mcp-pause-box">
			<div class="postbox-header"><h2><?php esc_html_e( 'Pause all AI access', 'royal-mcp' ); ?></h2></div>
			<div class="inside">
				<p>
					<?php if ( $paused ) : ?>
						<strong style="color:#b32d2e;"><?php esc_html_e( 'Paused.', 'royal-mcp' ); ?></strong>
						<?php esc_html_e( 'AI clients, the API key and browser agents are refused until you resume.', 'royal-mcp' ); ?>
					<?php else : ?>
						<strong><?php esc_html_e( 'AI access is on.', 'royal-mcp' ); ?></strong>
						<?php esc_html_e( 'An emergency stop: pausing refuses every AI client, the API key and browser agents at once, without signing anyone out or changing a setting. Resume puts everything back as it was.', 'royal-mcp' ); ?>
					<?php endif; ?>
				</p>
				<?php echo self::button( $paused, $paused ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts ?>
			</div>
		</div>
		<?php
	}

	public function handle() {
		if ( ! current_user_can( Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- per-site royal_mcp_settings only
			wp_die( esc_html__( 'You do not have permission.', 'royal-mcp' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( self::ACTION );
		$state = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : '';
		if ( ! in_array( $state, [ 'pause', 'resume' ], true ) ) {
			wp_die( esc_html__( 'Unknown request.', 'royal-mcp' ), '', [ 'response' => 400 ] );
		}
		$settings = get_option( 'royal_mcp_settings', [] );
		$settings = is_array( $settings ) ? $settings : [];
		$prior    = ! empty( $settings['enabled'] );
		$next     = 'resume' === $state;
		if ( $prior !== $next ) {
			$settings['enabled'] = $next;
			Settings_Page::save_programmatically( $settings );
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional direct insert to the logs table.
			$wpdb->insert(
				$wpdb->prefix . 'royal_mcp_logs',
				[
					'mcp_server'    => 'MCP Server',
					'action'        => $next ? 'settings:ai_access_resumed' : 'settings:ai_access_paused',
					'request_data'  => wp_json_encode( [ 'user_id' => get_current_user_id() ] ),
					'response_data' => wp_json_encode( [ 'prior' => $prior, 'next' => $next ] ),
					'status'        => 'success',
				],
				[ '%s', '%s', '%s', '%s', '%s' ]
			);
		}
		$back = wp_get_referer();
		// Free has a Safety screen; Pro keeps these settings on its Safety → Settings page (royal-mcp).
		$safety = class_exists( __NAMESPACE__ . '\\Menu_Layout' ) ? Menu_Layout::SAFETY : 'royal-mcp';
		$back   = $back ? $back : admin_url( 'admin.php?page=' . $safety );
		wp_safe_redirect( add_query_arg( 'ai_access', $next ? 'resumed' : 'paused', remove_query_arg( 'ai_access', $back ) ) );
		exit;
	}
}
