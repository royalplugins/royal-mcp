<?php
/**
 * Royal MCP — What's New modal template.
 *
 * Whats-New-For-Version: 2.0.10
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
?>
<div class="rmcp-wn-backdrop" data-royal-mcp-wn-backdrop hidden>
    <div class="rmcp-wn-modal" role="dialog" aria-modal="true" aria-labelledby="rmcp-wn-title">
        <div class="rmcp-wn-header">
            <img class="rmcp-wn-header-logo" src="<?php echo esc_url( $rmcp_wn_img_base . 'royal-shield.png' ); ?>" alt="">
            <div class="rmcp-wn-header-titles">
                <h2 id="rmcp-wn-title"><?php esc_html_e( "What's New in Royal MCP", 'royal-mcp' ); ?></h2>
                <p><?php esc_html_e( '2.0.10: Your pages, your rules', 'royal-mcp' ); ?></p>
            </div>
            <button type="button" class="rmcp-wn-close" data-royal-mcp-wn-close aria-label="<?php esc_attr_e( 'Close', 'royal-mcp' ); ?>">&times;</button>
        </div>

        <div class="rmcp-wn-slides">

            <!-- SLIDE 1: BeBuilder: a page with its picture and headline changed -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-layout" aria-hidden="true">
                        <div class="rmcp-wn-layout-hero"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg><span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><path d="M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg><?php esc_html_e( 'New image', 'royal-mcp' ); ?></span></div>
                        <div class="rmcp-wn-layout-title"><s><?php esc_html_e( 'Winter sale', 'royal-mcp' ); ?></s><b><?php esc_html_e( 'Spring sale', 'royal-mcp' ); ?></b></div>
                        <div class="rmcp-wn-layout-wraps"><i></i><i></i><i></i></div>
                        <div class="rmcp-wn-layout-foot"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-15-6.7L3 13"/></svg><?php esc_html_e( 'Undo ready', 'royal-mcp' ); ?></div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'BeBuilder (BeTheme)', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Edit your BeTheme pages by chat', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Your AI can now read how a BeBuilder page is laid out, replace text, swap an image across the page, or copy the page as a draft.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Ask to see the matches first if you like. Every change comes with undo.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 2: Sign-in: the switch and what it does to two kinds of apps (the one dark visual) -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Sign-in', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'You decide how AI apps sign in', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Some AI apps identify themselves with a web address instead of registering with your site. A new switch under Connections lets you turn that off.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'New sign-ins from those apps are then refused. Apps that are already connected stay connected until their sign-in ends.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-signin" aria-hidden="true">
                        <div class="rmcp-wn-signin-switch"><span><?php esc_html_e( 'Let AI apps identify themselves by a web address', 'royal-mcp' ); ?></span><i class="rmcp-wn-toggle"></i></div>
                        <div class="rmcp-wn-signin-app is-in"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg></i><span><?php esc_html_e( 'Registered with your site', 'royal-mcp' ); ?></span><b><?php esc_html_e( 'Can sign in', 'royal-mcp' ); ?></b></div>
                        <div class="rmcp-wn-signin-app is-out"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6L6 18"/><path d="M6 6l12 12"/></svg></i><span><?php esc_html_e( 'Only gives a web address', 'royal-mcp' ); ?></span><b><?php esc_html_e( 'Refused', 'royal-mcp' ); ?></b></div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 3: Redirects: a loop that is refused and a protected address -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-loopback" aria-hidden="true">
                        <div class="rmcp-wn-loopback-ring"><svg viewBox="0 0 240 120" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path class="is-go" d="M60 40C82 6 158 6 180 40"/><path class="is-go" d="M181 28l-1 12-12-3"/><path class="is-back" stroke-dasharray="5 6" d="M180 80C158 114 82 114 60 80"/><path class="is-back" d="M59 92l1-12 12 3"/></svg><span>/old-menu/</span><span>/menu/</span><em><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6L6 18"/><path d="M6 6l12 12"/></svg></em></div>
                        <div class="rmcp-wn-loopback-row is-bad"><?php esc_html_e( 'Leads back to itself', 'royal-mcp' ); ?><b><?php esc_html_e( 'Refused', 'royal-mcp' ); ?></b></div>
                        <div class="rmcp-wn-loopback-row"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg><?php esc_html_e( 'Your AI connection', 'royal-mcp' ); ?><b><?php esc_html_e( 'Protected', 'royal-mcp' ); ?></b></div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Redirects', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Redirects that don\'t get in the way', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'When your AI adds a redirect in Redirection or 301 Redirects, Royal MCP checks where it leads and refuses one that sends visitors back to where they started.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'The addresses your AI apps connect through are protected too, unless you ask for exactly that redirect.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 4: Large changes: a dial past its limit -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Large changes', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Too big? Your AI hears it right away', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'When an AI app sends more than your site should take in one go, Royal MCP turns it down before any work starts and leaves your content as it is.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'The reply names the size and the limit, so your AI can send less or split the job into parts.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-dial" aria-hidden="true">
                        <svg viewBox="0 0 200 112" fill="none" stroke="currentColor" stroke-linecap="butt"><path class="is-ok" stroke-width="16" d="M20 100A80 80 0 0 1 124.7 23.9"/><path class="is-over" stroke-width="16" d="M127.3 24.8A80 80 0 0 1 180 100"/><path class="is-needle" stroke-width="4" stroke-linecap="round" d="M100 100L155 82"/><circle class="is-hub" cx="100" cy="100" r="7"/></svg>
                        <div class="rmcp-wn-dial-size">12 MB</div>
                        <div class="rmcp-wn-dial-limit"><?php esc_html_e( 'Limit for a page layout: 8 MB', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-dial-foot"><span><?php esc_html_e( 'Nothing saved', 'royal-mcp' ); ?></span><span><?php esc_html_e( 'Clear reason', 'royal-mcp' ); ?></span></div>
                    </div>
                </div>
            </div>

        </div>

        <!-- FOOTER -->
        <div class="rmcp-wn-upsell">
            <div class="rmcp-wn-upsell-copy">
                <h4><?php esc_html_e( 'Upgrade To 700+ MCP tools!', 'royal-mcp' ); ?></h4>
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
