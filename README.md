<div align="center">

# Royal MCP

**Run your WordPress site from Claude, ChatGPT or any AI app: write and edit content, manage your store, fix SEO and undo any change. Works alongside Elementor's and WooCommerce's own MCP tools. 100% self-hosted.**

[![WordPress](https://img.shields.io/badge/WordPress-5.8+-21759B?style=flat-square&logo=wordpress)](https://wordpress.org/plugins/royal-mcp/)
[![PHP](https://img.shields.io/badge/PHP-7.4+-777BB4?style=flat-square&logo=php)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-GPLv2-blue?style=flat-square)](https://www.gnu.org/licenses/gpl-2.0.html)
[![Version](https://img.shields.io/badge/Version-2.0.10-C9A227?style=flat-square)](https://wordpress.org/plugins/royal-mcp/)

[Download on WordPress.org](https://wordpress.org/plugins/royal-mcp/) · [Documentation](https://royalplugins.com/support/royal-mcp/) · [Royal MCP Pro](https://royalplugins.com/royal-mcp-pro/) · [Royal Plugins](https://royalplugins.com)

</div>

---

Royal MCP is an open-source WordPress plugin that turns your site into a [Model Context Protocol](https://modelcontextprotocol.io/) server. Connect it once, and your AI app can read and change your site the way you would from wp-admin: posts, pages, media, menus, your WooCommerce store, Elementor and Divi pages, SEO, backups and security. Every call runs as a WordPress user, is checked against that user's capabilities, and lands in an activity log, and every destructive change can be undone.

Nothing is relayed through a third-party service. Your API keys, sign-in tokens and logs stay in your own WordPress database.

## What you can do with it

Ask in plain language. These all work on the free plugin:

| Ask your AI to... | What happens |
|---|---|
| *"Draft a post about our spring sale, use this image as the featured image and write the SEO title and description."* | Creates a draft, uploads the image to your media library, sets the featured image and writes the meta for Yoast, Rank Math, AIOSEO, SEOPress, SiteSEO or SureRank. Nothing goes live until you publish. |
| *"Find the pages that still mention our old phone number and update them."* | Searches your content and replaces the text page by page, with an undo token for each change. |
| *"Which products are low on stock? Create a 15% coupon for orders over $100."* | Reads products filtered by stock status and creates the WooCommerce coupon. |
| *"Clone the Services page as a new landing page, change the headline and swap the hero image."* | Clones the Elementor page and edits the copy and image in place, keeping the layout intact. |
| *"Show me this month's top pages and search queries."* | Reads the overview, top pages, traffic sources and Search Console queries from MonsterInsights. |
| *"Take a backup, then check for vulnerable plugins and failed logins this week."* | Starts a backup (SiteVault or UpdraftPlus) and reads scan results and login activity (GuardPress, Wordfence or Solid Security). |
| *"The site feels slow. What's wrong?"* | Reads site status, the PHP error log and the cron schedule, and purges the cache once the issue is fixed (ForgeCache, LiteSpeed Cache or W3 Total Cache). |
| *"Undo that last change."* | Reverses the last destructive write from its stored snapshot, within 72 hours. |

## Built to work alongside other MCP tools

Royal MCP is designed to run next to the MCP tools other plugins ship, so your AI can reach for the best tool for each part of a job.

- **Elementor.** When Elementor's own MCP is switched on, Royal MCP detects it and tells your AI that Elementor's builder is there for designing new layouts. Royal MCP's Elementor tools keep handling edits to the pages you already have: text and image swaps, widgets, cloning and templates.
- **WooCommerce.** WooCommerce's own MCP abilities keep working. Royal MCP adds the rest of the store: coupons, variations, attributes, customers and store stats.
- **WordPress Abilities API.** Royal MCP's tools also register as WordPress abilities. With the [MCP Adapter](https://github.com/WordPress/mcp-adapter) installed they are served on Royal MCP's own adapter server, `royal-mcp-server`, with the same permission checks, switches and logging as the native endpoint. Clients there can sign in with a WordPress Application Password, and each one is listed on the Connected Clients screen.

Royal MCP answers on its own endpoint and never switches off another plugin's tools, so together they cover more of your site than any one of them alone.

## Safety

- **Your AI app asks first.** Claude, ChatGPT and other clients ask you to approve each destructive tool call by default.
- **Drafts first.** New posts and pages start as drafts.
- **Read-only and drafts-only modes.** One switch refuses every tool that changes the site, or every tool that would publish.
- **An access level per connection.** Give each connected AI app Full, Read-only or Drafts-only access from the Connected Clients screen, and revoke any of them. Application Password sign-ins can be blocked, allowed again or deleted there too.
- **Browser agents under your control.** Any tool that changes the site can be switched off for browser-agent connections in Settings.
- **Recent Changes with undo.** Every destructive write stores a snapshot first. The Recent Changes screen shows the before, after and current values, and one `mcp_undo_last_operation` call reverses a change within 72 hours.
- **Activity log.** Every tool call is logged with the tool name, the user and AI client that made it, argument keys, IP and user agent. Argument values are never stored.
- **Dry runs.** High-impact writes such as site options and permalink structure can be previewed before they are applied.

## Capabilities

565 tools: 148 core tools that are always available, plus 417 integration tools across 81 plugins that load only when the matching plugin is active. Your AI only sees the tools for plugins you actually run.

### WordPress core (148 tools)

- **Site suggestions** - Ask what your site needs and get counted jobs, such as pages without a search description or images without alt text
- **Content** - Posts, pages and custom post types (create, read, update, delete, clone as a draft, revisions, featured images); sort by publish or last-modified date and find posts edited since a given date
- **Taxonomies** - Categories, tags, custom taxonomies, read a single term, term meta, post-term linking
- **Media** - Browse; upload images, PDFs and other allowed files (by URL, base64 or a file handed over by ChatGPT); convert, resize and compress images on upload; find a file already in the library by address or content and reuse it instead of uploading a copy; update metadata; delete
- **Blocks** - Read a post's block tree; insert, replace, move or delete single blocks; replace text across blocks; read and edit synced patterns; read global styles and Site Editor templates
- **Comments** - Create and moderate (approve, spam, trash)
- **Users** - Display names, roles, registration dates and any capabilities granted beyond a user's roles. Emails and usernames are not exposed unless a site owner opts in with the `royal_mcp_user_fields` filter
- **Menus** - Read menus or a single menu item, create items, reorder, update
- **Widgets** - List widgets and sidebars, read a single widget, update content
- **Theme** - Custom CSS, theme mods (read one or all), active theme; colours and fonts in Astra, GeneratePress, Kadence and Blocksy, with undo
- **Site** - Permalink structure, allowlisted options, site info
- **Search** - Search across content
- **SEO** - Meta read and write for Yoast, Rank Math, AIOSEO, SEOPress, SiteSEO, SureRank and SEObolt
- **Safety** - Read-only mode, drafts-only mode, per-connection access levels, Recent Changes and 72-hour undo
- **Plugins and themes** - Every installed plugin, including must-use plugins and drop-ins, with versions, active status and last-modified dates; installed themes
- **Diagnostics** - Site status (WordPress, PHP, MySQL, plugins, themes and cron in one call), PHP error-log tail, a record of PHP fatal errors kept by Royal MCP (credentials hidden), cron schedule, and `royal_mcp_connection_health`

### Plugin integrations (417 tools)

| Plugin | Tools | What's covered |
|---|---|---|
| WooCommerce | 29 | Products, variations, attributes, coupons, orders (create, update, notes), customers, store stats; paged lists with totals; product filters by ID, SKU and stock status; order filters by date |
| Advanced Custom Fields | 17 | Read and write fields with each field's Return Format respected; create, update, delete, import and export field groups and fields, with undo |
| Royal Affiliate Pro | 17 | Affiliates, campaigns, referrals, payouts, creatives, landing pages and period summaries; referral status, campaigns and challenges with undo |
| Elementor | 15 | Clone pages, replace text, swap images, page outline, widget settings, add widgets, templates (list, import, apply), widget schema, dynamic tags, rebuild post content |
| GuardPress | 12 | Security score and summary, vulnerability scans, hardening, malware and file-integrity results, failed logins, blocked IPs, block an IP |
| MailPoet | 12 | Lists, subscribers, newsletter drafts, test sends and stats; schedule a send confirmed with the exact recipient count |
| SiteVault | 11 | Start backups, monitor progress, list backups and schedules, backup health, check that a backup file opens |
| All-In-One Security | 10 | Security status, locked and blocked IPs, failed logins, audit log, file changes, firewall settings; unlock, block or unblock an IP |
| JetEngine | 10 | Post types, meta boxes and custom content types; read and update post fields and content-type items; relations and related items |
| Divi | 8 | Format detection (Divi 4 or Divi 5), page outline, library list and read, find and replace, clone, image swap, apply a library item |
| BeBuilder (BeTheme) | 5 | Page outline, element details, replace text, swap an image, copy a page as a draft, with undo |
| Royal AI Firewall | 8 | Dashboard stats, recent bot hits, per-bot policies (allow, block, log-only, rate-limit, paywall), several bots at once with a preview and one undo, daily rollups |
| Wordfence | 8 | Security status, firewall mode and scan findings, blocked IPs, block or unblock an IP, failed logins, blocked requests, start a scan |
| Complianz | 7 | Consent setup status, cookies, services, banner texts and legal documents; change banner texts and cookie descriptions, with undo |
| CookieYes | 7 | Consent status, banner, cookies and categories; change banner text and cookie or category descriptions |
| Loginizer | 7 | Security status, failed logins, lockouts, IP ranges, check an IP, block an IP, clear a lockout |
| Relevanssi | 7 | Ranked search, index status, search totals, reindex a post, synonyms and stopwords with undo |
| Custom Post Type UI | 6 | List post types and taxonomies, register new ones, change their labels |
| Formidable Forms | 6 | Forms, a form's fields, entry counts and entries with personal details hidden by default; change a form's name, description or status, with undo |
| FormForge | 6 | Forms, entries, entry counts and analytics; duplicate a form or create one from a template |
| Limit Login Attempts Reloaded | 6 | Status, lockouts and lockout log, allow and deny lists, check an IP, unlock an IP |
| The Events Calendar | 6 | Events by date, venue, organizer or category; venues and organizers; create events as drafts and change them, with undo |
| TablePress | 6 | List, read, create, copy and export tables, change cells, with undo |
| Code Snippets | 5 | List and read snippets (credentials in code are masked), recent deactivations, deactivate a snippet, edit its name, description and tags |
| Fluent Forms | 5 | Forms and entries, personal details hidden by default |
| Forminator | 5 | Forms and entries, personal details hidden by default |
| Ninja Forms | 5 | Forms and entries, personal details hidden by default |
| Redirection | 5 | List, create and update redirects; list groups; export |
| 301 Redirects (WebFactory) | 4 | List, create and update redirects; list addresses not found |
| SiteGround Security | 5 | Security status, lockouts, blocked IPs, activity log, login allowlist |
| Sucuri Security | 5 | Status, failed and last logins, audit log, trusted IPs |
| WP Activity Log | 5 | Activity log, single events, summaries and event types |
| WP Statistics | 5 | Status, traffic summary, top pages, traffic sources, visitors online now |
| Yoast SEO | 5 | Meta read and write, JSON-LD schema graph, indexed internal links, Premium redirects |
| All-in-One WP Migration, WPvivid, BackWPup, Backuply, Jetpack Backup | 5 | When the last backup ran and whether it finished (1 tool each) |
| BuddyPress | 4 | Members, a member profile, groups, activity feed (BuddyBoss Platform too) |
| Contact Form CFDB7 | 4 | Forms and entries, personal details hidden by default |
| Cookie Notice & Compliance | 4 | Consent status, banner and categories; change banner text |
| ForgeCache | 4 | Cache stats, clear cache, purge a URL, real-user Core Web Vitals |
| LiteSpeed Cache | 4 | Cache status and settings, purge everything or specific pages |
| Mailchimp for WP | 4 | Status, audiences and forms; change which lists a form signs people up to |
| MetForm | 4 | Forms and entries, personal details hidden by default |
| MonsterInsights | 4 | Analytics overview, top pages, traffic sources, top Search Console queries |
| Royal Ledger | 4 | Software costs, renewal dates, license keys (values never exposed) |
| Royal Links | 4 | Branded short links, click stats, most-clicked links |
| Simple History | 4 | Activity log, single events, summaries and status |
| Solid Security | 4 | Security status, locked-out IPs, security log, ban an IP |
| SureForms | 4 | Forms and entries, personal details hidden by default |
| UpdraftPlus | 4 | Backup history, per-backup status, start a backup, schedule |
| WP Rocket | 4 | Cache status, clear the cache, purge a URL, preload |
| WPForms | 4 | Forms, a form's fields, entries (WPForms Pro) |
| Akismet | 3 | Key and spam status, run Akismet's spam check on pending comments, spam stats |
| Breeze | 3 | Cache status, clear the cache, purge a URL |
| Contact Form 7 | 3 | Forms, a form's fields, submissions (with Flamingo), personal details hidden by default |
| Disable Comments | 3 | Where comments are off, settings, switch comments off or back on with undo |
| Duplicator | 3 | Migration packages, package status, installer URL |
| Easy WP SMTP | 3 | Mailer status and last error, send a test email (5 an hour), email log |
| GoSMTP | 3 | Mailer status and last error, send a test email (5 an hour), email log |
| Jetpack | 3 | Site stats, list modules, switch a module on or off with undo (protection and sign-in modules need a confirm) |
| Post SMTP | 3 | Mailer status and last error, send a test email (5 an hour), email log |
| SiteGround Speed Optimizer | 3 | Cache status, clear the cache, purge a URL |
| SiteGuard | 3 | Status, lockouts, login history |
| W3 Total Cache | 3 | Cache configuration, purge (all, by URL or by post), usage statistics |
| SpeedyCache | 3 | Cache status, clear the cache, purge a URL |
| WP Super Cache | 3 | Cache status, clear the cache, purge a URL |
| WP Fastest Cache | 3 | Cache status, clear the cache, purge a URL |
| WP Mail SMTP | 3 | Mailer status and last error, send a test email (5 an hour), email log where the plugin keeps one |
| WPCode | 3 | Read only: snippets, a snippet (credentials masked), its status and last error |
| Antispam Bee | 2 | Which spam checks are on, spam caught by reason |
| Autoptimize | 2 | Cache status, clear the cache |
| FluentSMTP | 2 | Mailer status, send a test email (5 an hour) |
| Rank Math | 2 | A post's SEO score, the 404 log |
| Really Simple Security | 2 | SSL, hardening and certificate status, stored vulnerability results |
| Redis Object Cache | 2 | Object cache status, flush the cache |
| WP-Optimize | 2 | Page cache status, purge the whole cache or listed pages |
| SEObolt | 1 | Search performance |
| Smush, EWWW Image Optimizer, Imagify, ShortPixel | 1 | Optimised and unoptimised images, space saved, auto-optimise and bulk-run state |
| Spectra | 1 | Global styles |

Not seeing your plugin? The core tools still cover posts on any custom post type, any plugin's custom fields through post meta, and any plugin's comments. Request an integration on the [WordPress.org support forum](https://wordpress.org/support/plugin/royal-mcp/). If you build that plugin, you can [add its tools to Royal MCP yourself](https://royalplugins.com/support/royal-mcp/add-your-plugin-tools/) or [partner with us](CONTRIBUTING.md#integrate-your-plugin).

## Connect

### Install

1. Install from [WordPress.org](https://wordpress.org/plugins/royal-mcp/) (recommended, updates through wp-admin) or upload the zip from the [latest GitHub release](https://github.com/royalplugins/royal-mcp/releases/latest).
2. Go to **Royal MCP → Connections → Connection settings** and copy the **MCP Server URL**. For clients that use an API key, generate one on the same screen.
3. Pick a client below.

Your MCP Server URL is `https://yoursite.com/wp-json/royal-mcp/v1/mcp`.

### Claude (claude.ai, Claude Desktop) - sign in with OAuth

1. **Plugins → Add → Add custom connector** (earlier versions of Claude: Settings → Connectors).
2. Paste your MCP Server URL.
3. Approve the sign-in screen on your site. No API key needed.

### ChatGPT

Add a custom connector with your MCP Server URL and follow the sign-in flow.

### Claude Desktop with an API key

```json
{
  "mcpServers": {
    "my-wordpress": {
      "command": "npx",
      "args": [
        "-y", "mcp-remote",
        "https://yoursite.com/wp-json/royal-mcp/v1/mcp",
        "--header", "Authorization:${AUTH_HEADER}"
      ],
      "env": {
        "AUTH_HEADER": "Bearer <your-api-key>"
      }
    }
  }
}
```

Config file: `~/Library/Application Support/Claude/claude_desktop_config.json` (macOS) or `%APPDATA%\Claude\claude_desktop_config.json` (Windows).

### Cursor, VS Code, Claude Code and other MCP clients

Add an HTTP MCP server with your MCP Server URL and an `Authorization` header set to `Bearer <your-api-key>`, or use OAuth where the client supports it.

### Raw HTTP

```bash
# 1. Start a session. -i prints the headers so you can copy Mcp-Session-Id.
curl -i -X POST https://yoursite.com/wp-json/royal-mcp/v1/mcp \
  -H "Authorization: Bearer <your-api-key>" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{
    "jsonrpc": "2.0",
    "method": "initialize",
    "id": 1,
    "params": {
      "protocolVersion": "2025-11-25",
      "capabilities": {},
      "clientInfo": {"name": "my-app", "version": "1.0"}
    }
  }'

# 2. List the tools, using the session id from the response headers.
curl -X POST https://yoursite.com/wp-json/royal-mcp/v1/mcp \
  -H "Authorization: Bearer <your-api-key>" \
  -H "Mcp-Session-Id: <session_id>" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc": "2.0", "method": "tools/list", "id": 2}'
```

The older `X-Royal-MCP-API-Key` header no longer signs in. Send the key as `Authorization: Bearer` instead.

## Security model

| Layer | What it does |
|---|---|
| **Sign-in** | OAuth, an API key or a WordPress Application Password is required for every session. Application Passwords sign in through the WordPress Abilities API and the MCP Adapter. |
| **API key** | 32 hex characters from a cryptographically secure generator, stored only as a SHA-256 hash and compared in constant time. Sent as `Authorization: Bearer`. Rotate it from wp-admin or with `wp royal-mcp rotate-api-key`. |
| **OAuth 2.1** | Dynamic Client Registration (RFC 7591), authorization server metadata (RFC 8414), PKCE S256 required, refresh tokens. No implicit grant, no client-credentials grant. |
| **Capability checks** | Every tool checks the WordPress capability it needs, for example `edit_posts` to create or update content, `edit_post` for a specific post and `manage_options` for site settings. |
| **Rate limiting** | Per IP, per minute: 60 requests without credentials, 300 with. Calls through the WordPress Abilities API and other MCP servers: 300 per minute per user. |
| **Sessions** | Cryptographically random session IDs with a sliding 24-hour lifetime. |
| **Activity log** | One row per tool call: tool name, the user and AI client that made it, argument keys, IP, user agent, errors. Argument values are never stored. |
| **Connected Clients** | See every signed-in AI app, set its access level, and revoke one or all. Application Password sign-ins are listed too, with Block, Allow again and Delete. A one-click reset clears OAuth clients and tokens without touching your API key or settings. |
| **Browser agents** | Browser-based AI agents use the visitor's existing WordPress login through a WebMCP bridge. The path can be switched off, and any tool that changes the site can be switched off for browser-agent connections. |
| **Discovery** | `.well-known/oauth-authorization-server` and `.well-known/oauth-protected-resource` at the site root (RFC 8414, RFC 9728). |

Found a security issue? Report it privately through [royalplugins.com/contact](https://royalplugins.com/contact/), not in a public issue.

## Royal MCP Pro

**Royal MCP gives one site owner a safe AI connection. [Royal MCP Pro](https://royalplugins.com/royal-mcp-pro/) is for running AI across real client work:** 690+ tools, bulk operations across many pages and products, deeper Elementor, Divi, WooCommerce and ACF authoring, cross-plugin workflows that run a whole job in one call, and a full audit trail.

Pro is one plugin that includes everything in Royal MCP; tools new in Royal MCP 2.0 come to Pro in its next update. When Pro is active, you run Pro on its own.

| | Royal MCP (free) | Royal MCP Pro |
|---|:---:|:---:|
| **Tools** | 455 | **560+** |
| Connect Claude, ChatGPT, Cursor and any MCP app (OAuth, API key or Application Password) | ✅ | ✅ |
| Read-only and drafts-only modes, per-connection access levels | ✅ | ✅ |
| Recent Changes and 72-hour undo on destructive writes | ✅ | ✅ Pro tools too |
| Activity log of every tool call | ✅ | ✅ |
| Launch check, publish and launch, SEO launch pass, monthly maintenance report, theme asset move | ✅ | ✅ |
| Site-wide SEO audit; SEO meta read and write per post | ✅ | ✅ |
| **Universal audit log** with filters, per-row undo, CSV export and 90-day retention | — | ✅ |
| **Custom Endpoint Profiles**: choose which tools each AI connection can call | — | ✅ |
| **Bulk site work**: find and replace across posts with a two-step commit, comment moderation, widgets and menus | — | ✅ +5 tools |
| **Site admin**: create, delete and change users, login links, WordPress core and translation updates, WP-CLI commands, database clean-up | — | ✅ +9 tools |
| **Elementor**: clone, edit text and images, add widgets, apply templates | ✅ 15 tools | ✅ |
| **Elementor Pro depth**: widget, container and section CRUD by ID, Theme Builder and display conditions, bulk widget settings, global variables and classes | — | ✅ +16 tools |
| **WooCommerce**: products, variations, attributes, coupons, orders, customers, stats | ✅ 29 tools | ✅ |
| **WooCommerce bulk**: prices, stock, categories, order status, deletion with confirmation, grouped products, bulk coupons | — | ✅ +12 tools |
| **WooCommerce Subscriptions**: list, pause, resume and cancel, next payment date | — | ✅ +5 tools |
| **Divi**: outline, validation, find and replace, clone, image swap | ✅ 9 tools | ✅ |
| **Divi Pro**: library create, update and delete, Divi 4 to Divi 5 migrator, global preset bulk-apply | — | ✅ +7 tools |
| **ACF**: field values, field groups and fields, JSON import and export, post types | ✅ 17 tools | ✅ |
| **ACF options pages and blocks** | — | ✅ +2 tools |
| **SEO bulk meta writers** for Yoast, Rank Math, AIOSEO, SEOPress, SiteSEO, SureRank and SEObolt | — | ✅ +7 tools |
| **Code snippets**: create, edit and activate (Code Snippets, WPCode, Code Engine); Free reads them and can deactivate a broken one | — | ✅ +12 tools |
| **FormForge**: forms, entries, analytics, duplicate, create from a template | ✅ 6 tools | ✅ |
| **FormForge bulk**: delete, export, resend notifications | — | ✅ +3 tools |
| **Royal Affiliate Pro**: affiliates, referrals, campaigns, payouts, creatives; referral status, campaigns and challenges | ✅ 17 tools | ✅ |
| **Royal Affiliate bulk**: approvals, payouts, coupons, commission rates, creatives, broadcasts, store credit, monthly reports | — | ✅ +10 tools |
| **Redirection** rule sets and bulk import; **GuardPress** hardening, allowlist, blocks and quarantine; **SiteVault** restore, schedules and storage | — | ✅ +13 tools |
| **ForgeCache**: warm from the sitemap, purge many URLs, CDN purge, URL exclusions | — | ✅ +5 tools |
| **MailPoet**: newsletter from a post, resend to non-openers, campaign report, bulk import, list updates, automations | — | ✅ +6 tools |
| **Image optimisation**: start a bulk run and follow its progress | — | ✅ +2 tools |
| **SEO checks**: sitemap inclusion, duplicate titles, title templates | — | ✅ +3 tools |
| **Pro utilities**: call a site REST route, fetch a page as text, publish and promote, AI permissions, diagnostics, notifications, licence status, undo | — | ✅ +9 tools |
| Sites | Unlimited | 1, 5 or 100 |
| Updates | WordPress.org | Direct from Royal Plugins |
| Support | WordPress.org forum and GitHub Issues | Email support |
| Price | Free forever | From $99/year · [30-day money-back guarantee](https://royalplugins.com/refund/) |

**[See Royal MCP Pro →](https://royalplugins.com/royal-mcp-pro/)** · [Pricing](https://royalplugins.com/royal-mcp-pro/pricing/) · [Full Free vs Pro comparison](https://royalplugins.com/royal-mcp-pro/free-vs-pro/)

## Scope

What Royal MCP deliberately does not do:

- **No core file changes.** It never writes to `wp-content/themes`, `wp-includes` or `wp-admin`.
- **No plugin installs or upgrades.** It can list plugins, not install, activate or update them.
- **No raw SQL.** Every query goes through WordPress APIs and prepared statements.
- **No Elementor Theme Builder templates in the free plugin.** Theme Builder work is in Royal MCP Pro.
- **No Beaver Builder or Bricks layout JSON writes.** Their standard post content is readable and writable; builder-specific layout data is left alone unless a dedicated tool covers it.

## More from Royal Plugins

Royal MCP works with the rest of the Royal Plugins family. Each one adds its own tools to Royal MCP when it's active.

| Plugin | What it does |
|---|---|
| [Royal MCP Pro](https://royalplugins.com/royal-mcp-pro/) | 690+ tools for agencies: bulk operations, deep builder and store authoring, audit log |
| [GuardPress](https://royalplugins.com/guardpress/) | Security: firewall, malware scanner, 2FA, login protection, activity log |
| [SiteVault](https://royalplugins.com/sitevault/) | Automated backups, staging, encryption, migration ([free version](https://wordpress.org/plugins/sitevault-backup-restore-migration/)) |
| [ForgeCache](https://royalplugins.com/forgecache/) | Page caching, CSS and JS optimization, lazy loading, CDN, Core Web Vitals |
| [SEObolt](https://royalplugins.com/seobolt/) | SEO audit, rank tracking, schema, redirects, image SEO |
| [FormForge](https://royalplugins.com/formforge/) | Form builder with conditional logic, payments, quizzes and PDF export |
| [Royal Affiliates](https://royalplugins.com/royal-affiliates/) | Run your own affiliate program on WooCommerce |
| [Royal Links](https://royalplugins.com/royal-links/) | Branded links with geo-targeting, A/B tests and click analytics ([free version](https://wordpress.org/plugins/royal-links/)) |
| [Royal AI Firewall](https://royalplugins.com/royal-ai-firewall/) | Free: see and control the AI bots that visit your site |
| [Royal SMTP](https://royalplugins.com/royal-smtp/) | Free: reliable email delivery over SMTP |
| [Royal Access](https://royalplugins.com/royal-access/) | Free: role and permission management |

### Earn with Royal Plugins

Recommend Royal MCP Pro and the rest of the family to your audience and earn **30% on every first-year sale and 15% on every renewal**, with a 60-day cookie and monthly payouts.

**[Join the Royal Plugins affiliate program →](https://royalplugins.com/affiliates/)**

## Further reading

- **[Connect Claude to WordPress in 5 Minutes](https://royalplugins.com/blog/connect-claude-to-wordpress-in-5-minutes/)** - the quickest way to get connected, with a video and step-by-step setup.
- **[Editing Elementor with Claude: 4 Workflows That Work](https://royalplugins.com/blog/editing-elementor-with-claude-four-workflows/)** - the four ways to edit Elementor pages with AI and when to use each, with prompts, examples and a video demo.
- **[Translate WordPress with Claude + DeepL MCP](https://royalplugins.com/blog/translate-wordpress-with-claude-and-deepl-mcp/)** - Royal MCP and another MCP server working together on a real job.
- **[WordPress's MCP Era: Distribution and Runtime Servers Now Coexist](https://royalplugins.com/blog/wordpress-mcp-era/)** - why several MCP tools on one site work better together.
- **[Claude Skills for WordPress](https://royalplugins.com/blog/claude-skills-for-wordpress/)** - turn the prompts you repeat into reusable workflows.

## License

GPLv2 or later. See [LICENSE](LICENSE) or the [GNU site](https://www.gnu.org/licenses/gpl-2.0.html).

Royal MCP is provided as-is. API keys protect your endpoint; guard them like any other credential. You are responsible for the content, commands and actions any AI platform is allowed to perform on your WordPress site.

---

<p align="center">
  <strong>Built by <a href="https://royalplugins.com">Royal Plugins</a></strong><br/>
  Lightweight, security-first WordPress plugins.<br/>
  © 2026 Royal Plugins.
</p>
