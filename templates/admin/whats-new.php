<?php
/**
 * Royal MCP — What's New modal template.
 *
 * Whats-New-For-Version: 2.0.3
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

$rmcp_wn_img_base    = ROYAL_MCP_PLUGIN_URL . 'assets/img/whats-new/';
$rmcp_wn_royally_url = 'https://royalplugins.com/royal-mcp-pro/?utm_source=royal_mcp_free&utm_medium=free_plugin&utm_content=whats_new_footer&utm_campaign=royal_mcp_admin';
$rmcp_wn_tag         = __( 'New in 2.0.3', 'royal-mcp' );
$rmcp_wn_cache_names = [ 'WP Rocket', 'WP Fastest Cache', 'SiteGround Optimizer', 'Autoptimize', 'Redis Object Cache', 'Breeze' ];
?>
<div class="rmcp-wn-backdrop" data-royal-mcp-wn-backdrop hidden>
    <div class="rmcp-wn-modal" role="dialog" aria-modal="true" aria-labelledby="rmcp-wn-title">
        <div class="rmcp-wn-header">
            <img class="rmcp-wn-header-logo" src="<?php echo esc_url( $rmcp_wn_img_base . 'royal-shield.png' ); ?>" alt="">
            <div class="rmcp-wn-header-titles">
                <h2 id="rmcp-wn-title"><?php esc_html_e( "What's New in Royal MCP", 'royal-mcp' ); ?></h2>
                <p><?php esc_html_e( '2.0.3: Cache, cookie consent and custom post types', 'royal-mcp' ); ?></p>
            </div>
            <button type="button" class="rmcp-wn-close" data-royal-mcp-wn-close aria-label="<?php esc_attr_e( 'Close', 'royal-mcp' ); ?>">&times;</button>
        </div>

        <div class="rmcp-wn-slides">

            <!-- SLIDE 1: On from the start — big switch + AI clients that still sign in -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-on" aria-hidden="true">
                        <div class="rmcp-wn-on-hero">
                            <span class="rmcp-wn-on-switch"><i></i></span>
                            <span class="rmcp-wn-on-text"><?php esc_html_e( 'MCP server', 'royal-mcp' ); ?><em><?php esc_html_e( 'On from the start', 'royal-mcp' ); ?></em></span>
                        </div>
                        <div class="rmcp-wn-on-label"><?php esc_html_e( 'AI clients', 'royal-mcp' ); ?></div>
                        <?php foreach ( [ 'Cl' => 'Claude', 'Ch' => 'ChatGPT', 'Cu' => 'Cursor' ] as $rmcp_wn_initials => $rmcp_wn_client ) : ?>
                            <div class="rmcp-wn-on-client">
                                <span class="rmcp-wn-on-av"><?php echo esc_html( $rmcp_wn_initials ); ?></span>
                                <span class="rmcp-wn-on-name"><?php echo esc_html( $rmcp_wn_client ); ?></span>
                                <span class="rmcp-wn-on-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg><?php esc_html_e( 'Signs in', 'royal-mcp' ); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php echo esc_html( $rmcp_wn_tag ); ?></span>
                    <h3><?php esc_html_e( 'Connects straight away', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'New installs now start with Royal MCP switched on, so you can connect your AI app as soon as the plugin is active.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Every AI client still signs in with a WordPress account before it can do anything. If you switched Royal MCP off before, it stays off.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 2: Cache clearing for six more cache plugins — tile grid with a mode switch -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php echo esc_html( $rmcp_wn_tag ); ?></span>
                    <h3><?php esc_html_e( 'Clear the cache in six more cache plugins', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Your AI can now clear WP Rocket, WP Fastest Cache, SiteGround Speed Optimizer, Autoptimize, Redis Object Cache and Breeze: the whole cache or a single page. It can also read each cache\'s status and start a WP Rocket preload.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Clear and verify (wp_purge_and_verify_url) clears them too, and a white-labelled ForgeCache is now recognised.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-cache" aria-hidden="true">
                        <div class="rmcp-wn-cache-seg">
                            <span class="is-on"><?php esc_html_e( 'All', 'royal-mcp' ); ?></span>
                            <span><?php esc_html_e( 'One page', 'royal-mcp' ); ?></span>
                            <span><?php esc_html_e( 'Status', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-cache-grid">
                            <?php foreach ( $rmcp_wn_cache_names as $rmcp_wn_cache_name ) : ?>
                                <span class="rmcp-wn-cache-tile"><span class="rmcp-wn-cache-ok"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span><?php echo esc_html( $rmcp_wn_cache_name ); ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="rmcp-wn-cache-foot">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.5 15a9 9 0 1 1-2.1-9.4L23 10"/></svg>
                            <?php esc_html_e( 'Preload started', 'royal-mcp' ); ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 3: Cookie consent — banner text before and after, with preview and undo -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-ban" aria-hidden="true">
                        <div class="rmcp-wn-ban-page"><i></i><i></i><i></i><i></i></div>
                        <div class="rmcp-wn-ban-bar">
                            <div class="rmcp-wn-ban-old"><?php esc_html_e( 'This site uses cookies.', 'royal-mcp' ); ?></div>
                            <div class="rmcp-wn-ban-new"><?php esc_html_e( 'We use cookies to keep the site working. You choose the rest.', 'royal-mcp' ); ?></div>
                            <div class="rmcp-wn-ban-btns"><span class="is-pri"><?php esc_html_e( 'Accept', 'royal-mcp' ); ?></span><span><?php esc_html_e( 'Choose', 'royal-mcp' ); ?></span></div>
                        </div>
                        <div class="rmcp-wn-ban-acts">
                            <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><?php esc_html_e( 'Preview', 'royal-mcp' ); ?></span>
                            <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.5 15a9 9 0 1 0 2.1-9.4L1 10"/></svg><?php esc_html_e( 'Undo', 'royal-mcp' ); ?></span>
                        </div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php echo esc_html( $rmcp_wn_tag ); ?></span>
                    <h3><?php esc_html_e( 'Edit your cookie banner from your AI', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'With CookieYes or Cookie Notice active, your AI can check the banner, list your cookies and change the banner text, and with CookieYes the cookie descriptions too. Each change can be previewed first and undone.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'When the banner is managed in the CookieYes or Cookie Notice web app, your AI can read it but not change it.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 4: Custom Post Type UI — admin menu with the new post type in it -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php echo esc_html( $rmcp_wn_tag ); ?></span>
                    <h3><?php esc_html_e( 'Custom post types with Custom Post Type UI', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Your AI can list the post types and taxonomies that Custom Post Type UI manages, register a new one and edit its labels.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Changes are saved in Custom Post Type UI, so you keep managing them there. Each one can be previewed first and undone while nothing uses it yet.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-menu" aria-hidden="true">
                        <div class="rmcp-wn-menu-row"><span class="rmcp-wn-menu-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></span><?php esc_html_e( 'Posts', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-menu-row"><span class="rmcp-wn-menu-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><polyline points="14 3 14 9 20 9"/></svg></span><?php esc_html_e( 'Pages', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-menu-row is-new">
                            <span class="rmcp-wn-menu-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/></svg></span>
                            <?php esc_html_e( 'Recipes', 'royal-mcp' ); ?>
                            <span class="rmcp-wn-menu-new"><?php esc_html_e( 'New', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-menu-sub">
                            <span><?php esc_html_e( 'All Recipes', 'royal-mcp' ); ?></span>
                            <span><?php esc_html_e( 'Add New Recipe', 'royal-mcp' ); ?></span>
                            <span><?php esc_html_e( 'Cuisines', 'royal-mcp' ); ?></span>
                        </div>
                        <div class="rmcp-wn-menu-row"><span class="rmcp-wn-menu-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></span><?php esc_html_e( 'Media', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-menu-foot"><?php esc_html_e( 'Saved in Custom Post Type UI', 'royal-mcp' ); ?></div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 5: Stronger sign-in and safer undo — badge cluster around a shield (the one dark visual) -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-seal" aria-hidden="true">
                        <span class="rmcp-wn-seal-core"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg></span>
                        <div class="rmcp-wn-seal-badges">
                            <span class="rmcp-wn-seal-badge"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3L21 2"/><path d="M16 7l3 3"/><path d="M19 4l2 2"/></svg></i><?php esc_html_e( 'Sign-in', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-seal-badge"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.5 15a9 9 0 1 0 2.1-9.4L1 10"/></svg></i><?php esc_html_e( 'Undo', 'royal-mcp' ); ?></span>
                            <span class="rmcp-wn-seal-badge"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/></svg></i><?php esc_html_e( 'Roles', 'royal-mcp' ); ?></span>
                        </div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Safety', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Stronger sign-in and safer undo', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'AI clients sign in more safely, and a change can only be undone from the connection that made it.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Signed-in browser sessions get tools only when their role is allowed.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 6: Agent-discovery files — file tree of the new addresses -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php echo esc_html( $rmcp_wn_tag ); ?></span>
                    <h3><?php esc_html_e( 'Easier for AI agents to find your site', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Royal MCP now publishes the standard MCP server card and an AI catalog, so agents can find your MCP server on their own. The agent-readiness audit checks both, along with your llms.txt files.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Also in this release: Royal Links tools report real click counts, the Activity Log shows times in your site\'s time zone, and undo keeps working after a later custom-field change on the same post.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-tree" aria-hidden="true">
                        <div class="rmcp-wn-tree-root"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3.6 9h16.8"/><path d="M3.6 15h16.8"/><path d="M12 3a15 15 0 0 1 0 18"/><path d="M12 3a15 15 0 0 0 0 18"/></svg>yoursite.com</div>
                        <div class="rmcp-wn-tree-node is-dir">.well-known/</div>
                        <div class="rmcp-wn-tree-node is-leaf is-new">ai-catalog.json<span><?php esc_html_e( 'New', 'royal-mcp' ); ?></span></div>
                        <div class="rmcp-wn-tree-node is-dir">mcp/</div>
                        <div class="rmcp-wn-tree-node is-leaf is-new">server-card<span><?php esc_html_e( 'New', 'royal-mcp' ); ?></span></div>
                        <div class="rmcp-wn-tree-node">llms.txt<em><?php esc_html_e( 'Checked', 'royal-mcp' ); ?></em></div>
                        <div class="rmcp-wn-tree-foot">
                            <span class="rmcp-wn-tree-ticks"><i></i><i></i><i></i></span>
                            <?php esc_html_e( 'Agent-readiness audit', 'royal-mcp' ); ?>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- FOOTER -->
        <div class="rmcp-wn-upsell">
            <div class="rmcp-wn-upsell-copy">
                <h4><?php esc_html_e( 'Upgrade To 560+ MCP tools!', 'royal-mcp' ); ?></h4>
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
