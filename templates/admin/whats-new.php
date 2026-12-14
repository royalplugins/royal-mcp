<?php
/**
 * Royal MCP — What's New modal template.
 *
 * Whats-New-For-Version: 2.0.6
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
$rmcp_wn_mailers       = [ 'Easy WP SMTP', 'GoSMTP', 'Post SMTP' ];
?>
<div class="rmcp-wn-backdrop" data-royal-mcp-wn-backdrop hidden>
    <div class="rmcp-wn-modal" role="dialog" aria-modal="true" aria-labelledby="rmcp-wn-title">
        <div class="rmcp-wn-header">
            <img class="rmcp-wn-header-logo" src="<?php echo esc_url( $rmcp_wn_img_base . 'royal-shield.png' ); ?>" alt="">
            <div class="rmcp-wn-header-titles">
                <h2 id="rmcp-wn-title"><?php esc_html_e( "What's New in Royal MCP", 'royal-mcp' ); ?></h2>
                <p><?php esc_html_e( '2.0.6: Comments, site stats, email checks and a fuller undo', 'royal-mcp' ); ?></p>
            </div>
            <button type="button" class="rmcp-wn-close" data-royal-mcp-wn-close aria-label="<?php esc_attr_e( 'Close', 'royal-mcp' ); ?>">&times;</button>
        </div>

        <div class="rmcp-wn-slides">

            <!-- SLIDE 1: Comments and stats — comment-mode switch over a week of visits as bars -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-stats" aria-hidden="true">
                        <div class="rmcp-wn-stats-switch">
                            <span><?php esc_html_e( 'Everywhere', 'royal-mcp' ); ?></span>
                            <span class="is-on"><?php esc_html_e( 'Posts only', 'royal-mcp' ); ?></span>
                            <span><?php esc_html_e( 'Off', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-stats-head">
                            <span><?php esc_html_e( 'Visits this week', 'royal-mcp' ); ?></span>
                            <b>1,284</b>
                        </div>
                        <div class="rmcp-wn-stats-bars">
                            <i style="height:38%"></i><i style="height:55%"></i><i style="height:47%"></i><i style="height:72%"></i><i style="height:64%"></i><i class="is-peak" style="height:92%"></i><i style="height:58%"></i>
                        </div>
                        <div class="rmcp-wn-stats-live">
                            <span class="rmcp-wn-stats-dot"></span>
                            <?php esc_html_e( '6 online now', 'royal-mcp' ); ?>
                        </div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Comments and stats', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Switch comments off and read your traffic', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'With Disable Comments active, your AI can turn comments off everywhere or on chosen post types, and undo it.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'With WP Statistics active, it can sum up visits, top pages, traffic sources and who is online now.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 2: Email — mail plugin chips, a sent test email and the hourly test allowance as dots -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Email', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Check your mail setup from your AI', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'With Easy WP SMTP, GoSMTP or Post SMTP active, your AI can check the mail settings, read the email log and send a test email.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Test emails are limited to five an hour per site.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-mail" aria-hidden="true">
                        <div class="rmcp-wn-mail-chips">
                            <?php foreach ( $rmcp_wn_mailers as $rmcp_wn_mailer ) : ?>
                                <span><?php echo esc_html( $rmcp_wn_mailer ); ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="rmcp-wn-mail-env">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><polyline points="3 7 12 13 21 7"/></svg>
                            <span><b><?php esc_html_e( 'Test email', 'royal-mcp' ); ?></b><em><?php esc_html_e( 'Delivered to the site admin', 'royal-mcp' ); ?></em></span>
                            <svg class="rmcp-wn-mail-ok" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </div>
                        <div class="rmcp-wn-mail-quota">
                            <span><?php esc_html_e( 'Tests this hour', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-mail-dots"><i class="is-used"></i><i class="is-used"></i><i></i><i></i><i></i></span>
                            <b>2 / 5</b>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 3: Undo — a restored post card with its custom fields ticked off and system fields set aside -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-restore" aria-hidden="true">
                        <div class="rmcp-wn-restore-head">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.5 15a9 9 0 1 0 2.1-9.4L1 10"/></svg>
                            <span><b><?php esc_html_e( 'Post restored', 'royal-mcp' ); ?></b><em><?php esc_html_e( 'Spring sale landing page', 'royal-mcp' ); ?></em></span>
                        </div>
                        <ul class="rmcp-wn-restore-fields">
                            <li class="is-back"><code>price</code><span><?php esc_html_e( 'Restored', 'royal-mcp' ); ?></span></li>
                            <li class="is-back"><code>hero_image</code><span><?php esc_html_e( 'Restored', 'royal-mcp' ); ?></span></li>
                            <li class="is-back"><code>subtitle</code><span><?php esc_html_e( 'Restored', 'royal-mcp' ); ?></span></li>
                            <li class="is-skip"><code>_edit_lock</code><span><?php esc_html_e( 'Left to WordPress', 'royal-mcp' ); ?></span></li>
                        </ul>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Undo', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Undo puts back more of what was deleted', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Undoing a permanent delete now restores the custom fields field by field, and leaves the fields WordPress manages itself alone. The reply lists anything it did not put back.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Restored coupons keep their exact description text.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 4: For developers — a short code card with the filter (the one dark visual) -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'For developers', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( "Add your own plugin's tools", 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( "Building a plugin? The Dashboard now links to the guide for adding your plugin's own tools to Royal MCP with one filter.", 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-dev" aria-hidden="true">
                        <div class="rmcp-wn-dev-bar"><i></i><i></i><i></i><span>my-plugin.php</span></div>
                        <pre class="rmcp-wn-dev-code"><span class="k">add_filter</span>( <span class="s">'royal_mcp_tools'</span>,
  <span class="k">function</span> ( $tools ) {
    $tools[] = $my_tool;
    <span class="k">return</span> $tools;
  } );</pre>
                        <div class="rmcp-wn-dev-foot">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3h7v7"/><line x1="10" y1="14" x2="21" y2="3"/><path d="M21 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5"/></svg>
                            <?php esc_html_e( 'Guide linked from the Dashboard', 'royal-mcp' ); ?>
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
