=== Royal MCP – Secure AI Connector for Claude, ChatGPT & any LLM via MCP ===
Contributors: royalpluginsteam
Donate link: https://www.royalplugins.com
Tags: mcp, ai, claude, chatgpt, elementor
Requires at least: 5.8
Tested up to: 7.2
Stable tag: 2.0.10
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Preview-On-WordPress-Playground: yes

Connect Claude, ChatGPT or any AI app to WordPress. Drafts only mode, access levels per app and a 72-hour undo. 530+ tools, self-hosted.

== Description ==

**Let Claude, ChatGPT or any AI Agent work on your WordPress site, while you decide what it may touch. Free and 100% self-hosted. 530+ MCP tools.**

[Royal MCP](https://royalplugins.com/royal-mcp/) is a free WordPress MCP plugin. It turns your site into an MCP server, so the AI app you already use can write and edit posts, update products, fill in SEO fields and edit Elementor or Divi pages when you ask it to. You choose how far each app can go, you can see what it changed, and tracked changes can be undone for 72 hours.

Royal MCP has 530+ MCP tools: 148 for WordPress and 417 across 81 plugins, including WooCommerce, Advanced Custom Fields, Yoast SEO, Rank Math, Wordfence and WPForms. Your AI only sees the tools for plugins you run, the full list is further down this page.

= You stay in control =

* **Start in Drafts only** - the AI can write and edit drafts, while publishing, live pages and site settings are refused until you allow them.
* **Set access for each app** - apps sign in with OAuth 2.1. Give each one Full, Read-only or Drafts only access, and make new apps wait for your approval before they can connect.
* **See what changed** - Recent Changes lists each AI edit with the value before and after, and the Activity Log records every tool call.
* **Undo it** - tracked changes to content, settings, menus, WooCommerce, Elementor and Divi can be reversed for 72 hours, and undo will not write over edits made after the AI's change unless you tell it to.
* **Risky tools start off** - affiliate payouts, mail sends and bulk store changes stay off on new sites until you switch them on under Royal MCP → Safety → What AI clients may do.
* **No middleman** - no relay server, no account, no telemetry and no license check. Your AI app talks to your site directly.

= Dashboard, site context and Connection Doctor =

* **Dashboard** - your MCP address with connect steps, what is connected, what AI apps changed lately and what your site needs next.
* **Context and Skills** - tell every AI app what your site is for and what to leave alone, and switch on playbooks for Elementor, Divi, WooCommerce or SiteVault.
* **Connection Doctor** - follows the sign-in path an AI app takes, checks your host's speed, security plugins and security keys, names any plugin that answers in place of Royal MCP and tells you how to fix it.

= What you can ask for =

* "What does my site need?"
* "Turn these notes into a blog post and save it as a draft for me to review."
* "Which of my products have no description? Write one for each."
* "Put every product in the Hoodies category on sale at 20% off and list the old prices."
* "Find the posts that are missing a meta description and fill them in."
* "Change the phone number on every Elementor page that shows the old one."
* "Why did the site throw a PHP error this morning?"
* "Show me what you changed today, then undo the last one."

= Connect Claude to WordPress =

1. Install Royal MCP and turn it on under Royal MCP → Connections → Connection settings.
2. Copy the MCP Server URL from that screen.
3. In Claude, open Plugins → Add → Add custom connector, paste the URL and click Connect.
4. Sign in to your site when asked and approve the connection.

Works with Claude on the web, Claude Desktop and Claude Code. Setup takes a few minutes.

https://youtu.be/pf-mdRnXezM

**Edit Elementor with Claude**

https://youtu.be/HsEIoDz9WmY

**Step-by-step guide:** [Connect Claude to WordPress](https://royalplugins.com/support/royal-mcp/connecting-to-claude/)

= Connect ChatGPT to WordPress =

1. Install Royal MCP and turn it on under Royal MCP → Connections → Connection settings.
2. Copy the MCP Server URL from that screen.
3. In ChatGPT, add Royal MCP as a custom app (Developer Mode) and paste the URL.
4. Sign in to your site when asked and approve the connection.

https://youtu.be/iTZU8h3Tx-s

**Step-by-step guide:** [Connect ChatGPT to WordPress](https://royalplugins.com/support/royal-mcp/connecting-to-chatgpt/)

= Plugins with dedicated MCP tools =

81 plugins have their own tools. Each one is listed below with what your AI can do in it.

**Not seeing yours?** The core tools still cover most work: posts on any custom post type, custom fields (ACF included, even without its own tools), menus, options and comments. The shared SEO tools also work with Rank Math, AIOSEO, SEOPress, SiteSEO, SureRank and SEObolt. Ask for a new integration on the [support forum](https://wordpress.org/support/plugin/royal-mcp/).

= Use it from any AI app =

<!-- compliance: technical-context -->
Connect once, then work on your site from whichever AI app you prefer, and switch apps without redoing the connection:

* **Chat apps** - Claude (web, desktop and Claude Code) and ChatGPT, signing in with OAuth.
* **Code editors and terminals** - Cursor, VS Code, Codex, Gemini CLI and other MCP-capable editors, with OAuth, an API key or a local WP-CLI connection.
* **Local models** - LM Studio and other local MCP clients, so prompts and site data can stay on your own machine.
* **Scripts and agent frameworks** - any MCP-compatible framework, or plain HTTP with `Authorization: Bearer <key>`.

= Built on the WordPress Abilities API =

* **Every tool is a WordPress ability** - on WordPress 6.9 and later, so the WordPress MCP Adapter and other ability-aware apps can use them with the same permission checks.
* **Other plugins' abilities, on your terms** - turn on a plugin's abilities, or single ones, under Royal MCP → Plugin Abilities and your AI can call them through Royal MCP. They follow your read-only, drafts-only and access-level settings, and stay off until you turn them on.

= Built to work alongside other MCP tools =

Royal MCP runs next to the MCP tools other plugins ship and never switches them off.

* **Elementor MCP** - your AI uses Elementor's builder for new layouts and Royal MCP's tools to edit the pages you already have.
* **WooCommerce and the WordPress MCP Adapter** - their abilities keep working, and Royal MCP adds coupons, variations, attributes, customers and store stats.
* **Conflict check** - the Dashboard warns you when another MCP plugin is active (AI Engine, Easy MCP AI, miniOrange Secure MCP Server and others), because an AI app may connect to it instead.

= See what AI agents do to your site =

The free [Royal AI Firewall](https://wordpress.org/plugins/royal-ai-firewall/) companion shows every AI agent hitting your site at the HTTP layer (training crawlers, retrieval bots, AI search engines), not just the ones connected through Royal MCP.

= 148 Core Tools + 417 Integration Tools =

**WordPress Core (148 tools):**

* Site suggestions - ask what your site needs and get counted jobs, such as pages without a search description or images without alt text
* Posts - create, read, update, delete, search, count, clone as a draft, sort by publish or last-modified date and find posts edited since a given date (any registered public post type, featured images supported)
* Pages - full CRUD with parent page support
* Blocks - read a post's block tree; insert, replace, move and delete blocks; replace text and change attributes; check markup before writing. Works with core and plugin blocks, and every write has a revision and an undo token
* Patterns and Site Editor - list, read, create and update synced patterns; read global styles and block templates
* Post Types - discover all registered public post types on the site
* Post Revisions - list revision history and roll a post back to any prior version
* Media - browse; upload any file type the site allows from a URL, base64 or a file handed over by ChatGPT; convert, resize and compress images; reuse files already in the library instead of uploading twice; edit alt text, caption, title and description; set a featured image; delete
* Comments - create, read, delete; full moderation suite (list pending, approve, mark spam, trash)
* Users - display names and roles (emails and usernames are not exposed)
* Categories, Tags & Custom Taxonomies - full CRUD, read a single term, assign, count, discover registered taxonomies
* Term Meta - read/update/delete
* Menus - create menus, list, read a single menu item, and full CRUD + reorder on menu items
* Publish and Promote - publish a draft and insert into a menu in one call
* Preview Links - generate a shareable draft-preview URL without a WP login
* Post Meta - read/update/delete custom fields (works with ACF, MetaBox, JetEngine, Pods, CPT UI)
* SEO Meta - read/write Yoast, Rank Math, AIOSEO, or SEObolt title/description/focus keyword/robots/OG (auto-detects active plugin)
* SEO Audit - fetch a post's rendered HTML and report title, meta description, canonical, viewport, OG, Twitter Card
* Widgets - list, list sidebars, read a single widget, update content (writes gated by theme-appearance admin toggle)
* Find and Replace - literal replace with dry-run preview
* Undo and Recent Changes - reverse a tracked change within 72 hours via mcp_undo_last_operation; list recent changes and see each one's value before, the value written and the value now, in the tools and in WP Admin
* Site Info + Site Status - name, WP/PHP versions, active theme + plugins, cron activity
* Error Log + Cron Schedule - read recent PHP errors, a record of PHP fatal errors kept by Royal MCP (credentials hidden), and scheduled WP cron events
* Connection Health - MCP session diagnostic
* Plugins & Themes - list installed with active status; install from WordPress.org, activate, deactivate, update, delete, switch theme and set auto-updates, with a check that the site still loads afterwards (refused in Read-only and Drafts only)
* Launch and Maintenance - publish and launch a page, check a site before launch, an SEO pass before launch, a monthly maintenance report, move theme assets to a new theme
* Page Checks - validate a page's schema markup; purge one URL from the cache and check what is served; audit SEO fields across many posts
* Skills - give the AI the site owner's chosen playbook for Elementor, Divi, WooCommerce or SiteVault work, one part at a time
* Theme Appearance - get theme, read one or all theme mods, write theme mods (gated), read/write Custom CSS; read and change colours and fonts in Astra, GeneratePress, Kadence and Blocksy, with undo
* Search + Permalink Structure - full-text content search; read/write permalinks (gated)
* Options - read allowlisted core options, read plugin settings (sensitive keys redacted), write to allowlisted options when enabled

= Third-Party Plugin Integrations (auto-detected) =

When one of these plugins is active, its tools register automatically. Every tool is listed on the [Royal MCP page](https://royalplugins.com/royal-mcp/#integrations).

* **WooCommerce** - products, variations, attributes, coupons, orders, customers and store stats
* **Elementor** - page outlines, text and image swaps, widgets, cloning and templates, with undo
* **Divi** - outlines, layout checks, find and replace, cloning, image swaps and library layouts, with undo
* **BeBuilder (BeTheme)** - page outlines, text and image swaps and page copies as drafts, with undo
* **Spectra** - read the global styles
* **The Events Calendar** - find events, venues and organizers; create events as drafts and change them, with undo
* **Advanced Custom Fields** - field groups and fields, reads and writes that respect each field type, with undo
* **JetEngine** - post types, meta fields, content types and relations; change field values with undo
* **Yoast SEO** and **Rank Math** - SEO fields, schema, internal links, redirects, SEO scores and the 404 log
* **WPForms**, **Contact Form 7**, **Ninja Forms**, **Fluent Forms**, **Forminator**, **Contact Form 7 Database Addon (CFDB7)**, **MetForm**, **SureForms** and **Formidable Forms** - forms and entries, personal details hidden by default
* **MailPoet** - lists, subscribers, drafts, stats and scheduled sends confirmed with the exact recipient count
* **Mailchimp for WP** - audiences, forms and which audiences a form adds people to, with undo
* **WP Mail SMTP** and **FluentSMTP** - mailer status, last error and a test email
* **Easy WP SMTP**, **GoSMTP** and **Post SMTP** - mailer status, last error, a test email and Post SMTP's email log
* **Wordfence** and **Solid Security** - security status, scan results, blocked IPs, block an IP
* **Limit Login Attempts Reloaded**, **Loginizer** and **All-In-One Security** - login protection status, lockouts and failed logins, unlock or block an address
* **SiteGround Security**, **Sucuri Security** and **SiteGuard** - security status, lockouts, blocked addresses and login history
* **Simple History** and **WP Activity Log** - read the activity log, single events and summaries
* **Disable Comments** - where comments are switched off and the plugin settings; switch comments off everywhere, on chosen post types or back on, with dry run and undo
* **Really Simple Security** - SSL, hardening and vulnerability status
* **Akismet** - spam status, check pending comments, spam stats
* **Antispam Bee** - which spam checks are on, spam caught by reason
* **Jetpack** - site stats and modules
* **UpdraftPlus** - list, check and start backups, read the schedule
* **Duplicator** - migration packages and installer links
* **All-in-One WP Migration**, **WPvivid**, **BackWPup**, **Backuply** and **Jetpack VaultPress Backup** - when the last backup ran and whether it finished
* **W3 Total Cache**, **LiteSpeed Cache** and **WP-Optimize** - cache status and purges
* **WP Rocket**, **WP Fastest Cache**, **WP Super Cache**, **SpeedyCache**, **SiteGround Speed Optimizer**, **Autoptimize**, **Redis Object Cache** and **Breeze** - cache status, clear everything or one page, WP Rocket preload
* **Smush**, **EWWW Image Optimizer**, **Imagify** and **ShortPixel** - image optimisation status
* **MonsterInsights** - traffic overview, top pages, sources and search queries
* **WP Statistics** - visitors and views, top pages, traffic sources and visitors online now, as totals only
* **Redirection** - list, create, update and export redirects
* **301 Redirects** (WebFactory) - list, create and update redirects, list addresses that were not found
* **Relevanssi** - search, index status, reindexing, synonyms and stopwords
* **TablePress** - read, create, edit, copy and export tables
* **Code Snippets** and **WPCode** - read snippets with credentials hidden; switch off a Code Snippets snippet that breaks the site
* **Complianz** - consent status, cookies, banner texts and legal documents, with undo
* **CookieYes** and **Cookie Notice & Compliance** - consent status, banner texts, cookies and categories; change banner texts and cookie descriptions, with dry run and undo
* **Custom Post Type UI** - list post types and taxonomies, register new ones (live at once) and change their labels, with dry run and undo
* **BuddyPress** - members, groups and the activity feed

= Royal Plugins Integrations (auto-detected) =

* **GuardPress**
* **SiteVault**
* **Royal AI Firewall**
* **ForgeCache**
* **Royal Affiliate Pro**
* **FormForge**
* **Royal Links**
* **Royal Ledger**
* **SEObolt**

= MCP Spec Compliance =

Royal MCP implements the [MCP Streamable HTTP transport](https://modelcontextprotocol.io/specification/) for every published spec revision, from 2024-11-05 to 2026-07-28, negotiated per client. It also supports the W3C WebMCP standard and publishes Agent Readiness signals.

== External Services ==

Royal MCP sends no telemetry and makes no license check or update ping. The MCP protocol is inbound: your AI client authenticates and calls your site, and any data the AI sees is sent under whatever terms you've agreed to with that AI provider.

Your site contacts another server only when a tool call asks for it:

* **IndexNow** - when a launch or SEO tool is called with the IndexNow option switched on, the site sends the page address, the site's host name and the site's IndexNow key to api.indexnow.org, which passes it to the search engines that take part. Nothing is sent unless that option is used. [IndexNow terms](https://www.indexnow.org/terms)
* **Files your AI hands over** - `wp_upload_media_from_url` downloads the file at the address it is given, and `wp_upload_media` downloads a file the AI app attached from the short-lived link the app supplies.
* **AI app sign-in** - when an AI app signs in with a client metadata address, the site reads that app's published metadata document from the address the app gives.
* **WordPress.org** - plugin and theme installs and updates go through WordPress itself, which downloads them from WordPress.org.

== Installation ==

1. In WordPress, go to Plugins → Add New, search for Royal MCP and click Install Now (or upload the `royal-mcp` folder to `/wp-content/plugins/`)
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to Royal MCP → Connections → Connection settings (AI access is on from the start; Royal MCP → Safety has Pause all AI access)
4. Copy the MCP Server URL from the same page
5. Add that URL in your AI client. Claude and ChatGPT sign in with OAuth, so there is no key to copy; Claude Code and Codex have copy-ready commands on the settings page; clients without OAuth use the WordPress API Key shown there
6. New to MCP? Follow the step-by-step connection walkthrough (with videos) at [royalplugins.com/support/royal-mcp/connecting-to-claude/](https://royalplugins.com/support/royal-mcp/connecting-to-claude/)

Full setup guides for each AI client are available at [royalplugins.com/support/royal-mcp/](https://royalplugins.com/support/royal-mcp/).

Other ways to connect: on a site with WP-CLI, `wp royal-mcp setup` checks the connection and prints ready-to-paste settings for Claude Desktop, Claude Code and Cursor, and `wp royal-mcp serve --user=<login>` runs Royal MCP as a local STDIO server for clients on the same machine.

== Frequently Asked Questions ==

= What is MCP and why does my WordPress site need it? =

Model Context Protocol (MCP) is an open standard created by Anthropic that lets AI assistants interact with external data sources. Without MCP, AI tools like Claude or ChatGPT can only work with content you copy and paste into them. With Royal MCP installed, these AI platforms can directly read your WordPress posts, create new content, manage your WooCommerce products, check your security status, and trigger backups — all through a structured, authenticated protocol.

= How is Royal MCP different from other WordPress MCP plugins? =

Security. Many MCP servers have no authentication at all. Royal MCP requires sign-in (OAuth, an API key or an Application Password) for every session, rate-limits requests to prevent abuse, logs every interaction for audit purposes, and filters sensitive data (emails, PHP version, admin credentials) from responses. We built this plugin with the same security standards we apply to GuardPress, our WordPress security plugin used on thousands of sites.

= Does Royal MCP duplicate what WordPress core now does? =

No. WordPress 6.9 added the Abilities API (a primitive for registering AI-callable functions), and the `wordpress/mcp-adapter` package bridges abilities to the MCP protocol. Royal MCP is a full MCP server with the security layer, connector flows, and plugin integrations the bare primitive does not include: enforced API key auth, OAuth 2.1 for Claude Desktop, per-IP rate limiting, audit logging, sensitive-data redaction, 148 ready-to-use WordPress core tools, and 417 integration tools for WooCommerce, GuardPress, Royal AI Firewall, SiteVault, ForgeCache, Royal Ledger, Royal Links, Elementor, Divi, ACF, Yoast SEO, UpdraftPlus, WPForms, Ninja Forms, Fluent Forms, Redirection, Solid Security, Wordfence, Contact Form 7, MailPoet, Mailchimp for WP, FluentSMTP, JetEngine, Relevanssi, MonsterInsights, W3 Total Cache, LiteSpeed Cache, WP Rocket, WP Fastest Cache, SiteGround Speed Optimizer, Autoptimize, Redis Object Cache, Breeze, Duplicator, BuddyPress, TablePress, Code Snippets, WPCode, Complianz, CookieYes, Cookie Notice, Custom Post Type UI, SiteGround Security, Sucuri Security, SiteGuard, Contact Form 7 Database Addon, MetForm, SureForms, Simple History, WP Activity Log, Disable Comments, WP Statistics, Easy WP SMTP, GoSMTP, and Post SMTP.

= Does Royal MCP work with WooCommerce? =

Yes. When WooCommerce is active, Royal MCP automatically adds 29 MCP tools spanning product management (simple and variable, including variation CRUD and global attribute management), full coupon management (list/get/create/update/delete + bulk trash purge), order management (view, create, update, add notes, update status), customer data, and store statistics. No additional configuration is needed — the tools appear automatically in the MCP tools list.

= Can AI assistants configure my plugins for me? =

Yes, with safety controls. Royal MCP exposes two tools for plugin configuration:

* `wp_get_plugin_settings` lets AI read any plugin's stored settings by slug. Sensitive values (API keys, secrets, tokens, passwords, license keys, OAuth credentials) are automatically replaced with `[REDACTED]` before they leave your server, including values stored as JSON or encoded text, so AI assistants can understand a plugin's configuration without ever seeing stored credentials.

* `wp_update_option` lets AI write to WordPress options, but only after passing three security gates:
    1. The site admin must enable the "Allow AI to write WordPress options" toggle on the Royal MCP settings page (off by default)
    2. The option name must be in a runtime allowlist. The default allowlist is intentionally tiny — `blogname`, `blogdescription`, `posts_per_page`, `date_format`, `time_format`, `show_on_front`, `page_on_front`. Plugin authors opt their own settings in via the `royal_mcp_writable_options` filter.
    3. A hard denylist permanently blocks writes to sensitive option names (siteurl, home, license keys, secrets, salts, etc.) regardless of the allowlist or the toggle.

Plugin authors can opt in their settings with one line: `add_filter('royal_mcp_writable_options', fn($opts) => array_merge($opts, ['my_plugin_settings']));`

= How do I connect Claude Desktop to WordPress? =

Install Royal MCP, go to Royal MCP → Connections → Connection settings, and copy your API key and MCP server URL. In Claude Desktop, add a new MCP server configuration with the URL and send your API key as `Authorization: Bearer <key>` (the settings page shows the exact config). Full step-by-step guide at [royalplugins.com/support/royal-mcp/](https://royalplugins.com/support/royal-mcp/). If the connection fails, see the next FAQ.

= The connector won't connect — where do I start? =

About 90% of "can't connect" / "OAuth failed" / "tools missing" issues resolve in a basic 4-step pass before any host-specific fix is needed. In order: (1) update Royal MCP to the latest version (each release improves sign-in reliability), (2) run a conflict test — deactivate all other plugins, switch to a default theme like Twenty Twenty-Five, and purge every cache layer (any cache plugin, your host's server-level cache, Cloudflare/CDN, and browser cache), (3) wipe stale OAuth state — use the Reset OAuth State button in Royal MCP → Connections → Connection settings, or run the four `DELETE` SQL queries documented in our support article, (4) check Royal MCP → Activity → Activity Log for the most recent `oauth:` row, which records exactly which validation rule fired. Full walk-through with copy-pasteable commands at [royalplugins.com/support/royal-mcp/troubleshooting-start-here.html](https://royalplugins.com/support/royal-mcp/troubleshooting-start-here.html). Only proceed to host-specific fixes (Cloudflare AI Bots toggle, SiteGround `/.well-known/` static files, edge-cache exclusions) after the four basics are ruled out — most "advanced infrastructure" tickets we receive actually resolve in those four steps.

= I restored my WordPress database from backup and Claude can't reconnect. How do I fix this? =

When you restore from backup, the OAuth client credentials Claude was holding no longer match anything on the WordPress side, so Claude's connector ends up with a stale token that no Royal MCP installation will accept. The fix is one click: go to **Royal MCP → Connections → Connection settings** and click the **Reset OAuth State** button. This wipes all stale OAuth clients, issued access/refresh tokens, and pending authorization codes. Then in Claude, delete the existing connector entirely, wait 30 seconds, and re-add it from scratch — the full OAuth flow runs fresh against the cleaned-up state and the connection works. The plugin's settings, API key, and Activity Log are not affected by Reset OAuth State — only the OAuth handshake state.

= Claude says "Couldn't register with sign-in service" or "Session not found" — what's wrong? =

Both messages (plus "no tools available" in Claude.ai after connecting) usually mean one of Royal MCP's OAuth or sessions database tables is physically missing. Royal MCP checks for missing tables and recreates them by itself (it checks at most every 12 hours, and right away when an AI app registers), with no deactivate/reactivate required; to make it check at once, use the workaround below. Then delete the existing Royal MCP connector in Claude, wait 30 seconds, then re-add it fresh. If you can't update yet and need to recover immediately, the manual workaround is `wp option delete royal_mcp_db_version` followed by loading any wp-admin page. Full symptom diagnostic (phpMyAdmin / WP-CLI), the auto-heal explanation, and the manual recovery walkthrough are at [royalplugins.com/support/royal-mcp/oauth-tables-missing.html](https://royalplugins.com/support/royal-mcp/oauth-tables-missing.html).

= Where are Royal MCP's OAuth endpoints? =

AI clients sign in at Royal MCP's own address: the token, registration and revocation endpoints are REST routes under `/wp-json/royal-mcp/v1/oauth/`, and the sign-in page is `/authorize/royal-mcp`. The discovery documents (`/.well-known/oauth-protected-resource`, `/.well-known/oauth-authorization-server` and `/.well-known/openid-configuration`) are served at the site root and under the Royal MCP path, as the OAuth and MCP discovery specifications (RFC 8414 and RFC 9728) expect. The site-root endpoints (`/authorize`, `/token`, `/register`, `/revoke`) still answer, so clients connected earlier keep working; you can list them with `wp rewrite list | grep royal_mcp_oauth`. The `/wp-json/royal-mcp/v1/` namespace holds only the MCP endpoint (`/mcp`), discovery, OAuth and diagnostic routes; site content is reached through MCP tools, not separate REST routes.

= Is my content safe? =

Royal MCP is designed with defense in depth. Sign-in (OAuth, an API key or an Application Password) is required for all MCP sessions, and Application Password sign-ins can be blocked or deleted under Royal MCP → Connections → Connected Clients. Rate limiting prevents abuse (60 requests per minute per IP without credentials, 300 with; 300 per minute per user through the Abilities API and other MCP servers). Activity logging records every tool call. Sensitive data is filtered — user emails, usernames, admin email, PHP version, and credentials stored by any plugin (API keys, licence keys, tokens, passwords, webhook addresses) are hidden in every tool response, including values stored as JSON or encoded text. Comment creation respects your WordPress moderation settings. Post meta values are sanitized before storage. Option writes are disabled by default and gated by three independent checks (admin toggle, allowlist, hard denylist) when enabled. Every AI client has to sign in before it can do anything, and you can switch Royal MCP off at any time under Royal MCP → Connections → Connection settings.

= Can I undo what the AI does? =

Yes. Claude and ChatGPT ask you to approve or deny each destructive tool call by default, until you change that setting in the connector. Royal MCP also captures a reverse-state snapshot before every destructive write and hands back a 72-hour undo token. One mcp_undo_last_operation call reverses the change, whether Claude deleted a post, replaced text on an Elementor page, updated a WooCommerce product, or reordered menu items. New posts and pages start as drafts, so nothing the AI writes appears on your live site until you approve publishing. Every tool call also lands in an activity log you can review from wp-admin.

= Is there a preview/dry-run before writes? =

Yes. High-blast writes like site options, your permalink structure, redirects and search settings accept a dry-run flag, so the AI can preview the exact change (current value, proposed value, affected URLs) before committing. Pair that with the 72-hour undo token on tracked writes and you get preview, approve, commit, undo: a full safety loop for agents working on a live site.

= How does Royal MCP handle authorization? =

Royal MCP speaks full OAuth 2.1 with PKCE and Dynamic Client Registration (RFC 7591) for Claude Desktop, Claude Code, ChatGPT web, and every modern MCP client. Sessions expire, refresh automatically, and can be revoked globally with one button in wp-admin. Clients that don't speak OAuth get timing-safe API-key or Application Password auth, rate limits (300 requests per minute for signed-in clients, 60 per IP without credentials), and the same activity log for every tool call. Every credential (API key, OAuth token, session, audit-log entry) stays inside your own WordPress database with no hosted middleman, no license check, and no telemetry; local models work too, through any MCP-capable client such as LM Studio, if you want fully-local AI inference.

= Can AI agent scanners find my site (Agent Readiness)? =

Royal MCP publishes machine-readable MCP Server Card, Skills Index, and OAuth Protected Resource metadata at the standard well-known locations. Cloudflare's Agent Readiness scanner, Vercel's is-agentic, and Chrome Lighthouse's Agentic Browsing audit all recognize your site as agent-ready with zero configuration.

= Can I use local AI models instead of cloud services? =

Yes. A local model can use Royal MCP through any client on your machine that speaks MCP, such as LM Studio, or an Ollama model running inside an MCP-capable app. The model runs on your own hardware and the client calls your site's MCP Server URL, so nothing goes through a cloud AI provider.

= What happens if I uninstall Royal MCP? =

Deleting Royal MCP removes its scheduled events, temporary data and undo snapshots. Your settings, activity log and connected clients stay, so you can reinstall without losing them, unless you turn on "Delete all data when the plugin is deleted" in Settings first.

= Does Royal MCP work with Claude Code, VS Code, Cursor, Windsurf, or other AI IDEs? =

Yes. Any MCP-compliant client can connect to Royal MCP. Configure your IDE or client with the MCP server URL (`https://yoursite.com/wp-json/royal-mcp/v1/mcp`) and the API key, sent as `Authorization: Bearer <key>`. Claude Desktop additionally supports the native "Add Connector" OAuth 2.1 flow, which Royal MCP handles via Dynamic Client Registration (RFC 7591) — no manual API key management required on that path. The same OAuth flow works in any client that follows the MCP 2025-11-25 spec.

= Can I connect a local site without OAuth (STDIO)? =

Yes. With WP-CLI, `wp royal-mcp serve --user=<login>` runs Royal MCP as a local STDIO MCP server: the AI client starts the command itself, nothing listens on the network, and the client acts as the WordPress user you name. Every safety setting still applies, and calls are recorded in the Activity Log as a local WP-CLI connection. `wp royal-mcp setup` prints the exact client settings for your site.

= Does Royal MCP come with ready-made tasks? =

Yes. Royal MCP serves four task prompts that many clients show as slash commands: weekly site check, launch checklist, security review and content audit. Each tells the AI which tools to call and what to report, and asks it to only read.

= Does Royal MCP work with custom fields, ACF, MetaBox, JetEngine, Pods, or CPT UI? =

Yes. Royal MCP exposes WordPress's standard `wp_get_post_meta`, `wp_update_post_meta`, and `wp_delete_post_meta` tools, which read and write any custom field — including Advanced Custom Fields (ACF), MetaBox, JetEngine, Pods, CPT UI, and Custom Field Suite. AI agents can populate ACF fields, set repeater rows, update flexible content blocks, and read computed fields just like a human editor working in the WordPress admin.

= Will Royal MCP slow down my WordPress site? =

No. The MCP endpoint is a REST route that runs only when an authenticated AI client makes a request — it does not run on visitor-facing pages, frontend templates, or admin screens (except its own settings page). The activity log uses a single indexed database table and writes asynchronously after the response is sent. Rate limiting (300 requests per minute for signed-in clients, 60 per IP without credentials) prevents accidental overload.

= Does Royal MCP work on WordPress multisite networks? =

Yes, on a per-site basis. Each site in a multisite network has its own API key, its own activity log, and its own settings. AI clients connect to a specific site's MCP endpoint — Royal MCP does not bridge requests between sites in the network.

= Can I limit which posts, pages, or post types AI can access? =

Yes. The `wp_get_posts` and `wp_create_post` tools accept a `post_type` parameter and validate it against registered public post types, so private or internal post types are not exposed. Developers can remove specific tools entirely with the `royal_mcp_tools` filter, or scope the option-write allowlist with `royal_mcp_writable_options`, and Settings > Advanced lets you switch off any tool that changes the site for browser-agent connections. WordPress's standard capability checks also apply to every tool call.

= Does Royal MCP work with WPML, Polylang, or TranslatePress for multilingual content? =

<!-- compliance: technical-context -->
Yes. Translated posts appear as separate WordPress posts (each with its own ID and language meta) and are readable or writable via the standard `wp_get_posts`, `wp_create_post`, and `wp_update_post` tools. AI agents can list posts in a specific language by filtering on the language meta key, or translate a post and write the corresponding translation by ID.

= How do I monitor what AI is doing on my site? =

Every authenticated MCP request is logged to the Royal MCP activity log with timestamp, tool name, the user and AI client that made it, parameters (sensitive values redacted), and response status. Open any row for the full request and response, and for tracked changes see the value before, the value written and the value now, with undo.

== Screenshots ==

1. Dashboard: your MCP address with connect steps, connection status, Connection Doctor and agent readiness
2. Site context: tell every AI client what your site is for and what to leave alone
3. Safety: Read-only and Drafts only modes, who can connect AI clients and extra write permissions
4. Skills: playbooks for Elementor, WooCommerce, SiteVault and Divi that AI clients read before that work
5. Connection settings: MCP server URL, client approval and API key
6. Recent Changes: each AI edit grouped by connection, with undo
7. Activity Log: every tool call, with an export before clearing and a 24-hour restore
8. Help: where every screen and setting lives
9. Claude Desktop MCP connector setup
10. Claude: Plugins, then Add, then Add custom connector
11. Claude: paste the MCP server URL and keep the detected sign-in settings
12. Dry-run preview of a WordPress option write before it is saved
13. Adding a custom Royal MCP connector in Claude Desktop
14. Claude authorization screen
15. Royal MCP tool list in Claude after connection
16. Adding Royal MCP in ChatGPT's connector settings
17. ChatGPT asking to connect to your WordPress site, with what it will be allowed to do
18. Royal MCP tool list in ChatGPT after connection

== Changelog ==

= 2.0.10 =
* New: BeBuilder tools read a page's layout, replace text and replace images, with undo.
* New: A setting turns off sign-in by web address for AI apps.
* New: AI apps can send their client secret in the request header.
* Enhancement: Sign-in is checked before an AI app's details are looked up.
* Enhancement: Redirection tools refuse redirects over the site's connection addresses and catch more loops.
* Enhancement: Royal Affiliate Pro campaign tools accept fixed-amount commissions and follow the plugin's own limits.
* Enhancement: Order tools say which fields were changed before saving.
* Enhancement: Very large values are refused quickly with a clear message.
* Enhancement: The What's New window fits smaller screens.
* Fix: Undo of very large page layouts no longer asks for confirmation.

= 2.0.9 =
* New: Ask your AI what your site needs and it answers with jobs it counted, and the top three show on the Dashboard with a sentence to copy into your chat.
* New: The Events Calendar tools find events, create them as drafts and change them, with undo.
* New: Formidable Forms tools read forms and entries with personal details hidden, and change a form's name, description or status with undo.
* New: 301 Redirects tools list, create and change redirects with undo, and list the addresses visitors could not find.
* New: SEO titles, descriptions, social cards and noindex can be read and changed in SiteSEO and SureRank.
* Enhancement: Royal MCP loads about half as much of its own code on the pages your visitors see, and replies to AI apps are smaller.
* Fix: Custom fields, BeBuilder page layouts included, keep characters such as > and & as they were sent.
* Fix: A page template change is now reported as a change.

= 2.0.8 =
* New: Pause all AI access on the Safety page stops every AI app, the API key and browser agents at once, and Resume puts everything back as it was.
* New: Tools for Antispam Bee, WP Super Cache, SpeedyCache and Backuply.
* Enhancement: The change history and Recent Changes reach past the newest 500 changes.
* Fix: SEO titles and descriptions keep template variables such as %category% when an AI writes them.
* Fix: Media titles, alt text and captions are no longer redacted when part of them looks like a code or a key.

= 2.0.7 =
* New: A new chat with your AI app is told what the last AI changed on the site, and you can switch this off on the Context page.
* New: Connected Clients and the Dashboard show when an AI app is signed out or its sign-in ends soon, with steps to reconnect.
* New: The Dashboard shows how many abilities your other plugins add.
* Enhancement: Replies to AI apps come back about a fifth faster.
* Fix: Undoing a deleted menu item restores its extra settings, such as icons and mega menu options.
* Fix: GuardPress two-factor counts are correct on multisite sub-sites.

= 2.0.6 =
* New: Disable Comments and WP Statistics tools show where comments are off, switch them off or back on with undo, and read traffic totals, top pages, traffic sources and visitors online now.
* New: Easy WP SMTP, GoSMTP and Post SMTP tools show mailer status and the last error, send a test email and read Post SMTP's email log.
* New: The Dashboard links to the guide for adding your own plugin's tools.
* Enhancement: Undoing a permanent delete restores custom fields one by one and lists any it left alone.
* Enhancement: The connection health check now says why a connection is read-only or limited to drafts.
* Fix: Undo of a deleted coupon keeps its description text exactly as it was.
* Fix: Elementor text replacement no longer saves the page when nothing matched.

= 2.0.5 =
* New: SiteGround Security, Sucuri Security and SiteGuard tools show security status, lockouts and login history.
* New: Contact Form 7 Database Addon, MetForm and SureForms tools list forms and read entries with personal details hidden.
* New: Simple History and WP Activity Log tools read the activity log, single events and summaries.
* New: Connection Doctor warns when the security keys in wp-config.php are missing or still the sample text.
* Enhancement: AI apps find the sign-in details faster on slow hosts.
* Enhancement: Menu, product attribute, SEO, theme and media changes are checked after saving and tell you when a change did not take effect.
* Enhancement: Unlocking or blocking an address in a login protection plugin is now recorded in the activity log.
* Enhancement: A new API key is kept encrypted until you copy it.
* Enhancement: Uploading media from a link accepts a local address only when the site itself runs locally.
* Fix: Undoing a Royal Affiliate referral status change updates the affiliate's total earnings.
* Fix: Purging one page in ForgeCache clears every cached copy of that page.

= 2.0.4 =
* New: Login protection tools for Limit Login Attempts Reloaded, Loginizer and All-In-One Security show lockouts and failed logins and can unlock or block an address.
* New: Forminator tools list forms, polls and quizzes and read entries with personal details hidden.
* New: Connection Doctor times your site, checks how it copes with several requests at once, and finds All-In-One Security settings and old sign-in files that can block AI apps.
* Enhancement: Undo, drafts only mode and custom field tools check permissions more closely.
* Enhancement: Preview links and two-step confirmations work on sites whose cache does not keep values between requests.
* Enhancement: Divi Library items can only be read or applied by administrators.
* Enhancement: MailPoet subscriber lists leave out email addresses unless they are asked for.
* Fix: Editing a category or tag on a multilingual site no longer reports a duplicate slug.
* Fix: A setting that another plugin answers for is no longer reported as not saved.

= 2.0.3 =
* New: On new sites MCP is switched on at install, so AI clients can connect straight away.
* New: Cache tools for WP Rocket (including preload), WP Fastest Cache, SiteGround Speed Optimizer, Autoptimize, Redis Object Cache and Breeze.
* New: Cookie banner tools for CookieYes and Cookie Notice.
* New: Custom Post Type UI tools create and change post types and taxonomies.
* New: A server card and AI catalog help AI agents find your site's MCP server.
* Enhancement: Stronger sign-in checks for AI clients.
* Enhancement: An AI connection can only undo the changes it made itself.
* Enhancement: Browser-session access follows the roles you allow to connect.
* Enhancement: AI agents cannot switch off your security plugin, and snippet tools respect sites that turn off file changes.
* Enhancement: Undoing a deleted post brings it back with its original post ID.
* Enhancement: Post, page and product tools tell your AI agent to save as a draft unless you ask to publish.
* Enhancement: Settings and Help show the compact tool list address for AI clients with small context limits.
* Enhancement: SEO meta updates can now set Open Graph and X (Twitter) images by URL or media ID, the canonical URL, nofollow and the primary category.
* Fix: Undoing a post edit is no longer blocked by a later change to a different field, such as the menu order.
* Fix: The Activity Log shows times in your site's time zone.
* Fix: Royal Links click counts show the real number of clicks.
* Security: Stricter safeguards across sign-in, undo, code snippets and security plugins.

= 2.0.2 =
* New: Claude Code can load Royal MCP's skills straight from your site.
* New: WPBakery AI's MCP server shows on the coexistence report, and its abilities give their own reason when a call is refused.
* Enhancement: Change history shows the title and the connection recorded when each change was made.
* Enhancement: Connection Doctor checks the OpenID sign-in address before reporting a blocked step and no longer suggests deleting files your host serves.
* Enhancement: Browser-based AI apps can send and read the MCP session headers.
* Enhancement: One undo now removes a post made with wp_publish_and_launch together with its downloaded image and new terms.
* Enhancement: Text written by visitors or other plugins is marked as untrusted in more replies.
* Enhancement: Tested with WordPress 7.2.
* Fix: wp_search and wp_get_option now say which required argument is missing.
* Security: Stricter safeguards across sign-in, API keys, redirects and plugin abilities.

= 2.0.1 =
* New: JetEngine tools read post types, meta fields, content types and relations, and change field values with undo.
* New: FluentSMTP tools show mailer status and send a test email.
* New: Mailchimp for WP tools list audiences and forms, and change which audiences a form uses, with undo.
* New: Connect an AI app to a local site through WP-CLI, with a setup command that prints ready-to-paste client settings.
* New: Ready-made task prompts for a weekly site check, a launch checklist, a security review and a content audit.
* New: Affiliate payout, mail send and bulk store tools each have an on/off switch under Safety, off by default on new sites.
* New: Export the Activity Log before clearing it, and undo a Clear for 24 hours.
* New: A short tool list option for AI apps that work best with fewer tools.
* New: Connection Doctor checks that your host passes sign-in security details through to the site.
* New: The Help page shows where every screen and setting lives.
* Enhancement: Large discounts, big price cuts and marking unpaid orders as paid now need an explicit confirmation.
* Enhancement: Messages that point to a setting now give its full menu path.
* Enhancement: List results now include a total and whether more results follow.
* Enhancement: The Activity Log now keeps up to 100,000 entries.
* Enhancement: Help guides point to Claude's new Plugins page for connectors and skills.
* Fix: Divi text replace now reaches text inside Divi 5 nested modules.
* Fix: Media added from a link keeps its full source address.
* Fix: IndexNow submissions now work on sites with language folders.
* Fix: The Connection Doctor link for a switched-off connection now opens the right screen.
* Fix: Undoing a launch keeps an uploaded image that is used elsewhere on the site.
* Fix: IndexNow submissions from AI publishing tools now need an administrator.
* Security: Tighter rate limits on sign-in endpoints.
* Security: Stricter safeguards across sign-in, undo, preview links and integration tools.

= 2.0.0 =
* New: A dashboard, a Context page, built-in skills, 100 more tools including plugin and theme management, and safer setting changes.

= 1.5.17 =
* Security: Sign-in, undo and integration safeguards are stricter, and the Activity Log now keeps entries for 90 days and can be cleared.

= 1.5.16 =
* Security: Protected meta keys are enforced more strictly; admins can now allow specific keys under Settings, and page tools accept a template.

= 1.5.15 =
* New: MailPoet tools manage lists, subscribers and newsletter drafts, send tests, read stats, and schedule a send confirmed with the exact recipient count.
* New: Relevanssi tools search with its ranking, show index status and search totals, reindex a post, and change synonyms and stopwords with undo.
* New: Ninja Forms and Fluent Forms tools list and read forms and their entries.
* New: wp_get_posts and wp_get_pages return each item's last-modified date and accept orderby, order and modified_after.
* New: wp_get_term, wp_get_menu_item, wp_get_theme_mod and wp_get_widget read a single item.
* New: wp_get_php_errors lists recent PHP fatal errors with credentials hidden, recorded while "Record PHP fatal errors" is on in Settings.
* New: Connected Clients lists Application Password sign-ins, with Block, Allow again and Delete.
* New: any tool that changes the site can be switched off for browser-agent connections in Settings.
* New: raif_set_bot_policies sets Royal AI Firewall policies for many bots at once, with a preview and one undo.
* New: wc_update_order_status accepts send_emails: false to change an order's status without sending WooCommerce emails.
* Enhancement: undo leaves later edits alone for WooCommerce, comments, widgets, theme mods, custom CSS, permalinks, redirects and custom fields unless forced.
* Enhancement: redirection_create_redirect and redirection_update_redirect accept dry_run and return an undo token.
* Enhancement: Elementor undo clears the page cache and does not run while the page is open in the Elementor editor.
* Enhancement: ACF field writes and Elementor edits update the post's last-modified date.
* Enhancement: the Activity Log shows which user and AI client made each call.
* Enhancement: the sign-in page explains why an AI app's details could not be loaded.
* Enhancement: the settings self-check shows when more than one copy of the MCP Adapter is installed.
* Enhancement: elementor_apply_template_to_page applies only published or private templates unless include_unpublished is set.
* Enhancement: wp_get_pages without a sort or parent lists every page, child pages included, in one list by title A to Z.
* Fix: acf_update_field reports success when a group or repeater field saves.
* Fix: redirection_update_redirect applies every change, including switching a redirect off, and redirection_list_groups lists every group.
* Fix: updraftplus_get_backup_status shows a backup that is still starting as in progress.
* Fix: undo of a newly added custom field removes it, and undo of a menu item title change keeps the item's position.
* Fix: Yoast SEO undo removes fields the change added and restores noindex settings exactly.
* Fix: large numbers in tool replies keep their exact value.
* Fix: cf7_list_submissions returns an error for a form ID that does not exist.
* Security: Contact Form 7, Ninja Forms and Fluent Forms entries hide names, emails, phone numbers, addresses and other personal details by default.
* Security: Redirection tools refuse redirects that would send your admin or sign-in pages elsewhere.
* Security: wp_upload_media_from_url follows at most 3 redirects and only over https after the first request.
* Security: changing or clearing the fixed OAuth client ID signs out the AI apps that used the old one.

= 1.5.14 =
* New: Royal MCP recognises other MCP plugins on the site, including ones with their own sign-in, and keeps answering at its own addresses beside them.
* New: the API key can be turned off on the Settings screen.
* Enhancement: AI clients that were connected earlier also sign in at Royal MCP's own address.
* Enhancement: wp_get_plugins and wp_get_themes show which updates are available.
* Enhancement: wp_delete_page and wp_delete_post_meta can be undone, and every new API key is recorded in the Activity Log.
* Enhancement: undo leaves later edits alone on Elementor pages, Divi image and template changes and deleted post meta.
* Enhancement: replace text, replace image and the page outline work with Elementor 4 widgets.
* Fix: saving the settings screen never changes the API key, and the Enabled switch changes only when you tick or untick it.
* Fix: Elementor page data and other JSON saved with wp_update_post_meta is stored exactly as sent.
* Fix: wp_replace_text_in_blocks changes text and attribute values only, never tag or attribute names.
* Fix: gp_get_blocked_ips lists every GuardPress block, including permanent and range blocks.
* Security: changing or resetting a password signs that user out of every connected AI app.
* Security: the OAuth Client Secret is stored only as a hash, and a fixed OAuth client signs in only to the addresses listed in OAuth Redirect URIs.
* Security: an AI app you reject stays rejected, and the public server card no longer lists the plugins your site runs.
* Security: the X-Royal-MCP-API-Key header no longer signs in; send the key as Authorization: Bearer instead.

= 1.5.13 =
* New: site owners can keep chosen plugin options out of plugin settings replies.
* Enhancement: UpdraftPlus backups are identified by backup_id instead of the backup nonce.
* Enhancement: wp_update_widget accepts classic widget settings in the form wp_get_widgets returns them.
* Fix: saving settings never changes the API key, and every new key is recorded in the activity log.
* Fix: a tool that a site removes from the tool list can no longer be called by name.
* Security: keys, tokens and passwords that other plugins store are hidden in every tool response.
* Security: the post editing tools no longer change code snippets or pending Customizer changes.
* Security: an AI client that registers again keeps the access level it had.

= 1.5.12 =
* New: AI clients sign in at Royal MCP's own address, so Claude and ChatGPT connect even when another plugin answers the site's usual sign-in addresses.
* New: a sign-in self-check names any plugin that answers part of Royal MCP's sign-in and shows how to fix it, including Rank Math's built-in MCP sign-in.
* New: wp_security_triage, a read-only checklist of must-use plugins, unlisted plugin folders, recent plugin changes and users with extra capabilities.
* New: wp_clone_post_as_draft copies a post or page into a new draft, so changes to published content can be prepared in drafts-only mode.
* New: wp_get_mcp_coexistence lists the other MCP servers on the site and which plugin answers each shared sign-in address.
* New: wp_revoke_preview_links ends every preview link for a post.
* Enhancement: undo for wp_create_post and wp_create_page moves the new post to the trash.
* Enhancement: Royal MCP tools carry their own categories, annotations and output schemas on the WordPress Abilities API and the MCP Adapter.
* Enhancement: calls through the WordPress Abilities API and other MCP servers are rate limited per user, like calls to Royal MCP's own endpoint.
* Enhancement: wp_get_pages and wp_search can list drafts and other statuses the signed-in user may read, and wp_add_post_terms accepts term names and slugs.
* Enhancement: wp_create_menu_item links any post type or taxonomy that the Menus screen offers.
* Enhancement: TablePress CSV exports write cells that start with =, +, -, @ as plain text.
* Enhancement: WPForms form details include the number of input boxes a visitor sees.
* Enhancement: Royal MCP keeps its MCP Adapter server off while classes from two different copies of the adapter are loaded.
* Enhancement: while Royal MCP is switched off, its abilities are not offered to other MCP servers at all.
* Fix: undo of wp_reorder_menu_items keeps nested menu items under their parents.
* Fix: WP-CLI changes to drafts-only mode and access levels are recorded in the activity log.
* Fix: expired undo snapshots, sessions and tokens are cleaned up daily on every site.
* Fix: WooCommerce and Complianz tools answer that the plugin is not active, instead of a permission error, when it is missing.
* Fix: WooCommerce product prices and stock values are checked before saving, and order status changes no longer accept refunded.
* Fix: read abilities with only optional arguments run over a plain GET on the WordPress Abilities API.
* Fix: wp_count_terms, elementor_list_local_templates and the Royal AI Firewall reads return their data on the Abilities API and the MCP Adapter.
* Security: WooCommerce, Elementor template, comment moderation, custom CSS and preview link tools check the signed-in user's rights on each item.
* Security: wp_get_post and wp_get_page return the stored source only to users who can edit the post.
* Security: Elementor edits that would remove markup the signed-in user may not save are refused.
* Security: on multisite networks, Royal AI Firewall, LiteSpeed and W3 Total Cache tools need a network administrator.

= 1.5.11 =
* New: Complianz integration with seven tools for the consent setup, cookies, banner texts and legal documents, with undo for text edits.
* New: plugin developers can add their own tools to Royal MCP with two filters, described in the developer guide on royalplugins.com.
* Enhancement: wp_get_plugins lists must-use plugins and drop-ins, with a type and last-modified date for every plugin.
* Enhancement: wp_get_users and wp_get_user return each user's registration date and any capabilities granted beyond their roles.
* Enhancement: WooCommerce coupon lists page with totals, and order lists filter by date.
* Enhancement: site owners can add fields such as customer emails to order, customer and user replies with three filters.
* Enhancement: tools added by other plugins follow read-only mode, drafts-only mode and each connection's access level.
* Enhancement: every list tool keeps its page size between one and its maximum.
* Enhancement: Royal MCP tools are listed on Royal MCP's own MCP Adapter server instead of the adapter's default server.
* Enhancement: the Redirection tools refuse to redirect the home page, sign-in, wp-admin or the REST API unless the call asks for it explicitly.
* Enhancement: the royal_mcp_access_token_ttl filter receives the user and client each token is issued to.
* Fix: MonsterInsights report tools return the overview, top pages, traffic sources and search queries on every connection.
* Fix: switching Royal MCP off also stops calls through the WordPress Abilities API and the MCP Adapter, and those calls are logged.
* Action required: if a connection sends the API key in the X-Royal-MCP-API-Key header, switch it to Authorization: Bearer; the old header is deprecated.

= 1.5.10 =
* New: TablePress integration with six tools to list, read, create, copy and export tables and change cells, with undo.
* New: Code Snippets integration with five tools to list, read, deactivate and rename snippets.
* New: WPCode integration with three read-only tools for snippets, their code and their last error.
* New: settings for who can connect AI clients and who can use tools from other MCP servers; both default to Administrators only, so sites where editors connect should choose Editors and above.
* Enhancement: WooCommerce product, customer and variation lists page with totals, and products filter by IDs, SKU and stock status.
* Enhancement: credential settings with one-word names and credential ACF fields are hidden from AI clients.
* Enhancement: the Allowlisted plugin options setting shows which listed names are blocked.
* Enhancement: every tool checks the signed-in user's rights on each post, comment, term and template it reads or changes.
* Fix: Divi 4 pages whose Code modules contain line breaks can be cloned, rewritten and validated.
* Security: search returns only content the signed-in user may read; thanks to Vincent Cassiau (CyberVanguard).
* Security: cloning an Elementor page checks the right to read the source and to publish the copy; thanks to Usama Arshad.

= 1.5.9 =
* New: Drafts only setting lets AI clients create and edit drafts while refusing publishing, live pages and site settings.
* New: each connected AI client and the API key can be given its own access level: Full, Read-only or Drafts only.
* New: Recent Changes screen and two tools show what AI clients changed in the last 72 hours, with the values before, after and now.
* New: block editor tools read a page's blocks and insert, replace, move or delete single blocks, and read synced patterns, global styles and templates.
* New: a media tool finds files already in the library by address or content, and uploads can reuse them instead of adding a copy.
* New: the settings page has ready-to-copy commands that connect Claude Code or Codex.
* New: a setting to delete all plugin data when the plugin is deleted, off by default so settings, the activity log and connected clients are kept.
* Enhancement: publish-and-promote creates a draft unless asked to publish.
* Enhancement: media details include file size, dimensions and a content fingerprint.
* Enhancement: media downloads that fail say why, such as a missing file, an expired link or the size limit.
* Enhancement: SEO fields for Yoast, Rank Math and SEObolt are written through the SEO tool and read back after saving.
* Enhancement: the Elementor notices only appear when Elementor's own MCP server is switched on.
* Enhancement: deleting the plugin clears expired sessions, tokens and undo history on every site of a network.
* Fix: write and undo tools keep backslashes in content, meta and term values exactly.
* Housekeeping: the Outbound AI Provider settings section is removed.

= 1.5.8 =
* New: ChatGPT can hand a file from the conversation straight to the media upload tool.
* New: the media upload tools can convert, resize and compress an image as it uploads, for example to a JPEG under 400 KB.
* Enhancement: the media upload tools accept PDFs and any other file type your site allows in its media library.
* Enhancement: an image whose file name has an unfamiliar extension, such as .jfif, is saved under its real image type.
* Enhancement: option tool messages say where an administrator can allowlist an option.
* Enhancement: the Claude platform settings offer the Claude 5.5 models, with Sonnet 5.5 as the default.
* Fix: deleting a post or page without force moves any post type to the trash, and refuses when the trash is not available.
* Fix: post term reads and writes refuse a taxonomy that is not registered for the post type.
* Fix: password-protected content is returned only to users who can edit the post.
* Fix: publish-and-promote reads the publish date in the site timezone.
* Fix: the page-check rate limit counts calls, not redirect hops.

= 1.5.7 =
* New: a tool to read the terms assigned to a post, and post and page reads now include their assigned terms.
* New: admin notice when another plugin is answering OAuth sign-in for the site.
* New: Wordfence integration with eight tools for security status, blocked IPs, failed logins, blocked requests and scans.
* New: LiteSpeed Cache integration with four tools for cache status, settings and purging.
* New: every tool tells AI clients whether it only reads or can change the site.
* New: AI clients can read site info, the active theme, the tool catalog and connection health as resources.
* New: AI clients can revoke their own access when they disconnect.
* New: Connected Clients screen lists the AI clients signed in through OAuth and lets you revoke them one at a time or all at once.
* New: Read-only mode setting refuses every tool that changes the site while leaving all reads available.
* New: Site Health tests check permalinks, the discovery document, the Authorization header and the sign-in addresses.
* New: WP-CLI commands to check connection health, list connected clients and rotate the API key.
* New: companion plugins can run their own tools through Royal MCP.
* New: read several posts in one call with trimmed text, and see robots, redirect, hreflang and structured-data details when checking a page.
* Enhancement: the Revoke all active sessions button moved from the OAuth settings to the Connected Clients screen.
* Enhancement: tools for plugins that are not active are flagged in the tool list.
* Enhancement: the plugin list reports network-active plugins and version requirements.
* Fix: preview links now open draft pages and custom post types.
* Fix: the Claude.ai connector starts OAuth sign-in reliably.
* Fix: resetting OAuth or clearing a credential field no longer changes other settings.
* Fix: options added under Allowlisted plugin options can be read and written by AI clients.
* Fix: scheduled dates are read in the site timezone.
* Fix: featured images set while creating or updating a post are saved in one step.
* Fix: SEObolt noindex and SEO field updates now apply.
* Fix: Royal MCP registers with the WordPress MCP Adapter when another plugin bundles it.
* Fix: a page or post published at /register or /token is shown to visitors.

= 1.5.6 =
* Fix: OAuth connector compatibility across MCP clients.

= 1.5.5 =
* New: dry-run preview mode on high-blast option-write tools, a `wp_verify_rendered_page` tool for post-write confirmation, and a compact tool-discovery profile for context-limited AI clients.

= 1.5.4 =
* Fix: `tools/list`, `prompts/list`, and `resources/list` responses now conform to the modern-era MCP schema for connectors that require the newer wire shape.

= 1.5.3 =
* New: Local Protocol Insights admin page shows per-protocol-version request volume + top MCP clients + method-call frequency.
* New: OAuth authorization responses include the `iss` parameter per RFC 9207.
* New: Protected Resource Metadata is now also served at the RFC 9728 path-suffixed URL for the MCP endpoint.
* Enhancement: Tool responses tag successful envelopes with `resultType` for downstream observability.
* Enhancement: Server accepts and logs the `Mcp-Method` and `Mcp-Name` request headers for client-side tracing.
* Enhancement: OAuth discovery advertises the wp-json fallback URLs directly in the server card and 401 responses.
* Enhancement: Timestamp fields in ForgeCache, UpdraftPlus, and undo-envelope responses now use ISO 8601 UTC format on the wire.
* Enhancement: WebMCP bridge status badge on the settings page is silent unless a bridge is actively detected.
* Fix: `server/discover` response now conforms to the modern-era MCP schema for connectors that require the newer wire shape.
* Fix: Empty plugin-setting values return as empty in tool responses so callers can distinguish unconfigured fields from set-but-redacted ones.
* Housekeeping: Protocol-usage rollups are pruned by the daily maintenance cron.

= 1.5.2 =
* New: Optional "Require approval before new AI clients can connect" setting with a Pending Clients admin page for reviewing dynamically-registered OAuth clients.
* New: OAuth discovery advertises `client_id_metadata_document` support for MCP clients that use CIMD instead of dynamic client registration.
* New: OAuth discovery is also served under a `/wp-json/royal-mcp/v1/.well-known/` alternate path for managed hosts that reserve the root `.well-known/` prefix.
* New: Admin notice detects when the web server strips Authorization headers, with copy-paste Apache and nginx fix guidance.
* New: `server/discover` handler for MCP clients using the newer protocol era.
* New: Twitter card fields on `wp_update_seo_meta` for Yoast SEO, Rank Math, SEOPress, and SEObolt.
* New: `fc_get_rum_stats` MCP tool exposes ForgeCache real-user Core Web Vitals data.
* Add: Setting to disable the WordPress Abilities API bridge.
* Enhancement: Tool descriptions include the site host so multi-connector setups can disambiguate identically-named tools.
* Enhancement: `wp_replace_in_post` supports targeted edits on the WordPress custom_css post.
* Enhancement: `initialize` response advertises resources and prompts capabilities alongside tools.
* Fix: `wp_update_widget` and other tools with nested object schemas now validate under stricter MCP clients.
* Housekeeping: Stale OAuth clients are pruned by the daily maintenance cron.

= 1.5.1 =
* New: Browser-based AI agents can now use Royal MCP tools via any WebMCP-compatible bridge, using the visitor's existing WordPress login.
* New: Browser Agents section on the settings page toggles the WebMCP path on or off.
* New: Publishes a machine-readable server card and skills index so Agent Readiness scanners auto-detect the site.
* Enhancement: Rate-limit responses now include the seconds until retry so MCP clients know exactly when to try again.
* Enhancement: Authenticated requests get a higher rate-limit ceiling so legitimate bulk operations no longer trip the anti-abuse limit.
* Fix: Rate limits behind Cloudflare now count per real visitor instead of coalescing everyone at the edge server IP.
* Fix: The Perfmatters compatibility warning no longer appears when Disable REST API is only blocking logged-out visitors.
* Fix: The site icon in the server identity response now returns as a string for all icon formats.

= 1.5.0 =
* New: Three Elementor discovery tools (widget schema, widget list, dynamic tags) plus an include-styles option on the page-outline tool.
* New: The Troubleshooting Help tab surfaces the fix for the most-reported OAuth reconnect issue directly in WordPress admin.
* Enhancement: Royal MCP now speaks the modern MCP wire, improving compatibility with newer Claude.ai, ChatGPT, and other AI client connectors.
* Enhancement: Support for multiple MCP protocol versions on the initialize handshake so newer AI clients get the latest wire behavior.
* Enhancement: OAuth discovery now works for AI clients that probe the alternate path-scoped discovery URL.
* Enhancement: Every MCP request now appears in the Royal MCP Activity Log for improved diagnostic visibility.
* Enhancement: A compatibility notice appears when the Perfmatters plugin is set to disable the REST API, which would otherwise block MCP connections.
* Enhancement: Every tool advertises complete input and response metadata for improved compatibility with strict MCP clients like ChatGPT.
* Enhancement: The internal ChatGPT connection guide walks the sign-in modal, WordPress authorize page, and post-connection state as distinct steps.
* Fix: Unknown MCP methods return the correct method-not-found response so probing AI clients do not get stuck in reconnect loops.
* Fix: The /register OAuth endpoint returns 405 Method Not Allowed with a proper Allow header for GET requests.
* Fix: When a database table upgrade fails on incompatible host configurations, the plugin now skips retries for 24 hours to prevent error-log flooding.

= 1.4.45 =
* Fix: Plugin constant definitions no longer emit PHP notices when Royal MCP is loaded alongside a wrapper plugin that pre-defines the same constants.
* New: Solid Security integration adds four tools — read the security status summary, list currently locked-out IPs, read the security event log, and add an IP to the ban list.
* New: Contact Form 7 integration adds three tools — list forms, read a single form's parsed field schema, and list submissions when the Flamingo add-on is active.
* New: MonsterInsights integration adds four tools — read the analytics overview, top pages, traffic sources, and top Google Search Console queries.
* New: W3 Total Cache integration adds three tools — read cache configuration across every module, purge cache (all, by URL, or by post), and read usage statistics.
* New: Duplicator integration adds three tools — list migration packages, read per-package status, and get the installer URL for a completed package.
* New: BuddyPress integration adds four tools — list community members, read a single member profile, list groups, and read the activity feed.
* New: MCP server identity now advertises the WordPress Site Icon so connector cards show per-site branding.
* Enhancement: WooCommerce coupon and product read responses now include ISO 8601 date variants and additional catalog and subscription fields.
* Enhancement: Help page CSS and admin links now work correctly when the plugin is vendored inside a wrapper plugin.
* Fix: WooCommerce order tools now register correctly with ChatGPT.

= 1.4.44.1 =
* Fix: WooCommerce order tools now register correctly with ChatGPT.

= 1.4.44 =
* New: Yoast SEO integration adds five tools — read the full Yoast meta surface, capture the JSON-LD schema graph, list indexed internal links, list Premium redirects, and update Yoast title/description/focus keyword with a 72-hour undo token.
* New: UpdraftPlus integration adds four tools — list local backup history, read per-backup status, trigger a new backup, and read the current backup schedule.
* New: WPForms integration adds four tools — list forms, read a single form's field schema, and (Premium) list submissions plus read a single submission.
* Fix: Envelope helper's full-JSON-mirror path no longer throws on non-array input during defensive test paths.
* Fix: Post meta, SEO meta, Yoast meta, and featured image edits made through Royal MCP tools now trigger the standard WordPress post-save event so page-cache plugins and SEO indexable rebuilders pick up the change automatically.
* Fix: Divi tools now return a clean not-active error on sites where Divi is not installed.
* Fix: divi_validate_layout accepts raw_content on sites without Divi installed so cross-site validation workflows work without the plugin being present.
* Fix: Meta writes now bump the post modification timestamp so sitemap regenerators, feed cache invalidators, and staleness detectors keyed on post_modified fire correctly.
* Fix: wp_get_post, wp_get_page, wp_get_posts, and wp_get_pages return featured_media (attachment ID) and featured_media_url in the response envelope.
* Fix: wp_set_featured_image persists the alt_text argument on both the media_id and image_url input paths.
* Fix: mcp_undo_last_operation documentation names yoast_update_meta in the supported-tools list.
* Fix: Tier-gated tools return a uniform {state: "unavailable", reason, tier, message} envelope so AI callers cannot misread a tier gate as an empty query result.
* Fix: yoast_get_meta returns Open Graph, Twitter, canonical, and breadcrumb fields as both the stored template and the resolved value Yoast renders (featured image fallback, permalink fallback, post title fallback).
* Fix: yoast_get_meta surfaces analysis_pending so callers can distinguish a post that has never been scored from a post with a real low content_score or linkdex.
* Fix: yoast_get_schema removes empty author references from the JSON-LD graph so posts with unresolvable authors no longer produce invalid Article markup.
* Fix: yoast_get_internal_links returns link_index_status (indexed, index_pending, no_links) plus a content_anchor_count cross-check so callers can distinguish a post with no links from a post the link index has not processed yet.
* Fix: updraftplus_trigger_backup dispatches asynchronously via WP-Cron and honors the entities argument (a caller requesting entities:["plugins"] gets a plugins-only backup).
* Fix: fc_purge_url purges the homepage, category and tag archives, paginated pages, and other URLs that do not resolve to a single post or page.
* Fix: WPForms form schema returns choices as an indexed list with label/value/key, required as a boolean, timestamps as ISO 8601 strings alongside epoch integers, and form listing paginates deterministically on same-second creations.
* New: In-plugin Help page with per-client setup guides (Claude Desktop, claude.ai Web, Claude Code CLI, ChatGPT, Cursor, VS Code, Continue), a three-rung quick-fix troubleshooting ladder, and a copy-ready diagnostic-info block for support requests.
* New: Newsletter signup link in the Royal MCP admin header and Support tab.
* Enhancement: Cross-sell notice bar above every Royal MCP admin page.
* Enhancement: Every integration's tools now appear in the MCP tool list on connect (WooCommerce, Elementor, Divi, ACF, Yoast, UpdraftPlus, WPForms, SiteVault, ForgeCache, GuardPress, Royal AI Firewall, Royal Ledger, Royal Links, Redirection) so activating a supported plugin no longer requires reconnecting the AI client, and every tool schema now passes strict-validator MCP clients (VS Code, ChatGPT strict mode) after fixing meta-update, WooCommerce order, Elementor widget, ACF field, option, theme-mod, and widget-update surfaces.

= 1.4.43 =
* New: Divi 4 and Divi 5 page tools in Free — clone a page, swap images, and import a library template, all with 72-hour undo tokens.
* New: Elementor library-to-page bridge (`elementor_apply_template_to_page`) plus tools to repair pages where the Elementor render is missing (single and bulk).
* New: SiteVault backup tools now work with the free SiteVault plugin from WordPress.org in addition to SiteVault Pro.
* Enhancement: Every destructive write emits a 72-hour undo token in the response text; responses now surface actionable URLs, IDs, and counts.
* Enhancement: `elementor_replace_text` adds dry-run preview, expected-count guard, image alt/title walking, and optional media-library sync.
* Fix: Tool schemas conform to strict JSON Schema so VS Code and ChatGPT Plugins accept the tools at load time.
* Fix: `elementor_clone_page` populates page content so cloned pages stay visible to WordPress core search.
* Fix: OAuth discovery adds a filter to override the metadata URL for hosts intercepting `.well-known/`.

= 1.4.42 =
* Enhancement: Write-verification helper now detects pre-write input mangling for tools that require strict input fidelity.
* Enhancement: Tool argument sanitizers now preserve %XX escape sequences so URLs, patterns, and templated inputs survive round-trip.
* Fix: wp_update_permalink_structure preserves permalink tokens like %category% and %author% when writing the structure.
* Fix: Hardens redaction of sensitive data across plugin/option/meta read tools and debug log responses.

= 1.4.41 =
* New: Six Divi builder tools for safer AI-driven Divi editing (get page format, outline, validate layout, list local templates, library get, replace text).
* New: wp_publish_and_promote publishes a draft and inserts it into a menu in one call.
* New: wp_create_menu creates a WordPress navigation menu with optional theme-location assignment.
* New: wp_create_preview_link generates a shareable draft-preview URL for one preview session.
* Enhancement: wp_get_post_revisions returns per-revision content_length for quick change-size scanning.
* Enhancement: Destructive write tools now warn when literal escape sequences appear in replacement text, so operators catch double-escaping before it lands.
* Enhancement: OAuth discovery self-check now detects Sucuri / CloudProxy edge blocks and links to a Sucuri-specific fix guide.
* Enhancement: A "Re-check now" button on host-blocked admin notices re-probes OAuth discovery in-place during troubleshooting.
* Enhancement: OAuth discovery cache shortens automatically on WAF-fronted sites for faster feedback after configuration changes.

= 1.4.40 =
* New: Every write tool re-reads modified fields after the write and returns the actual saved values.
* New: Undo tokens now cover wp_delete_post, wp_delete_term, and wp_delete_menu_item, restoring deleted objects within 72 hours via mcp_undo_last_operation.
* New: wp_update_post preserves the WooCommerce product_type when generic post updates would otherwise reset it to Simple.
* New: wc_get_order returns fee_lines, shipping_lines, and the raw payment method ID for full write-verification.
* New: wp_get_seo_meta and wp_update_seo_meta now support AIOSEO and SEObolt alongside Yoast and Rank Math.
* New: wp_get_widgets returns widget instance content and parsed block markup for before/after diffs.
* New: OAuth endpoint paths (authorize/token/register) are filterable via royal_mcp_oauth_rewrite_paths.
* New: Admin notice detects when a published page shadows an OAuth endpoint.
* Enhancement: wp_get_posts + wp_count_posts accept non-public post types when the caller has edit capability.
* Enhancement: Option writes require opt-in to the read allowlist first; admin_email + default_role + mailserver_* permanently denylisted.
* Enhancement: JSON-RPC envelope hardening re-forces "2.0" against edge-layer transformations.
* Enhancement: Royal MCP Pro promotion refreshed for post-launch with a green Upgrade to Pro link in the sidebar.
* Fix: elementor_replace_text is now multi-byte and case-insensitive.
* Fix: Uninstalling the free plugin no longer removes data used by Royal MCP Pro when Pro is installed on the same site.
* Fix: seo_audit_meta_tags now counts characters instead of bytes so titles and descriptions containing non-ASCII content are measured correctly.

= 1.4.39 =
* New: Free plugin refuses activation when Royal MCP Pro is already active.
* New: OAuth session-length setting lets site owners choose how long AI sessions stay connected before requiring re-authorization.
* New: Revoke all active AI sessions from Settings → OAuth.
* New: wp_replace_in_post and wp_replace_in_page tools for literal find/replace inside post content with dry-run, expected-count safety, and read-after-write verification.
* New: Settings-page section to allowlist third-party plugin options for `wp_update_option` without writing filter code.
* New: Widget tools — list widget instances (optionally filtered by sidebar), list sidebars, and update widget content; writes gated by the theme-appearance admin toggle.
* New: wp_reorder_menu_items now returns an undo token that mcp_undo_last_operation can consume within 72 hours to restore the prior order.
* New: mcp_undo_last_operation tool consumes an undo token and reverses the operation that generated it.
* New: seo_audit_meta_tags fetches a post's actual rendered HTML and reports title, meta description, canonical, viewport, Open Graph and Twitter Card tags — catches conflicts that only appear in served output.
* New: WooCommerce order write tools — wc_create_order, wc_update_order, wc_add_order_note — for B2B, wholesale, phone orders, and support-note trails.
* Fix: `elementor_replace_text` now walks Blockquote widget fields (author name and quote content).
* Enhancement: OAuth sessions now default to 24 hours.
* Enhancement: Admin auto-detects BitNinja WebShield interference with OAuth discovery and shows targeted host-support instructions.
* Enhancement: Additional /authorize, /token, and /register diagnostics in Activity Log.
* Enhancement: Readme highlights Royal AI Firewall as the companion plugin for HTTP-layer AI bot visibility alongside Royal MCP.

= 1.4.38 =
* Feature: All tools register as WordPress abilities on WP 6.9+, accessible via the WP Abilities REST API and the WordPress MCP Adapter alongside the native MCP endpoint.
* Feature: Redirection plugin integration adds four tools for listing, creating, updating redirects and listing groups.
* Feature: Google Site Kit GA4 configuration accessible to AI agents with sensitive keys redacted.
* Feature: `royal_mcp_connection_health` tool now returns active page-builder versions (Divi, Elementor, WordPress core) so agents can plan multi-step operations without a probe call.
* Feature: New `.mcpb` bundle for one-click Claude Desktop install.
* Feature: Founding Members waitlist notification for the upcoming Royal MCP Pro release.

= 1.4.37 =
* Feature: Six new Royal AI Firewall tools return dashboard stats, recent bot hits, per-bot policies, policy updates, daily rollups, and a block-all-AI-bots action.
* Feature: New Royal Tools admin page lists every free Royal Plugins family member with one-click install links.
* Feature: New `royal_mcp_connection_health` diagnostic tool returns route, auth method, session ID, and version details for any authenticated caller.
* Feature: New `elementor_get_widget_settings` tool reads full settings for a single Elementor widget, container, section, or column by ID.
* Feature: Coexistence detection surfaces a routing hint on Elementor tool descriptions when Elementor's own MCP module is also active.
* Feature: Custom top header bar renders on every Royal MCP admin page with View Docs and Support buttons.
* Enhancement: Lightweight admin footer shows Royal Plugins family links plus the current plugin version marker.
* Enhancement: `wp_update_post` and `wp_update_page` now accept `menu_order`, `post_parent`, `password`, `comment_status`, `ping_status`, `excerpt`, and `post_author` fields and return actual stored values so silent-drop by WordPress is surfaced rather than hidden.
* Enhancement: New `royal_mcp_tool_context` hook fires alongside the legacy `royal_mcp_tool_called` action with an enriched payload for downstream firewall integrations.
* Fix: `wp_get_seo_meta` now correctly reports noindex state on Rank Math sites, and `wp_update_seo_meta` responses reflect actual stored values rather than requested values.

= 1.4.36 =
* Feature: New `wp_get_site_status` tool returns WordPress, PHP, MySQL, plugin, theme, and environment info in a single call.
* Feature: New `wp_get_error_log_tail` tool returns the last lines of the debug log with optional keyword filtering.
* Feature: New `wp_get_cron_schedule` tool lists every scheduled event with next-run time and overdue flag.
* Fix: HTML preserved in post meta, term meta, term descriptions, comments, order notes, post and page excerpts, and coupon descriptions.
* Feature: New `royal_mcp_meta_value_sanitizer` filter lets sites customize per-key sanitization.
* Feature: Admin notice detects when Imunify360 is intercepting the OAuth discovery endpoints and links to a fix article.
* Feature: Admin notice detects when the site uses Plain permalinks and links directly to Settings -> Permalinks.
* Enhancement: Refined descriptions across several read tools.
* Enhancement: List responses on `wp_get_terms` and `wc_get_orders` include a `total_count` field.

= 1.4.35 =
* Fix: OAuth-authenticated MCP sessions remain valid across access-token rotation.

= 1.4.34 =
* Feature: `wp_update_post_meta` accepts any JSON type (string, number, boolean, array, object).
* Feature: New `wp_add_post_meta` tool adds a meta row without overwriting existing values under the same key.
* Feature: New `wp_get_terms` tool lists terms in any registered taxonomy with pagination.
* Security: Meta-write tools reject strings that look like PHP-serialized payloads at the schema boundary.

= 1.4.33 =
* Feature: `wp_create_post`, `wp_update_post`, `wp_create_page`, and `wp_update_page` accept a `date` parameter for scheduling and backdating.
* Feature: Create-post and create-page status enum expanded to include `future`, `pending`, and `private`.
* Feature: New `royal_mcp_tool_called` action hook fires after every MCP tool invocation with `(tool_name, status, error_message)`.
* Feature: Activity Log page surfaces a pointer to the free Royal AI Firewall plugin for HTTP-layer AI bot visibility.

= 1.4.32 =
* Feature: `wp_search` accepts optional `snippet` and `per_page` parameters for excerpted results.
* Feature: `wc_get_orders` accepts a `page` parameter and returns `{orders, page, per_page, total, total_pages}`.
* Docs: General readme cleanup and updates.

= 1.4.31 =
* Hardening: `wp_delete_post` capability check runs before the post-existence lookup.
* Hardening: `wp_get_post_meta` requires `edit_post` capability for protected (underscore-prefixed) meta keys.
* Hardening: Empty-string text fields on update tools preserve the existing value instead of blanking it.
* Enhancement: Every post-identifying tool accepts either `id` or `post_id`.
* UX: New wp.org review-request banner on the settings page, dismissable per plugin version.

= 1.4.30 =
* Feature: New `elementor_add_widget` tool builds Elementor pages widget by widget, with curated shortcuts for the 11 most common widget types and raw passthrough for the long tail.
* Hardening: `elementor_add_widget` rejects unknown widget-type slugs at the boundary.
* Hardening: Capability check order tightened in six integration tool wrappers.

= 1.4.29 =
* Fix: Runtime DB migration reliably creates the sessions and OAuth tables on all installs.
* Fix: `/register` self-heals when the OAuth tables are missing.
* Fix: `uninstall.php` also removes the `royal_mcp_db_version` option for a fully clean slate on reinstall.

= 1.4.28 =
* Feature: MCP clients can send their API key via the standard `Authorization: Bearer` header in addition to the existing `X-Royal-MCP-API-Key` header.
* Feature: `wp_get_seo_meta` and `wp_update_seo_meta` cover the post URL slug alongside the existing SEO fields.

= 1.4.27 =
* Reliability: MCP session state moved onto a dedicated `wp_royal_mcp_sessions` table.
* Cleanup: Removed unused admin-AJAX handlers.
* Compliance: Reworded a section of the plugin description.

= 1.4.26 =
* Security: Per-tool WordPress capability checks added across all content, user, term, comment, and integration tools, with status filters converted to positive allowlists.

= 1.4.25 =
* UX: MCP Server URL surfaced at the top of General Settings as the canonical inbound URL for every client.
* Feature: New in-product MCP Client Setup Guides accordion covering Claude.ai, ChatGPT, Claude Desktop, and Cursor.
* UX: Outbound AI Provider Configuration renamed and separated from inbound MCP setup.
* UX: Legacy REST API Base URL and manual OAuth Client ID / Secret moved into an Advanced subsection.
* Enhancement: Universal admin icon alignment, keyboard focus rings on settings-page buttons, and improved helper-text contrast.

= 1.4.24 =
* Feature: Advanced Custom Fields integration -- 4 tools (`acf_get_field`, `acf_get_fields`, `acf_update_field`, `acf_get_field_groups`).
* Fix: `wc_create_product` respects the `type` argument and creates the matching WooCommerce product class (Simple, Variable, Grouped, External).
* Docs: Description and Installation sections point to the first-time setup walkthrough.

= 1.4.23 =
* Fix: AI Platforms model dropdowns refreshed across Claude, OpenAI, Gemini, Groq, and Bedrock.

= 1.4.22 =
* Fix: AI Platforms Test Connection on Claude uses the model selected in the dropdown.
* Fix: Manually-configured OAuth Client ID and Secret can be cleared through the UI.
* Hardening: OAuth root rewrite rules match both bare and trailing-slash variants.
* Feature: Admin notice detects host-side 301 redirects on POST `/register`.
* Feature: `.well-known/` self-check detects when a plugin or theme intercepts the discovery endpoint with an HTML page.

= 1.4.21 =
* Fix: Gutenberg block content round-trips byte-for-byte through the post-write tools.

= 1.4.20 =
* Fix: WooCommerce order tools handle refund records without hanging.

= 1.4.19 =
* Feature: Six Elementor clone-and-customize tools (`elementor_clone_page`, `elementor_replace_text`, `elementor_replace_image`, `elementor_get_page_outline`, `elementor_list_local_templates`, `elementor_import_template`).
* Feature: Admin notice detects stale static `.well-known/oauth-authorization-server` files.
* Docs: Elementor handling described explicitly in the page-builder section.

= 1.4.18 =
* Fix: Authenticated GET on the MCP endpoint is User-Agent-aware for the Anthropic session probe.
* Fix: `wp_update_menu_item` and `wp_reorder_menu_items` preserve fields that were not included in the update.
* Docs: New FAQ entries for DB-restore recovery, OAuth endpoint locations, and troubleshooting.

= 1.4.17 =
* Fix: Authorization codes moved onto a dedicated `wp_royal_mcp_oauth_auth_codes` table with atomic single-row consume.
* Feature: New "Reset OAuth State" admin button clears registered clients, tokens, and pending auth codes in one click.
* Feature: MCP `tools/call` requests write a structured Activity Log entry on every invocation (argument keys logged, values excluded).
* Fix: Activity Log "View Details" modal renders Request/Response JSON.
* Enhancement: Plugin admin CSS/JS use content-hash cache-busting.

= 1.4.16 =
* Feature: OAuth flow writes structured Activity Log entries on every `/token`, `/register`, or `/authorize` failure (auth codes, PKCE verifiers, secrets, and tokens are excluded).

= 1.4.15 =
* Fix: Regenerate API Key button reliably issues a new key.
* Enhancement: New API keys are 32-char lowercase hex to eliminate visual-ambiguity transcription errors; existing keys keep working.
* Enhancement: MCP sessions use a sliding 24-hour TTL with refresh-on-access.
* Hardening: All `/wp-json/royal-mcp/*` responses send `Cache-Control: no-store, no-cache, must-revalidate, private`.
* Hardening: Invalid API key returns HTTP 401 with `WWW-Authenticate: Bearer` per RFC 7235.

= 1.4.14 =
* Fix: Unauthenticated GET on the MCP endpoint returns HTTP 401 with `WWW-Authenticate: Bearer resource_metadata="..."` per RFC 9728 so web-based MCP clients trigger OAuth discovery correctly.
* Feature: Self-check detects when the host blocks `/.well-known/oauth-authorization-server` and surfaces a dismissible admin notice with the manual fix.

= 1.4.13 =
* Hardening: OAuth endpoint responses (`/register`, `/token`, `/authorize`) send `Cache-Control: no-store` by default.
* Feature: 10 WooCommerce variation and attribute tools covering CRUD, batch operations, and attribute-term management.
* Feature: 7 WooCommerce coupon management tools with full CRUD plus trash and purge.

= 1.4.12 =
* Enhancement: MCP `protocolVersion` bumped to `2025-11-25` to match current Claude Desktop builds.
* Fix: MCP GET stream returns HTTP 405 with `Allow: POST, DELETE, OPTIONS`.
* Enhancement: `wp_get_taxonomies` returns a `slug` field alias; `wp_get_term_meta` returns a structured response matching the rest of the term-meta family.

= 1.4.11 =
* Feature: New tools -- `wp_update_term`, `wp_get_term_meta`, `wp_update_term_meta`, `wp_delete_term_meta`, `wp_get_taxonomies`.
* Enhancement: `wp_create_term`, `wp_delete_term`, and `wp_add_post_terms` accept any registered taxonomy.
* Enhancement: `wp_create_term` accepts an optional `slug`; `wp_create_post` and `wp_update_post` accept a `post_author` user ID.

= 1.4.10 =
* Feature: Royal Ledger integration (4 tools), ForgeCache integration (3 tools), and Royal Links integration (3 tools), each auto-loading when the host plugin is active.
* Feature: SEO meta tools (`wp_get_seo_meta`, `wp_update_seo_meta`) auto-detect the active SEO plugin and read/write title, description, focus keyword, robots, and OG fields.
* Feature: Permalink structure tools and post revision tools (read history and revert).

= 1.4.9 =
* Feature: Theme appearance tools (active theme, theme mods, custom CSS read/write) gated by an admin toggle and a `royal_mcp_writable_theme_mods` allowlist filter.
* Feature: Menu item CRUD (create, update, delete, reorder) and comment moderation (pending list, approve, spam, trash).

= 1.4.8 =
* Fix: Custom connector setup succeeds on sites updated from an early build without a deactivate/reactivate cycle.
* Fix: Dynamic Client Registration (`POST /register`) returns a real 500 with the underlying error when the DB write fails.

= 1.4.7 =
* Feature: New `wp_get_plugin_settings` tool returns wp_options matching a plugin slug with sensitive keys redacted.
* Feature: New `wp_update_option` tool gated by an admin toggle (off by default), the `royal_mcp_writable_options` filter, and a hard denylist for sensitive option names.
* Security: `wp_get_option` redacts sensitive keys; outbound HTTP timeouts reduced to 10 seconds.
* Docs: Refreshed plugin directory banners and tags.

= 1.4.6 =
* Feature: New tools -- `wp_upload_media_from_url` (SSRF-hardened), `wp_upload_media` (base64), `wp_set_featured_image`, and `wp_update_media`.
* Enhancement: `wp_create_post` and `wp_update_post` accept `featured_media` attachment ID.
* Enhancement: API-key authenticated requests run with administrator capability to match the trust level of the admin-only-accessible key.

= 1.4.5 =
* Feature: WordPress Playground live preview available from the plugin listing.
* Feature: Video walkthrough embedded on the plugin listing page.

= 1.4.4 =
* Feature: Custom post type support -- `wp_get_posts` and `wp_create_post` accept `post_type`, and a new `wp_get_post_types` tool discovers all registered public post types.

= 1.4.3 =
* Security: Access control on MCP REST API endpoints -- all tool calls require an authenticated API key or OAuth Bearer.

= 1.4.2 =
* Security: Authentication enforced on every MCP request, with sessions bound to authenticated credentials.

= 1.4.1 =
* Fix: Resolved fatal error during activation on WordPress 7.0.

= 1.4.0 =
* Feature: OAuth 2.0 authorization server with Dynamic Client Registration (RFC 7591), PKCE-secured authorization code flow, token refresh with rotation, WordPress login consent screen, and discovery at `/.well-known/oauth-authorization-server`.
* Security: Access tokens stored as SHA-256 hashes; authorization codes single-use with 10-minute expiry; PKCE (S256) required; redirect URIs restricted to localhost or HTTPS.

= 1.3.0 =
* Feature: WooCommerce integration (9 tools), GuardPress integration (7 tools), and SiteVault integration (6 tools).
* Security: MCP endpoint requires API key (`X-Royal-MCP-API-Key` header) with rate limiting at 60 requests per minute per IP and timing-safe comparison.

= 1.2.3 =
* Security: SSRF protection for outbound URLs; text domain renamed to `royal-mcp`; menu slugs updated for wp.org compliance.

= 1.2.2 =
* Feature: Documentation link on the Plugins page and documentation banner on the settings page.

= 1.2.1 =
* Fix: Claude Connector setup guide link renders correctly.

= 1.2.0 =
* Security: Origin header validation against DNS rebinding, session ID format validation, MCP 2025-03-26 Streamable HTTP spec compliance, and new `royal_mcp_allowed_origins` filter.

= 1.1.0 =
* Feature: Multi-platform AI support (Claude, OpenAI, Gemini, Groq, Azure, Bedrock), Claude Desktop MCP connector, activity logging, and connection testing.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 2.0.5 =
Security, form entry and activity log tools for eight more plugins and a faster connection on slow hosts; recommended for all sites.

= 2.0.4 =
Login protection and Forminator tools, a faster connection check and safer undo; recommended for all sites.

= 2.0.3 =
Cache, cookie consent and Custom Post Type UI tools, safer sign-in and undo; recommended for all sites.

= 2.0.2 =
Skills for Claude Code, WordPress 7.2 support and security improvements; recommended for all sites.

= 2.0.1 =
JetEngine, FluentSMTP and Mailchimp for WP tools, local WP-CLI connections, safety switches for risky tools and security improvements; recommended for all sites.

= 2.0.0 =
Major release: new Dashboard, Context and Skills screens and 100 more tools. Settings are now on two screens, Connections and Safety.

= 1.5.17 =
Security release, recommended for all sites. Activity Log entries older than 90 days are removed by the daily cleanup.

= 1.5.16 =
Security release: protected meta keys are enforced more strictly; recommended for all sites.

= 1.5.15 =
Form entries now hide personal details by default, and new MailPoet, Relevanssi, Ninja Forms and Fluent Forms tools; recommended for all sites.

= 1.5.14 =
Security and undo improvements; if you send the API key in the X-Royal-MCP-API-Key header, switch to Authorization: Bearer.

= 1.5.13 =
Hides keys and tokens that other plugins store from every tool response; recommended for all sites.

= 1.5.12 =
Claude and ChatGPT now sign in at Royal MCP's own address; existing connections keep working.

= 1.5.11 =
If a connection sends your API key in the X-Royal-MCP-API-Key header, switch it to Authorization: Bearer; the old header still works in this release.

= 1.4.37 =
Adds six Royal AI Firewall tools, a Royal Tools admin page with one-click install links to the free Royal Plugins family, a connection-health diagnostic tool, an Elementor widget-settings read tool, and expands wp_update_post / wp_update_page with menu_order and other missing fields plus real read-after-write response shape.

= 1.4.36 =
Adds three diagnostic tools (site status, error-log tail, cron schedule), preserves HTML across several write tools, and adds admin notices for two common environment issues that block OAuth discovery.

= 1.4.33 =
Adds scheduling and backdating to the post and page write tools, expands the create-status enum, and exposes a new action hook for ecosystem extensions.

= 1.4.32 =
Adds snippet excerpts to `wp_search` and pagination to `wc_get_orders`. Note: `wc_get_orders` response shape changes from a bare array to `{orders, page, per_page, total, total_pages}`.

= 1.4.31 =
Security hardening and ergonomic improvements for post-identifying tools. Recommended for all users.

= 1.4.30 =
Adds the first structural-write Elementor tool plus capability-order hardening across six integration wrappers. Recommended for all users.

= 1.4.29 =
Reliability fix for the runtime DB migration. Recommended for anyone on 1.4.27.

= 1.4.28 =
Adds `Authorization: Bearer` header support for API keys and covers the post URL slug in the SEO meta tools. Both changes are strictly additive.

= 1.4.27 =
Reliability patch: MCP session state moved onto a dedicated table. No customer action required.

= 1.4.26 =
Security patch: per-tool capability checks across the OAuth tool surface. Recommended for all users.

= 1.4.25 =
Recommended update. Settings page UX pass and new in-product setup guides for Claude.ai, ChatGPT, Claude Desktop, and Cursor.

= 1.4.24 =
Recommended update. Adds Advanced Custom Fields integration and enables variable-product creation in WooCommerce.

= 1.4.23 =
Strongly recommended update. AI Platforms model dropdowns refreshed across every provider.

= 1.4.22 =
Recommended update. Fixes Test Connection on Claude, restores clearing of manual OAuth credentials, and adds two new self-check admin notices.

= 1.4.21 =
Recommended update for WordPress 7.0: preserves escape sequences inside Gutenberg block content on the post and page write tools.

= 1.4.17 =
Critical fix for OAuth authorization codes. Also adds a Reset OAuth State button and Activity Log entries for MCP tool calls.

= 1.4.16 =
Recommended update: OAuth failures now write to Activity Logs with the exact error code, description, and HTTP status.

= 1.4.15 =
Critical update: four fixes to the API key flow, session TTL, and cache headers. Existing keys keep working.

= 1.4.14 =
Recommended update: unauthenticated GET on the MCP endpoint returns 401 with `WWW-Authenticate` so web-based MCP clients trigger OAuth discovery correctly.

= 1.4.13 =
Recommended update: OAuth endpoint caching hardened plus 17 new WooCommerce tools (variable products, attributes, coupon CRUD).

= 1.4.12 =
Recommended update: fixes tool-list silent failure on Claude Desktop and adds a slug alias on `wp_get_taxonomies`.

= 1.4.11 =
Adds `wp_update_term`, the term-meta tools, and `wp_get_taxonomies`, with existing term tools accepting any registered taxonomy.

= 1.4.10 =
Adds 16 new tools spanning Royal Ledger, ForgeCache, and Royal Links integrations, SEO meta, permalink structure, and post revision history plus restore.

= 1.4.9 =
Adds 13 new tools across theme appearance, menu item CRUD, and comment moderation, with theme writes gated by an admin toggle and opt-in allowlist filter.

= 1.4.8 =
Fixes a setup failure on sites updated from an early build. Recommended for anyone unable to add Royal MCP as a Claude connector.

= 1.4.7 =
Adds plugin-settings read (sensitive keys redacted) and allowlisted options write. New "Allow AI to write WordPress options" toggle is OFF by default.

= 1.3.0 =
Major security and feature update. Recommended for all users.

= 1.2.3 =
Security: SSRF protection for outbound requests plus wp.org compliance fixes.

= 1.2.0 =
Security hardening and MCP spec compliance improvements. Recommended for all users.
