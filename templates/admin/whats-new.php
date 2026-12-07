<?php
/**
 * Royal MCP — What's New modal template.
 *
 * Whats-New-For-Version: 2.0.4
 *
 * Rendered from Whats_New::render_modal() on admin_footer (Royal MCP pages
 * only). JS (assets/js/whats-new.js) handles show/hide + AJAX dismissal.
 *
 * Editing this file requires no PHP changes as long as the surrounding
 * class structure stays. Update slides in place for each release; the
 * modal auto-opens on next admin page view for every user because
 * ROYAL_MCP_VERSION is stamped into user_meta on dismiss.
 * Each slide uses a different visual (see assets/css/whats-new.css, SLIDE VISUALS).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$rmcp_wn_img_base      = ROYAL_MCP_PLUGIN_URL . 'assets/img/whats-new/';
$rmcp_wn_royally_url   = 'https://royalplugins.com/royal-mcp-pro/?utm_source=royal_mcp_free&utm_medium=free_plugin&utm_content=whats_new_footer&utm_campaign=royal_mcp_admin';
$rmcp_wn_login_plugins = [ 'Limit Login Attempts Reloaded', 'Loginizer', 'All-In-One Security' ];
?>
<div class="rmcp-wn-backdrop" data-royal-mcp-wn-backdrop hidden>
    <div class="rmcp-wn-modal" role="dialog" aria-modal="true" aria-labelledby="rmcp-wn-title">
        <div class="rmcp-wn-header">
            <img class="rmcp-wn-header-logo" src="<?php echo esc_url( $rmcp_wn_img_base . 'royal-shield.png' ); ?>" alt="">
            <div class="rmcp-wn-header-titles">
                <h2 id="rmcp-wn-title"><?php esc_html_e( "What's New in Royal MCP", 'royal-mcp' ); ?></h2>
                <p><?php esc_html_e( '2.0.4: Login protection and Forminator', 'royal-mcp' ); ?></p>
            </div>
            <button type="button" class="rmcp-wn-close" data-royal-mcp-wn-close aria-label="<?php esc_attr_e( 'Close', 'royal-mcp' ); ?>">&times;</button>
        </div>

        <div class="rmcp-wn-slides">

            <!-- SLIDE 1: Login protection — lockout list with an unlock pill -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-lockout" aria-hidden="true">
                        <div class="rmcp-wn-lockout-head">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                            <span><?php esc_html_e( 'Locked out now', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-lockout-count">2</span>
                        </div>
                        <div class="rmcp-wn-lockout-row is-free">
                            <span class="rmcp-wn-lockout-who">203.0.113.24<em><?php esc_html_e( 'Tried: ad***', 'royal-mcp' ); ?></em></span>
                            <span class="rmcp-wn-lockout-time"><?php esc_html_e( '18 min', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-lockout-pill"><?php esc_html_e( 'Unlock', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-lockout-row">
                            <span class="rmcp-wn-lockout-who">198.51.100.7<em><?php esc_html_e( 'Tried: ed***', 'royal-mcp' ); ?></em></span>
                            <span class="rmcp-wn-lockout-time"><?php esc_html_e( '42 min', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-lockout-chips">
                            <?php foreach ( $rmcp_wn_login_plugins as $rmcp_wn_login_plugin ) : ?>
                                <span><?php echo esc_html( $rmcp_wn_login_plugin ); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Login protection', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'See lockouts and unlock an address from your AI', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'With Limit Login Attempts Reloaded, Loginizer or All-In-One Security active, your AI can show current lockouts and failed logins, check one address, and unlock or block it.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Usernames tried at login are shown shortened. Nothing here changes the security plugin\'s own settings.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 2: Forminator — one form entry with personal details hidden -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Forminator', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Read Forminator forms and entries', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Your AI can list your forms, polls and quizzes, count their entries and read them.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Personal details stay hidden unless you allow a field.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-entry" aria-hidden="true">
                        <div class="rmcp-wn-entry-head">
                            <span class="rmcp-wn-entry-title"><?php esc_html_e( 'Contact form', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-entry-num"><?php esc_html_e( 'Entry 128', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-entry-field">
                            <span class="rmcp-wn-entry-key"><?php esc_html_e( 'Name', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-entry-val is-masked">J*** D***</span>
                        </div>
                        <div class="rmcp-wn-entry-field">
                            <span class="rmcp-wn-entry-key"><?php esc_html_e( 'Email', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-entry-val is-masked">j***@example.com</span>
                        </div>
                        <div class="rmcp-wn-entry-field">
                            <span class="rmcp-wn-entry-key"><?php esc_html_e( 'Phone', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-entry-val is-masked">&bull;&bull;&bull; &bull;&bull;&bull; &bull;&bull;&bull;&bull;</span>
                        </div>
                        <div class="rmcp-wn-entry-field is-open">
                            <span class="rmcp-wn-entry-key"><?php esc_html_e( 'Topic', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-entry-val"><?php esc_html_e( 'Opening hours', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-entry-allowed"><?php esc_html_e( 'Allowed', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-entry-foot">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.9 17.9A10.9 10.9 0 0 1 12 20C5 20 1 12 1 12a18.4 18.4 0 0 1 5.1-5.9"/><path d="M9.9 4.2A9.1 9.1 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.2 3.2"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                            <?php esc_html_e( 'Personal details hidden', 'royal-mcp' ); ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 3: Connection Doctor — check timeline with a stopwatch reading and one warning -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-probe" aria-hidden="true">
                        <div class="rmcp-wn-probe-step is-ok">
                            <span class="rmcp-wn-probe-dot"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
                            <span class="rmcp-wn-probe-text"><?php esc_html_e( 'Site address', 'royal-mcp' ); ?><em><?php esc_html_e( 'Reachable', 'royal-mcp' ); ?></em></span>
                        </div>
                        <div class="rmcp-wn-probe-step is-time">
                            <span class="rmcp-wn-probe-dot"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="14" r="8"/><polyline points="12 10 12 14 14.5 16"/><line x1="10" y1="2" x2="14" y2="2"/><line x1="12" y1="2" x2="12" y2="6"/></svg></span>
                            <span class="rmcp-wn-probe-text"><?php esc_html_e( 'Response time', 'royal-mcp' ); ?><em><?php esc_html_e( 'Per request', 'royal-mcp' ); ?></em></span>
                            <span class="rmcp-wn-probe-read"><?php esc_html_e( '0.4 s', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-probe-step is-warn">
                            <span class="rmcp-wn-probe-dot"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>
                            <span class="rmcp-wn-probe-text"><?php esc_html_e( 'All-In-One Security settings', 'royal-mcp' ); ?><em><?php esc_html_e( '2 settings stop AI apps', 'royal-mcp' ); ?></em></span>
                        </div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Connection Doctor', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Find out why an AI app cannot connect', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Connection Doctor now times how fast your site answers.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'With All-In-One Security active, it names the settings that stop AI apps.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 4: Safer by default — permission ladder (the one dark visual) -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Safer by default', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Undo and drafts only mode check more', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Undo now needs the same permission the change needed, and tells you when it cannot bring everything back.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'An AI limited to drafts can no longer change shared things such as an image\'s alt text or a new tag.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-ladder" aria-hidden="true">
                        <div class="rmcp-wn-ladder-label"><?php esc_html_e( 'Permission needed', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-ladder-rung is-1"><span><?php esc_html_e( 'Drafts only', 'royal-mcp' ); ?></span></div>
                        <div class="rmcp-wn-ladder-rung is-2 is-on">
                            <span><?php esc_html_e( 'Publish', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-ladder-marks"><i><?php esc_html_e( 'Change', 'royal-mcp' ); ?></i><i><?php esc_html_e( 'Undo', 'royal-mcp' ); ?></i></span>
                        </div>
                        <div class="rmcp-wn-ladder-rung is-3"><span><?php esc_html_e( 'Manage site', 'royal-mcp' ); ?></span></div>
                        <div class="rmcp-wn-ladder-foot">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.5 15a9 9 0 1 0 2.1-9.4L1 10"/></svg>
                            <?php esc_html_e( '3 of 4 brought back', 'royal-mcp' ); ?>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- FOOTER -->
        <div class="rmcp-wn-upsell">
            <div class="rmcp-wn-upsell-copy">
                <h4><?php esc_html_e( 'Upgrade To 600+ MCP tools!', 'royal-mcp' ); ?></h4>
                <p>
                    <?php esc_html_e( 'One MCP connection for all your sites and your full stack: hosting, Cloudflare, UptimeRobot, Jira and more, with up to 168-hour undo and full governance.', 'royal-mcp' ); ?>
                </p>
            </div>
            <a href="<?php echo esc_url( $rmcp_wn_royally_url ); ?>" target="_blank" rel="noopener noreferrer" class="rmcp-wn-upsell-btn">
                <?php esc_html_e( 'See Royal MCP Pro →', 'royal-mcp' ); ?>
            </a>
        </div>

    </div>
</div>
