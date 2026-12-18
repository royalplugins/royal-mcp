<?php
/**
 * Royal MCP — What's New modal template.
 *
 * Whats-New-For-Version: 2.0.7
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
                <p><?php esc_html_e( '2.0.7: Chat handoff, sign-in status and faster replies', 'royal-mcp' ); ?></p>
            </div>
            <button type="button" class="rmcp-wn-close" data-royal-mcp-wn-close aria-label="<?php esc_attr_e( 'Close', 'royal-mcp' ); ?>">&times;</button>
        </div>

        <div class="rmcp-wn-slides">

            <!-- SLIDE 1: Handoff — a chat window where the connecting AI is told what the last one changed -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-chat" aria-hidden="true">
                        <div class="rmcp-wn-chat-sys"><?php esc_html_e( 'New chat, connected to your site', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-chat-site">
                            <b><?php esc_html_e( 'Last AI changes', 'royal-mcp' ); ?></b>
                            <span><?php esc_html_e( 'Claude, 14 Dec 15:20, 6 changes to 3 pages', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-chat-ai"><?php esc_html_e( 'I can see the pricing page was updated earlier. Shall I finish the other two?', 'royal-mcp' ); ?></div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Handoff', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'A new chat knows what the last one changed', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'When an AI connects, it is told what AI work changed the site in the last 72 hours, so it can carry on without guessing or redoing it.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Each person\'s AI hears only about their own changes, administrators hear about everyone\'s, and you can switch it off on the Context page.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 2: Connections — client rows with a status badge each and a reconnect button on the signed-out one -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Connections', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'See when an AI app needs to sign in again', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Connected Clients now says when a connection has signed out or ends soon, with short steps to reconnect, and the Dashboard sums it up in one line.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-clients" aria-hidden="true">
                        <div class="rmcp-wn-clients-row">
                            <span class="rmcp-wn-clients-name">ChatGPT</span>
                            <span class="rmcp-wn-clients-badge is-ok"><?php esc_html_e( 'Active', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-clients-row">
                            <span class="rmcp-wn-clients-name">Cursor</span>
                            <span class="rmcp-wn-clients-badge is-soon"><?php esc_html_e( 'Ends 23 Dec', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-clients-row is-out">
                            <span class="rmcp-wn-clients-name">Claude</span>
                            <span class="rmcp-wn-clients-badge is-out"><?php esc_html_e( 'Signed out', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-clients-steps"><?php esc_html_e( 'Steps to reconnect', 'royal-mcp' ); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 3: Menus — a menu item put back with its icon and mega menu settings ticked -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-menu" aria-hidden="true">
                        <div class="rmcp-wn-menu-bar"><?php esc_html_e( 'Main menu', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-menu-item"><?php esc_html_e( 'Home', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-menu-item is-back">
                            <span class="rmcp-wn-menu-icon">&#9733;</span>
                            <?php esc_html_e( 'Shop', 'royal-mcp' ); ?>
                            <span class="rmcp-wn-menu-flag"><?php esc_html_e( 'Restored', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-menu-meta">
                            <span>&#10003; <?php esc_html_e( 'Icon', 'royal-mcp' ); ?></span>
                            <span>&#10003; <?php esc_html_e( 'Mega menu columns', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-menu-item"><?php esc_html_e( 'Contact', 'royal-mcp' ); ?></div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Menus', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Undoing a removed menu item brings back its extras', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'When your AI deletes a single menu item and you undo it, the settings other plugins added to it, such as icons or mega menu options, come back with it.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 4: Speed — before and after reply time bars (the one dark visual) -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Speed', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Big replies reach your AI sooner', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Replies that carry a lot at once, such as the list of your plugins, now come back about a fifth faster, with the same private details hidden as before.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-speed" aria-hidden="true">
                        <div class="rmcp-wn-speed-label"><?php esc_html_e( 'Plugin list, measured on a test site', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-speed-row">
                            <span><?php esc_html_e( 'Before', 'royal-mcp' ); ?></span>
                            <i style="width:100%"></i>
                            <b>147 ms</b>
                        </div>
                        <div class="rmcp-wn-speed-row is-now">
                            <span><?php esc_html_e( 'Now', 'royal-mcp' ); ?></span>
                            <i style="width:81%"></i>
                            <b>119 ms</b>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- FOOTER -->
        <div class="rmcp-wn-upsell">
            <div class="rmcp-wn-upsell-copy">
                <h4><?php esc_html_e( 'Upgrade To 690+ MCP tools!', 'royal-mcp' ); ?></h4>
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
