<?php
/**
 * Royal MCP — What's New modal template.
 *
 * Whats-New-For-Version: 2.0.9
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
                <p><?php esc_html_e( '2.0.9: Your AI finds the work', 'royal-mcp' ); ?></p>
            </div>
            <button type="button" class="rmcp-wn-close" data-royal-mcp-wn-close aria-label="<?php esc_attr_e( 'Close', 'royal-mcp' ); ?>">&times;</button>
        </div>

        <div class="rmcp-wn-slides">

            <!-- SLIDE 1: Site suggestions: a short chat with counted jobs -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-ask" aria-hidden="true">
                        <div class="rmcp-wn-ask-me"><?php esc_html_e( 'What does my site need?', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-ask-ai">
                            <div><b>4</b><span><?php esc_html_e( 'pages without a search description', 'royal-mcp' ); ?></span></div>
                            <div><b>12</b><span><?php esc_html_e( 'images without alt text', 'royal-mcp' ); ?></span></div>
                            <div><b>3</b><span><?php esc_html_e( 'drafts nobody touched for 90 days', 'royal-mcp' ); ?></span></div>
                        </div>
                        <div class="rmcp-wn-ask-me"><?php esc_html_e( 'Write the descriptions', 'royal-mcp' ); ?></div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Site suggestions', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Your AI tells you what your site needs', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Ask what your site needs and your AI answers with real jobs it counted: pages without a search description, images without alt text, forgotten drafts, waiting comments and updates.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'The top three also show on your dashboard with a sentence ready to copy into your chat, and nothing starts until you ask for it.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 2: Events: a month grid with one day picked and its event -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'The Events Calendar', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Create and change events by chat', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'With The Events Calendar, your AI can find events by date, venue or organizer, create new ones as drafts, and change the time, venue, cost or link.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Times stay in the event\'s own timezone, and every change can be undone.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-month" aria-hidden="true">
                        <div class="rmcp-wn-month-head"><?php esc_html_e( 'June', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-month-grid">
                            <i>1</i><i>2</i><i>3</i><i>4</i><i>5</i><i>6</i><i>7</i><i>8</i><i>9</i><i>10</i><i>11</i><i class="is-on">12</i><i>13</i><i>14</i><i>15</i><i>16</i><i>17</i><i>18</i><i>19</i><i>20</i><i>21</i>
                        </div>
                        <div class="rmcp-wn-month-event"><b><?php esc_html_e( 'Summer open day', 'royal-mcp' ); ?></b><span><?php esc_html_e( 'Fri 12 June, 10:00 to 16:00', 'royal-mcp' ); ?></span><span><?php esc_html_e( 'Town Hall', 'royal-mcp' ); ?></span></div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 3: Formidable: one form entry with the personal answers hidden -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-answer" aria-hidden="true">
                        <div class="rmcp-wn-answer-head"><b><?php esc_html_e( 'Quote request', 'royal-mcp' ); ?></b><em><?php esc_html_e( 'Entry 218', 'royal-mcp' ); ?></em></div>
                        <div class="rmcp-wn-answer-row"><span><?php esc_html_e( 'Service', 'royal-mcp' ); ?></span><b><?php esc_html_e( 'Garden design', 'royal-mcp' ); ?></b></div>
                        <div class="rmcp-wn-answer-row"><span><?php esc_html_e( 'Budget', 'royal-mcp' ); ?></span><b><?php esc_html_e( '2,000 to 5,000', 'royal-mcp' ); ?></b></div>
                        <div class="rmcp-wn-answer-row is-hidden"><span><?php esc_html_e( 'Email', 'royal-mcp' ); ?></span><b><?php esc_html_e( 'Hidden', 'royal-mcp' ); ?></b></div>
                        <div class="rmcp-wn-answer-row is-hidden"><span><?php esc_html_e( 'Phone', 'royal-mcp' ); ?></span><b><?php esc_html_e( 'Hidden', 'royal-mcp' ); ?></b></div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Formidable Forms', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Forms and entries, answered in your chat', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Ask how many people filled in a form this week and what they wanted, or have your AI change a form\'s name, description or status.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Names, emails, phone numbers and other personal answers stay hidden unless you allow them.', 'royal-mcp' ); ?></p>
                </div>
            </div>

            <!-- SLIDE 4: 301 Redirects: a missing address sent on to a page (the one dark visual) -->
            <div class="rmcp-wn-slide is-reversed">
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( '301 Redirects and SEO', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Send lost visitors to the right page', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'With the 301 Redirects plugin, your AI can list the addresses visitors could not find and send each one to the right page, with undo.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'SEO titles, descriptions and social cards can now also be read and changed in SiteSEO and SureRank.', 'royal-mcp' ); ?></p>
                </div>
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-route" aria-hidden="true">
                        <div class="rmcp-wn-route-stop"><b>404</b><span>/summer-menu/</span><em><?php esc_html_e( '38 visits', 'royal-mcp' ); ?></em></div>
                        <div class="rmcp-wn-route-way"><i></i><b>301</b><i></i></div>
                        <div class="rmcp-wn-route-stop is-found"><b><?php esc_html_e( 'Our menu', 'royal-mcp' ); ?></b><span>/menu/</span></div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 5: Speed: two bars, before and now -->
            <div class="rmcp-wn-slide">
                <div class="rmcp-wn-slide-visual">
                    <div class="rmcp-wn-vis rmcp-wn-load" aria-hidden="true">
                        <div class="rmcp-wn-load-label"><?php esc_html_e( 'Our code on a visitor page', 'royal-mcp' ); ?></div>
                        <div class="rmcp-wn-load-row"><span><?php esc_html_e( 'Before', 'royal-mcp' ); ?></span><i style="width:100%"></i><b>552 KB</b></div>
                        <div class="rmcp-wn-load-row is-now"><span><?php esc_html_e( 'Now', 'royal-mcp' ); ?></span><i style="width:51%"></i><b>284 KB</b></div>
                    </div>
                </div>
                <div class="rmcp-wn-slide-body">
                    <span class="rmcp-wn-tag"><?php esc_html_e( 'Speed', 'royal-mcp' ); ?></span>
                    <h3><?php esc_html_e( 'Lighter on your site and on your AI', 'royal-mcp' ); ?></h3>
                    <p><?php esc_html_e( 'Royal MCP now loads about half as much of its own code on the pages your visitors see, 284 KB instead of 552 KB in our test, and makes no settings lookups of its own there.', 'royal-mcp' ); ?></p>
                    <p><?php esc_html_e( 'Replies to your AI are smaller too, the plugin list by about a third, which leaves more room in the conversation.', 'royal-mcp' ); ?></p>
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
