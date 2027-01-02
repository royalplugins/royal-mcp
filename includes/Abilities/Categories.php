<?php
/**
 * Pre-registers Royal MCP's ability categories on wp_abilities_api_categories_init,
 * before ability registration walks the tool registry.
 *
 * WP core requires every ability to reference a pre-registered category slug — an ability
 * whose `category` arg does not resolve to a registered category throws at registration time.
 */

namespace Royal_MCP\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Categories {

	const NAMESPACE_PREFIX = 'royal-mcp';

	/**
	 * Category slug (short key) → label + description.
	 *
	 * Keyed by the short slug; full registered slug is composed via {@see category_slug()}.
	 */
	private static function catalog(): array {
		return array(
			'core'         => array(
				'label'       => __( 'Royal MCP: Core', 'royal-mcp' ),
				'description' => __( 'Core WordPress operations: posts, pages, media, terms, comments, users, options, menus, themes, SEO meta, permalinks, revisions, cron, error log, connection health, search, site info.', 'royal-mcp' ),
			),
			'woocommerce'  => array(
				'label'       => __( 'Royal MCP: WooCommerce', 'royal-mcp' ),
				'description' => __( 'WooCommerce products, orders, coupons, variations, customers, and store stats.', 'royal-mcp' ),
			),
			'elementor'    => array(
				'label'       => __( 'Royal MCP: Elementor', 'royal-mcp' ),
				'description' => __( 'Elementor page operations: outline read, clone, replace text, replace image, import template, add widget, list local templates.', 'royal-mcp' ),
			),
			'forgecache'   => array(
				'label'       => __( 'Royal MCP: ForgeCache', 'royal-mcp' ),
				'description' => __( 'ForgeCache cache statistics, URL purge, and full cache clear.', 'royal-mcp' ),
			),
			'sitevault'    => array(
				'label'       => __( 'Royal MCP: SiteVault', 'royal-mcp' ),
				'description' => __( 'SiteVault backups: create, read, status, schedules, and stats.', 'royal-mcp' ),
			),
			'guardpress'   => array(
				'label'       => __( 'Royal MCP: GuardPress', 'royal-mcp' ),
				'description' => __( 'GuardPress security: audit log, blocked IPs, failed logins, vulnerability scan, and security status.', 'royal-mcp' ),
			),
			'royal-links'  => array(
				'label'       => __( 'Royal MCP: Royal Links', 'royal-mcp' ),
				'description' => __( 'Royal Links link management and click statistics.', 'royal-mcp' ),
			),
			'royal-ledger' => array(
				'label'       => __( 'Royal MCP: Royal Ledger', 'royal-mcp' ),
				'description' => __( 'Royal Ledger renewals, costs, and license keys.', 'royal-mcp' ),
			),
			'acf'          => array(
				'label'       => __( 'Royal MCP: ACF', 'royal-mcp' ),
				'description' => __( 'Advanced Custom Fields (ACF) field read/update and group enumeration.', 'royal-mcp' ),
			),
			'raif'         => array(
				'label'       => __( 'Royal MCP: Royal AI Firewall', 'royal-mcp' ),
				'description' => __( 'Royal AI Firewall bot classification, block list, and firewall statistics.', 'royal-mcp' ),
			),
			'redirection'  => array(
				'label'       => __( 'Royal MCP: Redirection', 'royal-mcp' ),
				'description' => __( 'Redirection plugin: list/create/update redirects, list groups.', 'royal-mcp' ),
			),
			'eps-301-redirects' => array(
				'label'       => __( 'Royal MCP: 301 Redirects', 'royal-mcp' ),
				'description' => __( '301 Redirects plugin: list, create and update redirects, list addresses that were not found.', 'royal-mcp' ),
			),
			'divi' => array(
				'label'       => __( 'Royal MCP: Divi', 'royal-mcp' ),
				'description' => __( 'Divi page and library operations: outline, find and replace, clone, image swap, templates and presets.', 'royal-mcp' ),
			),
			'yoast' => array(
				'label'       => __( 'Royal MCP: Yoast SEO', 'royal-mcp' ),
				'description' => __( 'Yoast SEO meta, schema, internal links and redirects.', 'royal-mcp' ),
			),
			'wordfence' => array(
				'label'       => __( 'Royal MCP: Wordfence', 'royal-mcp' ),
				'description' => __( 'Wordfence security status, scan results, blocked IPs, failed logins and blocked requests.', 'royal-mcp' ),
			),
			'litespeed' => array(
				'label'       => __( 'Royal MCP: LiteSpeed Cache', 'royal-mcp' ),
				'description' => __( 'LiteSpeed Cache status, settings and purging.', 'royal-mcp' ),
			),
			'updraftplus' => array(
				'label'       => __( 'Royal MCP: UpdraftPlus', 'royal-mcp' ),
				'description' => __( 'UpdraftPlus backup history, status, schedule and backups on demand.', 'royal-mcp' ),
			),
			'wpforms' => array(
				'label'       => __( 'Royal MCP: WPForms', 'royal-mcp' ),
				'description' => __( 'WPForms forms and submissions.', 'royal-mcp' ),
			),
			'solid-security' => array(
				'label'       => __( 'Royal MCP: Solid Security', 'royal-mcp' ),
				'description' => __( 'Solid Security status, lockouts, events and IP bans.', 'royal-mcp' ),
			),
			'contact-form-7' => array(
				'label'       => __( 'Royal MCP: Contact Form 7', 'royal-mcp' ),
				'description' => __( 'Contact Form 7 forms and submissions.', 'royal-mcp' ),
			),
			'monsterinsights' => array(
				'label'       => __( 'Royal MCP: MonsterInsights', 'royal-mcp' ),
				'description' => __( 'MonsterInsights analytics overview, top pages, sources and search queries.', 'royal-mcp' ),
			),
			'w3-total-cache' => array(
				'label'       => __( 'Royal MCP: W3 Total Cache', 'royal-mcp' ),
				'description' => __( 'W3 Total Cache configuration, purging and statistics.', 'royal-mcp' ),
			),
			'seo-reads' => array(
				'label'       => __( 'Royal MCP: SEO reads', 'royal-mcp' ),
				'description' => __( 'Rank Math scores and missing-URL logs, and Search Console performance from SEObolt.', 'royal-mcp' ),
			),
			'backup-status' => array(
				'label'       => __( 'Royal MCP: Backup status', 'royal-mcp' ),
				'description' => __( 'Backup status from All-in-One WP Migration, WPvivid, Jetpack VaultPress Backup, BackWPup and Backuply.', 'royal-mcp' ),
			),
			'duplicator' => array(
				'label'       => __( 'Royal MCP: Duplicator', 'royal-mcp' ),
				'description' => __( 'Duplicator migration packages and installers.', 'royal-mcp' ),
			),
			'buddypress' => array(
				'label'       => __( 'Royal MCP: BuddyPress', 'royal-mcp' ),
				'description' => __( 'BuddyPress members, groups and activity.', 'royal-mcp' ),
			),
			'events-calendar' => array(
				'label'       => __( 'Royal MCP: The Events Calendar', 'royal-mcp' ),
				'description' => __( 'The Events Calendar events, venues and organizers: list, read, create and change.', 'royal-mcp' ),
			),
			'tablepress'    => array(
				'label'       => __( 'Royal MCP: TablePress', 'royal-mcp' ),
				'description' => __( 'TablePress tables: list, read, create, copy, export and change cells.', 'royal-mcp' ),
			),
			'code-snippets' => array(
				'label'       => __( 'Royal MCP: Code Snippets', 'royal-mcp' ),
				'description' => __( 'Code Snippets: list and read snippets, recent deactivations, deactivate a snippet, change name, description and tags.', 'royal-mcp' ),
			),
			'wpcode'        => array(
				'label'       => __( 'Royal MCP: WPCode', 'royal-mcp' ),
				'description' => __( 'WPCode snippets, read only: list, read one snippet, read its status and last error.', 'royal-mcp' ),
			),
			'complianz'     => array(
				'label'       => __( 'Royal MCP: Complianz', 'royal-mcp' ),
				'description' => __( 'Complianz consent setup: status, cookies, services, banner texts and legal documents; change banner texts and cookie descriptions.', 'royal-mcp' ),
			),
			'cookie-consent' => array(
				'label'       => __( 'Royal MCP: Cookie consent', 'royal-mcp' ),
				'description' => __( 'CookieYes and Cookie Notice: consent setup status, banner texts, cookies and categories; change banner texts and cookie and category descriptions, with undo.', 'royal-mcp' ),
			),
			'custom-post-type-ui' => array(
				'label'       => __( 'Royal MCP: Custom Post Type UI', 'royal-mcp' ),
				'description' => __( 'Custom Post Type UI post types and taxonomies: list them, register new ones and change their labels, with undo.', 'royal-mcp' ),
			),
			'relevanssi'    => array(
				'label'       => __( 'Royal MCP: Relevanssi', 'royal-mcp' ),
				'description' => __( 'Relevanssi search: search the site, index status, top and zero-hit searches (totals only), re-index a post, synonyms and stopwords.', 'royal-mcp' ),
			),
			'ninja-forms'   => array(
				'label'       => __( 'Royal MCP: Ninja Forms', 'royal-mcp' ),
				'description' => __( 'Ninja Forms forms, fields and submissions, read only; personal fields masked.', 'royal-mcp' ),
			),
			'fluent-forms'  => array(
				'label'       => __( 'Royal MCP: Fluent Forms', 'royal-mcp' ),
				'description' => __( 'Fluent Forms forms, fields and entries, read only; personal fields masked.', 'royal-mcp' ),
			),
			'royal-affiliate' => array(
				'label'       => __( 'Royal MCP: Royal Affiliate', 'royal-mcp' ),
				'description' => __( 'Royal Affiliate affiliates, referrals, campaigns, creatives, payouts, landing pages, fraud incidents and the activity log; personal details left out.', 'royal-mcp' ),
			),
			'formforge'     => array(
				'label'       => __( 'Royal MCP: FormForge', 'royal-mcp' ),
				'description' => __( 'FormForge forms, entry counts, single entries with personal fields masked, analytics, and new forms from a copy or a template.', 'royal-mcp' ),
			),
			'mailpoet'      => array(
				'label'       => __( 'Royal MCP: MailPoet', 'royal-mcp' ),
				'description' => __( 'MailPoet lists and subscribers, newsletter drafts, test sends, guarded scheduling and sent-email statistics.', 'royal-mcp' ),
			),
			'image-optimisation' => array(
				'label'       => __( 'Royal MCP: Image Optimisation', 'royal-mcp' ),
				'description' => __( 'Image optimisation status from Smush, EWWW Image Optimizer, Imagify or ShortPixel: image counts, space saved, auto-optimise and bulk-run state.', 'royal-mcp' ),
			),
			'jetpack'       => array(
				'label'       => __( 'Royal MCP: Jetpack', 'royal-mcp' ),
				'description' => __( 'Jetpack site stats from WordPress.com, the module list, and switching modules on or off.', 'royal-mcp' ),
			),
			'really-simple-security' => array(
				'label'       => __( 'Royal MCP: Really Simple Security', 'royal-mcp' ),
				'description' => __( 'Really Simple Security SSL, hardening and certificate status, and stored vulnerability results.', 'royal-mcp' ),
			),
			'wp-optimize'   => array(
				'label'       => __( 'Royal MCP: WP-Optimize', 'royal-mcp' ),
				'description' => __( 'WP-Optimize page cache status and page cache purging.', 'royal-mcp' ),
			),
			'wpmailsmtp'    => array(
				'label'       => __( 'Royal MCP: WP Mail SMTP', 'royal-mcp' ),
				'description' => __( 'WP Mail SMTP sending status and last error, a rate-limited test email, and email log availability.', 'royal-mcp' ),
			),
			'jetengine'     => array(
				'label'       => __( 'Royal MCP: JetEngine', 'royal-mcp' ),
				'description' => __( 'JetEngine post types, meta field definitions, custom content type items and relations, and field value changes on posts and content type items, with undo.', 'royal-mcp' ),
			),
			'fluentsmtp'    => array(
				'label'       => __( 'Royal MCP: FluentSMTP', 'royal-mcp' ),
				'description' => __( 'FluentSMTP connections, health and last error, and a rate-limited test email.', 'royal-mcp' ),
			),
			'mc4wp'         => array(
				'label'       => __( 'Royal MCP: Mailchimp for WP', 'royal-mcp' ),
				'description' => __( 'Mailchimp for WP connection status, audiences with member counts, sign-up forms and the audiences each form uses, with undo.', 'royal-mcp' ),
			),
			'limit-login-attempts' => array(
				'label'       => __( 'Royal MCP: Limit Login Attempts Reloaded', 'royal-mcp' ),
				'description' => __( 'Limit Login Attempts Reloaded status, current lockouts, the lockout log and the access lists; unlock an address.', 'royal-mcp' ),
			),
			'loginizer' => array(
				'label'       => __( 'Royal MCP: Loginizer', 'royal-mcp' ),
				'description' => __( 'Loginizer status, failed logins, lockouts and address ranges; blacklist an address or clear a lockout.', 'royal-mcp' ),
			),
			'all-in-one-security' => array(
				'label'       => __( 'Royal MCP: All-In-One Security', 'royal-mcp' ),
				'description' => __( 'All-In-One Security status and score, locked and blocked addresses, failed logins, the audit log and file changes; unlock, block or unblock an address.', 'royal-mcp' ),
			),
			'forminator' => array(
				'label'       => __( 'Royal MCP: Forminator', 'royal-mcp' ),
				'description' => __( 'Forminator forms, polls and quizzes, and their entries with personal details masked.', 'royal-mcp' ),
			),
			'siteground-security' => array(
				'label'       => __( 'Royal MCP: SiteGround Security', 'royal-mcp' ),
				'description' => __( 'SiteGround Security status, lockouts, blocked addresses, the login access list and the activity log.', 'royal-mcp' ),
			),
			'sucuri' => array(
				'label'       => __( 'Royal MCP: Sucuri Security', 'royal-mcp' ),
				'description' => __( 'Sucuri Security status, the audit log, failed logins and trusted addresses.', 'royal-mcp' ),
			),
			'siteguard' => array(
				'label'       => __( 'Royal MCP: SiteGuard WP Plugin', 'royal-mcp' ),
				'description' => __( 'SiteGuard status, login history and locked-out addresses.', 'royal-mcp' ),
			),
			'cfdb7' => array(
				'label'       => __( 'Royal MCP: Contact Form 7 Database Addon', 'royal-mcp' ),
				'description' => __( 'Contact Form 7 Database Addon forms and their stored entries with personal details masked.', 'royal-mcp' ),
			),
			'metform' => array(
				'label'       => __( 'Royal MCP: MetForm', 'royal-mcp' ),
				'description' => __( 'MetForm forms and their entries with personal details masked.', 'royal-mcp' ),
			),
			'bebuilder' => array(
				'label'       => __( 'Royal MCP: BeBuilder', 'royal-mcp' ),
				'description' => __( 'Pages built with BeBuilder (BeTheme): outline, text, images and copies.', 'royal-mcp' ),
			),
			'formidable' => array(
				'label'       => __( 'Royal MCP: Formidable Forms', 'royal-mcp' ),
				'description' => __( 'Formidable forms and their entries with personal details masked.', 'royal-mcp' ),
			),
			'sureforms' => array(
				'label'       => __( 'Royal MCP: SureForms', 'royal-mcp' ),
				'description' => __( 'SureForms forms and their entries with personal details masked.', 'royal-mcp' ),
			),
			'simple-history' => array(
				'label'       => __( 'Royal MCP: Simple History', 'royal-mcp' ),
				'description' => __( 'Simple History activity log, single events and summaries.', 'royal-mcp' ),
			),
			'disable-comments' => array(
				'label'       => __( 'Royal MCP: Disable Comments', 'royal-mcp' ),
				'description' => __( 'Disable Comments: where comments are switched off and the plugin settings; switch comments off everywhere, on chosen post types, or back on, with undo.', 'royal-mcp' ),
			),
			'wp-statistics' => array(
				'label'       => __( 'Royal MCP: WP Statistics', 'royal-mcp' ),
				'description' => __( 'WP Statistics traffic totals: visitors and views, top pages, traffic sources and visitors online now, as totals only.', 'royal-mcp' ),
			),
			'easywpsmtp' => array(
				'label'       => __( 'Royal MCP: Easy WP SMTP', 'royal-mcp' ),
				'description' => __( 'Easy WP SMTP sending status and last error, a rate-limited test email, and email log availability.', 'royal-mcp' ),
			),
			'gosmtp' => array(
				'label'       => __( 'Royal MCP: GoSMTP', 'royal-mcp' ),
				'description' => __( 'GoSMTP connections, sender and backup connection, a rate-limited test email, and email log availability.', 'royal-mcp' ),
			),
			'postsmtp' => array(
				'label'       => __( 'Royal MCP: Post SMTP', 'royal-mcp' ),
				'description' => __( 'Post SMTP sending status, run mode and fallback, a rate-limited test email, and the email log with recipients masked.', 'royal-mcp' ),
			),
			'wp-activity-log' => array(
				'label'       => __( 'Royal MCP: WP Activity Log', 'royal-mcp' ),
				'description' => __( 'WP Activity Log events, single events and summaries.', 'royal-mcp' ),
			),
			'antispam-bee'  => array(
				'label'       => __( 'Royal MCP: Antispam Bee', 'royal-mcp' ),
				'description' => __( 'Antispam Bee settings and what it caught, by reason.', 'royal-mcp' ),
			),
			'akismet'       => array(
				'label'       => __( 'Royal MCP: Akismet', 'royal-mcp' ),
				'description' => __( 'Akismet status and settings, the Check for Spam recheck of pending comments, and spam statistics.', 'royal-mcp' ),
			),
			'cache-plugins' => array(
				'label'       => __( 'Royal MCP: Cache plugins', 'royal-mcp' ),
				'description' => __( 'Cache status and clearing for WP Rocket, WP Fastest Cache, WP Super Cache, SpeedyCache, SiteGround Speed Optimizer, Autoptimize, Redis Object Cache and Breeze.', 'royal-mcp' ),
			),
		);
	}

	/**
	 * Fires on wp_abilities_api_categories_init, before abilities are registered.
	 */
	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		foreach ( self::catalog() as $short_slug => $spec ) {
			wp_register_ability_category(
				self::category_slug( $short_slug ),
				array(
					'label'       => $spec['label'],
					'description' => $spec['description'],
				)
			);
		}
	}

	/**
	 * Compose the full registered category slug from a short key.
	 */
	public static function category_slug( string $short_slug ): string {
		return self::NAMESPACE_PREFIX . '-' . $short_slug;
	}

	/**
	 * All registered category slugs (full form). Used by e2e assertions and by the Registrar
	 * lookup path when dispatching an ability to its category.
	 */
	public static function get_all_slugs(): array {
		return array_map( array( __CLASS__, 'category_slug' ), array_keys( self::catalog() ) );
	}
}
