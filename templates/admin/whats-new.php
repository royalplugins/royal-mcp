<?php
/**
 * Royal MCP — What's New modal template.
 *
 * Whats-New-For-Version: 2.0.8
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
                <p><?php esc_html_e( '2.0.8: Pause switch and four new plugins', 'royal-mcp' ); ?></p>
            </div>
            <button type="button" class="rmcp-wn-close" data-royal-mcp-wn-close aria-label="<?php esc_attr_e( 'Close', 'royal-mcp' ); ?>">&times;</button>
        </div>

        <div class="rmcp-wn-slides">

            <!-- SLIDE 1: Pause — the red paused banner with its Resume button over a refused client row -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-pause" aria-hidden="true">
                        <div class="rmcp-wn-pause-banner">
                            <b><?php esc_html_e( 'AI access is paused.', 'royal-mcp' ); ?></b>
                            <span class="rmcp-wn-pause-btn"><?php esc_html_e( 'Resume AI access', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-pause-row">
                            <span>Claude</span>
                            <i><?php esc_html_e( 'Refused', 'royal-mcp' ); ?></i>
                        </div>
                        <div class="rmcp-wn-pause-row">
                            <span><?php esc_html_e( 'API key', 'royal-mcp' ); ?></span>
                            <i><?php esc_html_e( 'Refused', 'royal-mcp' ); ?></i>
                        </div>
                        <div class="rmcp-wn-pause-foot"><?php esc_html_e( 'Connections and settings kept', 'royal-mcp' ); ?></div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Safety', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Pause every AI in one click', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Royal MCP → Safety now has Pause all AI access. While paused, every AI client, the API key and browser agents are refused, and a red banner with a Resume button shows on Royal MCP screens.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Nobody is signed out and no setting changes, so resuming puts everything back as it was. The old on/off switch under Connections has moved here.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 2: Integrations — plugin tiles with a tool count each -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Integrations', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Four more plugins your AI can work with', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Check and clear the WP Super Cache and SpeedyCache caches, one page or all of them, see what Antispam Bee caught and why, and see when Backuply last made a backup.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Storage passwords, keys and commenter details are never passed to your AI.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-intg" aria-hidden="true">
                        <div class="rmcp-wn-intg-count">4<span><?php esc_html_e( 'new plugins', 'royal-mcp' ); ?></span></div>
                        <div class="rmcp-wn-intg-tile"><span class="rmcp-wn-intg-mono">SC</span><span class="rmcp-wn-intg-name">WP Super Cache<em><?php esc_html_e( 'Status, clear all, clear a page', 'royal-mcp' ); ?></em></span><span class="rmcp-wn-intg-num">3</span></div>
                        <div class="rmcp-wn-intg-tile"><span class="rmcp-wn-intg-mono">SP</span><span class="rmcp-wn-intg-name">SpeedyCache<em><?php esc_html_e( 'Status, clear all, clear a page', 'royal-mcp' ); ?></em></span><span class="rmcp-wn-intg-num">3</span></div>
                        <div class="rmcp-wn-intg-tile"><span class="rmcp-wn-intg-mono">AB</span><span class="rmcp-wn-intg-name">Antispam Bee<em><?php esc_html_e( 'Settings, spam by reason', 'royal-mcp' ); ?></em></span><span class="rmcp-wn-intg-num">2</span></div>
                        <div class="rmcp-wn-intg-tile"><span class="rmcp-wn-intg-mono">BK</span><span class="rmcp-wn-intg-name">Backuply<em><?php esc_html_e( 'Last backup, schedule', 'royal-mcp' ); ?></em></span><span class="rmcp-wn-intg-num">1</span></div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 3: Change history — a list of changes with a "go further back" row past the newest 500 -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-hist" aria-hidden="true">
                        <div class="rmcp-wn-hist-head"><?php esc_html_e( 'AI changes, newest first', 'royal-mcp' ); ?><b>500+</b></div>
                        <div class="rmcp-wn-hist-row"><i></i><?php esc_html_e( 'Updated post "Spring menu"', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-hist-row"><i></i><?php esc_html_e( 'Replaced text on 40 pages', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-hist-gap">&middot; &middot; &middot;</div>
                        <div class="rmcp-wn-hist-row is-found"><i></i><?php esc_html_e( 'Changed the site title', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-hist-more"><?php esc_html_e( 'Older changes', 'royal-mcp' ); ?> &rarr;</div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Change history', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Look back past the newest 500 changes', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'After a big batch of AI work, your AI can now page back through every change still kept, and asking for one tool or a time span finds a change even behind hundreds of newer ones.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 4: Media — a media item card with its title, alt text and caption shown as written (the one dark visual) -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Media', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Image titles and captions come through as written', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Media titles, alt text and captions are no longer redacted when part of them looks like a code or a key, so your AI can read and fix them. Descriptions and other attachment details are checked as before.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-media" aria-hidden="true">
                        <div class="rmcp-wn-media-thumb"></div>
                        <div class="rmcp-wn-media-row"><span><?php esc_html_e( 'Title', 'royal-mcp' ); ?></span><b>SKU-4471-A2 front</b></div>
                        <div class="rmcp-wn-media-row"><span><?php esc_html_e( 'Alt text', 'royal-mcp' ); ?></span><b><?php esc_html_e( 'Blue mug, front view', 'royal-mcp' ); ?></b></div>
                        <div class="rmcp-wn-media-row"><span><?php esc_html_e( 'Caption', 'royal-mcp' ); ?></span><b><?php esc_html_e( 'Batch 4471', 'royal-mcp' ); ?></b></div>
                        <div class="rmcp-wn-media-was"><s>[REDACTED]</s> <?php esc_html_e( 'no more', 'royal-mcp' ); ?></div>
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
