<?php
/**
 * Royal MCP — What's New modal template.
 *
 * Whats-New-For-Version: 2.0.5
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
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside a method; its variables are local to that call.

$rmcp_wn_img_base      = ROYAL_MCP_PLUGIN_URL . 'assets/img/whats-new/';
$rmcp_wn_royally_url   = 'https://royalplugins.com/royal-mcp-pro/?utm_source=royal_mcp_free&utm_medium=free_plugin&utm_content=whats_new_footer&utm_campaign=royal_mcp_admin';
$rmcp_wn_sec_plugins   = [ 'SiteGround Security', 'Sucuri Security', 'SiteGuard' ];
?>
<div class="rmcp-wn-backdrop" data-royal-mcp-wn-backdrop hidden>
    <div class="rmcp-wn-modal" role="dialog" aria-modal="true" aria-labelledby="rmcp-wn-title">
        <div class="rmcp-wn-header">
            <img class="rmcp-wn-header-logo" src="<?php echo esc_url( $rmcp_wn_img_base . 'royal-shield.png' ); ?>" alt="">
            <div class="rmcp-wn-header-titles">
                <h2 id="rmcp-wn-title"><?php esc_html_e( "What's New in Royal MCP", 'royal-mcp' ); ?></h2>
                <p><?php esc_html_e( '2.0.5: Security plugins, form entries and activity logs', 'royal-mcp' ); ?></p>
            </div>
            <button type="button" class="rmcp-wn-close" data-royal-mcp-wn-close aria-label="<?php esc_attr_e( 'Close', 'royal-mcp' ); ?>">&times;</button>
        </div>

        <div class="rmcp-wn-slides">

            <!-- SLIDE 1: Security plugins — plugin badges over a grid of status tiles -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-secgrid" aria-hidden="true">
                        <div class="rmcp-wn-secgrid-badges">
                            <?php foreach ( $rmcp_wn_sec_plugins as $rmcp_wn_sec_i => $rmcp_wn_sec_plugin ) : ?>
                                <span class="<?php echo esc_attr( 0 === $rmcp_wn_sec_i ? 'is-on' : '' ); ?>"><?php echo esc_html( $rmcp_wn_sec_plugin ); ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="rmcp-wn-secgrid-tiles">
                            <div class="rmcp-wn-secgrid-tile is-ok">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>
                                <b><?php esc_html_e( 'On', 'royal-mcp' ); ?></b>
                                <span><?php esc_html_e( 'Status', 'royal-mcp' ); ?></span>
                            </div>
                            <div class="rmcp-wn-secgrid-tile">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                                <b>3</b>
                                <span><?php esc_html_e( 'Lockouts', 'royal-mcp' ); ?></span>
                            </div>
                            <div class="rmcp-wn-secgrid-tile">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="5.6" y1="5.6" x2="18.4" y2="18.4"/></svg>
                                <b>12</b>
                                <span><?php esc_html_e( 'Blocked', 'royal-mcp' ); ?></span>
                            </div>
                            <div class="rmcp-wn-secgrid-tile">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                                <b>48</b>
                                <span><?php esc_html_e( 'Logins', 'royal-mcp' ); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Security plugins', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Check your security plugin from your AI', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'With SiteGround Security, Sucuri Security or SiteGuard active, your AI can show the security status, current lockouts, blocked addresses and login history.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 2: Form entries — inbox of entries from three form plugins, names hidden -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Form entries', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Read entries from three more form plugins', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Your AI can list forms and read entries from Contact Form 7 Database Addon (CFDB7), MetForm and SureForms.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Personal details stay hidden unless you allow them.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-inbox" aria-hidden="true">
                        <div class="rmcp-wn-inbox-row">
                            <span class="rmcp-wn-inbox-src">CFDB7</span>
                            <span class="rmcp-wn-inbox-text"><b>M*** R***</b><em><?php esc_html_e( 'Question about delivery', 'royal-mcp' ); ?></em></span>
                        </div>
                        <div class="rmcp-wn-inbox-row">
                            <span class="rmcp-wn-inbox-src">MetForm</span>
                            <span class="rmcp-wn-inbox-text"><b>a***@example.com</b><em><?php esc_html_e( 'Newsletter sign-up', 'royal-mcp' ); ?></em></span>
                        </div>
                        <div class="rmcp-wn-inbox-row">
                            <span class="rmcp-wn-inbox-src">SureForms</span>
                            <span class="rmcp-wn-inbox-text"><b>T*** K***</b><em><?php esc_html_e( 'Booking request', 'royal-mcp' ); ?></em></span>
                        </div>
                        <div class="rmcp-wn-inbox-foot">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                            <?php esc_html_e( 'Hidden by default', 'royal-mcp' ); ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 3: Activity logs — event feed with a time column and a day summary -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-feed" aria-hidden="true">
                        <div class="rmcp-wn-feed-sum">
                            <span><?php esc_html_e( 'Today', 'royal-mcp' ); ?></span>
                            <b><?php esc_html_e( '24 events', 'royal-mcp' ); ?></b>
                        </div>
                        <div class="rmcp-wn-feed-row">
                            <span class="rmcp-wn-feed-time">09:14</span>
                            <span class="rmcp-wn-feed-text"><?php esc_html_e( 'Page updated', 'royal-mcp' ); ?><em><?php esc_html_e( 'Pricing', 'royal-mcp' ); ?></em></span>
                        </div>
                        <div class="rmcp-wn-feed-row is-pick">
                            <span class="rmcp-wn-feed-time">10:02</span>
                            <span class="rmcp-wn-feed-text"><?php esc_html_e( 'Plugin activated', 'royal-mcp' ); ?><em><?php esc_html_e( 'By an editor', 'royal-mcp' ); ?></em></span>
                        </div>
                        <div class="rmcp-wn-feed-row">
                            <span class="rmcp-wn-feed-time">11:37</span>
                            <span class="rmcp-wn-feed-text"><?php esc_html_e( 'User signed in', 'royal-mcp' ); ?><em><?php esc_html_e( 'Administrator', 'royal-mcp' ); ?></em></span>
                        </div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Activity logs', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Ask your AI what changed on your site', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'With Simple History or WP Activity Log active, your AI can read the log, open a single event and sum up recent activity.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 4: Connection — status panel with one warning row (the one dark visual) -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Connection', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Faster sign-in and a check on security keys', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'AI apps now find the sign-in details faster on slow hosts.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Connection Doctor warns when the security keys in wp-config.php are missing or still the sample text.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-keys" aria-hidden="true">
                        <div class="rmcp-wn-keys-label"><?php esc_html_e( 'Connection Doctor', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-keys-row">
                            <span><?php esc_html_e( 'Sign-in details', 'royal-mcp' ); ?></span>
                            <b class="is-ok"><?php esc_html_e( 'Found', 'royal-mcp' ); ?></b>
                        </div>
                        <div class="rmcp-wn-keys-row">
                            <span><?php esc_html_e( 'Site answers', 'royal-mcp' ); ?></span>
                            <b class="is-ok"><?php esc_html_e( 'Yes', 'royal-mcp' ); ?></b>
                        </div>
                        <div class="rmcp-wn-keys-row is-warn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            <span><?php esc_html_e( 'Security keys', 'royal-mcp' ); ?></span>
                            <b><?php esc_html_e( 'Sample text', 'royal-mcp' ); ?></b>
                        </div>
                        <div class="rmcp-wn-keys-file">wp-config.php</div>
                    </div>
                </div>
            </div>

        </div>

        <!-- FOOTER -->
        <div class="rmcp-wn-upsell">
            <div class="rmcp-wn-upsell-copy">
                <h4><?php esc_html_e( 'Upgrade To 650+ MCP tools!', 'royal-mcp' ); ?></h4>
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
