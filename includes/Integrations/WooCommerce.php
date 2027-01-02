<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Envelope;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * WooCommerce MCP Integration
 *
 * Registers MCP tools for WooCommerce product, order, and customer management.
 * Only loaded when WooCommerce is active.
 */
class WooCommerce {

	/** Tools whose reply is a key => count map; ignored_args would read as data there. */
	const MAP_REPLIES = [ 'wc_get_coupon_count' ];

	/**
	 * Statuses the order tools may set. "refunded" is left out: a refund is
	 * made in WooCommerce, where the payment gateway is refunded too.
	 */
	const ORDER_STATUS_TARGETS = [ 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'failed' ];

	/** Order statuses the order tools do not change away from. */
	const ORDER_STATUS_LOCKED = [ 'refunded', 'checkout-draft', 'trash', 'auto-draft' ];

	/**
	 * Check if WooCommerce is available.
	 */
	public static function is_available() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Get tool definitions for MCP tools/list response.
	 */
	public static function get_tools() {
		// Always register so tools appear in MCP tools/list regardless of the
		// underlying plugin activation state. execute_tool gates at call time
		// with a clean 'not active' throw. Prevents ghost-tools UX where
		// activating a plugin post-MCP-connection requires the client to
		// reconnect before the tools become discoverable.

		return [
			[
				'name'        => 'wc_get_products',
				'description' => 'Get WooCommerce products. Without page: an array of up to per_page products (default 10, max 100). With page: {products, page, per_page, total, total_count, total_pages, ignored_args}; iterate page until page >= total_pages to list a whole catalog. Each row carries stock_quantity, stock_status and manage_stock.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'per_page'       => [ 'type' => 'integer', 'description' => 'Products per call (default 10, min 1, max 100)' ],
						'page'           => [ 'type' => 'integer', 'description' => 'Page number, 1-indexed. When given, the reply includes total and total_pages.' ],
						'include'        => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'description' => 'Only these product IDs' ],
						'exclude'        => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'description' => 'Leave out these product IDs' ],
						'sku'            => [ 'type' => 'string', 'description' => 'SKU to match (WooCommerce matches partial SKUs)' ],
						'stock_status'   => [ 'type' => 'string', 'enum' => [ 'instock', 'outofstock', 'onbackorder' ], 'description' => 'Stock status' ],
						'status'         => [ 'type' => 'string', 'description' => 'Product status (publish, draft, etc)' ],
						'category'       => [ 'type' => 'string', 'description' => 'Category slug to filter by' ],
						'search'         => [ 'type' => 'string', 'description' => 'Search term' ],
						'type'           => [ 'type' => 'string', 'description' => 'Product type (simple, variable, grouped, external)' ],
						'attribute'      => [ 'type' => 'string', 'description' => 'Global attribute taxonomy slug (e.g. pa_color from wc_get_product_attributes). Requires attribute_term.' ],
						'attribute_term' => [ 'type' => 'string', 'description' => 'Term slug or term_id within the attribute (e.g. black-color from wc_get_attribute_terms). Requires attribute.' ],
					],
				],
			],
			[
				'name'        => 'wc_get_product',
				'description' => 'Get single WooCommerce product by ID',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'id' => [ 'type' => 'integer', 'description' => 'Product ID' ],
					],
					'required'   => [ 'id' ],
				],
			],
			[
				'name'        => 'wc_create_product',
				'description' => 'Create a WooCommerce product (simple, variable, grouped or external; default simple) with name and optional prices, descriptions, SKU, stock_quantity, category IDs. A draft unless status is publish (needs publish_products); use draft unless the user asked to publish. Requires edit_products. Returns ID, URL and an undo token that deletes it.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'name'          => [ 'type' => 'string', 'description' => 'Product name' ],
						'type'          => [ 'type' => 'string', 'enum' => [ 'simple', 'variable', 'grouped', 'external' ] ],
						'regular_price' => [ 'type' => 'string', 'description' => 'Regular price' ],
						'sale_price'    => [ 'type' => 'string', 'description' => 'Sale price' ],
						'description'   => [ 'type' => 'string', 'description' => 'Full description' ],
						'short_description' => [ 'type' => 'string', 'description' => 'Short description' ],
						'sku'           => [ 'type' => 'string', 'description' => 'SKU' ],
						'status'        => [ 'type' => 'string', 'enum' => [ 'publish', 'draft' ] ],
						'stock_quantity' => [ 'type' => 'integer', 'description' => 'Stock quantity' ],
						'categories'    => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'description' => 'Category IDs' ],
					],
					'required'   => [ 'name' ],
				],
			],
			[
				'name'        => 'wc_update_product',
				'description' => 'Update one WooCommerce product by id: name, prices, description, short_description, sku, status or stock_quantity; pass at least one. Only set status to publish when the user asked to publish; otherwise use draft or leave the status as it is. Saved fields are read back and checked. Requires edit_product on it, and publish_products to publish. A price of 0, or one more than 90% below the regular price, needs allow_large_drop: true. Returns an undo token that restores the earlier values.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'id'            => [ 'type' => 'integer' ],
						'name'          => [ 'type' => 'string' ],
						'regular_price' => [ 'type' => 'string' ],
						'sale_price'    => [ 'type' => 'string' ],
						'description'   => [ 'type' => 'string' ],
						'short_description' => [ 'type' => 'string' ],
						'sku'           => [ 'type' => 'string' ],
						'status'        => [ 'type' => 'string' ],
						'stock_quantity' => [ 'type' => 'integer' ],
						'allow_large_drop' => [ 'type' => 'boolean', 'description' => 'true allows a price of 0 or a cut of more than 90% from the regular price, once the user confirmed it. Default false.' ],
					],
					'required'   => [ 'id' ],
				],
			],
			[
				'name'        => 'wc_get_orders',
				'description' => 'Get WooCommerce orders, newest first. Returns {orders, page, per_page, total, total_pages} — iterate page until page >= total_pages. Filter by creation date with after / before (inclusive, site timezone).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'per_page' => [ 'type' => 'integer', 'description' => 'Number of orders per page (default 10, min 1, max 100)' ],
						'page'     => [ 'type' => 'integer', 'description' => 'Page number, 1-indexed (default 1)' ],
						'status'   => [ 'type' => 'string', 'description' => 'Order status (processing, completed, on-hold, etc)' ],
						'after'    => [ 'type' => 'string', 'description' => 'Only orders created on or after this date: YYYY-MM-DD or an ISO 8601 date-time, site timezone' ],
						'before'   => [ 'type' => 'string', 'description' => 'Only orders created on or before this date: YYYY-MM-DD (the whole day) or an ISO 8601 date-time, site timezone' ],
					],
				],
			],
			[
				'name'        => 'wc_get_order',
				'description' => 'Get single WooCommerce order by ID. Returns id, status, total, subtotal, tax, shipping, currency, payment_method (raw gateway ID — bacs, cheque, stripe, etc.), payment_method_title (human display name — may be empty if gateway not registered), customer_name, billing_city, billing_country, items (product line items), fee_lines (custom fees), shipping_lines (shipping methods with rate details), date_created, date_paid.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'id' => [ 'type' => 'integer', 'description' => 'Order ID' ],
					],
					'required'   => [ 'id' ],
				],
			],
			[
				'name'        => 'wc_update_order_status',
				'description' => 'Update WooCommerce order status. Optional note may contain safe HTML — displayed in the WC admin order timeline. WooCommerce sends its usual customer and admin emails for the new status, and stock notifications when the change moves stock; pass send_emails=false to send none of these for this change (its undo sends none either). Moving an unpaid order to processing or completed needs allow_unpaid: true.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'id'          => [ 'type' => 'integer', 'description' => 'Order ID' ],
						'status'      => [ 'type' => 'string', 'description' => 'New status (pending, processing, completed, on-hold, cancelled, failed). Refunds are made in WooCommerce, not here.' ],
						'note'        => [ 'type' => 'string', 'description' => 'Optional order note. May contain safe HTML (links, formatting).' ],
						'send_emails' => [ 'type' => 'boolean', 'description' => 'Default true: WooCommerce sends its usual emails for this status change. false: no WooCommerce emails for this change only (customer and admin order emails, stock notifications).' ],
						'allow_unpaid' => [ 'type' => 'boolean', 'description' => 'true allows moving an unpaid order to processing or completed (stock is reduced and it ships). Only when payment was taken another way. Default false.' ],
					],
					'required'   => [ 'id', 'status' ],
				],
			],
			[
				'name'        => 'wc_create_order',
				'description' => 'Create a WooCommerce order programmatically. Use for B2B, wholesale, phone orders, manual invoicing. Stock is decremented only when status transitions into processing/completed — create as pending, then update status to processing to trigger stock reduction. Order emails are NOT auto-fired; pass send_emails=true to trigger the New Order email. A new order is unpaid: status processing or completed needs allow_unpaid: true.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'customer_id'    => [ 'type' => 'integer', 'description' => 'Optional WP user ID for the customer. Omit to create a guest order.' ],
						'allow_negative_fee' => [ 'type' => 'boolean', 'description' => 'Allow a fee line with a negative total (a discount). Default false.' ],
						'billing'        => [ 'type' => 'object', 'additionalProperties' => true, 'description' => 'Billing address: first_name, last_name, address_1, address_2, city, state, postcode, country, email, phone.' ],
						'shipping'       => [ 'type' => 'object', 'additionalProperties' => true, 'description' => 'Shipping address (same shape as billing, minus email/phone).' ],
						'line_items'     => [
							'type'        => 'array',
							'description' => 'Array of {product_id, quantity, variation_id?}. variation_id must belong to product_id.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'product_id'   => [ 'type' => 'integer' ],
									'quantity'     => [ 'type' => 'integer' ],
									'variation_id' => [ 'type' => 'integer' ],
								],
								'required'   => [ 'product_id', 'quantity' ],
							],
						],
						'status'         => [ 'type' => 'string', 'description' => 'Initial order status (default pending). Accepted: pending, processing, on-hold, completed, cancelled.' ],
						'payment_method' => [ 'type' => 'string', 'description' => 'Payment method ID (e.g. bacs, cheque, cod, stripe).' ],
						'shipping_lines' => [
							'type'        => 'array',
							'description' => 'Optional shipping lines. Array of {method_id, method_title, total}.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'method_id'    => [ 'type' => 'string' ],
									'method_title' => [ 'type' => 'string' ],
									'total'        => [ 'type' => 'string' ],
								],
							],
						],
						'fee_lines'      => [
							'type'        => 'array',
							'description' => 'Optional fee lines. Array of {name, total}.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'name'  => [ 'type' => 'string' ],
									'total' => [ 'type' => 'string' ],
								],
							],
						],
						'meta_data'      => [
							'type'        => 'array',
							'description' => 'Optional custom order meta. Array of {key, value}.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'key'   => [ 'type' => 'string' ],
									'value' => [ 'type' => [ 'string', 'integer', 'number', 'boolean', 'array', 'object', 'null' ] ],
								],
								'required'   => [ 'key' ],
							],
						],
						'customer_note'  => [ 'type' => 'string', 'description' => 'Customer-facing note attached to the order.' ],
						'send_emails'    => [ 'type' => 'boolean', 'description' => 'If true, fire the WC New Order email after creation. Default false.' ],
						'allow_unpaid' => [ 'type' => 'boolean', 'description' => 'true allows moving an unpaid order to processing or completed (stock is reduced and it ships). Only when payment was taken another way. Default false.' ],
					],
					'required'   => [ 'line_items' ],
				],
			],
			[
				'name'        => 'wc_update_order',
				'description' => 'Update an existing WooCommerce order. All fields except order_id are optional. line_items with an id update or remove (quantity 0) existing items; line_items without an id add new items. Totals and tax are recalculated only when line_items change, and product stock follows the item changes as on the order screen. Orders WooCommerce does not let you edit (paid, processing, completed) refuse line_items with order_not_editable unless allow_paid_order_edit is true. Every check runs before anything is saved. Address, note and status changes return an undo token; line_items and meta_data changes have no undo. Moving an unpaid order to processing or completed needs allow_unpaid: true.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'order_id'      => [ 'type' => 'integer', 'description' => 'Order ID to update.' ],
						'allow_paid_order_edit' => [ 'type' => 'boolean', 'description' => 'true allows line_items changes on an order WooCommerce does not let you edit (paid or completed). Default false.' ],
						'billing'       => [ 'type' => 'object', 'additionalProperties' => true, 'description' => 'Partial billing address — only provided keys are updated.' ],
						'shipping'      => [ 'type' => 'object', 'additionalProperties' => true, 'description' => 'Partial shipping address — only provided keys are updated.' ],
						'customer_note' => [ 'type' => 'string', 'description' => 'Replace customer-facing order note.' ],
						'status'        => [ 'type' => 'string', 'description' => 'New order status.' ],
						'allow_unpaid' => [ 'type' => 'boolean', 'description' => 'true allows moving an unpaid order to processing or completed (stock is reduced and it ships). Only when payment was taken another way. Default false.' ],
						'meta_data'     => [
							'type'        => 'array',
							'description' => 'Array of {key, value} to add/replace on the order meta.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'key'   => [ 'type' => 'string' ],
									'value' => [ 'type' => [ 'string', 'integer', 'number', 'boolean', 'array', 'object', 'null' ] ],
								],
								'required'   => [ 'key' ],
							],
						],
						'line_items'    => [
							'type'        => 'array',
							'description' => 'Array of {product_id, quantity, variation_id?, id?}. id present + quantity 0 = remove; id present + quantity > 0 = update; no id = add.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'id'           => [ 'type' => 'integer' ],
									'product_id'   => [ 'type' => 'integer' ],
									'quantity'     => [ 'type' => 'integer' ],
									'variation_id' => [ 'type' => 'integer' ],
								],
							],
						],
					],
					'required'   => [ 'order_id' ],
				],
			],
			[
				'name'        => 'wc_add_order_note',
				'description' => 'Add a note to a WooCommerce order. Private notes are internal (staff timeline only). Customer notes are emailed to the customer and shown on their order view. Content may contain safe HTML (links, formatting) — sanitized via wp_kses_post.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'order_id'      => [ 'type' => 'integer', 'description' => 'Order ID.' ],
						'note'          => [ 'type' => 'string', 'description' => 'Note content. May contain safe HTML.' ],
						'customer_note' => [ 'type' => 'boolean', 'description' => 'If true, note is emailed to the customer. Default false (private/internal note).' ],
					],
					'required'   => [ 'order_id', 'note' ],
				],
			],
			[
				'name'        => 'wc_get_customers',
				'description' => 'Get WooCommerce customers. Without page: an array of up to per_page customers (default 10, max 100). With page: {customers, page, per_page, total, total_count, total_pages, ignored_args}.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'per_page' => [ 'type' => 'integer', 'description' => 'Customers per call (default 10, min 1, max 100)' ],
						'page'     => [ 'type' => 'integer', 'description' => 'Page number, 1-indexed. When given, the reply includes total and total_pages.' ],
						'search'   => [ 'type' => 'string', 'description' => 'Search by name; login and email are searched too for users who may list users' ],
					],
				],
			],
			[
				'name'        => 'wc_get_store_stats',
				'description' => 'Get WooCommerce store statistics (revenue, orders, products)',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'period' => [ 'type' => 'string', 'description' => 'Period: today, week, month, year', 'enum' => [ 'today', 'week', 'month', 'year' ] ],
					],
				],
			],
			[
				'name'        => 'wc_get_product_variations',
				'description' => 'Get the variations of a variable WooCommerce product. Without page: an array of up to per_page variations (default 100, max 100). With page: {variations, page, per_page, total, total_count, total_pages, ignored_args}.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'product_id' => [ 'type' => 'integer', 'description' => 'Parent variable product ID' ],
						'per_page'   => [ 'type' => 'integer', 'description' => 'Variations per call (default 100, min 1, max 100)' ],
						'page'       => [ 'type' => 'integer', 'description' => 'Page number, 1-indexed. When given, the reply includes total and total_pages.' ],
					],
					'required'   => [ 'product_id' ],
				],
			],
			[
				'name'        => 'wc_get_variation',
				'description' => 'Get a single product variation by ID',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'product_id'   => [ 'type' => 'integer', 'description' => 'Parent product ID' ],
						'variation_id' => [ 'type' => 'integer', 'description' => 'Variation ID' ],
					],
					'required'   => [ 'product_id', 'variation_id' ],
				],
			],
			[
				'name'        => 'wc_create_variation',
				'description' => 'Create a new variation for a variable product',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'product_id'     => [ 'type' => 'integer', 'description' => 'Parent variable product ID' ],
						'attributes'     => [
							'type'        => 'array',
							'description' => 'Variation attributes, e.g. [{"name":"color","option":"red"}]',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'name'   => [ 'type' => 'string' ],
									'option' => [ 'type' => 'string' ],
								],
							],
						],
						'regular_price'  => [ 'type' => 'string', 'description' => 'Regular price' ],
						'sale_price'     => [ 'type' => 'string', 'description' => 'Sale price' ],
						'sku'            => [ 'type' => 'string', 'description' => 'SKU' ],
						'status'         => [ 'type' => 'string', 'enum' => [ 'publish', 'private' ] ],
						'manage_stock'   => [ 'type' => 'boolean', 'description' => 'Enable stock management' ],
						'stock_quantity' => [ 'type' => 'integer', 'description' => 'Stock quantity' ],
						'stock_status'   => [ 'type' => 'string', 'enum' => [ 'instock', 'outofstock', 'onbackorder' ] ],
						'weight'         => [ 'type' => 'string', 'description' => 'Weight' ],
						'dimensions'     => [
							'type'        => 'object',
							'description' => 'Product dimensions',
							'properties'  => [
								'length' => [ 'type' => 'string' ],
								'width'  => [ 'type' => 'string' ],
								'height' => [ 'type' => 'string' ],
							],
						],
						'description'    => [ 'type' => 'string', 'description' => 'Variation description' ],
						'image_id'       => [ 'type' => 'integer', 'description' => 'Image attachment ID' ],
					],
					'required'   => [ 'product_id' ],
				],
			],
			[
				'name'        => 'wc_update_variation',
				'description' => 'Update an existing product variation',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'product_id'     => [ 'type' => 'integer', 'description' => 'Parent product ID' ],
						'variation_id'   => [ 'type' => 'integer', 'description' => 'Variation ID' ],
						'attributes'     => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'properties' => [
									'name'   => [ 'type' => 'string' ],
									'option' => [ 'type' => 'string' ],
								],
							],
						],
						'regular_price'  => [ 'type' => 'string' ],
						'sale_price'     => [ 'type' => 'string' ],
						'sku'            => [ 'type' => 'string' ],
						'status'         => [ 'type' => 'string', 'enum' => [ 'publish', 'private' ] ],
						'manage_stock'   => [ 'type' => 'boolean' ],
						'stock_quantity' => [ 'type' => 'integer' ],
						'stock_status'   => [ 'type' => 'string', 'enum' => [ 'instock', 'outofstock', 'onbackorder' ] ],
						'weight'         => [ 'type' => 'string' ],
						'dimensions'     => [
							'type'       => 'object',
							'properties' => [
								'length' => [ 'type' => 'string' ],
								'width'  => [ 'type' => 'string' ],
								'height' => [ 'type' => 'string' ],
							],
						],
						'description'    => [ 'type' => 'string' ],
						'image_id'       => [ 'type' => 'integer' ],
					],
					'required'   => [ 'product_id', 'variation_id' ],
				],
			],
			[
				'name'        => 'wc_delete_variation',
				'description' => 'Delete one variation of a variable product; product_id must be its parent. force defaults to true (deleted for good); force false moves it to the trash. Requires delete_product on the variation. Returns an undo token: undo restores a trashed variation, or recreates a deleted one with a new ID.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'product_id'   => [ 'type' => 'integer', 'description' => 'Parent product ID' ],
						'variation_id' => [ 'type' => 'integer', 'description' => 'Variation ID' ],
						'force'        => [ 'type' => 'boolean', 'description' => 'Permanently delete (true) or trash (false). Default true.' ],
					],
					'required'   => [ 'product_id', 'variation_id' ],
				],
			],
			[
				'name'        => 'wc_batch_update_variations',
				'description' => 'Batch create, update, and/or delete product variations in one call. All operations are scoped to product_id — updates/deletes for variations belonging to a different product are rejected. Batch deletes are always permanent (force=true).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'product_id' => [ 'type' => 'integer', 'description' => 'Parent variable product ID' ],
						'create'     => [
							'type'        => 'array',
							'description' => 'Variations to create (same fields as wc_create_variation minus product_id)',
							'items'       => [ 'type' => 'object', 'additionalProperties' => true ],
						],
						'update'     => [
							'type'        => 'array',
							'description' => 'Variations to update — each must include variation_id',
							'items'       => [ 'type' => 'object', 'additionalProperties' => true ],
						],
						'delete'     => [
							'type'        => 'array',
							'description' => 'Variation IDs to permanently delete',
							'items'       => [ 'type' => 'integer' ],
						],
					],
					'required'   => [ 'product_id' ],
				],
			],
			[
				'name'        => 'wc_get_product_attributes',
				'description' => 'List all registered global WooCommerce product attributes with their pa_* taxonomy slugs and IDs. Use this before wc_set_product_attributes or wc_get_attribute_terms to discover correct attribute IDs and slugs.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
			],
			[
				'name'        => 'wc_get_attribute_terms',
				'description' => 'List all valid term options for a global WooCommerce attribute (e.g. all colours for pa_color). Pass the taxonomy slug (pa_*) returned by wc_get_product_attributes.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'taxonomy'     => [ 'type' => 'string', 'description' => 'Attribute taxonomy slug, e.g. pa_color (returned by wc_get_product_attributes)' ],
						'attribute_id' => [ 'type' => 'integer', 'description' => 'Attribute ID (alternative to taxonomy)' ],
						'hide_empty'   => [ 'type' => 'boolean', 'description' => 'Exclude terms with no products (default false)' ],
					],
				],
			],
			[
				'name'        => 'wc_create_product_attribute',
				'description' => 'Register a new global WooCommerce product attribute taxonomy (e.g. "Color" becomes pa_color). Returns the new attribute ID and pa_* slug.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'name'         => [ 'type' => 'string', 'description' => 'Attribute label shown in admin (e.g. Color)' ],
						'slug'         => [ 'type' => 'string', 'description' => 'Slug without pa_ prefix (auto-derived from name if omitted)' ],
						'type'         => [ 'type' => 'string', 'enum' => [ 'select', 'text', 'color', 'image', 'button' ], 'description' => 'Field type (default select)' ],
						'order_by'     => [ 'type' => 'string', 'enum' => [ 'menu_order', 'name', 'name_num', 'id' ], 'description' => 'Default sort order for terms (default menu_order)' ],
						'has_archives' => [ 'type' => 'boolean', 'description' => 'Enable public attribute archive pages (default false)' ],
					],
					'required'   => [ 'name' ],
				],
			],
			[
				'name'        => 'wc_set_product_attributes',
				'description' => 'Set which attributes a variable product uses — required before creating variations. For global attributes supply the attribute id (from wc_get_product_attributes) and options as term slugs or names. For custom (non-global) attributes use id 0 and supply a name. Replaces the whole attribute set; a malformed entry or an option with no matching term refuses the call and changes nothing.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'product_id' => [ 'type' => 'integer', 'description' => 'Product ID' ],
						'attributes' => [
							'type'        => 'array',
							'description' => 'Attribute definitions',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'id'        => [ 'type' => 'integer', 'description' => 'Global attribute ID (0 for custom attribute)' ],
									'name'      => [ 'type' => 'string', 'description' => 'Custom attribute name (required when id is 0)' ],
									'options'   => [ 'type' => 'array', 'items' => [ 'type' => 'string' ], 'description' => 'Term slugs/names (global) or plain values (custom)' ],
									'position'  => [ 'type' => 'integer', 'description' => 'Sort order (auto-assigned if omitted)' ],
									'visible'   => [ 'type' => 'boolean', 'description' => 'Show on product page (default true)' ],
									'variation' => [ 'type' => 'boolean', 'description' => 'Used for variation selection (default false)' ],
								],
							],
						],
					],
					'required'   => [ 'product_id', 'attributes' ],
				],
			],
			[
				'name'        => 'wc_get_coupons',
				'description' => 'List WooCommerce coupons with optional code search and status filter. Without page: an array of up to per_page coupons (default 10, max 100). With page: {coupons, page, per_page, total, total_count, total_pages, ignored_args}.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'search'   => [ 'type' => 'string', 'description' => 'Search by coupon code' ],
						'status'   => [ 'type' => 'string', 'enum' => [ 'publish', 'draft', 'trash', 'any' ], 'description' => 'Coupon status (default: publish)' ],
						'per_page' => [ 'type' => 'integer', 'description' => 'Coupons per call (default 10, min 1, max 100)' ],
						'page'     => [ 'type' => 'integer', 'description' => 'Page number, 1-indexed. When given, the reply includes total and total_pages.' ],
					],
				],
			],
			[
				'name'        => 'wc_get_coupon',
				'description' => 'Get a single WooCommerce coupon by ID or code',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'id'   => [ 'type' => 'integer', 'description' => 'Coupon post ID' ],
						'code' => [ 'type' => 'string', 'description' => 'Coupon code (used if id is not provided)' ],
					],
				],
			],
			[
				'name'        => 'wc_get_coupon_count',
				'description' => 'Return published, draft, and trashed WooCommerce coupon counts',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
			],
			[
				'name'        => 'wc_create_coupon',
				'description' => 'Create a new WooCommerce coupon. Description may contain safe HTML. A high-liability coupon (at least 90% off, a fixed discount of 500 or more, free shipping, or 50% or more off with unlimited or 1,000+ uses) is not saved on the first call: it returns confirm_token; show the user what the coupon does, then call again with the same arguments plus confirm_token within 10 minutes.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'code'                        => [ 'type' => 'string', 'description' => 'Coupon code (required, always stored lowercase)' ],
						'discount_type'               => [ 'type' => 'string', 'enum' => [ 'percent', 'fixed_cart', 'fixed_product' ], 'description' => 'Discount type (default: fixed_cart)' ],
						'amount'                      => [ 'type' => 'string', 'description' => 'Discount amount' ],
						'description'                 => [ 'type' => 'string', 'description' => 'Internal coupon description' ],
						'date_expires'                => [ 'type' => 'string', 'description' => 'Expiry date/time (e.g. "2026-12-31" or "2026-12-31T23:59:59")' ],
						'usage_limit'                 => [ 'type' => 'integer', 'description' => 'Max total uses (0 = unlimited)' ],
						'usage_limit_per_user'        => [ 'type' => 'integer', 'description' => 'Max uses per customer (0 = unlimited)' ],
						'limit_usage_to_x_items'      => [ 'type' => 'integer', 'description' => 'Max cart items the discount applies to (0 = all)' ],
						'individual_use'              => [ 'type' => 'boolean', 'description' => 'Cannot be combined with other coupons' ],
						'free_shipping'               => [ 'type' => 'boolean', 'description' => 'Grant free shipping' ],
						'exclude_sale_items'          => [ 'type' => 'boolean', 'description' => 'Exclude sale-priced items' ],
						'minimum_amount'              => [ 'type' => 'string', 'description' => 'Minimum order subtotal required' ],
						'maximum_amount'              => [ 'type' => 'string', 'description' => 'Maximum order subtotal allowed' ],
						'product_ids'                 => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'description' => 'Product IDs the coupon applies to' ],
						'excluded_product_ids'        => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'description' => 'Product IDs excluded from the coupon' ],
						'product_categories'          => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'description' => 'Category IDs the coupon applies to' ],
						'excluded_product_categories' => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'description' => 'Category IDs excluded from the coupon' ],
						'email_restrictions'          => [ 'type' => 'array', 'items' => [ 'type' => 'string' ], 'description' => 'Restrict coupon to these email addresses' ],
						'confirm_token' => [ 'type' => 'string', 'description' => 'The token a first call returned for a high-liability coupon; the other arguments must be the same.' ],
					],
					'required' => [ 'code' ],
				],
			],
			[
				'name'        => 'wc_update_coupon',
				'description' => 'Update an existing WooCommerce coupon; only supplied fields are changed. Description may contain safe HTML. A change to the type, amount, free shipping or usage limit that leaves the coupon high-liability (at least 90% off, a fixed discount of 500 or more, free shipping, or 50% or more off with unlimited or 1,000+ uses) saves nothing on the first call: it returns confirm_token; show the user what the coupon does, then call again with the same arguments plus confirm_token within 10 minutes.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'id'                          => [ 'type' => 'integer', 'description' => 'Coupon post ID' ],
						'code'                        => [ 'type' => 'string', 'description' => 'New coupon code (stored lowercase)' ],
						'discount_type'               => [ 'type' => 'string', 'enum' => [ 'percent', 'fixed_cart', 'fixed_product' ] ],
						'amount'                      => [ 'type' => 'string' ],
						'description'                 => [ 'type' => 'string' ],
						'date_expires'                => [ 'type' => 'string', 'description' => 'Expiry date/time, or empty string to clear' ],
						'usage_limit'                 => [ 'type' => 'integer' ],
						'usage_limit_per_user'        => [ 'type' => 'integer' ],
						'limit_usage_to_x_items'      => [ 'type' => 'integer' ],
						'individual_use'              => [ 'type' => 'boolean' ],
						'free_shipping'               => [ 'type' => 'boolean' ],
						'exclude_sale_items'          => [ 'type' => 'boolean' ],
						'minimum_amount'              => [ 'type' => 'string' ],
						'maximum_amount'              => [ 'type' => 'string' ],
						'product_ids'                 => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
						'excluded_product_ids'        => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
						'product_categories'          => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
						'excluded_product_categories' => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
						'email_restrictions'          => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
						'confirm_token' => [ 'type' => 'string', 'description' => 'The token a first call returned for a high-liability coupon; the other arguments must be the same.' ],
					],
					'required' => [ 'id' ],
				],
			],
			[
				'name'        => 'wc_delete_coupon',
				'description' => 'Delete a WooCommerce coupon; moves to trash by default, set force=true to permanently delete',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'id'    => [ 'type' => 'integer', 'description' => 'Coupon post ID' ],
						'force' => [ 'type' => 'boolean', 'description' => 'Permanently delete instead of moving to trash (default: false)' ],
					],
					'required' => [ 'id' ],
				],
			],
			[
				'name'        => 'wc_empty_coupon_trash',
				'description' => 'Permanently delete all trashed WooCommerce coupons',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
			],
		];
	}

	/**
	 * Save a coupon with its description exactly as given: WordPress unslashes what it
	 * saves, so backslashes in the description would otherwise be lost.
	 */
	public static function save_coupon_exact( $coupon ) {
		$id      = (int) $coupon->get_id();
		$excerpt = (string) $coupon->get_description( 'edit' );
		$done    = false;
		$keep    = static function ( $data, $postarr ) use ( $id, $excerpt, &$done ) {
			if ( ! $done && isset( $data['post_type'] ) && 'shop_coupon' === $data['post_type'] && $id === (int) ( $postarr['ID'] ?? 0 ) ) {
				$done                 = 0 === $id; // a new coupon: only its own insert, not another made during the save
				$data['post_excerpt'] = wp_slash( $excerpt );
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX, 2 );
		try {
			return $coupon->save();
		} finally {
			remove_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX );
		}
	}

	/**
	 * Save a product so backslashes in its description and short description survive.
	 * WooCommerce passes these fields to WordPress unslashed, so WordPress's unslash on save drops
	 * every backslash (block attributes, JSON). The text set on the product is put back just
	 * before the write, with the processing WordPress gives post content: HTML filtered for users
	 * without unfiltered_html, invalid entities converted, tags balanced when the site asks for
	 * it, emoji encoded where the posts table cannot store them. Only the post write WooCommerce's
	 * own data store makes for this save is changed: the override is armed as the last step before
	 * the data store runs (outermost save of this product only), fires on the first product post
	 * write after that, and is dropped when the save ends. A save in which WooCommerce writes no
	 * post fields (a price or stock change) arms nothing, so other writes in the call keep their text.
	 */
	public static function save_product_exact( $product ) {
		$content = (string) $product->get_description( 'edit' );
		$excerpt = (string) $product->get_short_description( 'edit' );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			// wp_filter_post_kses takes and returns slashed text, as WordPress's save filters do.
			$content = (string) wp_unslash( wp_filter_post_kses( wp_slash( $content ) ) );
			$excerpt = (string) wp_unslash( wp_filter_post_kses( wp_slash( $excerpt ) ) );
		}
		$done    = false;
		$armed   = false;
		$depth   = 0;
		$prepare = static function ( $text, $field ) {
			global $wpdb;
			$text = convert_invalid_entities( $text );
			if ( get_option( 'use_balanceTags' ) ) {
				$text = balanceTags( $text, true );
			}
			if ( 'utf8' === $wpdb->get_col_charset( $wpdb->posts, $field ) ) {
				$text = wp_encode_emoji( $text );
			}
			return $text;
		};
		// Saves of this same product nested inside its own save hooks are left alone.
		$enter = static function ( $obj ) use ( $product, &$depth ) {
			if ( $obj === $product ) {
				++$depth;
			}
		};
		$leave = static function ( $obj ) use ( $product, &$depth, &$armed ) {
			if ( $obj === $product ) {
				--$depth;
				$armed = false;
			}
		};
		$arm = static function ( $obj ) use ( $product, &$depth, &$armed, &$done ) {
			if ( $obj !== $product || $done || 1 !== $depth ) {
				return;
			}
			if ( (int) $obj->get_id() > 0 ) {
				// The fields that make WooCommerce's data store write the post row.
				$post_fields = [ 'description', 'short_description', 'name', 'parent_id', 'reviews_allowed', 'status', 'menu_order', 'date_created', 'date_modified', 'slug', 'post_password' ];
				if ( doing_action( 'save_post' ) || ! array_intersect( $post_fields, array_keys( (array) $obj->get_changes() ) ) ) {
					return;
				}
			}
			$armed = true;
		};
		$keep = static function ( $data, $postarr ) use ( $product, $content, $excerpt, $prepare, &$done, &$armed ) {
			if ( $armed && ! $done && isset( $data['post_type'] ) && 'product' === $data['post_type'] && (int) $product->get_id() === (int) ( $postarr['ID'] ?? 0 ) ) {
				$done                 = true;
				$armed                = false;
				$data['post_content'] = wp_slash( $prepare( $content, 'post_content' ) );
				$data['post_excerpt'] = wp_slash( $prepare( $excerpt, 'post_excerpt' ) );
			}
			return $data;
		};
		add_action( 'woocommerce_before_product_object_save', $enter, PHP_INT_MIN );
		add_action( 'woocommerce_before_product_object_save', $arm, PHP_INT_MAX );
		add_action( 'woocommerce_after_product_object_save', $leave, PHP_INT_MAX );
		add_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX, 2 );
		try {
			return $product->save();
		} finally {
			remove_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX );
			remove_action( 'woocommerce_after_product_object_save', $leave, PHP_INT_MAX );
			remove_action( 'woocommerce_before_product_object_save', $arm, PHP_INT_MAX );
			remove_action( 'woocommerce_before_product_object_save', $enter, PHP_INT_MIN );
		}
	}

	/**
	 * Execute a WooCommerce MCP tool.
	 *
	 * @param string $name Tool name.
	 * @param array  $args Tool arguments.
	 * @return mixed Result data.
	 * @throws \Exception If tool fails.
	 */
	public static function execute_tool( $name, $args ) {
		$result  = self::run_tool( $name, $args );
		$ignored = self::ignored_args( $name, $args );
		if ( null === $ignored || ! is_array( $result ) ) {
			return $result;
		}
		if ( in_array( $name, self::MAP_REPLIES, true ) ) {
			return $result;
		}
		if ( isset( $result['resultType'], $result['structuredContent'] ) && is_array( $result['structuredContent'] ) ) {
			if ( [] !== $ignored ) {
				$result['structuredContent']['ignored_args'] = $ignored;
				if ( isset( $result['content'][0]['text'] ) ) {
					$result['content'][0]['text'] .= ' Ignored arguments: ' . implode( ', ', $ignored ) . '.';
				}
			}
			return $result;
		}
		// A plain list reply keeps its shape; tools that page report ignored_args when called with page.
		if ( self::is_list( $result ) ) {
			return $result;
		}
		if ( [] !== $ignored || array_key_exists( 'ignored_args', $result ) ) {
			$result['ignored_args'] = $ignored;
		}
		return $result;
	}

	/**
	 * Arguments the caller sent that the tool's schema does not define.
	 *
	 * @return string[]|null Null when the tool has no schema here.
	 */
	private static function ignored_args( $name, $args ) {
		static $known = null;
		if ( null === $known ) {
			$known = [];
			foreach ( self::get_tools() as $tool ) {
				$known[ $tool['name'] ] = array_map( 'strval', array_keys( (array) ( $tool['inputSchema']['properties'] ?? [] ) ) );
			}
		}
		if ( ! isset( $known[ $name ] ) ) {
			return null;
		}
		return array_values( array_diff( array_map( 'strval', array_keys( (array) $args ) ), $known[ $name ] ) );
	}

	/**
	 * Runs one WooCommerce tool.
	 *
	 * @param string $name Tool name.
	 * @param array  $args Tool arguments.
	 * @return mixed Result data.
	 * @throws \Exception If tool fails.
	 */
	private static function run_tool( $name, $args ) {
		// Cap check runs BEFORE is_available for anti-fingerprint: unprivileged callers
		// get "no permission" not "WooCommerce is not active", so plugin presence is not
		// leaked to callers who couldn't use the tool anyway. Every WC tool gates behind
		// manage_woocommerce (the umbrella cap WC's own admin screens require: admins +
		// Shop Manager role have it; Customer, Subscriber, Contributor, and Editor do
		// NOT). Per-action additions (publish_products, delete_others_shop_orders, etc.)
		// layer on top below where the action is destructive.
		// WooCommerce creates manage_woocommerce; without WooCommerce,
		// administrators are told it is not active rather than refused.
		if ( ! current_user_can( self::is_available() ? 'manage_woocommerce' : 'manage_options' ) ) {
			throw new \Exception( 'You do not have permission to use WooCommerce tools.' );
		}

		if ( ! self::is_available() ) {
			throw new \Exception( 'WooCommerce is not active' );
		}

		switch ( $name ) {
			case 'wc_get_products':
				$gp_paged    = isset( $args['page'] );
				$gp_per_page = self::clamp_per_page( $args['per_page'] ?? 10 );
				$gp_page     = self::clamp_page( $args['page'] ?? 1 );
				$query_args  = [
					'limit'  => $gp_per_page,
					'page'   => $gp_page,
					'status' => sanitize_text_field( $args['status'] ?? 'publish' ),
					'return' => 'objects',
					'orderby' => [ 'date' => 'DESC', 'ID' => 'DESC' ],
				];
				if ( $gp_paged ) {
					$query_args['paginate'] = true;
				}
				foreach ( [ 'include', 'exclude' ] as $gp_id_arg ) {
					$gp_ids = self::parse_id_list( $args[ $gp_id_arg ] ?? null, $gp_id_arg );
					if ( [] !== $gp_ids ) {
						$query_args[ $gp_id_arg ] = $gp_ids;
					}
				}
				if ( isset( $args['sku'] ) && '' !== $args['sku'] ) {
					if ( ! is_string( $args['sku'] ) && ! is_int( $args['sku'] ) ) {
						throw new \Exception( 'sku must be a string.' );
					}
					$query_args['sku'] = sanitize_text_field( (string) $args['sku'] );
				}
				if ( isset( $args['stock_status'] ) && '' !== $args['stock_status'] ) {
					if ( ! is_string( $args['stock_status'] ) || ! in_array( $args['stock_status'], [ 'instock', 'outofstock', 'onbackorder' ], true ) ) {
						throw new \Exception( 'stock_status must be instock, outofstock or onbackorder.' );
					}
					$query_args['stock_status'] = $args['stock_status'];
				}
				if ( ! empty( $args['search'] ) ) {
					$query_args['s'] = sanitize_text_field( $args['search'] );
				}
				if ( ! empty( $args['category'] ) ) {
					$query_args['category'] = [ sanitize_text_field( $args['category'] ) ];
				}
				if ( ! empty( $args['type'] ) ) {
					$query_args['type'] = sanitize_text_field( $args['type'] );
				}
				$has_attr = ! empty( $args['attribute'] );
				$has_term = ! empty( $args['attribute_term'] );
				if ( $has_attr xor $has_term ) {
					throw new \Exception( 'attribute and attribute_term must be provided together.' );
				}
				if ( $has_attr && $has_term ) {
					$taxonomy = sanitize_text_field( $args['attribute'] );
					$term     = sanitize_text_field( $args['attribute_term'] );
					if ( ! taxonomy_exists( $taxonomy ) ) {
						throw new \Exception( 'Unknown attribute taxonomy: ' . $taxonomy );
					}
					$query_args['tax_query'] = [
						[
							'taxonomy' => $taxonomy,
							'field'    => is_numeric( $term ) ? 'term_id' : 'slug',
							'terms'    => is_numeric( $term ) ? intval( $term ) : $term,
						],
					];
				}
				$products = wc_get_products( $query_args );
				if ( ! $gp_paged ) {
					return array_map( [ __CLASS__, 'format_product_summary' ], $products );
				}
				$gp_total = (int) $products->total;
				if ( empty( $products->products ) && $gp_page > 1 ) {
					// WP_Query skips the row count when the requested page is empty.
					$gp_total = (int) wc_get_products( array_merge( $query_args, [ 'page' => 1, 'limit' => 1, 'return' => 'ids' ] ) )->total;
				}
				return self::paged_reply(
					'products',
					array_map( [ __CLASS__, 'format_product_summary' ], (array) $products->products ),
					$gp_page,
					$gp_per_page,
					$gp_total
				);

			case 'wc_get_product':
				$product = wc_get_product( intval( $args['id'] ) );
				if ( ! $product ) {
					throw new \Exception( 'Product not found' );
				}
				return self::format_product_detail( $product );

			case 'wc_create_product':
				// The shop-wide gate is manage_woocommerce; product capabilities
				// still decide for roles that have one without the other.
				if ( ! current_user_can( 'edit_products' ) ) {
					throw new \Exception( 'edit_products capability required to create products.' );
				}
				if ( 'publish' === ( $args['status'] ?? '' ) && ! current_user_can( 'publish_products' ) ) {
					throw new \Exception( 'publish_products capability required to publish a product. Create it as a draft instead.' );
				}
				$type              = sanitize_text_field( $args['type'] ?? 'simple' );
				$product_class_map = [
					'simple'   => '\WC_Product_Simple',
					'variable' => '\WC_Product_Variable',
					'grouped'  => '\WC_Product_Grouped',
					'external' => '\WC_Product_External',
				];
				if ( ! isset( $product_class_map[ $type ] ) ) {
					throw new \Exception( 'Unsupported product type: ' . $type . '. Supported types: simple, variable, grouped, external.' );
				}
				$class = $product_class_map[ $type ];
				if ( ! class_exists( $class ) ) {
					throw new \Exception( 'Product class not available: ' . $class . ' (WooCommerce may not be fully loaded)' );
				}
				$price_error = self::price_fields_error( $args );
				if ( '' !== $price_error ) {
					return Envelope::error( 'invalid_args', $price_error );
				}
				$product = new $class();
				$product->set_name( sanitize_text_field( $args['name'] ) );
				if ( isset( $args['regular_price'] ) ) {
					$product->set_regular_price( self::clean_price( $args['regular_price'] ) );
				}
				if ( isset( $args['sale_price'] ) ) {
					$product->set_sale_price( self::clean_price( $args['sale_price'] ) );
				}
				if ( isset( $args['description'] ) ) {
					$product->set_description( \Royal_MCP\MCP\Support\SafeText::rich_html( $args['description'] ) );
				}
				if ( isset( $args['short_description'] ) ) {
					$product->set_short_description( \Royal_MCP\MCP\Support\SafeText::rich_html( $args['short_description'] ) );
				}
				if ( isset( $args['sku'] ) ) {
					$product->set_sku( sanitize_text_field( $args['sku'] ) );
				}
				if ( isset( $args['stock_quantity'] ) ) {
					$product->set_manage_stock( true );
					$product->set_stock_quantity( self::clean_stock( $args['stock_quantity'] ) );
				}
				if ( isset( $args['categories'] ) ) {
					$product->set_category_ids( array_map( 'intval', $args['categories'] ) );
				}
				$product->set_status( in_array( $args['status'] ?? 'draft', [ 'publish', 'draft' ] ) ? $args['status'] : 'draft' );
				$product_id = self::save_product_exact( $product );
				if ( ! $product_id ) {
					throw new \Exception( 'Failed to create product' );
				}
				// Undo removes the specific product row we created via
				// $product->delete(true). Row-scoped, no other products touched.
				$cp_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_create_product',
					'summary' => sprintf( 'Delete the product %d created by this operation.', $product_id ),
					'target'  => [ 'product_id' => (int) $product_id ],
					'pre_op_state' => [
						'created_by_op'       => true,
						'created_fingerprint' => self::undo_fingerprint( 'product', $product_id ),
					],
				]);
				$cp_product_url = get_permalink( $product_id );
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Created product %d (%s), undo available. View: %s',
						$product_id,
						$type,
						$cp_product_url ?: '(no permalink)'
					),
					[
						'id'      => (int) $product_id,
						'type'    => $type,
						'status'  => $product->get_status(),
						'url'     => $cp_product_url,
						'created' => true,
					],
					$cp_undo_envelope
				);

			case 'wc_update_product':
				$up_product_id = intval( $args['id'] );
				$up_product    = $up_product_id > 0 ? wc_get_product( $up_product_id ) : null;
				if ( ! $up_product ) {
					return Envelope::error( 'not_found', sprintf( 'Product %d not found.', $up_product_id ), [ 'id' => $up_product_id ] );
				}
				if ( ! current_user_can( 'edit_product', $up_product_id ) ) {
					throw new \Exception( 'edit_product capability required on this product.' );
				}
				// Checked on the value that is stored (WordPress trims and lowercases a status).
				if ( isset( $args['status'] ) ) {
					if ( ! is_scalar( $args['status'] ) ) {
						throw new \Exception( 'status must be a string.' );
					}
					$args['status'] = sanitize_key( (string) $args['status'] );
				}
				if ( isset( $args['status'] ) && in_array( $args['status'], [ 'publish', 'future', 'private' ], true ) && ! current_user_can( 'publish_products' ) ) {
					throw new \Exception( 'publish_products capability required to publish a product.' );
				}
				// The status must be one WordPress knows, and moving the product
				// to the trash needs delete rights on it.
				if ( isset( $args['status'] ) ) {
					$up_post           = get_post( $up_product_id );
					$up_status_refusal = $up_post ? \Royal_MCP\MCP\Support\Post_Access::status_change_refusal( $up_post, $args['status'] ) : '';
					if ( '' !== $up_status_refusal ) {
						throw new \Exception( esc_html( $up_status_refusal ) );
					}
				}

				// Requested-field extraction. Keys mirror the MCP tool arg
				// names. WC stores currency values as strings for precision,
				// so regular_price / sale_price are string-typed here.
				$up_requested = [];
				if ( isset( $args['name'] ) )              $up_requested['name']              = sanitize_text_field( (string) $args['name'] );
				if ( isset( $args['description'] ) )       $up_requested['description']       = \Royal_MCP\MCP\Support\SafeText::rich_html( $args['description'] );
				if ( isset( $args['short_description'] ) ) $up_requested['short_description'] = \Royal_MCP\MCP\Support\SafeText::rich_html( $args['short_description'] );
				if ( isset( $args['sku'] ) )               $up_requested['sku']               = sanitize_text_field( (string) $args['sku'] );
				if ( isset( $args['status'] ) )            $up_requested['status']            = sanitize_text_field( (string) $args['status'] );
				$price_error = self::price_fields_error( $args, $up_product->get_regular_price( 'edit' ), $up_product->get_sale_price( 'edit' ) );
				if ( '' !== $price_error ) {
					return Envelope::error( 'invalid_args', $price_error, [ 'id' => $up_product_id ] );
				}
				$up_drop = self::large_price_drop_refusal( $up_product, $args );
				if ( null !== $up_drop ) {
					return $up_drop;
				}
				if ( isset( $args['regular_price'] ) )     $up_requested['regular_price']     = self::clean_price( $args['regular_price'] );
				if ( isset( $args['sale_price'] ) )        $up_requested['sale_price']        = self::clean_price( $args['sale_price'] );
				if ( isset( $args['stock_quantity'] ) )    $up_requested['stock_quantity']    = self::clean_stock( $args['stock_quantity'] );

				if ( empty( $up_requested ) ) {
					throw new \Exception( 'No update fields provided. Pass at least one of: name, description, short_description, sku, status, regular_price, sale_price, stock_quantity.' );
				}

				// Per-field reader closure — one call site for snapshot + verify.
				$up_read = function( $arg_key ) use ( $up_product_id ) {
					$p = wc_get_product( $up_product_id );
					if ( ! $p ) return null;
					switch ( $arg_key ) {
						case 'name':              return (string) $p->get_name( 'edit' );
						case 'description':       return (string) $p->get_description( 'edit' );
						case 'short_description': return (string) $p->get_short_description( 'edit' );
						case 'sku':               return (string) $p->get_sku( 'edit' );
						case 'status':            return (string) $p->get_status( 'edit' );
						case 'regular_price':     return (string) $p->get_regular_price( 'edit' );
						case 'sale_price':        return (string) $p->get_sale_price( 'edit' );
						case 'stock_quantity':    return (int) $p->get_stock_quantity( 'edit' );
					}
					return null;
				};

				// Snapshot BEFORE for requested fields. If stock_quantity is
				// in the request, ALSO snapshot manage_stock so undo can
				// restore the pre-op state fully — setting stock_quantity
				// flips manage_stock=true as a side effect.
				$up_before = [];
				foreach ( array_keys( $up_requested ) as $f ) {
					$up_before[ $f ] = $up_read( $f );
				}
                $up_manage_stock_before = null;
                if ( array_key_exists( 'stock_quantity', $up_requested ) ) {
                    $up_manage_stock_before = (bool) $up_product->get_manage_stock( 'edit' );
                }

				// Execute — same setter path as before, preserving the
				// manage_stock=true side effect on stock_quantity writes.
				if ( array_key_exists( 'name', $up_requested ) )              $up_product->set_name( $up_requested['name'] );
				if ( array_key_exists( 'description', $up_requested ) )       $up_product->set_description( $up_requested['description'] );
				if ( array_key_exists( 'short_description', $up_requested ) ) $up_product->set_short_description( $up_requested['short_description'] );
				if ( array_key_exists( 'sku', $up_requested ) )               $up_product->set_sku( $up_requested['sku'] );
				if ( array_key_exists( 'status', $up_requested ) )            $up_product->set_status( $up_requested['status'] );
				if ( array_key_exists( 'regular_price', $up_requested ) )     $up_product->set_regular_price( $up_requested['regular_price'] );
				if ( array_key_exists( 'sale_price', $up_requested ) )        $up_product->set_sale_price( $up_requested['sale_price'] );
				if ( array_key_exists( 'stock_quantity', $up_requested ) ) {
					$up_product->set_manage_stock( true );
					$up_product->set_stock_quantity( $up_requested['stock_quantity'] );
				}
				self::save_product_exact( $up_product );
				wc_delete_product_transients( $up_product_id );

				// Re-read AFTER for requested fields.
				$up_actual = [];
				foreach ( array_keys( $up_requested ) as $f ) {
					$up_actual[ $f ] = $up_read( $f );
				}

				$up_diff = \Royal_MCP\MCP\Support\WriteVerifier::diff( $up_requested, $up_before, $up_actual );
				\Royal_MCP\MCP\Support\WriteVerifier::throw_if_dropped( $up_diff, 'wc_update_product' );

				// Undo envelope — includes manage_stock_before when relevant.
				$up_undo_pre = [
					'prior_values'   => $up_before,
					'applied_values' => $up_actual,
				];
                if ( $up_manage_stock_before !== null ) {
                    $up_undo_pre['manage_stock_before'] = $up_manage_stock_before;
                }
				$up_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_update_product',
					'summary' => sprintf( 'Restore %d field(s) on product %d to prior values.', count( $up_before ), $up_product_id ),
					'target'  => [ 'product_id' => $up_product_id ],
					'pre_op_state' => $up_undo_pre,
				]);

				$up_struct = array_merge(
					[
						'id'      => $up_product_id,
						'updated' => true,
					],
					\Royal_MCP\MCP\Support\WriteVerifier::response_partial( $up_diff )
				);
				$up_summary = sprintf(
					'Updated product %d (%d field(s) applied%s), undo available.',
					$up_product_id,
					count( $up_diff['applied'] ) + count( $up_diff['silent_modifies'] ),
					! empty( $up_diff['silent_modifies'] ) ? ', WP modified value' : ''
				);
				return \Royal_MCP\MCP\Support\Envelope::success(
					$up_summary,
					$up_struct,
					$up_undo_envelope
				);

			case 'wc_get_orders':
				$per_page = self::clamp_per_page( $args['per_page'] ?? 10 );
				$page     = self::clamp_page( $args['page'] ?? 1 );
				$status   = ! empty( $args['status'] ) ? sanitize_text_field( $args['status'] ) : 'any';
				$go_query = [
					'limit'    => $per_page,
					'paged'    => $page,
					'status'   => $status,
					'type'     => 'shop_order',
					'orderby'  => 'date',
					'order'    => 'DESC',
					'paginate' => true,
				];
				$go_after  = self::order_date_arg( $args, 'after' );
				$go_before = self::order_date_arg( $args, 'before' );
				if ( null !== $go_after && null !== $go_before && $go_after > $go_before ) {
					throw new \Exception( 'after must not be later than before.' );
				}
				if ( null !== $go_after && null !== $go_before ) {
					$go_query['date_created'] = $go_after . '...' . $go_before;
				} elseif ( null !== $go_after ) {
					$go_query['date_created'] = '>=' . $go_after;
				} elseif ( null !== $go_before ) {
					$go_query['date_created'] = '<=' . $go_before;
				}
				$result = wc_get_orders( $go_query );
				return [
					'orders'      => array_map(
						static function ( $order ) {
							return self::with_field_filter( 'royal_mcp_wc_order_fields', self::format_order_summary( $order ), $order, 'summary' );
						},
						$result->orders
					),
					'page'        => $page,
					'per_page'    => $per_page,
					// Return total_count alongside legacy 'total' for forward compatibility.
					'total'       => intval( $result->total ),
					'total_count' => intval( $result->total ),
					'total_pages' => intval( $result->max_num_pages ),
				];

			case 'wc_get_order':
				$order = wc_get_order( intval( $args['id'] ) );
				if ( ! $order || ! $order instanceof \WC_Order ) {
					return Envelope::error( 'not_found', sprintf( 'Order %d not found.', intval( $args['id'] ) ), [ 'id' => intval( $args['id'] ) ] );
				}
				$detail  = self::format_order_detail( $order );
				$summary = self::summarize_order( $detail );
				$detail  = self::with_field_filter( 'royal_mcp_wc_order_fields', $detail, $order, 'detail' );
				return Envelope::success( $summary, $detail );

			case 'wc_update_order_status':
				$os_order_id = intval( $args['id'] );
				$os_order    = wc_get_order( $os_order_id );
				if ( ! $os_order || ! $os_order instanceof \WC_Order ) {
					return Envelope::error( 'not_found', sprintf( 'Order %d not found.', $os_order_id ), [ 'id' => $os_order_id ] );
				}
				if ( ! current_user_can( 'edit_shop_orders' ) ) {
					throw new \Exception( 'edit_shop_orders capability required to change an order status.' );
				}
				$os_refusal = self::order_status_change_refusal( $os_order );
				if ( null !== $os_refusal ) {
					return $os_refusal;
				}
				$os_allowed = self::ORDER_STATUS_TARGETS;
				$os_new     = is_scalar( $args['status'] ?? null ) ? sanitize_text_field( (string) $args['status'] ) : '';
				if ( ! in_array( $os_new, $os_allowed, true ) ) {
					return Envelope::error( 'invalid_args', sprintf( 'Invalid order status "%s". Allowed: %s. Refunds are made in WooCommerce so the payment gateway is refunded.', $os_new, implode( ', ', $os_allowed ) ), [ 'received' => $os_new, 'allowed' => $os_allowed ] );
				}
				$os_unpaid = self::unpaid_order_refusal( $os_order, $os_new, $args );
				if ( null !== $os_unpaid ) {
					return $os_unpaid;
				}
				// WC status column is stored as 'wc-<status>'; get_status() strips
				// the prefix so both prior and new values compare cleanly.
				$os_prior = $os_order->get_status( 'edit' );
				// WC_Order::add_order_note() already applies wp_kses_post
				// internally; sanitize_text_field was both redundant AND lossy
				// (stripped support-URL links from notes). Explicit wp_kses_post
				// here matches WC behavior + keeps the tool self-documenting.
				$os_note  = ! empty( $args['note'] ) ? wp_kses_post( $args['note'] ) : '';
				$os_send  = true;
				if ( array_key_exists( 'send_emails', $args ) && null !== $args['send_emails'] ) {
					$os_send = ( is_scalar( $args['send_emails'] ) && ! ( is_string( $args['send_emails'] ) && '' === trim( $args['send_emails'] ) ) ) ? filter_var( $args['send_emails'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) : null;
					if ( null === $os_send ) {
						return Envelope::error( 'invalid_args', 'send_emails must be true or false.', [ 'field' => 'send_emails' ] );
					}
				}
				if ( $os_send ) {
					$os_order->update_status( $os_new, $os_note );
				} else {
					self::without_order_emails(
						static function () use ( $os_order, $os_new, $os_note ) {
							$os_order->update_status( $os_new, $os_note );
						}
					);
				}

				// Re-read AFTER-state via a fresh instance — update_status may
				// short-circuit if the new status matches current (WC returns
				// early without re-emitting hooks). Re-fetching gives us the
				// authoritative post-op state regardless.
				$os_fresh   = wc_get_order( $os_order_id );
				$os_actual  = $os_fresh ? $os_fresh->get_status( 'edit' ) : '';

				$os_diff = \Royal_MCP\MCP\Support\WriteVerifier::diff(
					[ 'status' => $os_new ],
					[ 'status' => $os_prior ],
					[ 'status' => $os_actual ]
				);
				\Royal_MCP\MCP\Support\WriteVerifier::throw_if_dropped( $os_diff, 'wc_update_order_status' );

				// Undo restores prior status. NOTE: side effects (email
				// notifications sent, inventory adjustments made,
				// woocommerce_order_status_changed hooks fired) are NOT
				// reversible — undo just walks the status back. WC will also
				// auto-add a note for the reverse transition, so the audit
				// trail records both moves. Documented on the response +
				// undo summary so callers know what's actually recoverable.
				$os_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_update_order_status',
					'summary' => sprintf( 'Restore order %d status from %s back to %s. Note: email/inventory side effects are NOT reversed; a new order note will be added by WC for the reverse transition.', $os_order_id, $os_actual, $os_prior ),
					'target'  => [ 'order_id' => $os_order_id ],
					'pre_op_state' => [
						'prior_status'   => $os_prior,
						'applied_status' => $os_actual,
						'send_emails'    => $os_send,
					],
				]);

				$os_struct = array_merge(
					[
						'id'           => $os_order_id,
						'status'       => $os_actual,
						'prior_status' => $os_prior,
						'send_emails'  => $os_send,
					],
					\Royal_MCP\MCP\Support\WriteVerifier::response_partial( $os_diff )
				);
				$os_summary = sprintf(
					'Order %d: %s → %s%s, undo available (state only — side effects not reversed).',
					$os_order_id,
					$os_prior,
					$os_actual,
					! empty( $os_diff['silent_modifies'] ) ? ' (WP modified status)' : ''
				);
				return \Royal_MCP\MCP\Support\Envelope::success(
					$os_summary,
					$os_struct,
					$os_undo_envelope
				);

			case 'wc_create_order':
				if ( ! current_user_can( 'edit_shop_orders' ) ) {
					throw new \Exception( 'edit_shop_orders capability required.' );
				}
				$line_items = isset( $args['line_items'] ) && is_array( $args['line_items'] ) ? $args['line_items'] : [];
				if ( empty( $line_items ) ) {
					throw new \Exception( 'line_items is required and must be a non-empty array.' );
				}
				// Every line item is checked before the order exists, so a refusal leaves nothing behind.
				foreach ( $line_items as $co_item ) {
					if ( ! is_array( $co_item ) ) {
						throw new \Exception( 'Each line_items entry must be an object with product_id.' );
					}
					$co_product_id   = isset( $co_item['product_id'] ) ? (int) $co_item['product_id'] : 0;
					$co_variation_id = isset( $co_item['variation_id'] ) ? (int) $co_item['variation_id'] : 0;
					if ( $co_product_id <= 0 ) {
						throw new \Exception( 'line_items entry missing product_id.' );
					}
					$co_product = wc_get_product( $co_variation_id > 0 ? $co_variation_id : $co_product_id );
					if ( ! $co_product ) {
						throw new \Exception( 'Product not found: ' . esc_html( (string) ( $co_variation_id > 0 ? $co_variation_id : $co_product_id ) ) );
					}
					if ( $co_variation_id > 0 && (int) $co_product->get_parent_id() !== $co_product_id ) {
						throw new \Exception( 'variation_id ' . esc_html( (string) $co_variation_id ) . ' does not belong to product_id ' . esc_html( (string) $co_product_id ) . '.' );
					}
				}
				// Refuse protected meta keys before the order exists, so a refusal leaves nothing behind.
				\Royal_MCP\MCP\Support\Protected_Meta::assert_order_meta_args( $args['meta_data'] ?? [] );
				// A new order is unpaid: starting it as paid is refused before the order exists.
				$co_status = ! empty( $args['status'] ) && is_scalar( $args['status'] ) ? sanitize_text_field( (string) $args['status'] ) : 'pending';
				$co_unpaid = self::unpaid_order_refusal( null, $co_status, $args );
				if ( null !== $co_unpaid ) {
					return $co_unpaid;
				}
				// Everything a caller can get wrong is checked before the order exists, so a refusal leaves nothing behind.
				if ( ! empty( $args['customer_id'] ) ) {
					$co_customer = \Royal_MCP\MCP\Support\Post_Access::id_value( $args['customer_id'] );
					if ( null === $co_customer || ! get_userdata( $co_customer ) ) {
						throw new \Exception( 'customer_id is not a user on this site. Omit it for a guest order.' );
					}
				}
				foreach ( [ 'shipping_lines' => 'shipping line', 'fee_lines' => 'fee line' ] as $co_lines_key => $co_lines_name ) {
					foreach ( ( ! empty( $args[ $co_lines_key ] ) && is_array( $args[ $co_lines_key ] ) ) ? $args[ $co_lines_key ] : [] as $co_line ) {
						if ( ! is_array( $co_line ) || ! isset( $co_line['total'] ) ) {
							continue;
						}
						if ( ! is_numeric( $co_line['total'] ) ) {
							throw new \Exception( esc_html( 'The total of a ' . $co_lines_name . ' must be a number.' ) );
						}
						if ( (float) $co_line['total'] < 0 && ( 'fee_lines' !== $co_lines_key || true !== ( $args['allow_negative_fee'] ?? null ) ) ) {
							throw new \Exception( esc_html( 'fee_lines' === $co_lines_key ? 'A fee line with a negative total lowers what the customer pays. Pass allow_negative_fee: true only if the user asked for that discount.' : 'The total of a shipping line cannot be negative.' ) );
						}
					}
				}
				foreach ( ( ! empty( $args['meta_data'] ) && is_array( $args['meta_data'] ) ) ? $args['meta_data'] : [] as $co_meta ) {
					if ( is_array( $co_meta ) && isset( $co_meta['value'] ) && ! is_scalar( $co_meta['value'] ) ) {
						throw new \Exception( 'An order meta value must be text, a number or true / false.' );
					}
				}
				$new_order = wc_create_order();
				if ( is_wp_error( $new_order ) ) {
					throw new \Exception( 'wc_create_order failed: ' . esc_html( $new_order->get_error_message() ) );
				}
				try {
				// Add line items with pre-validation on variation_id belonging to product_id.
				foreach ( $line_items as $item ) {
					$product_id   = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
					$quantity     = isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;
					$variation_id = isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0;
					if ( $product_id <= 0 ) {
						throw new \Exception( 'line_items entry missing product_id.' );
					}
					$product = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );
					if ( ! $product ) {
						throw new \Exception( 'Product not found: ' . esc_html( (string) ( $variation_id > 0 ? $variation_id : $product_id ) ) );
					}
					if ( $variation_id > 0 && (int) $product->get_parent_id() !== $product_id ) {
						throw new \Exception( 'variation_id ' . esc_html( (string) $variation_id ) . ' does not belong to product_id ' . esc_html( (string) $product_id ) . '.' );
					}
					$new_order->add_product( $product, $quantity );
				}
				// Optional shipping / fee lines.
				if ( ! empty( $args['shipping_lines'] ) && is_array( $args['shipping_lines'] ) ) {
					foreach ( $args['shipping_lines'] as $sl ) {
						$shipping_item = new \WC_Order_Item_Shipping();
						if ( ! empty( $sl['method_id'] ) )    { $shipping_item->set_method_id( sanitize_text_field( (string) $sl['method_id'] ) ); }
						if ( ! empty( $sl['method_title'] ) ) { $shipping_item->set_method_title( sanitize_text_field( (string) $sl['method_title'] ) ); }
						if ( isset( $sl['total'] ) )          { $shipping_item->set_total( (string) wc_format_decimal( $sl['total'] ) ); }
						$new_order->add_item( $shipping_item );
					}
				}
				if ( ! empty( $args['fee_lines'] ) && is_array( $args['fee_lines'] ) ) {
					foreach ( $args['fee_lines'] as $fee ) {
						$fee_item = new \WC_Order_Item_Fee();
						if ( ! empty( $fee['name'] ) ) { $fee_item->set_name( sanitize_text_field( (string) $fee['name'] ) ); }
						if ( isset( $fee['total'] ) )  { $fee_item->set_total( (string) wc_format_decimal( $fee['total'] ) ); }
						$new_order->add_item( $fee_item );
					}
				}
				// Billing / shipping / customer / payment_method / customer_note.
				if ( ! empty( $args['billing'] )  && is_array( $args['billing'] ) )  { $new_order->set_address( self::sanitize_address_fields( $args['billing'] ),  'billing' ); }
				if ( ! empty( $args['shipping'] ) && is_array( $args['shipping'] ) ) { $new_order->set_address( self::sanitize_address_fields( $args['shipping'] ), 'shipping' ); }
				if ( ! empty( $args['customer_id'] ) ) {
					$new_order->set_customer_id( (int) $args['customer_id'] );
				}
				if ( ! empty( $args['payment_method'] ) ) {
					$new_order->set_payment_method( sanitize_text_field( (string) $args['payment_method'] ) );
				}
				if ( ! empty( $args['customer_note'] ) ) {
					$new_order->set_customer_note( wp_kses_post( (string) $args['customer_note'] ) );
				}
				// Meta data.
				if ( ! empty( $args['meta_data'] ) && is_array( $args['meta_data'] ) ) {
					foreach ( $args['meta_data'] as $meta ) {
						if ( isset( $meta['key'] ) ) {
							$order_meta_key = sanitize_text_field( (string) $meta['key'] );
							// Protected keys (_order_stock_reduced, _order_total ...) are WooCommerce's own state.
							if ( \Royal_MCP\MCP\Support\Protected_Meta::is_protected_key( $order_meta_key ) ) {
								throw new \Exception( 'Order meta key ' . esc_html( $order_meta_key ) . ' is protected and cannot be written.' );
							}
							$co_meta_value = $meta['value'] ?? '';
							$new_order->update_meta_data( $order_meta_key, \Royal_MCP\MCP\Support\SafeText::field_value( $co_meta_value ) );
						}
					}
				}
				$new_order->calculate_totals();
				$initial_status = ! empty( $args['status'] ) ? sanitize_text_field( (string) $args['status'] ) : 'pending';
				$allowed_initial = [ 'pending', 'processing', 'on-hold', 'completed', 'cancelled' ];
				if ( ! in_array( $initial_status, $allowed_initial, true ) ) {
					$initial_status = 'pending';
				}
				// The starting status sends none of WooCommerce's own emails; send_emails below sends the New Order email.
				self::without_order_emails(
					static function () use ( $new_order, $initial_status ) {
						$new_order->set_status( $initial_status );
						$new_order->save();
					}
				);
				} catch ( \Throwable $co_failed ) {
					// An order that could not be completed is not left behind.
					$new_order->delete( true );
					throw $co_failed;
				}
				$co_email_sent = false;
				if ( isset( $args['send_emails'] ) && true === self::bool_arg( $args['send_emails'] ) ) {
					$mailer = \WC()->mailer();
					if ( $mailer && isset( $mailer->emails['WC_Email_New_Order'] ) ) {
						$mailer->emails['WC_Email_New_Order']->trigger( $new_order->get_id() );
						// Nothing goes out when the shop has that email switched off.
						$co_email_sent = (bool) $mailer->emails['WC_Email_New_Order']->is_enabled();
					}
				}
				// Undo removes the specific order via WC_Order::delete(true) —
				// HPOS-aware. NOTE: if send_emails=true, the New Order email
				// has already been sent; that send is NOT reversible.
				$co_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_create_order',
					'summary' => sprintf( 'Delete the order %d created by this operation.%s', $new_order->get_id(), $co_email_sent ? ' Note: New Order email was already sent and cannot be recalled.' : '' ),
					'target'  => [ 'order_id' => (int) $new_order->get_id() ],
					'pre_op_state' => [
						'created_by_op'       => true,
						'email_sent'          => $co_email_sent,
						'created_fingerprint' => self::undo_fingerprint( 'order', $new_order->get_id() ),
					],
				]);
				$co_fresh   = wc_get_order( $new_order->get_id() );
				$co_changed = $co_fresh ? self::order_fields_changed( $co_fresh, $args, true ) : [];
				$co_struct = self::order_change_note(
					$co_changed,
					[
						'order_id'   => (int) $new_order->get_id(),
						'total'      => $new_order->get_total(),
						'status'     => $new_order->get_status(),
						'email_sent' => $co_email_sent,
						'created'    => true,
					],
					$co_sentence
				);
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Created order %d (status: %s, total: %s), undo available.%s%s',
						$new_order->get_id(),
						$new_order->get_status(),
						$new_order->get_total(),
						$co_email_sent ? ' (New Order email sent — not recallable by undo.)' : '',
						$co_sentence
					),
					$co_struct,
					$co_undo_envelope
				);

			case 'wc_update_order':
				$uo_order_id = isset( $args['order_id'] ) ? (int) $args['order_id'] : 0;
				$uo_order    = wc_get_order( $uo_order_id );
				if ( ! $uo_order || ! $uo_order instanceof \WC_Order ) {
					return Envelope::error( 'not_found', sprintf( 'Order %d not found.', $uo_order_id ), [ 'order_id' => $uo_order_id ] );
				}
				if ( ! current_user_can( 'edit_shop_order', $uo_order_id ) ) {
					throw new \Exception( 'edit_shop_order capability required on this order.' );
				}
				\Royal_MCP\MCP\Support\Protected_Meta::assert_order_meta_args( $args['meta_data'] ?? [] );
				if ( isset( $args['line_items'] ) && ! is_array( $args['line_items'] ) ) {
					return Envelope::error( 'invalid_args', 'line_items must be a list of objects. Nothing was changed.', [ 'field' => 'line_items' ] );
				}
				$uo_items_change = ! empty( $args['line_items'] );
				// Paid and completed orders are not editable in WooCommerce: their items change only on an explicit request.
				if ( $uo_items_change && ! $uo_order->is_editable() ) {
					if ( ! array_key_exists( 'allow_paid_order_edit', $args ) || true !== $args['allow_paid_order_edit'] ) {
						return Envelope::error( 'order_not_editable', sprintf( 'Order %d is %s, which WooCommerce does not let you edit: its items, totals and tax were charged as they are. Pass allow_paid_order_edit: true only when the customer agreed to the change; it has no undo and refunds or extra charges are made in WooCommerce. Nothing was changed.', $uo_order_id, sanitize_key( (string) $uo_order->get_status() ) ), [ 'order_id' => $uo_order_id, 'status' => $uo_order->get_status() ] );
					}
				}
				// Every line item id must belong to this order. Validated up front so a refusal writes nothing.
				if ( ! empty( $args['line_items'] ) && is_array( $args['line_items'] ) ) {
					foreach ( $args['line_items'] as $uo_check_item ) {
						if ( ! is_array( $uo_check_item ) ) {
							throw new \Exception( 'Each line_items entry must be an object.' );
						}
						$uo_check_id = isset( $uo_check_item['id'] ) ? (int) $uo_check_item['id'] : 0;
						if ( $uo_check_id > 0 ) {
							$uo_own_item = \WC_Order_Factory::get_order_item( $uo_check_id );
							if ( ! $uo_own_item || (int) $uo_own_item->get_order_id() !== (int) $uo_order->get_id() ) {
								throw new \Exception( 'Line item ' . esc_html( (string) $uo_check_id ) . ' does not belong to this order.' );
							}
							continue;
						}
						// New items: the product must exist and a variation must belong to it.
						$uo_check_pid = isset( $uo_check_item['product_id'] ) ? (int) $uo_check_item['product_id'] : 0;
						$uo_check_vid = isset( $uo_check_item['variation_id'] ) ? (int) $uo_check_item['variation_id'] : 0;
						$uo_check_product = $uo_check_pid > 0 ? wc_get_product( $uo_check_vid > 0 ? $uo_check_vid : $uo_check_pid ) : null;
						if ( ! $uo_check_product || ( $uo_check_vid > 0 && (int) $uo_check_product->get_parent_id() !== $uo_check_pid ) ) {
							throw new \Exception( 'line_items entry has a missing or unknown product_id / variation_id.' );
						}
					}
				}

				// Reversibility gate. billing / shipping / customer_note / status
				// get full snapshot + undo. meta_data and line_items retain their
				// existing write behavior but disable undo when included — the
				// reverse of an arbitrary meta_update or a line_item add/remove
				// requires domain-specific snapshotting (added-item's line_item_id
				// isn't preserved on re-add; removed-item's tax/shipping context
				// is lost). Same precedent as the 1MB-cap → no-undo path.
				$uo_untrackable_reasons = [];
				if ( ! empty( $args['meta_data'] ) && is_array( $args['meta_data'] ) ) {
					$uo_untrackable_reasons[] = 'meta_data changes have no undo';
				}
				if ( ! empty( $args['line_items'] ) && is_array( $args['line_items'] ) ) {
					$uo_untrackable_reasons[] = 'line_items changes have no undo: put items back with another wc_update_order call';
				}

				// Snapshot BEFORE for reversible fields, only when the caller
				// touched them. field_map is a flat arg-key => reader-callable
				// mapping so verify + undo iterate on one loop.
				$uo_billing_keys  = [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' ];
				$uo_shipping_keys = [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ];

				$uo_requested = [];
				$uo_before    = [];
				if ( ! empty( $args['billing'] ) && is_array( $args['billing'] ) ) {
					foreach ( $uo_billing_keys as $k ) {
						if ( isset( $args['billing'][ $k ] ) && is_scalar( $args['billing'][ $k ] ) ) {
							$sanitized = ( $k === 'email' ) ? sanitize_email( (string) $args['billing'][ $k ] ) : sanitize_text_field( (string) $args['billing'][ $k ] );
							$uo_requested[ "billing.$k" ] = $sanitized;
							$getter                       = 'get_billing_' . $k;
							$uo_before[ "billing.$k" ]    = (string) $uo_order->$getter( 'edit' );
						}
					}
				}
				if ( ! empty( $args['shipping'] ) && is_array( $args['shipping'] ) ) {
					foreach ( $uo_shipping_keys as $k ) {
						if ( isset( $args['shipping'][ $k ] ) && is_scalar( $args['shipping'][ $k ] ) ) {
							$uo_requested[ "shipping.$k" ] = sanitize_text_field( (string) $args['shipping'][ $k ] );
							$getter                        = 'get_shipping_' . $k;
							$uo_before[ "shipping.$k" ]    = (string) $uo_order->$getter( 'edit' );
						}
					}
				}
				if ( array_key_exists( 'customer_note', $args ) ) {
					$uo_requested['customer_note'] = wp_kses_post( (string) $args['customer_note'] );
					$uo_before['customer_note']    = (string) $uo_order->get_customer_note( 'edit' );
				}
				if ( ! empty( $args['status'] ) ) {
					$uo_refusal = self::order_status_change_refusal( $uo_order );
					if ( null !== $uo_refusal ) {
						return $uo_refusal;
					}
					$uo_new_status = is_scalar( $args['status'] ) ? sanitize_text_field( (string) $args['status'] ) : '';
					$uo_allowed    = self::ORDER_STATUS_TARGETS;
					if ( ! in_array( $uo_new_status, $uo_allowed, true ) ) {
						return Envelope::error( 'invalid_args', sprintf( 'Invalid order status "%s". Allowed: %s. Refunds are made in WooCommerce so the payment gateway is refunded.', $uo_new_status, implode( ', ', $uo_allowed ) ), [ 'received' => $uo_new_status, 'allowed' => $uo_allowed ] );
					}
					$uo_unpaid = self::unpaid_order_refusal( $uo_order, $uo_new_status, $args );
					if ( null !== $uo_unpaid ) {
						return $uo_unpaid;
					}
					$uo_requested['status'] = $uo_new_status;
					$uo_before['status']    = $uo_order->get_status( 'edit' );
				}

				// Protected meta keys and every line item are checked before anything is set on
				// the order (with orders stored as posts, an address is saved as soon as it is set).
				if ( ! empty( $args['meta_data'] ) && is_array( $args['meta_data'] ) ) {
					\Royal_MCP\MCP\Support\Protected_Meta::assert_order_meta_args( $args['meta_data'] );
				}
				if ( ! empty( $args['line_items'] ) && is_array( $args['line_items'] ) ) {
					foreach ( $args['line_items'] as $item ) {
						if ( ! is_array( $item ) ) {
							return Envelope::error( 'invalid_args', 'Each line_items entry must be an object. Nothing was changed.', [ 'field' => 'line_items' ] );
						}
						if ( isset( $item['quantity'] ) ) {
							$item_quantity = self::clean_stock( $item['quantity'] );
							if ( null === $item_quantity || $item_quantity > 1000000 ) {
								return Envelope::error( 'invalid_args', 'A line item quantity must be a whole number from 0 to 1000000. Nothing was changed.', [ 'field' => 'line_items' ] );
							}
						}
						if ( isset( $item['id'] ) && (int) $item['id'] > 0 ) {
							continue;
						}
						$check_product_id   = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
						$check_variation_id = isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0;
						if ( $check_product_id <= 0 ) {
							return Envelope::error( 'invalid_args', 'A line_items entry without id must include product_id. Nothing was changed.', [ 'field' => 'line_items' ] );
						}
						$check_product = wc_get_product( $check_variation_id > 0 ? $check_variation_id : $check_product_id );
						if ( ! $check_product ) {
							return Envelope::error( 'invalid_args', 'Product not found: ' . ( $check_variation_id > 0 ? $check_variation_id : $check_product_id ) . '. Nothing was changed.', [ 'field' => 'line_items' ] );
						}
						if ( $check_variation_id > 0 && (int) $check_product->get_parent_id() !== $check_product_id ) {
							return Envelope::error( 'invalid_args', 'variation_id ' . $check_variation_id . ' does not belong to product_id ' . $check_product_id . '. Nothing was changed.', [ 'field' => 'line_items' ] );
						}
					}
				}

				// Execute — preserve existing behavior including the one-way
				// meta_data / line_items paths.
				if ( ! empty( $args['billing'] ) && is_array( $args['billing'] ) ) {
					$uo_order->set_address( array_merge( self::current_address( $uo_order, 'billing' ), self::sanitize_address_fields( $args['billing'] ) ), 'billing' );
				}
				if ( ! empty( $args['shipping'] ) && is_array( $args['shipping'] ) ) {
					$uo_order->set_address( array_merge( self::current_address( $uo_order, 'shipping' ), self::sanitize_address_fields( $args['shipping'] ) ), 'shipping' );
				}
				if ( array_key_exists( 'customer_note', $args ) ) {
					$uo_order->set_customer_note( wp_kses_post( (string) $args['customer_note'] ) );
				}
				if ( ! empty( $args['meta_data'] ) && is_array( $args['meta_data'] ) ) {
					foreach ( $args['meta_data'] as $meta ) {
						if ( isset( $meta['key'] ) ) {
							$order_meta_key = sanitize_text_field( (string) $meta['key'] );
							// Protected keys (_order_stock_reduced, _order_total ...) are WooCommerce's own state.
							if ( \Royal_MCP\MCP\Support\Protected_Meta::is_protected_key( $order_meta_key ) ) {
								throw new \Exception( 'Order meta key ' . esc_html( $order_meta_key ) . ' is protected and cannot be written.' );
							}
							$uo_order->update_meta_data( $order_meta_key, \Royal_MCP\MCP\Support\SafeText::field_value( $meta['value'] ?? '' ) );
						}
					}
				}
				// Stock follows item changes only where the order screen moves it: orders that are processing,
				// completed or on hold, whose stock was already taken. A pending order's stock is taken at payment.
				$uo_stock_status = in_array( (string) $uo_order->get_status( 'edit' ), [ 'processing', 'completed', 'on-hold' ], true );
				if ( $uo_items_change && $uo_stock_status && ! function_exists( 'wc_maybe_adjust_line_item_product_stock' ) && defined( 'WC_ABSPATH' ) && is_readable( WC_ABSPATH . 'includes/admin/wc-admin-functions.php' ) ) {
					require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
				}
				$uo_adjust_stock = $uo_stock_status && function_exists( 'wc_maybe_adjust_line_item_product_stock' );
				$uo_stock_items  = [];
				if ( ! empty( $args['line_items'] ) && is_array( $args['line_items'] ) ) {
					foreach ( $args['line_items'] as $item ) {
						$item_id      = isset( $item['id'] ) ? (int) $item['id'] : 0;
						$product_id   = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
						$variation_id = isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0;
						$has_quantity = isset( $item['quantity'] );
						$quantity     = $has_quantity ? (int) $item['quantity'] : 1;
						if ( $item_id > 0 && $has_quantity && $quantity === 0 ) {
							$removed = $uo_order->get_item( $item_id );
							if ( $removed && $uo_adjust_stock ) {
								wc_maybe_adjust_line_item_product_stock( $removed, 0 );
							}
							$uo_order->remove_item( $item_id );
							continue;
						}
						if ( $item_id > 0 ) {
							// Without a quantity the line keeps the one it has. The order's own copy of the line is
							// changed, so it is saved with the order and not on its own.
							$existing = $uo_order->get_item( $item_id, false );
							if ( $existing && $has_quantity ) {
								// The line's amounts follow the quantity, at the price the line already has.
								$old_quantity = (int) $existing->get_quantity();
								$new_quantity = max( 1, $quantity );
								if ( $old_quantity > 0 && $new_quantity !== $old_quantity ) {
									$existing->set_subtotal( (float) $existing->get_subtotal() / $old_quantity * $new_quantity );
									$existing->set_total( (float) $existing->get_total() / $old_quantity * $new_quantity );
								}
								$existing->set_quantity( $new_quantity );
								$uo_stock_items[] = $item_id;
							}
							continue;
						}
						if ( $product_id <= 0 ) {
							throw new \Exception( 'line_items entry without id must include product_id.' );
						}
						$product = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );
						if ( ! $product ) {
							throw new \Exception( 'Product not found: ' . esc_html( (string) ( $variation_id > 0 ? $variation_id : $product_id ) ) );
						}
						if ( $variation_id > 0 && (int) $product->get_parent_id() !== $product_id ) {
							throw new \Exception( 'variation_id ' . esc_html( (string) $variation_id ) . ' does not belong to product_id ' . esc_html( (string) $product_id ) . '.' );
						}
						$new_item_id = (int) $uo_order->add_product( $product, max( 1, $quantity ) );
						if ( $new_item_id > 0 ) {
							$uo_stock_items[] = $new_item_id;
						}
					}
				}
				if ( array_key_exists( 'status', $uo_requested ) ) {
					$uo_order->set_status( $uo_requested['status'] );
				}
				// Tax and totals are worked out again only when the items change; an address, note or status edit leaves the charged amounts as they are.
				if ( $uo_items_change ) {
					$uo_order->calculate_totals();
				}
				$uo_order->save();
				$uo_stock_changes = 0;
				if ( $uo_adjust_stock ) {
					foreach ( array_unique( $uo_stock_items ) as $stock_item_id ) {
						$stock_item = $uo_order->get_item( $stock_item_id );
						if ( $stock_item && false !== wc_maybe_adjust_line_item_product_stock( $stock_item ) ) {
							$uo_stock_changes++;
						}
					}
				}

				// Re-read AFTER for the reversible fields.
				$uo_fresh   = wc_get_order( $uo_order_id );
				$uo_actual  = [];
				foreach ( array_keys( $uo_requested ) as $arg_key ) {
					if ( strpos( $arg_key, 'billing.' ) === 0 ) {
						$getter = 'get_billing_' . substr( $arg_key, 8 );
						$uo_actual[ $arg_key ] = (string) $uo_fresh->$getter( 'edit' );
					} elseif ( strpos( $arg_key, 'shipping.' ) === 0 ) {
						$getter = 'get_shipping_' . substr( $arg_key, 9 );
						$uo_actual[ $arg_key ] = (string) $uo_fresh->$getter( 'edit' );
					} elseif ( $arg_key === 'customer_note' ) {
						$uo_actual[ $arg_key ] = (string) $uo_fresh->get_customer_note( 'edit' );
					} elseif ( $arg_key === 'status' ) {
						$uo_actual[ $arg_key ] = $uo_fresh->get_status( 'edit' );
					}
				}

				$uo_diff = \Royal_MCP\MCP\Support\WriteVerifier::diff( $uo_requested, $uo_before, $uo_actual );
				// A field that did not take is named without its values: they are the customer's contact details.
				$uo_contact_drops = array_values( array_filter( array_keys( (array) ( $uo_diff['silent_drops'] ?? [] ) ), static function ( $field ) {
					return 0 === strpos( (string) $field, 'billing.' ) || 0 === strpos( (string) $field, 'shipping.' );
				} ) );
				if ( $uo_contact_drops ) {
					throw new \Exception( esc_html( 'wc_update_order: the order was saved but these fields did not take the value sent: ' . implode( ', ', $uo_contact_drops ) . '. Read the order in WooCommerce to see what is stored.' ) );
				}
				\Royal_MCP\MCP\Support\WriteVerifier::throw_if_dropped( $uo_diff, 'wc_update_order' );

				// Undo envelope only if reversible fields were touched AND no
				// untrackable fields were included.
				$uo_undo_envelope = null;
				if ( ! empty( $uo_before ) && empty( $uo_untrackable_reasons ) ) {
					$uo_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
						'op'      => 'wc_update_order',
						'summary' => sprintf( 'Restore %d field(s) on order %d to prior values.', count( $uo_before ), $uo_order_id ),
						'target'  => [ 'order_id' => $uo_order_id ],
						'pre_op_state' => [
							'prior_values'   => $uo_before,
							'applied_values' => $uo_actual,
						],
					]);
				}

				$uo_changed = self::order_fields_changed( $uo_fresh, $args, false );
				$uo_struct = array_merge(
					[
						'order_id' => $uo_order_id,
						'updated'  => true,
						'total'    => $uo_fresh->get_total(),
						'status'   => $uo_fresh->get_status(),
						'totals_recalculated' => $uo_items_change,
						'stock_adjusted_items' => $uo_stock_changes,
					],
					\Royal_MCP\MCP\Support\WriteVerifier::response_partial( $uo_diff )
				);
				if ( ! empty( $uo_untrackable_reasons ) ) {
					$uo_struct['warnings'] = $uo_untrackable_reasons;
					$uo_struct['undo_available'] = false;
				} else {
					$uo_struct['undo_available'] = ( $uo_undo_envelope !== null );
				}
				$uo_struct = self::order_change_note( $uo_changed, $uo_struct, $uo_sentence );

				$uo_summary = sprintf(
					'Updated order %d (%d reversible field(s) applied%s%s%s).',
					$uo_order_id,
					count( $uo_diff['applied'] ) + count( $uo_diff['silent_modifies'] ),
					! empty( $uo_diff['silent_modifies'] ) ? ', WP modified value' : '',
					! empty( $uo_untrackable_reasons ) ? ', items or meta changed' : '',
					$uo_undo_envelope !== null ? ', undo available' : '; no undo'
				);
				return \Royal_MCP\MCP\Support\Envelope::success(
					$uo_summary . $uo_sentence,
					$uo_struct,
					$uo_undo_envelope
				);

			case 'wc_add_order_note':
				$an_order_id = isset( $args['order_id'] ) ? (int) $args['order_id'] : 0;
				$an_order    = wc_get_order( $an_order_id );
				if ( ! $an_order || ! $an_order instanceof \WC_Order ) {
					return Envelope::error( 'not_found', sprintf( 'Order %d not found.', $an_order_id ), [ 'order_id' => $an_order_id ] );
				}
				if ( ! current_user_can( 'edit_shop_order', $an_order_id ) ) {
					throw new \Exception( 'edit_shop_order capability required on this order.' );
				}
				$an_text = isset( $args['note'] ) ? wp_kses_post( (string) $args['note'] ) : '';
				if ( $an_text === '' ) {
					throw new \Exception( 'note is required.' );
				}
				$an_is_customer = ! empty( $args['customer_note'] );
				// A note to the customer is emailed to them, so it goes out as plain text.
				if ( $an_is_customer ) {
					$an_text = trim( sanitize_textarea_field( wp_strip_all_tags( (string) $args['note'] ) ) );
					if ( '' === $an_text ) {
						throw new \Exception( 'note is required.' );
					}
				}
				$an_note_id     = (int) $an_order->add_order_note( $an_text, $an_is_customer ? 1 : 0 );
				if ( $an_note_id <= 0 ) {
					throw new \Exception( 'add_order_note returned 0 — note was not persisted.' );
				}

				// Undo removes the specific note by comment_id (order notes are
				// stored as wp_comments rows with comment_type=order_note).
				// If customer_note=true, WC also emails the customer — that
				// send is NOT reversible.
				$an_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_add_order_note',
					'summary' => sprintf( 'Remove order note %d added by this operation on order %d.%s', $an_note_id, $an_order_id, $an_is_customer ? ' Note: customer-note email was already sent and cannot be recalled.' : '' ),
					'target'  => [ 'note_id' => $an_note_id, 'order_id' => $an_order_id ],
					'pre_op_state' => [
						'added_by_op'   => true,
						'customer_note' => $an_is_customer,
					],
				]);

				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Added %s to order %d (note_id: %d), undo available.%s',
						$an_is_customer ? 'customer note' : 'private note',
						$an_order_id,
						$an_note_id,
						$an_is_customer ? ' (Email already sent — not recallable by undo.)' : ''
					),
					[
						'note_id'       => $an_note_id,
						'order_id'      => $an_order_id,
						'customer_note' => $an_is_customer,
						'created'       => true,
					],
					$an_undo_envelope
				);

			case 'wc_get_customers':
				$gc_paged      = isset( $args['page'] );
				$limit         = self::clamp_per_page( $args['per_page'] ?? 10 );
				$gc_page       = self::clamp_page( $args['page'] ?? 1 );
				$customer_args = [
					'number'      => $limit,
					'paged'       => $gc_page,
					'role'        => 'customer',
					'count_total' => $gc_paged,
				];
				if ( ! empty( $args['search'] ) ) {
					// Searching logins and emails tells which addresses have accounts: that needs list_users.
					$customer_args['search']         = '*' . sanitize_text_field( $args['search'] ) . '*';
					$customer_args['search_columns'] = current_user_can( 'list_users' ) ? [ 'user_login', 'user_email', 'display_name' ] : [ 'display_name' ];
				}
				$gc_query  = new \WP_User_Query( $customer_args );
				$customers = (array) $gc_query->get_results();
				$gc_rows   = array_map( function( $user ) {
					$customer = new \WC_Customer( $user->ID );
					return self::with_field_filter(
						'royal_mcp_wc_customer_fields',
						[
							'id'           => $user->ID,
							'display_name' => $user->display_name,
							'order_count'  => $customer->get_order_count(),
							'total_spent'  => $customer->get_total_spent(),
							'city'         => $customer->get_billing_city(),
							'country'      => $customer->get_billing_country(),
						],
						$user,
						$customer
					);
				}, $customers );
				if ( ! $gc_paged ) {
					return $gc_rows;
				}
				return self::paged_reply( 'customers', $gc_rows, $gc_page, $limit, (int) $gc_query->get_total() );

			case 'wc_get_store_stats':
				return self::get_store_stats( $args['period'] ?? 'month' );


			case 'wc_get_product_variations':
				$product = wc_get_product( intval( $args['product_id'] ) );
				if ( ! $product ) {
					throw new \Exception( 'Product not found' );
				}
				if ( ! $product->is_type( 'variable' ) ) {
					throw new \Exception( 'Product is not a variable product' );
				}
				$gv_paged      = isset( $args['page'] );
				$limit         = self::clamp_per_page( $args['per_page'] ?? 100 );
				$gv_page       = self::clamp_page( $args['page'] ?? 1 );
				$gv_children   = array_values( array_map( 'intval', (array) $product->get_children() ) );
				$variation_ids = array_slice( $gv_children, ( $gv_page - 1 ) * $limit, $limit );
				$variations    = array_filter( array_map( 'wc_get_product', $variation_ids ) );
				$gv_rows       = array_values( array_map( [ __CLASS__, 'format_variation' ], $variations ) );
				if ( ! $gv_paged ) {
					return $gv_rows;
				}
				return self::paged_reply( 'variations', $gv_rows, $gv_page, $limit, count( $gv_children ) );

			case 'wc_get_variation':
				$variation = wc_get_product( intval( $args['variation_id'] ) );
				if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
					throw new \Exception( 'Variation not found' );
				}
				if ( $variation->get_parent_id() !== intval( $args['product_id'] ) ) {
					throw new \Exception( 'Variation does not belong to the specified product' );
				}
				return self::format_variation( $variation );

			case 'wc_create_variation':
				$cv_parent_id = intval( $args['product_id'] );
				$cv_parent    = wc_get_product( $cv_parent_id );
				if ( ! $cv_parent ) {
					return Envelope::error( 'not_found', sprintf( 'Product %d not found.', $cv_parent_id ), [ 'product_id' => $cv_parent_id ] );
				}
				if ( ! current_user_can( 'edit_product', $cv_parent_id ) ) {
					throw new \Exception( 'edit_product capability required on the parent product.' );
				}
				if ( ! $cv_parent->is_type( 'variable' ) ) {
					return Envelope::error( 'invalid_args', sprintf( 'Product %d is not a variable product (type: %s).', $cv_parent_id, $cv_parent->get_type() ), [ 'product_id' => $cv_parent_id, 'type' => $cv_parent->get_type() ] );
				}
				$price_error = self::price_fields_error( $args );
				if ( '' !== $price_error ) {
					return Envelope::error( 'invalid_args', $price_error, [ 'product_id' => $cv_parent_id ] );
				}
				$cv_variation = new \WC_Product_Variation();
				$cv_variation->set_parent_id( $cv_parent_id );
				self::apply_variation_fields( $cv_variation, $args );
				$cv_new_id = $cv_variation->save();
				if ( ! $cv_new_id ) {
					throw new \Exception( 'Failed to create variation' );
				}
				\WC_Product_Variable::sync( $cv_parent );
				// Undo removes the specific variation. Parent must be re-synced
				// after delete so price range + stock aggregation stay coherent.
				$cv_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_create_variation',
					'summary' => sprintf( 'Delete the variation %d created by this operation and re-sync parent product %d.', $cv_new_id, $cv_parent_id ),
					'target'  => [ 'variation_id' => (int) $cv_new_id, 'product_id' => $cv_parent_id ],
					'pre_op_state' => [
						'created_by_op'       => true,
						'created_fingerprint' => self::undo_fingerprint( 'variation', $cv_new_id ),
					],
				]);
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Created variation %d on product %d, undo available.', $cv_new_id, $cv_parent_id ),
					[
						'id'         => (int) $cv_new_id,
						'product_id' => $cv_parent_id,
						'created'    => true,
					],
					$cv_undo_envelope
				);

			case 'wc_update_variation':
				$uv_var_id  = intval( $args['variation_id'] );
				$uv_var     = $uv_var_id > 0 ? wc_get_product( $uv_var_id ) : null;
				if ( ! $uv_var || ! $uv_var->is_type( 'variation' ) ) {
					return Envelope::error( 'not_found', sprintf( 'Variation %d not found.', $uv_var_id ), [ 'variation_id' => $uv_var_id ] );
				}
				if ( $uv_var->get_parent_id() !== intval( $args['product_id'] ) ) {
					return Envelope::error( 'invalid_args', 'Variation does not belong to the specified product.', [ 'variation_id' => $uv_var_id, 'product_id' => intval( $args['product_id'] ) ] );
				}
				if ( ! current_user_can( 'edit_product', $uv_var_id ) ) {
					throw new \Exception( 'edit_product capability required on this variation.' );
				}

				// Build the requested-field map. Nested dimensions get dotted
				// keys (dimensions.length, etc). Attributes stay as-is (parsed
				// via parse_variation_attributes on write) — comparison is
				// json-canonicalized so key-order variance doesn't false-trigger
				// silent_modify.
				$uv_stock_error = self::stock_fields_error( $args );
				if ( '' !== $uv_stock_error ) {
					return Envelope::error( 'invalid_args', $uv_stock_error, [ 'variation_id' => $uv_var_id ] );
				}
				$args         = self::with_stock_managed( $args );
				$uv_requested = [];
				if ( isset( $args['regular_price'] ) )  $uv_requested['regular_price']  = sanitize_text_field( (string) $args['regular_price'] );
				if ( isset( $args['sale_price'] ) )     $uv_requested['sale_price']     = sanitize_text_field( (string) $args['sale_price'] );
				if ( isset( $args['sku'] ) )            $uv_requested['sku']            = sanitize_text_field( (string) $args['sku'] );
				if ( isset( $args['status'] ) )         $uv_requested['status']         = in_array( $args['status'], [ 'publish', 'private' ], true ) ? $args['status'] : 'publish';
				if ( isset( $args['manage_stock'] ) )   $uv_requested['manage_stock']   = (bool) $args['manage_stock'];
				if ( isset( $args['stock_quantity'] ) ) $uv_requested['stock_quantity'] = (int) $args['stock_quantity'];
				if ( isset( $args['stock_status'] ) )   $uv_requested['stock_status']   = sanitize_text_field( (string) $args['stock_status'] );
				// A stock change can flip the stock status; undo puts it back too.
				$uv_keep_stock_status = ( isset( $uv_requested['stock_quantity'] ) || isset( $uv_requested['manage_stock'] ) ) && ! isset( $uv_requested['stock_status'] );
				if ( isset( $args['weight'] ) )         $uv_requested['weight']         = sanitize_text_field( (string) $args['weight'] );
				if ( isset( $args['description'] ) )    $uv_requested['description']    = \Royal_MCP\MCP\Support\SafeText::rich_html( $args['description'] );
				if ( isset( $args['image_id'] ) )       $uv_requested['image_id']       = (int) $args['image_id'];
				if ( isset( $args['dimensions']['length'] ) ) $uv_requested['dimensions.length'] = sanitize_text_field( (string) $args['dimensions']['length'] );
				if ( isset( $args['dimensions']['width'] ) )  $uv_requested['dimensions.width']  = sanitize_text_field( (string) $args['dimensions']['width'] );
				if ( isset( $args['dimensions']['height'] ) ) $uv_requested['dimensions.height'] = sanitize_text_field( (string) $args['dimensions']['height'] );

				if ( empty( $uv_requested ) && ! isset( $args['attributes'] ) ) {
					throw new \Exception( 'No update fields provided. Pass at least one field to update.' );
				}

				$uv_read = function( $arg_key ) use ( $uv_var_id ) {
					$v = wc_get_product( $uv_var_id );
					if ( ! $v ) return null;
					switch ( $arg_key ) {
						case 'regular_price':      return (string) $v->get_regular_price( 'edit' );
						case 'sale_price':         return (string) $v->get_sale_price( 'edit' );
						case 'sku':                return (string) $v->get_sku( 'edit' );
						case 'status':             return (string) $v->get_status( 'edit' );
						// As stored on the variation itself, not what it inherits from its parent.
						case 'manage_stock':       return (bool)   $v->get_manage_stock( 'edit' );
						case 'stock_quantity':     return null === $v->get_stock_quantity( 'edit' ) ? null : (int) $v->get_stock_quantity( 'edit' );
						case 'stock_status':       return (string) $v->get_stock_status( 'edit' );
						case 'weight':             return (string) $v->get_weight( 'edit' );
						case 'description':        return (string) $v->get_description( 'edit' );
						case 'image_id':           return (int)    $v->get_image_id( 'edit' );
						case 'dimensions.length':  return (string) $v->get_length( 'edit' );
						case 'dimensions.width':   return (string) $v->get_width( 'edit' );
						case 'dimensions.height':  return (string) $v->get_height( 'edit' );
					}
					return null;
				};

				// Snapshot BEFORE for tracked scalar fields
				$uv_before = [];
				foreach ( array_keys( $uv_requested ) as $f ) {
					$uv_before[ $f ] = $uv_read( $f );
				}
				$uv_stock_status_before = $uv_keep_stock_status ? $uv_read( 'stock_status' ) : null;
				// Attributes handled separately — one snapshot + one restore.
				// json_encode compare avoids key-order false silent_modifies.
				$uv_attrs_before_json = null;
				if ( isset( $args['attributes'] ) ) {
					$uv_attrs_before_json = wp_json_encode( $uv_var->get_attributes( 'edit' ) );
				}
				$price_error = self::price_fields_error( $args, $uv_var->get_regular_price( 'edit' ), $uv_var->get_sale_price( 'edit' ) );
				if ( '' !== $price_error ) {
					return Envelope::error( 'invalid_args', $price_error, [ 'variation_id' => $uv_var->get_id() ] );
				}

				self::apply_variation_fields( $uv_var, $args );
				$uv_var->save();
				$parent = wc_get_product( $uv_var->get_parent_id() );
				if ( $parent ) {
					\WC_Product_Variable::sync( $parent );
				}
				wc_delete_product_transients( $uv_var_id );
				if ( $parent ) wc_delete_product_transients( $parent->get_id() );

				// Re-read AFTER
				$uv_actual = [];
				foreach ( array_keys( $uv_requested ) as $f ) {
					$uv_actual[ $f ] = $uv_read( $f );
				}

				$uv_diff = \Royal_MCP\MCP\Support\WriteVerifier::diff( $uv_requested, $uv_before, $uv_actual );
				\Royal_MCP\MCP\Support\WriteVerifier::throw_if_dropped( $uv_diff, 'wc_update_variation' );

				// Undo envelope. Attributes stored as JSON so complex-shape
				// preservation on restore is guaranteed (arrays with mixed
				// numeric+string keys survive json round-trip).
				$uv_undo_pre = [
					'prior_values'   => $uv_before,
					'applied_values' => $uv_actual,
					'parent_id'      => (int) $uv_var->get_parent_id(),
				];
				if ( null !== $uv_stock_status_before ) {
					$uv_undo_pre['prior_values']['stock_status'] = $uv_stock_status_before;
				}
				if ( $uv_attrs_before_json !== null ) {
					$uv_undo_pre['attributes_before_json'] = $uv_attrs_before_json;
					$uv_attrs_after = wc_get_product( $uv_var_id );
					if ( $uv_attrs_after ) {
						$uv_undo_pre['attributes_after_json'] = (string) wp_json_encode( $uv_attrs_after->get_attributes( 'edit' ) );
					}
				}
				$uv_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_update_variation',
					'summary' => sprintf( 'Restore %d field(s) on variation %d.', count( $uv_before ) + ( $uv_attrs_before_json ? 1 : 0 ), $uv_var_id ),
					'target'  => [ 'variation_id' => $uv_var_id, 'product_id' => (int) $uv_var->get_parent_id() ],
					'pre_op_state' => $uv_undo_pre,
				]);

				$uv_struct = array_merge(
					[
						'id'         => $uv_var_id,
						'product_id' => (int) $uv_var->get_parent_id(),
						'updated'    => true,
					],
					\Royal_MCP\MCP\Support\WriteVerifier::response_partial( $uv_diff )
				);
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Updated variation %d (%d field(s) applied%s), undo available.',
						$uv_var_id,
						count( $uv_diff['applied'] ) + count( $uv_diff['silent_modifies'] ) + ( $uv_attrs_before_json ? 1 : 0 ),
						! empty( $uv_diff['silent_modifies'] ) ? ', WP modified value' : ''
					),
					$uv_struct,
					$uv_undo_envelope
				);

			case 'wc_delete_variation':
				$dv_var_id  = intval( $args['variation_id'] );
				$dv_var     = $dv_var_id > 0 ? wc_get_product( $dv_var_id ) : null;
				if ( ! $dv_var || ! $dv_var->is_type( 'variation' ) ) {
					return Envelope::error( 'not_found', sprintf( 'Variation %d not found.', $dv_var_id ), [ 'variation_id' => $dv_var_id ] );
				}
				$dv_parent_id = intval( $args['product_id'] );
				if ( $dv_var->get_parent_id() !== $dv_parent_id ) {
					return Envelope::error( 'invalid_args', 'Variation does not belong to the specified product.', [ 'variation_id' => $dv_var_id, 'product_id' => $dv_parent_id ] );
				}
				if ( ! current_user_can( 'delete_product', $dv_var_id ) ) {
					throw new \Exception( 'delete_product capability required on this variation.' );
				}
				$dv_force = isset( $args['force'] ) ? filter_var( $args['force'], FILTER_VALIDATE_BOOLEAN ) : true;

				// Snapshot BEFORE the delete. For soft-trash (force=false), we
				// just need the parent_id to re-sync on undo. For hard-delete
                // (force=true) capture the full field state so wc_create_variation
                // can rebuild it. Note: recreated variation gets a NEW ID
                // (WC auto-increments); undo summary flags this explicitly.
				$dv_full = null;
				if ( $dv_force ) {
					$dv_full = [
						'parent_id'      => $dv_parent_id,
						'regular_price'  => (string) $dv_var->get_regular_price( 'edit' ),
						'sale_price'     => (string) $dv_var->get_sale_price( 'edit' ),
						'sku'            => (string) $dv_var->get_sku( 'edit' ),
						'status'         => (string) $dv_var->get_status( 'edit' ),
						'manage_stock'   => (bool)   $dv_var->get_manage_stock( 'edit' ),
						'stock_quantity' => (int)    $dv_var->get_stock_quantity( 'edit' ),
						'stock_status'   => (string) $dv_var->get_stock_status( 'edit' ),
						'weight'         => (string) $dv_var->get_weight( 'edit' ),
						'length'         => (string) $dv_var->get_length( 'edit' ),
						'width'          => (string) $dv_var->get_width( 'edit' ),
						'height'         => (string) $dv_var->get_height( 'edit' ),
						'description'    => (string) $dv_var->get_description( 'edit' ),
						'image_id'       => (int)    $dv_var->get_image_id( 'edit' ),
						'attributes_json' => (string) wp_json_encode( $dv_var->get_attributes( 'edit' ) ),
						'menu_order'     => (int)    $dv_var->get_menu_order( 'edit' ),
					];
				}

				$dv_var->delete( $dv_force );
				$dv_parent = wc_get_product( $dv_parent_id );
				if ( $dv_parent ) {
					\WC_Product_Variable::sync( $dv_parent );
				}

				$dv_undo_envelope = null;
				if ( $dv_force ) {
					$dv_reverse_json = (string) wp_json_encode( $dv_full );
					if ( strlen( gzcompress( $dv_reverse_json, 9 ) ) > 1024 * 1024 ) {
						// > 1MB snapshot cap; skip undo with warning
					} else {
						$dv_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
							'op'      => 'wc_delete_variation_force',
							'summary' => sprintf( 'Recreate the force-deleted variation on product %d. Note: the new variation ID will differ from the original (%d).', $dv_parent_id, $dv_var_id ),
							'target'  => [ 'original_variation_id' => $dv_var_id, 'product_id' => $dv_parent_id ],
							'pre_op_state' => [
								'row' => $dv_full,
							],
						]);
					}
				} else {
					// Soft trash — undo via wp_untrash_post
					$dv_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
						'op'      => 'wc_delete_variation_trash',
						'summary' => sprintf( 'Untrash variation %d and re-sync parent product %d.', $dv_var_id, $dv_parent_id ),
						'target'  => [ 'variation_id' => $dv_var_id, 'product_id' => $dv_parent_id ],
					]);
				}

				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( '%s variation %d%s.',
						$dv_force ? 'Force-deleted' : 'Trashed',
						$dv_var_id,
						$dv_force ? ' (undo will recreate with new ID)' : ' (undo will untrash)'
					),
					[
						'id'              => $dv_var_id,
						'product_id'      => $dv_parent_id,
						'deleted'         => true,
						'force'           => $dv_force,
						'undo_available'  => $dv_undo_envelope !== null,
					],
					$dv_undo_envelope
				);

			case 'wc_batch_update_variations':
				$bv_pid     = intval( $args['product_id'] );
				$bv_product = $bv_pid > 0 ? wc_get_product( $bv_pid ) : null;
				if ( ! $bv_product ) {
					return Envelope::error( 'not_found', sprintf( 'Product %d not found.', $bv_pid ), [ 'product_id' => $bv_pid ] );
				}
				if ( ! $bv_product->is_type( 'variable' ) ) {
					return Envelope::error( 'invalid_args', sprintf( 'Product %d is not a variable product (type: %s).', $bv_pid, $bv_product->get_type() ), [ 'product_id' => $bv_pid, 'type' => $bv_product->get_type() ] );
				}
				if ( ! current_user_can( 'edit_product', $bv_pid ) ) {
					throw new \Exception( 'edit_product capability required on this product.' );
				}

				// Check every create / update entry before anything is written.
				foreach ( [ 'create', 'update' ] as $bv_op ) {
					foreach ( (array) ( $args[ $bv_op ] ?? [] ) as $bv_i => $bv_data ) {
						if ( ! is_array( $bv_data ) ) {
							continue;
						}
						$bv_cur = 'update' === $bv_op ? wc_get_product( intval( $bv_data['variation_id'] ?? 0 ) ) : null;
						$bv_err = self::price_fields_error( $bv_data, $bv_cur ? $bv_cur->get_regular_price( 'edit' ) : '', $bv_cur ? $bv_cur->get_sale_price( 'edit' ) : '' );
						if ( '' === $bv_err ) {
							$bv_err = self::stock_fields_error( is_array( $bv_data ) ? $bv_data : [] );
						}
						if ( '' !== $bv_err ) {
							return Envelope::error( 'invalid_args', sprintf( '%s[%d]: %s Nothing was changed.', $bv_op, $bv_i, $bv_err ), [ 'product_id' => $bv_pid ] );
						}
					}
				}

				$bv_result = [ 'create' => [], 'update' => [], 'delete' => [] ];
				// Per-op undo snapshots. Every successful op gets an entry.
				$bv_undo_created = []; // [ new_variation_id, ... ]
				$bv_undo_updated = []; // [ [variation_id => {field => prior_value}], ... ]
				$bv_undo_deleted = []; // [ full row snapshot, ... ]

				// CREATE ops — snapshot the new IDs so undo can delete them
				foreach ( $args['create'] ?? [] as $data ) {
					$variation = new \WC_Product_Variation();
					$variation->set_parent_id( $bv_pid );
					self::apply_variation_fields( $variation, $data );
					$new_id = $variation->save();
					$bv_result['create'][] = [ 'id' => $new_id ];
					if ( $new_id ) {
						$bv_undo_created[] = (int) $new_id;
					}
				}

				// UPDATE ops — snapshot BEFORE state per updated field
				foreach ( $args['update'] ?? [] as $data ) {
					if ( is_array( $data ) ) {
						$data = self::with_stock_managed( $data );
					}
					$var_id    = intval( $data['variation_id'] ?? 0 );
					$variation = wc_get_product( $var_id );
					if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
						$bv_result['update'][] = [ 'id' => $var_id, 'error' => 'Not found' ];
						continue;
					}
					if ( $variation->get_parent_id() !== $bv_pid ) {
						$bv_result['update'][] = [ 'id' => $var_id, 'error' => 'Variation does not belong to this product' ];
						continue;
					}
					// Snapshot BEFORE — same field-map as wc_update_variation.
					$prior = [];
					foreach ( [ 'regular_price', 'sale_price', 'sku', 'status', 'manage_stock', 'stock_quantity',
					            'stock_status', 'weight', 'length', 'width', 'height', 'description', 'image_id' ] as $f ) {
						if ( ! array_key_exists( $f, $data ) && ! isset( $data['dimensions'][ $f ] ) ) continue;
						switch ( $f ) {
							case 'regular_price':  $prior[ $f ] = (string) $variation->get_regular_price( 'edit' ); break;
							case 'sale_price':     $prior[ $f ] = (string) $variation->get_sale_price( 'edit' ); break;
							case 'sku':            $prior[ $f ] = (string) $variation->get_sku( 'edit' ); break;
							case 'status':         $prior[ $f ] = (string) $variation->get_status( 'edit' ); break;
							case 'manage_stock':   $prior[ $f ] = (bool)   $variation->get_manage_stock( 'edit' ); break;
							case 'stock_quantity': $prior[ $f ] = null === $variation->get_stock_quantity( 'edit' ) ? null : (int) $variation->get_stock_quantity( 'edit' ); break;
							case 'stock_status':   $prior[ $f ] = (string) $variation->get_stock_status( 'edit' ); break;
							case 'weight':         $prior[ $f ] = (string) $variation->get_weight( 'edit' ); break;
							case 'length':         $prior[ $f ] = (string) $variation->get_length( 'edit' ); break;
							case 'width':          $prior[ $f ] = (string) $variation->get_width( 'edit' ); break;
							case 'height':         $prior[ $f ] = (string) $variation->get_height( 'edit' ); break;
							case 'description':    $prior[ $f ] = (string) $variation->get_description( 'edit' ); break;
							case 'image_id':       $prior[ $f ] = (int)    $variation->get_image_id( 'edit' ); break;
						}
					}
					// A stock change can flip the stock status; undo puts it back too.
					if ( ( array_key_exists( 'stock_quantity', $data ) || array_key_exists( 'manage_stock', $data ) ) && ! array_key_exists( 'stock_status', $prior ) ) {
						$prior['stock_status'] = (string) $variation->get_stock_status( 'edit' );
					}
					if ( isset( $data['attributes'] ) ) {
						$prior['attributes_json'] = (string) wp_json_encode( $variation->get_attributes( 'edit' ) );
					}
					self::apply_variation_fields( $variation, $data );
					$variation->save();
					$bv_result['update'][] = [ 'id' => $var_id ];
					if ( ! empty( $prior ) ) {
						$bv_undo_updated[] = [ 'variation_id' => $var_id, 'prior' => $prior ];
					}
				}

				// DELETE ops — snapshot full row BEFORE delete for recreate-on-undo
				foreach ( $args['delete'] ?? [] as $var_id ) {
					$var_id_int = intval( $var_id );
					$variation = wc_get_product( $var_id_int );
					if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
						$bv_result['delete'][] = [ 'id' => $var_id, 'error' => 'Not found' ];
						continue;
					}
					if ( $variation->get_parent_id() !== $bv_pid ) {
						$bv_result['delete'][] = [ 'id' => $var_id, 'error' => 'Variation does not belong to this product' ];
						continue;
					}
					// Full snapshot (matches wc_delete_variation force pattern)
					$row = [
						'original_id'    => $var_id_int,
						'regular_price'  => (string) $variation->get_regular_price( 'edit' ),
						'sale_price'     => (string) $variation->get_sale_price( 'edit' ),
						'sku'            => (string) $variation->get_sku( 'edit' ),
						'status'         => (string) $variation->get_status( 'edit' ),
						'manage_stock'   => (bool)   $variation->get_manage_stock( 'edit' ),
						'stock_quantity' => (int)    $variation->get_stock_quantity( 'edit' ),
						'stock_status'   => (string) $variation->get_stock_status( 'edit' ),
						'weight'         => (string) $variation->get_weight( 'edit' ),
						'length'         => (string) $variation->get_length( 'edit' ),
						'width'          => (string) $variation->get_width( 'edit' ),
						'height'         => (string) $variation->get_height( 'edit' ),
						'description'    => (string) $variation->get_description( 'edit' ),
						'image_id'       => (int)    $variation->get_image_id( 'edit' ),
						'attributes_json' => (string) wp_json_encode( $variation->get_attributes( 'edit' ) ),
						'menu_order'     => (int)    $variation->get_menu_order( 'edit' ),
					];
					$variation->delete( true );
					$bv_result['delete'][] = [ 'id' => $var_id, 'deleted' => true ];
					$bv_undo_deleted[] = $row;
				}
				\WC_Product_Variable::sync( $bv_product );
				wc_delete_product_transients( $bv_pid );

				// What each touched variation looks like after the batch, so undo can tell
				// whether any of them was edited since.
				foreach ( $bv_undo_updated as $bv_k => $bv_entry ) {
					$bv_now = wc_get_product( $bv_entry['variation_id'] );
					if ( $bv_now ) {
						$bv_undo_updated[ $bv_k ]['applied'] = self::variation_values( $bv_now, array_keys( $bv_entry['prior'] ) );
					}
				}
				$bv_created_prints = [];
				foreach ( $bv_undo_created as $bv_new ) {
					$bv_created_prints[ $bv_new ] = self::undo_fingerprint( 'variation', $bv_new );
				}

				// Build undo envelope with all 3 op-type snapshots. Cap 1MB.
				$bv_undo_envelope = null;
				$bv_warnings      = [];
				$bv_undo_payload  = [
					'created'              => $bv_undo_created,
					'created_fingerprints' => $bv_created_prints,
					'updated'              => $bv_undo_updated,
					'deleted'              => $bv_undo_deleted,
					'children_after'       => self::variation_child_ids( $bv_pid ),
				];
				$bv_op_count = count( $bv_undo_created ) + count( $bv_undo_updated ) + count( $bv_undo_deleted );
				if ( $bv_op_count === 0 ) {
					// Nothing to undo (all ops failed or empty batch)
				} else {
					$bv_snap_json = (string) wp_json_encode( $bv_undo_payload );
					if ( strlen( gzcompress( $bv_snap_json, 9 ) ) > 1024 * 1024 ) {
						$bv_warnings[] = sprintf( 'undo not available — snapshot of %d op(s) exceeds 1MB storage cap. SiteVault snapshot recommended for reversal.', $bv_op_count );
					} else {
						$bv_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
							'op'      => 'wc_batch_update_variations',
							'summary' => sprintf( 'Reverse batch on product %d: delete %d created, restore %d updated, recreate %d deleted. Recreated variations get new IDs.', $bv_pid, count( $bv_undo_created ), count( $bv_undo_updated ), count( $bv_undo_deleted ) ),
							'target'  => [ 'product_id' => $bv_pid ],
							'pre_op_state' => $bv_undo_payload,
						]);
					}
				}

				$bv_struct = array_merge(
					$bv_result,
					[
						'product_id'      => $bv_pid,
						'op_counts'       => [
							'created' => count( $bv_undo_created ),
							'updated' => count( $bv_undo_updated ),
							'deleted' => count( $bv_undo_deleted ),
						],
						'undo_available'  => $bv_undo_envelope !== null,
					]
				);
				if ( ! empty( $bv_warnings ) ) {
					$bv_struct['warnings'] = $bv_warnings;
				}
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Batch on product %d: %d created, %d updated, %d deleted%s.',
						$bv_pid,
						count( $bv_undo_created ),
						count( $bv_undo_updated ),
						count( $bv_undo_deleted ),
						$bv_undo_envelope !== null ? ', undo available' : ' (no undo)'
					),
					$bv_struct,
					$bv_undo_envelope
				);

			case 'wc_get_product_attributes':
				$attributes = wc_get_attribute_taxonomies();
				return array_values( array_map( function( $attr ) {
					return [
						'id'           => (int) $attr->attribute_id,
						'name'         => $attr->attribute_label,
						'slug'         => wc_attribute_taxonomy_name( $attr->attribute_name ),
						'type'         => $attr->attribute_type,
						'order_by'     => $attr->attribute_orderby,
						'has_archives' => (bool) $attr->attribute_public,
					];
				}, $attributes ) );

			case 'wc_get_attribute_terms':
				if ( ! empty( $args['attribute_id'] ) ) {
					$attr_obj = wc_get_attribute( intval( $args['attribute_id'] ) );
					if ( ! $attr_obj || is_wp_error( $attr_obj ) ) {
						throw new \Exception( 'Attribute not found' );
					}
					// wc_get_attribute() returns slug already prefixed with pa_; don't double-prefix.
					$taxonomy = $attr_obj->slug;
				} elseif ( ! empty( $args['taxonomy'] ) ) {
					$taxonomy = sanitize_text_field( $args['taxonomy'] );
					// This tool reads product attributes, not any taxonomy on the site.
					if ( ! in_array( $taxonomy, (array) wc_get_attribute_taxonomy_names(), true ) ) {
						throw new \Exception( sprintf( '%s is not a product attribute. Use wc_get_product_attributes to list them.', esc_html( $taxonomy ) ) );
					}
				} else {
					throw new \Exception( 'Either taxonomy or attribute_id is required' );
				}
				if ( ! taxonomy_exists( $taxonomy ) ) {
					throw new \Exception( 'Taxonomy does not exist: ' . esc_html( $taxonomy ) );
				}
				$terms = get_terms( [
					'taxonomy'   => $taxonomy,
					'hide_empty' => (bool) ( $args['hide_empty'] ?? false ),
				] );
				if ( is_wp_error( $terms ) ) {
					throw new \Exception( esc_html( $terms->get_error_message() ) );
				}
				return array_values( array_map( function( $term ) {
					return [
						'id'    => $term->term_id,
						'name'  => $term->name,
						'slug'  => $term->slug,
						'count' => $term->count,
					];
				}, $terms ) );

			case 'wc_create_product_attribute':
				if ( ! current_user_can( 'manage_product_terms' ) ) {
					throw new \Exception( 'manage_product_terms capability required to create product attributes.' );
				}
				$cpa_data = [
					'name'         => sanitize_text_field( $args['name'] ),
					'slug'         => sanitize_title( $args['slug'] ?? $args['name'] ),
					'type'         => in_array( $args['type'] ?? 'select', [ 'select', 'text', 'color', 'image', 'button' ], true ) ? ( $args['type'] ?? 'select' ) : 'select',
					'order_by'     => in_array( $args['order_by'] ?? 'menu_order', [ 'menu_order', 'name', 'name_num', 'id' ], true ) ? ( $args['order_by'] ?? 'menu_order' ) : 'menu_order',
					'has_archives' => (bool) ( $args['has_archives'] ?? false ),
				];
				$cpa_new_id = wc_create_attribute( $cpa_data );
				if ( is_wp_error( $cpa_new_id ) ) {
					return Envelope::error( 'invalid_args', $cpa_new_id->get_error_message(), [ 'code' => $cpa_new_id->get_error_code() ] );
				}
				// Read the stored row back (WooCommerce caches the attribute list, so read the table itself).
				global $wpdb;
				$cpa_row = $wpdb->get_row( $wpdb->prepare( "SELECT attribute_name, attribute_label, attribute_type, attribute_orderby, attribute_public FROM {$wpdb->prefix}woocommerce_attribute_taxonomies WHERE attribute_id = %d", (int) $cpa_new_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the stored row is the point
				if ( ! is_array( $cpa_row ) ) {
					return Envelope::error( 'not_saved', sprintf( 'WooCommerce returned attribute %d but no attribute row was stored. Check Products > Attributes.', (int) $cpa_new_id ), [ 'id' => (int) $cpa_new_id ] );
				}
				$cpa_diff = \Royal_MCP\MCP\Support\WriteVerifier::diff(
					[ 'name' => $cpa_data['name'], 'slug' => preg_replace( '/^pa_/', '', wc_sanitize_taxonomy_name( $cpa_data['slug'] ) ), 'type' => $cpa_data['type'], 'order_by' => $cpa_data['order_by'], 'has_archives' => $cpa_data['has_archives'] ],
					[ 'name' => '', 'slug' => '', 'type' => '', 'order_by' => '', 'has_archives' => false ],
					[ 'name' => (string) $cpa_row['attribute_label'], 'slug' => (string) $cpa_row['attribute_name'], 'type' => (string) $cpa_row['attribute_type'], 'order_by' => (string) $cpa_row['attribute_orderby'], 'has_archives' => (bool) (int) $cpa_row['attribute_public'] ]
				);
				$cpa_data['slug'] = (string) $cpa_row['attribute_name'];
				$cpa_taxonomy = wc_attribute_taxonomy_name( $cpa_data['slug'] );
				// Undo removes the attribute via wc_delete_attribute — this
				// also cascades all terms in the attribute taxonomy (any
				// values customers configured for products using this
				// attribute). Non-recoverable side effect flagged in the
				// undo summary.
				$cpa_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_create_product_attribute',
					'summary' => sprintf( 'Delete the product attribute %d (%s) created by this operation. Note: cascades all attribute terms — any product values using this attribute will be dropped.', (int) $cpa_new_id, $cpa_taxonomy ),
					'target'  => [ 'attribute_id' => (int) $cpa_new_id, 'slug' => $cpa_taxonomy ],
					'pre_op_state' => [
						'created_by_op' => true,
						'term_ids'      => self::attribute_term_ids( $cpa_taxonomy ),
					],
				]);
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Created product attribute %d (%s), undo available (cascades attribute terms).', (int) $cpa_new_id, $cpa_taxonomy ) . ( $cpa_diff['silent_drops'] ? ' Some settings were not stored as asked (see not_saved).' : '' ),
					[
						'id'      => (int) $cpa_new_id,
						'slug'    => $cpa_taxonomy,
						'created' => true,
					] + ( $cpa_diff['silent_drops'] ? [ 'not_saved' => $cpa_diff['silent_drops'] ] : [] ) + \Royal_MCP\MCP\Support\WriteVerifier::response_partial( $cpa_diff ),
					$cpa_undo_envelope
				);

			case 'wc_set_product_attributes':
				$spa_pid = intval( $args['product_id'] );
				$spa_product = $spa_pid > 0 ? wc_get_product( $spa_pid ) : null;
				if ( ! $spa_product ) {
					return Envelope::error( 'not_found', sprintf( 'Product %d not found.', $spa_pid ), [ 'product_id' => $spa_pid ] );
				}
				if ( ! current_user_can( 'edit_product', $spa_pid ) ) {
					throw new \Exception( 'edit_product capability required on this product.' );
				}
				if ( ! isset( $args['attributes'] ) || ! is_array( $args['attributes'] ) ) {
					return Envelope::error( 'invalid_args', 'attributes must be an array.', [ 'received_type' => gettype( $args['attributes'] ?? null ) ] );
				}

				// Snapshot BEFORE — full attribute set serialized to JSON so
				// mixed numeric+string keys survive the storage round-trip
				// (WC_Product_Attribute objects don't serialize cleanly via
				// standard PHP serialize + wp_options blob storage).
				$spa_before_attrs = $spa_product->get_attributes( 'edit' );
				$spa_before_snapshot = self::serialize_product_attributes( $spa_before_attrs );
				$spa_existing_count  = count( $spa_before_attrs );

				// Execute — same logic as before, restructured for envelope wrap.
				$spa_new_attrs = [];
				$spa_auto_pos  = 0;
				if ( $args['attributes'] && array_keys( $args['attributes'] ) !== range( 0, count( $args['attributes'] ) - 1 ) ) {
					return Envelope::error( 'invalid_args', 'attributes must be a list of attribute objects. Nothing was changed.' );
				}
				// The call replaces the whole attribute set, so every entry is checked before anything is built.
				foreach ( $args['attributes'] as $spa_i => $attr_data ) {
					$spa_opts = is_array( $attr_data ) ? ( $attr_data['options'] ?? [] ) : null;
					$spa_bad  = ! is_array( $attr_data ) || ! is_array( $spa_opts ) || array_filter( $spa_opts, static function ( $o ) { return ! is_scalar( $o ) || '' === trim( (string) $o ); } );
					if ( ! $spa_bad && intval( $attr_data['id'] ?? 0 ) <= 0 ) {
						$spa_bad = ! isset( $attr_data['name'] ) || ! is_string( $attr_data['name'] ) || '' === trim( sanitize_text_field( $attr_data['name'] ) );
					}
					if ( $spa_bad ) {
						return Envelope::error( 'invalid_args', sprintf( 'attributes[%d] is not usable: each entry is an object with id (a global attribute) or a name (a custom attribute), and options as a list of non-empty texts. Nothing was changed.', (int) $spa_i ) );
					}
				}
				foreach ( $args['attributes'] as $attr_data ) {
					$attribute = new \WC_Product_Attribute();
					$attr_id   = intval( $attr_data['id'] ?? 0 );
					$attribute->set_id( $attr_id );
					$attribute->set_position( isset( $attr_data['position'] ) ? intval( $attr_data['position'] ) : $spa_auto_pos );
					$attribute->set_visible( (bool) ( $attr_data['visible'] ?? true ) );
					$attribute->set_variation( (bool) ( $attr_data['variation'] ?? false ) );
					if ( $attr_id > 0 ) {
						$global_attr = wc_get_attribute( $attr_id );
						if ( ! $global_attr || is_wp_error( $global_attr ) ) {
							return Envelope::error( 'not_found', sprintf( 'Attribute ID %d not found.', $attr_id ), [ 'attribute_id' => $attr_id ] );
						}
						$taxonomy = $global_attr->slug;
						$attribute->set_name( $taxonomy );
						$term_ids  = [];
						$unmatched = [];
						foreach ( $attr_data['options'] ?? [] as $option ) {
							$term = get_term_by( 'slug', sanitize_title( (string) $option ), $taxonomy );
							if ( ! $term ) {
								$term = get_term_by( 'name', sanitize_text_field( (string) $option ), $taxonomy );
							}
							if ( $term ) {
								$term_ids[] = $term->term_id;
							} else {
								$unmatched[] = mb_substr( sanitize_text_field( (string) $option ), 0, 100 );
							}
						}
						if ( $unmatched ) {
							return Envelope::error( 'unknown_terms', sprintf( 'Attribute %s has no term for: %s. Check the names with wc_get_attribute_terms, add missing terms in WooCommerce, or leave them out. Nothing was changed.', $taxonomy, implode( ', ', array_slice( $unmatched, 0, 20 ) ) ), [ 'attribute_id' => $attr_id, 'unmatched_options' => array_slice( $unmatched, 0, 20 ) ] );
						}
						$attribute->set_options( $term_ids );
					} else {
						$attribute->set_name( sanitize_text_field( $attr_data['name'] ?? '' ) );
						$attribute->set_options( array_map( 'sanitize_text_field', $attr_data['options'] ?? [] ) );
					}
					$spa_new_attrs[] = $attribute;
					++$spa_auto_pos;
				}
				$spa_product->set_attributes( $spa_new_attrs );
				$spa_product->save();
				wc_delete_product_transients( $spa_pid );

				// Undo restores the prior full attribute set via serialize/
				// deserialize round-trip. Snapshot cap at 1MB.
				$spa_undo_envelope = null;
				$spa_warnings      = [];
				$spa_snap_json     = (string) wp_json_encode( $spa_before_snapshot );
				if ( strlen( gzcompress( $spa_snap_json, 9 ) ) > 1024 * 1024 ) {
					$spa_warnings[] = 'undo not available — prior attribute snapshot exceeds 1MB storage cap. SiteVault snapshot recommended for reversal.';
				} else {
					$spa_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
						'op'      => 'wc_set_product_attributes',
						'summary' => sprintf( 'Restore %d prior attribute(s) on product %d.', $spa_existing_count, $spa_pid ),
						'target'  => [ 'product_id' => $spa_pid ],
						'pre_op_state' => [
							'attributes_before'  => $spa_before_snapshot,
							'attributes_written' => self::undo_fingerprint( 'attributes', $spa_pid ),
						],
					]);
				}

				$spa_struct = [
					'id'               => $spa_pid,
					'attribute_count'  => count( $spa_new_attrs ),
					'prior_count'      => $spa_existing_count,
					'undo_available'   => $spa_undo_envelope !== null,
				];
				if ( $spa_existing_count > 0 ) {
					$spa_warnings[] = sprintf(
						'This operation replaced %d existing attribute(s). Any variations using removed attributes may be affected.',
						$spa_existing_count
					);
				}
				if ( ! empty( $spa_warnings ) ) {
					$spa_struct['warnings'] = $spa_warnings;
				}
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Updated product %d attributes (%d set, %d prior%s)%s.',
						$spa_pid,
						count( $spa_new_attrs ),
						$spa_existing_count,
						$spa_existing_count > 0 ? ' replaced' : '',
						$spa_undo_envelope !== null ? ', undo available' : ' (no undo)'
					),
					$spa_struct,
					$spa_undo_envelope
				);

			case 'wc_get_coupons':
				$gcp_paged       = isset( $args['page'] );
				$per_page        = self::clamp_per_page( $args['per_page'] ?? 10 );
				$paged           = self::clamp_page( $args['page'] ?? 1 );
				$allowed_status  = [ 'publish', 'draft', 'trash', 'any' ];
				$status          = in_array( $args['status'] ?? 'publish', $allowed_status, true ) ? ( $args['status'] ?? 'publish' ) : 'publish';
				$query_args      = [
					'post_type'           => 'shop_coupon',
					'post_status'         => $status,
					'posts_per_page'      => $per_page,
					'paged'               => $paged,
					'orderby'             => [ 'date' => 'DESC', 'ID' => 'DESC' ],
					'ignore_sticky_posts' => true,
					// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- the read must see every stored row, unchanged by other plugins' query filters
					'suppress_filters'    => true,
					'no_found_rows'       => ! $gcp_paged,
				];
				if ( ! empty( $args['search'] ) ) {
					$query_args['s'] = sanitize_text_field( $args['search'] );
				}
				$gcp_query = new \WP_Query( $query_args );
				$gcp_rows  = array_map( function( $post ) {
					return self::format_coupon_summary( new \WC_Coupon( $post->ID ) );
				}, $gcp_query->posts );
				if ( ! $gcp_paged ) {
					return $gcp_rows;
				}
				$gcp_total = (int) $gcp_query->found_posts;
				// WordPress leaves found_posts at 0 for an empty page; a page past
				// the end still reports the real total.
				if ( [] === $gcp_rows && $paged > 1 ) {
					$gcp_count = new \WP_Query( array_merge( $query_args, [ 'paged' => 1, 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => false ] ) );
					$gcp_total = (int) $gcp_count->found_posts;
				}
				return self::paged_reply( 'coupons', $gcp_rows, $paged, $per_page, $gcp_total );

			case 'wc_get_coupon':
				if ( isset( $args['id'] ) ) {
					$id = intval( $args['id'] );
					if ( $id <= 0 ) {
						throw new \Exception( 'Invalid coupon ID' );
					}
					$coupon = new \WC_Coupon( $id );
				} elseif ( isset( $args['code'] ) ) {
					$coupon = new \WC_Coupon( sanitize_text_field( $args['code'] ) );
				} else {
					throw new \Exception( 'id or code is required' );
				}
				if ( ! $coupon->get_id() || get_post_type( $coupon->get_id() ) !== 'shop_coupon' ) {
					throw new \Exception( 'Coupon not found' );
				}
				return self::format_coupon_detail( $coupon );

			case 'wc_get_coupon_count':
				$counts = wp_count_posts( 'shop_coupon' );
				return [
					'publish' => (int) $counts->publish,
					'draft'   => (int) $counts->draft,
					'trash'   => (int) $counts->trash,
				];

			case 'wc_create_coupon':
				if ( ! current_user_can( 'publish_shop_coupons' ) ) {
					throw new \Exception( 'publish_shop_coupons capability required to create coupons.' );
				}
				$cc_code = strtolower( sanitize_text_field( $args['code'] ?? '' ) );
				if ( empty( $cc_code ) ) {
					throw new \Exception( 'Coupon code is required' );
				}
				if ( isset( $args['discount_type'] ) && ! in_array( $args['discount_type'], [ 'percent', 'fixed_cart', 'fixed_product' ], true ) ) {
					return Envelope::error( 'invalid_args', 'discount_type must be percent, fixed_cart or fixed_product.', [ 'field' => 'discount_type' ] );
				}
				// The check and the save are not one step: two calls at the same moment can
				// both pass and create two coupons with one code.
				$cc_existing = self::coupon_code_holder( $cc_code );
				if ( $cc_existing ) {
					return Envelope::error( 'conflict', sprintf( 'A coupon with code "%s" already exists (id %d).', $cc_code, $cc_existing ), [ 'code' => $cc_code, 'existing_id' => (int) $cc_existing ] );
				}
				$cc_gate = self::coupon_confirm_gate(
					'wc_create_coupon',
					$args,
					self::coupon_liability( (string) ( $args['discount_type'] ?? 'fixed_cart' ), is_scalar( $args['amount'] ?? null ) ? (string) $args['amount'] : '0', ! empty( $args['free_shipping'] ), (int) ( $args['usage_limit'] ?? 0 ) )
				);
				if ( null !== $cc_gate ) {
					return $cc_gate;
				}
				$cc_coupon = new \WC_Coupon();
				$cc_coupon->set_code( $cc_code );
				$cc_coupon->set_discount_type( 'fixed_cart' ); // explicit default; WC default matches but we make it clear
				self::apply_coupon_fields( $cc_coupon, $args );
				$cc_new_id = self::save_coupon_exact( $cc_coupon );
				if ( ! $cc_new_id ) {
					throw new \Exception( 'Failed to create coupon' );
				}
				$cc_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_create_coupon',
					'summary' => sprintf( 'Delete the coupon %d (%s) created by this operation.', (int) $cc_new_id, $cc_code ),
					'target'  => [ 'coupon_id' => (int) $cc_new_id, 'code' => $cc_code ],
					'pre_op_state' => [
						'created_by_op'       => true,
						'created_fingerprint' => self::undo_fingerprint( 'coupon', $cc_new_id ),
					],
				]);
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Created coupon %d with code "%s", undo available.', (int) $cc_new_id, $cc_code ),
					[
						'id'      => (int) $cc_new_id,
						'code'    => $cc_code,
						'created' => true,
					],
					$cc_undo_envelope
				);

			case 'wc_update_coupon':
				$uc_id = intval( $args['id'] );
				if ( $uc_id <= 0 ) {
					return Envelope::error( 'invalid_args', 'Coupon id must be a positive integer.', [ 'received' => $args['id'] ?? null ] );
				}
				$uc_coupon = new \WC_Coupon( $uc_id );
				if ( ! $uc_coupon->get_id() || get_post_type( $uc_coupon->get_id() ) !== 'shop_coupon' ) {
					return Envelope::error( 'not_found', sprintf( 'Coupon %d not found.', $uc_id ), [ 'id' => $uc_id ] );
				}
				if ( ! current_user_can( 'edit_shop_coupon', $uc_id ) ) {
					throw new \Exception( 'edit_shop_coupon capability required on this coupon.' );
				}

				// Requested-field extraction — includes 'code' (with the same
				// uniqueness pre-check as the legacy handler). Arrays go
				// through as-is; verifier uses strict equality (see json-diff
				// caveat comment below for product_ids ordering).
				// The coupon's own type may be sent back unchanged, also one another plugin added.
				if ( isset( $args['discount_type'] ) && ! in_array( $args['discount_type'], [ 'percent', 'fixed_cart', 'fixed_product' ], true ) && $args['discount_type'] !== $uc_coupon->get_discount_type( 'edit' ) ) {
					return Envelope::error( 'invalid_args', 'discount_type must be percent, fixed_cart or fixed_product. Nothing was changed.', [ 'field' => 'discount_type' ] );
				}
				$uc_requested = [];
				if ( isset( $args['code'] ) )                 $uc_requested['code']                    = strtolower( sanitize_text_field( (string) $args['code'] ) );
				if ( isset( $args['discount_type'] ) && in_array( $args['discount_type'], [ 'percent', 'fixed_cart', 'fixed_product' ], true ) ) $uc_requested['discount_type'] = $args['discount_type'];
				if ( isset( $args['amount'] ) )               $uc_requested['amount']                  = sanitize_text_field( (string) $args['amount'] );
				if ( isset( $args['description'] ) )          $uc_requested['description']             = wp_kses_post( (string) $args['description'] );
				if ( isset( $args['usage_limit'] ) )          $uc_requested['usage_limit']             = (int) $args['usage_limit'];
				if ( isset( $args['usage_limit_per_user'] ) ) $uc_requested['usage_limit_per_user']    = (int) $args['usage_limit_per_user'];
				if ( isset( $args['limit_usage_to_x_items'] ) ) $uc_requested['limit_usage_to_x_items'] = (int) $args['limit_usage_to_x_items'];
				if ( isset( $args['individual_use'] ) )       $uc_requested['individual_use']          = (bool) $args['individual_use'];
				if ( isset( $args['free_shipping'] ) )        $uc_requested['free_shipping']           = (bool) $args['free_shipping'];
				if ( isset( $args['exclude_sale_items'] ) )   $uc_requested['exclude_sale_items']      = (bool) $args['exclude_sale_items'];
				if ( isset( $args['minimum_amount'] ) )       $uc_requested['minimum_amount']          = sanitize_text_field( (string) $args['minimum_amount'] );
				if ( isset( $args['maximum_amount'] ) )       $uc_requested['maximum_amount']          = sanitize_text_field( (string) $args['maximum_amount'] );
				// date_expires normalizes to timestamp int or null in WC 3.x+
				if ( array_key_exists( 'date_expires', $args ) ) {
					$raw = sanitize_text_field( (string) $args['date_expires'] );
					if ( $raw === '' ) {
						$uc_requested['date_expires'] = null;
					} else {
						$ts = strtotime( $raw );
						if ( $ts === false ) {
							return Envelope::error( 'invalid_args', 'Invalid date_expires format. Pass a strtotime-parseable string or "" to clear.', [ 'received' => $args['date_expires'] ] );
						}
						$uc_requested['date_expires'] = (int) $ts;
					}
				}
				// Array fields — snapshot + verifier compare uses json_encode
				// canonicalization to sidestep key-order variance.
				$uc_array_fields = [ 'product_ids', 'excluded_product_ids', 'product_categories', 'excluded_product_categories', 'email_restrictions' ];
				foreach ( $uc_array_fields as $af ) {
					if ( isset( $args[ $af ] ) && is_array( $args[ $af ] ) ) {
						if ( $af === 'email_restrictions' ) {
							$uc_requested[ $af ] = array_values( array_filter( array_map( 'sanitize_email', $args[ $af ] ), 'is_email' ) );
						} else {
							$uc_requested[ $af ] = array_values( array_filter( array_map( 'intval', $args[ $af ] ), fn( $v ) => $v > 0 ) );
						}
					}
				}

				if ( empty( $uc_requested ) ) {
					throw new \Exception( 'No update fields provided.' );
				}
				// Only a change to what the coupon gives away needs the round trip, judged on the coupon as it will be.
				if ( array_intersect( array_keys( $uc_requested ), [ 'discount_type', 'amount', 'free_shipping', 'usage_limit' ] ) ) {
					$uc_gate = self::coupon_confirm_gate(
						'wc_update_coupon',
						$args,
						self::coupon_liability(
							(string) ( $uc_requested['discount_type'] ?? $uc_coupon->get_discount_type( 'edit' ) ),
							(string) ( $uc_requested['amount'] ?? $uc_coupon->get_amount( 'edit' ) ),
							(bool) ( $uc_requested['free_shipping'] ?? $uc_coupon->get_free_shipping( 'edit' ) ),
							(int) ( $uc_requested['usage_limit'] ?? $uc_coupon->get_usage_limit( 'edit' ) )
						)
					);
					if ( null !== $uc_gate ) {
						return $uc_gate;
					}
				}

				// Uniqueness pre-check for code (matches legacy handler).
				if ( isset( $uc_requested['code'] ) ) {
					$existing = self::coupon_code_holder( $uc_requested['code'], (int) $uc_coupon->get_id() );
					if ( $existing && $existing !== $uc_coupon->get_id() ) {
						return Envelope::error( 'conflict', sprintf( 'A coupon with code "%s" already exists (id %d).', $uc_requested['code'], $existing ), [ 'code' => $uc_requested['code'], 'existing_id' => (int) $existing ] );
					}
				}

				// Per-field reader closure
				$uc_read = function( $arg_key ) use ( $uc_id ) {
					$c = new \WC_Coupon( $uc_id );
					switch ( $arg_key ) {
						case 'code':                        return (string) $c->get_code( 'edit' );
						case 'discount_type':               return (string) $c->get_discount_type( 'edit' );
						case 'amount':                      return (string) $c->get_amount( 'edit' );
						case 'description':                 return (string) $c->get_description( 'edit' );
						case 'usage_limit':                 return (int)    $c->get_usage_limit( 'edit' );
						case 'usage_limit_per_user':        return (int)    $c->get_usage_limit_per_user( 'edit' );
						case 'limit_usage_to_x_items':      return (int)    $c->get_limit_usage_to_x_items( 'edit' );
						case 'individual_use':              return (bool)   $c->get_individual_use( 'edit' );
						case 'free_shipping':               return (bool)   $c->get_free_shipping( 'edit' );
						case 'exclude_sale_items':          return (bool)   $c->get_exclude_sale_items( 'edit' );
						case 'minimum_amount':              return (string) $c->get_minimum_amount( 'edit' );
						case 'maximum_amount':              return (string) $c->get_maximum_amount( 'edit' );
						case 'date_expires':                $d = $c->get_date_expires( 'edit' ); return $d ? (int) $d->getTimestamp() : null;
						case 'product_ids':                 return array_values( array_map( 'intval', (array) $c->get_product_ids( 'edit' ) ) );
						case 'excluded_product_ids':        return array_values( array_map( 'intval', (array) $c->get_excluded_product_ids( 'edit' ) ) );
						case 'product_categories':          return array_values( array_map( 'intval', (array) $c->get_product_categories( 'edit' ) ) );
						case 'excluded_product_categories': return array_values( array_map( 'intval', (array) $c->get_excluded_product_categories( 'edit' ) ) );
						case 'email_restrictions':          return array_values( (array) $c->get_email_restrictions( 'edit' ) );
					}
					return null;
				};

				// Snapshot BEFORE
				$uc_before = [];
				foreach ( array_keys( $uc_requested ) as $f ) {
					$uc_before[ $f ] = $uc_read( $f );
				}

				// Execute — reuse existing set_code + apply_coupon_fields path
				if ( isset( $uc_requested['code'] ) ) {
					$uc_coupon->set_code( $uc_requested['code'] );
				}
				self::apply_coupon_fields( $uc_coupon, $args );
				self::save_coupon_exact( $uc_coupon );
				wp_cache_delete( $uc_id, 'posts' );

				// Re-read AFTER
				$uc_actual = [];
				foreach ( array_keys( $uc_requested ) as $f ) {
					$uc_actual[ $f ] = $uc_read( $f );
				}

				$uc_diff = \Royal_MCP\MCP\Support\WriteVerifier::diff( $uc_requested, $uc_before, $uc_actual );
				\Royal_MCP\MCP\Support\WriteVerifier::throw_if_dropped( $uc_diff, 'wc_update_coupon' );

				$uc_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
					'op'      => 'wc_update_coupon',
					'summary' => sprintf( 'Restore %d field(s) on coupon %d to prior values.', count( $uc_before ), $uc_id ),
					'target'  => [ 'coupon_id' => $uc_id ],
					'pre_op_state' => [
						'prior_values'   => $uc_before,
						'applied_values' => $uc_actual,
					],
				]);

				$uc_struct = array_merge(
					[
						'id'      => $uc_id,
						'updated' => true,
					],
					\Royal_MCP\MCP\Support\WriteVerifier::response_partial( $uc_diff )
				);
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Updated coupon %d (%d field(s) applied%s), undo available.',
						$uc_id,
						count( $uc_diff['applied'] ) + count( $uc_diff['silent_modifies'] ),
						! empty( $uc_diff['silent_modifies'] ) ? ', WP modified value' : ''
					),
					$uc_struct,
					$uc_undo_envelope
				);

			case 'wc_delete_coupon':
				$dc_id = intval( $args['id'] );
				if ( $dc_id <= 0 ) {
					return Envelope::error( 'invalid_args', 'Coupon id must be a positive integer.', [ 'received' => $args['id'] ?? null ] );
				}
				$dc_coupon = new \WC_Coupon( $dc_id );
				if ( ! $dc_coupon->get_id() || get_post_type( $dc_coupon->get_id() ) !== 'shop_coupon' ) {
					return Envelope::error( 'not_found', sprintf( 'Coupon %d not found.', $dc_id ), [ 'id' => $dc_id ] );
				}
				if ( ! current_user_can( 'delete_shop_coupon', $dc_id ) ) {
					throw new \Exception( 'delete_shop_coupon capability required on this coupon.' );
				}
				$dc_force   = isset( $args['force'] ) ? filter_var( $args['force'], FILTER_VALIDATE_BOOLEAN ) : false;
				$dc_status  = get_post_status( $dc_id );

				// Already-in-trash is a no-op (WC's original behavior); return
				// an envelope-shaped no-op success with reason so callers can
				// retry-classify.
				if ( ! $dc_force && 'trash' === $dc_status ) {
					return \Royal_MCP\MCP\Support\Envelope::success(
						sprintf( 'No-op: coupon %d is already in trash.', $dc_id ),
						[ 'id' => $dc_id, 'deleted' => false, 'reason' => 'already_in_trash' ]
					);
				}

				// Snapshot BEFORE the delete. For force=true (hard delete) capture
				// the full field state so undo can rebuild via wc_create_coupon.
				// New coupon ID will differ from original — flagged in summary.
				$dc_full = null;
				if ( $dc_force ) {
					$dc_de = $dc_coupon->get_date_expires( 'edit' );
					$dc_full = [
						'code'                        => $dc_coupon->get_code( 'edit' ),
						'discount_type'               => $dc_coupon->get_discount_type( 'edit' ),
						'amount'                      => $dc_coupon->get_amount( 'edit' ),
						'description'                 => $dc_coupon->get_description( 'edit' ),
						'usage_limit'                 => (int) $dc_coupon->get_usage_limit( 'edit' ),
						'usage_limit_per_user'        => (int) $dc_coupon->get_usage_limit_per_user( 'edit' ),
						'limit_usage_to_x_items'      => (int) $dc_coupon->get_limit_usage_to_x_items( 'edit' ),
						'individual_use'              => (bool) $dc_coupon->get_individual_use( 'edit' ),
						'free_shipping'               => (bool) $dc_coupon->get_free_shipping( 'edit' ),
						'exclude_sale_items'          => (bool) $dc_coupon->get_exclude_sale_items( 'edit' ),
						'minimum_amount'              => (string) $dc_coupon->get_minimum_amount( 'edit' ),
						'maximum_amount'              => (string) $dc_coupon->get_maximum_amount( 'edit' ),
						'date_expires'                => $dc_de ? (int) $dc_de->getTimestamp() : null,
						'product_ids'                 => array_values( array_map( 'intval', (array) $dc_coupon->get_product_ids( 'edit' ) ) ),
						'excluded_product_ids'        => array_values( array_map( 'intval', (array) $dc_coupon->get_excluded_product_ids( 'edit' ) ) ),
						'product_categories'          => array_values( array_map( 'intval', (array) $dc_coupon->get_product_categories( 'edit' ) ) ),
						'excluded_product_categories' => array_values( array_map( 'intval', (array) $dc_coupon->get_excluded_product_categories( 'edit' ) ) ),
						'email_restrictions'          => array_values( (array) $dc_coupon->get_email_restrictions( 'edit' ) ),
					];
				}

				// Route through WC's data-store abstraction so cache invalidation
				// fires (wc_get_coupon_id_by_code + related transients).
				$dc_coupon->delete( $dc_force );

				$dc_undo_envelope = null;
				if ( $dc_force ) {
					$dc_reverse_json = (string) wp_json_encode( $dc_full );
					if ( strlen( gzcompress( $dc_reverse_json, 9 ) ) > 1024 * 1024 ) {
						// > 1MB snapshot cap; skip undo
					} else {
						$dc_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
							'op'      => 'wc_delete_coupon_force',
							'summary' => sprintf( 'Recreate the force-deleted coupon "%s". Note: the new coupon ID will differ from the original (%d).', $dc_full['code'], $dc_id ),
							'target'  => [ 'original_coupon_id' => $dc_id, 'code' => $dc_full['code'] ],
							'pre_op_state' => [
								'row' => $dc_full,
							],
						]);
					}
				} else {
					// Soft trash — undo via wp_untrash_post
					$dc_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
						'op'      => 'wc_delete_coupon_trash',
						'summary' => sprintf( 'Untrash coupon %d.', $dc_id ),
						'target'  => [ 'coupon_id' => $dc_id ],
					]);
				}

				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( '%s coupon %d%s.',
						$dc_force ? 'Force-deleted' : 'Trashed',
						$dc_id,
						$dc_force ? ' (undo will recreate with new ID)' : ' (undo will untrash)'
					),
					[
						'id'             => $dc_id,
						'deleted'        => true,
						'force'          => $dc_force,
						'undo_available' => $dc_undo_envelope !== null,
					],
					$dc_undo_envelope
				);

			case 'wc_empty_coupon_trash':
				if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'delete_shop_coupons' ) ) {
					throw new \Exception( 'delete_shop_coupons capability required.' );
				}
				$ect_trashed = get_posts( [
					'post_type'      => 'shop_coupon',
					'post_status'    => 'trash',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				] );
				if ( empty( $ect_trashed ) ) {
					return \Royal_MCP\MCP\Support\Envelope::success(
						'Coupon trash is empty — nothing to delete.',
						[ 'deleted' => 0 ]
					);
				}

				// Snapshot every trashed coupon's full field state BEFORE the
				// bulk delete so undo can recreate them. Each recreated coupon
				// gets a new ID; the undo summary flags the mapping loss.
				$ect_rows = [];
				foreach ( $ect_trashed as $cid ) {
					$cid_int = (int) $cid;
					$c = new \WC_Coupon( $cid_int );
					$de = $c->get_date_expires( 'edit' );
					$ect_rows[] = [
						'original_id'                 => $cid_int,
						'code'                        => $c->get_code( 'edit' ),
						'discount_type'               => $c->get_discount_type( 'edit' ),
						'amount'                      => $c->get_amount( 'edit' ),
						'description'                 => $c->get_description( 'edit' ),
						'usage_limit'                 => (int) $c->get_usage_limit( 'edit' ),
						'usage_limit_per_user'        => (int) $c->get_usage_limit_per_user( 'edit' ),
						'limit_usage_to_x_items'      => (int) $c->get_limit_usage_to_x_items( 'edit' ),
						'individual_use'              => (bool) $c->get_individual_use( 'edit' ),
						'free_shipping'               => (bool) $c->get_free_shipping( 'edit' ),
						'exclude_sale_items'          => (bool) $c->get_exclude_sale_items( 'edit' ),
						'minimum_amount'              => (string) $c->get_minimum_amount( 'edit' ),
						'maximum_amount'              => (string) $c->get_maximum_amount( 'edit' ),
						'date_expires'                => $de ? (int) $de->getTimestamp() : null,
						'product_ids'                 => array_values( array_map( 'intval', (array) $c->get_product_ids( 'edit' ) ) ),
						'excluded_product_ids'        => array_values( array_map( 'intval', (array) $c->get_excluded_product_ids( 'edit' ) ) ),
						'product_categories'          => array_values( array_map( 'intval', (array) $c->get_product_categories( 'edit' ) ) ),
						'excluded_product_categories' => array_values( array_map( 'intval', (array) $c->get_excluded_product_categories( 'edit' ) ) ),
						'email_restrictions'          => array_values( (array) $c->get_email_restrictions( 'edit' ) ),
					];
				}

				// Execute the bulk delete via WC_Coupon::delete so cache invalidation
				// fires per row (wc_get_coupon_id_by_code + related transients).
				$ect_deleted = 0;
				$ect_failed  = [];
				foreach ( $ect_trashed as $cid ) {
					$cid_int = (int) $cid;
					$cc = new \WC_Coupon( $cid_int );
					if ( $cc->get_id() ) {
						$cc->delete( true );
						$ect_deleted++;
					} else {
						$ect_failed[] = $cid_int;
					}
				}

				// Snapshot size cap — bulk deletes can easily exceed 1MB.
				$ect_undo_envelope = null;
				$ect_warnings      = [];
				$ect_reverse_json  = (string) wp_json_encode( $ect_rows );
				if ( strlen( gzcompress( $ect_reverse_json, 9 ) ) > 1024 * 1024 ) {
					$ect_warnings[] = sprintf( 'undo not available — snapshot of %d coupon(s) exceeds 1MB storage cap. SiteVault snapshot recommended for reversal.', count( $ect_rows ) );
				} else {
					$ect_undo_envelope = \Royal_MCP\MCP\Undo_Store::store([
						'op'      => 'wc_empty_coupon_trash',
						'summary' => sprintf( 'Recreate %d bulk-deleted coupon(s). Note: new coupon IDs will differ from the originals; existing references to old IDs will still be broken.', count( $ect_rows ) ),
						'target'  => [ 'deleted_count' => count( $ect_rows ) ],
						'pre_op_state' => [
							'rows' => $ect_rows,
						],
					]);
				}

				$ect_struct = [
					'deleted'         => (int) $ect_deleted,
					'failed_count'    => count( $ect_failed ),
					'undo_available'  => $ect_undo_envelope !== null,
				];
				if ( ! empty( $ect_failed ) ) {
					$ect_struct['failed_ids'] = $ect_failed;
				}
				if ( ! empty( $ect_warnings ) ) {
					$ect_struct['warnings'] = $ect_warnings;
				}
				return \Royal_MCP\MCP\Support\Envelope::success(
					sprintf( 'Permanently deleted %d coupon(s) from trash%s.',
						$ect_deleted,
						$ect_undo_envelope !== null ? ', undo available (recreates with new IDs)' : ' (no undo: snapshot too large)'
					),
					$ect_struct,
					$ect_undo_envelope
				);

			default:
				throw new \Exception( 'Unknown WooCommerce tool: ' . esc_html( $name ) );
		}
	}

	private static function format_product_summary( $product ) {
		return [
			'id'            => $product->get_id(),
			'name'          => $product->get_name(),
			'type'          => $product->get_type(),
			'status'        => $product->get_status(),
			'price'         => $product->get_price(),
			'regular_price' => $product->get_regular_price(),
			'sale_price'    => $product->get_sale_price(),
			'sku'           => $product->get_sku(),
			'stock_status'  => $product->get_stock_status(),
			'stock_quantity' => $product->get_stock_quantity(),
			'manage_stock'  => (bool) $product->get_manage_stock(),
			'url'           => get_permalink( $product->get_id() ),
		];
	}

	/** per_page for list tools: 1 to 100 whatever the caller sends. */
	private static function clamp_per_page( $value ) {
		return (int) max( 1, min( is_scalar( $value ) ? (float) $value : 1, 100 ) );
	}

	/** page for list tools: 1 to 1,000,000, compared as a float so huge values cannot wrap. */
	private static function clamp_page( $value ) {
		return (int) max( 1, min( is_scalar( $value ) ? (float) $value : 1, 1000000 ) );
	}

	/**
	 * Product ID list from include / exclude. Empty means no filter; any entry
	 * that is not a positive ID is refused, so a bad list never widens the query.
	 */
	private static function parse_id_list( $value, $arg ) {
		if ( null === $value || '' === $value || [] === $value ) {
			return [];
		}
		$ids = [];
		foreach ( (array) $value as $entry ) {
			if ( ! is_int( $entry ) && ! ( is_string( $entry ) && ctype_digit( $entry ) ) ) {
				throw new \Exception( $arg . ' must be a list of product IDs.' );
			}
			if ( (int) $entry < 1 ) {
				throw new \Exception( $arg . ' must be a list of product IDs.' );
			}
			$ids[] = (int) $entry;
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * An order date filter as a Unix timestamp, or null when not given. Accepts
	 * YYYY-MM-DD or an ISO 8601 date-time in the site timezone; a bare date in
	 * 'before' means the end of that day.
	 *
	 * @param array  $args Tool arguments.
	 * @param string $key  after | before.
	 * @return int|null
	 * @throws \Exception When the value is not a valid date.
	 */
	private static function order_date_arg( array $args, $key ) {
		if ( ! isset( $args[ $key ] ) || '' === $args[ $key ] ) {
			return null;
		}
		$raw = $args[ $key ];
		if ( ! is_string( $raw ) ) {
			throw new \Exception( $key . ' must be a date (YYYY-MM-DD) or an ISO 8601 date-time.' );
		}
		$raw = trim( $raw );
		$tz  = wp_timezone();
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) ) {
			if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				throw new \Exception( $key . ' is not a valid date.' );
			}
			$date = new \DateTimeImmutable( $raw . ( 'before' === $key ? ' 23:59:59' : ' 00:00:00' ), $tz );
			return $date->getTimestamp();
		}
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(:(\d{2}))?(\.\d+)?(Z|[+-]\d{2}:?\d{2})?$/', $raw, $m ) ) {
			throw new \Exception( $key . ' must be a date (YYYY-MM-DD) or an ISO 8601 date-time.' );
		}
		// DateTime rolls an impossible day (February 30) into the next month; refuse it instead.
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[4] > 23 || (int) $m[5] > 59 || ( isset( $m[7] ) && '' !== $m[7] && (int) $m[7] > 59 ) ) {
			throw new \Exception( $key . ' is not a valid date.' );
		}
		try {
			$date = new \DateTimeImmutable( $raw, $tz );
		} catch ( \Exception $e ) {
			throw new \Exception( $key . ' is not a valid date.' );
		}
		return $date->getTimestamp();
	}

	/** True for a 0-indexed sequential array (array_is_list arrived in WordPress 6.5). */
	private static function is_list( array $value ) {
		return [] === $value || array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Paged reply for a list tool, same keys as wc_get_orders. execute_tool()
	 * fills ignored_args.
	 */
	private static function paged_reply( $key, array $rows, $page, $per_page, $total ) {
		return [
			$key           => array_values( $rows ),
			'page'         => (int) $page,
			'per_page'     => (int) $per_page,
			'total'        => (int) $total,
			'total_count'  => (int) $total,
			'total_pages'  => (int) max( 1, (int) ceil( $total / max( 1, $per_page ) ) ),
			'ignored_args' => [],
		];
	}

	private static function format_product_detail( $product ) {
		return [
			'id'                 => $product->get_id(),
			'name'               => $product->get_name(),
			'type'               => $product->get_type(),
			'status'             => $product->get_status(),
			'catalog_visibility' => $product->get_catalog_visibility(),
			'description'        => $product->get_description(),
			'short_description'  => $product->get_short_description(),
			'price'              => $product->get_price(),
			'regular_price'      => $product->get_regular_price(),
			'sale_price'         => $product->get_sale_price(),
			'sku'                => $product->get_sku(),
			'stock_status'       => $product->get_stock_status(),
			'stock_quantity'     => $product->get_stock_quantity(),
			'weight'             => $product->get_weight(),
			'categories'         => wp_get_post_terms( $product->get_id(), 'product_cat', [ 'fields' => 'names' ] ),
			'tags'               => wp_get_post_terms( $product->get_id(), 'product_tag', [ 'fields' => 'names' ] ),
			'url'                => get_permalink( $product->get_id() ),
			'date_created'       => $product->get_date_created() ? $product->get_date_created()->format( 'Y-m-d H:i:s' ) : null,
			'date_created_iso'   => $product->get_date_created() ? gmdate( 'c', $product->get_date_created()->getTimestamp() ) : null,
		];
	}

	/**
	 * Serialize a WC product's attributes ([slug => WC_Product_Attribute])
	 * into a plain-array snapshot so the storage round-trip through the
	 * undo envelope preserves position/visible/variation/options exactly.
	 * WC_Product_Attribute objects don't survive standard PHP serialize
	 * through wp_options; extracting to plain arrays sidesteps that.
	 */
	private static function serialize_product_attributes( array $attrs ): array {
		$out = [];
		foreach ( $attrs as $slug => $attr ) {
			if ( ! ( $attr instanceof \WC_Product_Attribute ) ) continue;
			$out[] = [
				'id'        => $attr->get_id(),
				'name'      => $attr->get_name(),
				'position'  => $attr->get_position(),
				'visible'   => $attr->get_visible(),
				'variation' => $attr->get_variation(),
				'options'   => array_values( (array) $attr->get_options() ),
			];
		}
		return $out;
	}

	/**
	 * Public wrapper for the undo handler in MCP\Server so the deserialize
	 * helper can be reused without exposing the internal WC_Product_Attribute
	 * construction across namespaces.
	 */
	public static function deserialize_product_attributes_public( array $snapshot ): array {
		return self::deserialize_product_attributes( $snapshot );
	}

	/**
	 * Order meta WooCommerce itself writes during routine processing (emails sent,
	 * stock and sales recorded, coupon holds, cart hashes, editor locks). Left out of
	 * the order undo fingerprint so those saves do not count as a later edit.
	 */
	const ORDER_BOOKKEEPING_META = [
		'_new_order_email_sent', '_order_stock_reduced', '_recorded_sales', '_recorded_coupon_usage_counts',
		'_download_permissions_granted', '_coupon_held_keys', '_coupon_held_keys_for_users', '_cart_hash',
		'_shipping_hash', '_taxes_hash', '_fees_hash', '_coupons_hash', '_cogs_total_value', '_auto_fulfill_processed',
		'_debug_log_source_pending_deletion', '_edit_lock', '_edit_last', '_wp_trash_meta_status', '_wp_trash_meta_time',
	];

	/** IDs of every variation of a product except trashed ones. */
	public static function variation_child_ids( $product_id ) {
		$ids = get_posts( [
			'post_type'        => 'product_variation',
			'post_parent'      => (int) $product_id,
			'post_status'      => 'any',
			'numberposts'      => -1,
			'fields'           => 'ids',
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- the read must see every stored row, unchanged by other plugins' query filters
			'suppress_filters' => true,
		] );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * A hash of what a product, variation, coupon or order looks like now, or of a product's
	 * attribute set. A tool stores it with its undo token so the undo can tell whether the item
	 * was edited since. '' when the item cannot be read.
	 */
	public static function undo_fingerprint( $kind, $id ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return '';
		}
		switch ( $kind ) {
			case 'product':
			case 'variation':
				$post = get_post( $id );
				$item = ( $post && function_exists( 'wc_get_product' ) ) ? wc_get_product( $id ) : null;
				if ( ! $item ) {
					return '';
				}
				$attrs = 'variation' === $kind ? $item->get_attributes( 'edit' ) : self::serialize_product_attributes( $item->get_attributes( 'edit' ) );
				$parts = [
					$post->post_modified_gmt, $item->get_name( 'edit' ), $item->get_status( 'edit' ), $item->get_description( 'edit' ),
					$item->get_short_description( 'edit' ), $item->get_sku( 'edit' ), $item->get_regular_price( 'edit' ), $item->get_sale_price( 'edit' ),
					$item->get_manage_stock( 'edit' ), $item->get_stock_quantity( 'edit' ), $item->get_stock_status( 'edit' ), $item->get_category_ids( 'edit' ), $attrs,
				];
				break;
			case 'coupon':
				$post = get_post( $id );
				if ( ! $post || 'shop_coupon' !== $post->post_type || ! class_exists( '\WC_Coupon' ) ) {
					return '';
				}
				$coupon  = new \WC_Coupon( $id );
				$expires = $coupon->get_date_expires( 'edit' );
				$parts   = [
					$post->post_modified_gmt, $post->post_status, $coupon->get_code( 'edit' ), $coupon->get_amount( 'edit' ), $coupon->get_discount_type( 'edit' ),
					$coupon->get_description( 'edit' ), $coupon->get_usage_count( 'edit' ), $coupon->get_usage_limit( 'edit' ), $coupon->get_usage_limit_per_user( 'edit' ),
					$expires ? $expires->getTimestamp() : null, $coupon->get_individual_use( 'edit' ), $coupon->get_free_shipping( 'edit' ), $coupon->get_exclude_sale_items( 'edit' ),
					$coupon->get_minimum_amount( 'edit' ), $coupon->get_maximum_amount( 'edit' ), $coupon->get_product_ids( 'edit' ), $coupon->get_excluded_product_ids( 'edit' ),
					$coupon->get_email_restrictions( 'edit' ),
				];
				break;
			case 'order':
				$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
				if ( ! $order instanceof \WC_Order ) {
					return '';
				}
				// WooCommerce saves an order again for its own bookkeeping (emails sent,
				// stock reduced), so the save time is left out: only what a person or
				// tool changes counts (status, totals, items, customer, addresses).
				$lines = [];
				foreach ( $order->get_items( [ 'line_item', 'fee', 'shipping', 'coupon' ] ) as $line_id => $line ) {
					$lines[] = [ (int) $line_id, $line->get_name( 'edit' ), $line->get_quantity( 'edit' ), is_callable( [ $line, 'get_total' ] ) ? (string) $line->get_total( 'edit' ) : '' ];
				}
				$paid = $order->get_date_paid( 'edit' );
				$meta = [];
				foreach ( $order->get_meta_data() as $meta_row ) {
					$meta_key = (string) $meta_row->key;
					if ( ! in_array( $meta_key, self::ORDER_BOOKKEEPING_META, true ) && 0 !== strpos( $meta_key, '_wc_order_attribution_' ) ) {
						$meta[] = [ $meta_key, $meta_row->value ];
					}
				}
				usort( $meta, static function ( $a, $b ) { return strcmp( (string) wp_json_encode( $a ), (string) wp_json_encode( $b ) ); } );
				$parts = [
					$order->get_status( 'edit' ), $order->get_total( 'edit' ), $order->get_discount_total( 'edit' ), $order->get_shipping_total( 'edit' ),
					$order->get_total_tax( 'edit' ), $order->get_currency( 'edit' ), $order->get_customer_id( 'edit' ), $order->get_customer_note( 'edit' ),
					$order->get_payment_method( 'edit' ), $order->get_address( 'billing' ), $order->get_address( 'shipping' ), $lines,
					count( $order->get_refunds() ), (string) $order->get_total_refunded(), $order->get_transaction_id( 'edit' ),
					$paid ? $paid->getTimestamp() : null, $order->is_paid(), md5( (string) wp_json_encode( $meta ) ),
				];
				break;
			case 'attributes':
				$item = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
				if ( ! $item ) {
					return '';
				}
				$parts = self::serialize_product_attributes( $item->get_attributes( 'edit' ) );
				break;
			default:
				return '';
		}
		return md5( (string) wp_json_encode( $parts ) );
	}

	/**
	 * Sorted term IDs an attribute taxonomy holds, read from the database so it also works when
	 * the taxonomy is not registered in this request.
	 */
	public static function attribute_term_ids( $taxonomy ) {
		global $wpdb;
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", (string) $taxonomy ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a live read for the undo check
		sort( $ids );
		return $ids;
	}

	/**
	 * ID of a coupon that uses this code in any status but trash (WooCommerce's own lookup only
	 * sees published coupons). 0 when the code is free.
	 */
	public static function coupon_code_holder( $code, $except_id = 0 ) {
		global $wpdb;
		// WordPress stores a title with its ampersands encoded, so both spellings are looked for.
		$titles = array_values( array_unique( [ (string) $code, wp_kses_normalize_entities( (string) $code ) ] ) );
		$marks  = implode( ', ', array_fill( 0, count( $titles ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the placeholder list is built from the number of titles
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_coupon' AND post_title IN ( {$marks} ) AND post_status IN ( 'publish', 'draft', 'pending', 'private', 'future' ) AND ID <> %d ORDER BY ID DESC LIMIT 1", array_merge( $titles, [ (int) $except_id ] ) ) );
	}

	/**
	 * Current values of the given batch-update fields on a variation, in the shape the batch
	 * undo snapshot stores them.
	 */
	public static function variation_values( $variation, array $keys ) {
		$out = [];
		foreach ( $keys as $f ) {
			switch ( $f ) {
				case 'regular_price':   $out[ $f ] = (string) $variation->get_regular_price( 'edit' ); break;
				case 'sale_price':      $out[ $f ] = (string) $variation->get_sale_price( 'edit' ); break;
				case 'sku':             $out[ $f ] = (string) $variation->get_sku( 'edit' ); break;
				case 'status':          $out[ $f ] = (string) $variation->get_status( 'edit' ); break;
				case 'manage_stock':    $out[ $f ] = (bool)   $variation->get_manage_stock( 'edit' ); break;
				case 'stock_quantity':  $out[ $f ] = (int)    $variation->get_stock_quantity( 'edit' ); break;
				case 'stock_status':    $out[ $f ] = (string) $variation->get_stock_status( 'edit' ); break;
				case 'weight':          $out[ $f ] = (string) $variation->get_weight( 'edit' ); break;
				case 'length':          $out[ $f ] = (string) $variation->get_length( 'edit' ); break;
				case 'width':           $out[ $f ] = (string) $variation->get_width( 'edit' ); break;
				case 'height':          $out[ $f ] = (string) $variation->get_height( 'edit' ); break;
				case 'description':     $out[ $f ] = (string) $variation->get_description( 'edit' ); break;
				case 'image_id':        $out[ $f ] = (int)    $variation->get_image_id( 'edit' ); break;
				case 'attributes_json': $out[ $f ] = (string) wp_json_encode( $variation->get_attributes( 'edit' ) ); break;
			}
		}
		return $out;
	}

	/**
	 * Reverse of serialize_product_attributes — rebuild WC_Product_Attribute
	 * objects from a plain-array snapshot for restore on undo.
	 */
	private static function deserialize_product_attributes( array $snapshot ): array {
		$out = [];
		foreach ( $snapshot as $row ) {
			if ( ! is_array( $row ) ) continue;
			$attr = new \WC_Product_Attribute();
			$attr->set_id( (int) ( $row['id'] ?? 0 ) );
			$attr->set_name( (string) ( $row['name'] ?? '' ) );
			$attr->set_position( (int) ( $row['position'] ?? 0 ) );
			$attr->set_visible( (bool) ( $row['visible'] ?? true ) );
			$attr->set_variation( (bool) ( $row['variation'] ?? false ) );
			$options = isset( $row['options'] ) && is_array( $row['options'] ) ? $row['options'] : [];
			// Global attributes store term IDs (ints); custom store strings.
			// Preserve type by inspecting first element.
			if ( $attr->get_id() > 0 ) {
				$attr->set_options( array_map( 'intval', $options ) );
			} else {
				$attr->set_options( array_map( 'strval', $options ) );
			}
			$out[] = $attr;
		}
		return $out;
	}

	/**
	 * Parts of an order call that the saved order holds differently from what was sent, by path
	 * ("billing.company", "customer_note", "meta_data.0.value"). Values are left out, because most
	 * of them are contact details. Spaces around and between words do not count as a difference.
	 *
	 * @param \WC_Order $order The order as read back after the save.
	 * @param array     $args  Tool arguments.
	 * @param bool      $new   Whether the call created the order.
	 * @return string[] At most 20 paths.
	 */
	private static function order_fields_changed( $order, array $args, $new ) {
		$out  = [];
		$text = static function ( $value ) {
			return trim( (string) preg_replace( '/\s+/', ' ', is_scalar( $value ) ? (string) $value : '' ) );
		};
		$same = static function ( $sent, $stored ) use ( $text ) {
			return ( null === $sent || is_scalar( $sent ) ) && $text( $sent ) === $text( $stored );
		};
		foreach ( [ 'billing', 'shipping' ] as $kind ) {
			if ( empty( $args[ $kind ] ) ) {
				continue;
			}
			if ( ! is_array( $args[ $kind ] ) ) {
				$out[] = $kind;
				continue;
			}
			foreach ( $args[ $kind ] as $field => $sent ) {
				$getter = 'get_' . $kind . '_' . $field;
				$known  = array_key_exists( $field, self::sanitize_address_fields( [ $field => '' ] ) ) && is_callable( [ $order, $getter ] );
				if ( ! $known || ! $same( $sent, $order->$getter( 'edit' ) ) ) {
					$out[] = $kind . '.' . \Royal_MCP\MCP\Support\SafeText::trim_width( \Royal_MCP\MCP\Support\SafeText::field( (string) $field ), 60 );
				}
			}
		}
		if ( isset( $args['customer_note'] ) && ! $same( $args['customer_note'], $order->get_customer_note( 'edit' ) ) ) {
			$out[] = 'customer_note';
		}
		if ( $new ) {
			if ( ! empty( $args['status'] ) && ! $same( $args['status'], $order->get_status( 'edit' ) ) ) {
				$out[] = 'status';
			}
			if ( ! empty( $args['payment_method'] ) && ! $same( $args['payment_method'], $order->get_payment_method( 'edit' ) ) ) {
				$out[] = 'payment_method';
			}
			foreach ( [ 'shipping_lines' => [ 'shipping', [ 'method_id', 'method_title' ] ], 'fee_lines' => [ 'fee', [ 'name' ] ] ] as $arg => $line ) {
				$items = array_values( $order->get_items( $line[0] ) );
				foreach ( ( ! empty( $args[ $arg ] ) && is_array( $args[ $arg ] ) ) ? array_values( $args[ $arg ] ) : [] as $i => $sent ) {
					foreach ( $line[1] as $field ) {
						$getter = 'get_' . $field;
						if ( is_array( $sent ) && ! empty( $sent[ $field ] ) && ( ! isset( $items[ $i ] ) || ! $same( $sent[ $field ], $items[ $i ]->$getter( 'edit' ) ) ) ) {
							$out[] = $arg . '.' . $i . '.' . $field;
						}
					}
				}
			}
			foreach ( array_values( (array) ( $args['line_items'] ?? [] ) ) as $i => $sent ) {
				if ( is_array( $sent ) && isset( $sent['quantity'] ) && ( ! is_numeric( $sent['quantity'] ) || (float) max( 1, (int) $sent['quantity'] ) !== (float) $sent['quantity'] ) ) {
					$out[] = 'line_items.' . $i . '.quantity';
				}
			}
		}
		$metas = ( ! empty( $args['meta_data'] ) && is_array( $args['meta_data'] ) ) ? array_values( $args['meta_data'] ) : [];
		$last  = [];
		foreach ( $metas as $i => $meta ) {
			if ( is_array( $meta ) && isset( $meta['key'] ) ) {
				// A key sent twice holds the last value.
				$last[ sanitize_text_field( (string) $meta['key'] ) ] = $i;
			}
		}
		foreach ( $last as $key => $i ) {
			if ( ! $same( $metas[ $i ]['key'], $key ) ) {
				$out[] = 'meta_data.' . $i . '.key';
			}
			$sent   = $metas[ $i ]['value'] ?? '';
			$stored = $order->get_meta( (string) $key, true, 'edit' );
			if ( is_scalar( $sent ) ) {
				if ( ! is_scalar( $stored ) || (string) $sent !== (string) $stored ) {
					$out[] = 'meta_data.' . $i . '.value';
				}
			} else {
				$out = array_merge( $out, \Royal_MCP\MCP\Server::meta_changes( $sent, $stored, 'meta_data.' . $i . '.value' ) );
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 20 );
	}

	/** The reply fields and the sentence for order_fields_changed(). */
	private static function order_change_note( array $changed, array $struct, &$sentence ) {
		$sentence = '';
		if ( $changed ) {
			$sentence                        = ' Saved differently from what was sent: ' . implode( ', ', $changed ) . '.';
			$struct['changed_before_saving'] = $changed;
			$struct['warnings']              = array_merge( (array) ( $struct['warnings'] ?? [] ), [ 'Some fields were changed or left out before saving, usually because they hold HTML that is not allowed there, a value that is not valid, or a field orders do not have. See changed_before_saving, and compare the order with what you sent.' ] );
		}
		return $struct;
	}

	/**
	 * Sanitize an incoming address payload (billing or shipping) to the WC-expected shape.
	 * Only the address keys WC recognises are kept — arbitrary caller input is dropped.
	 */
	private static function sanitize_address_fields( array $address ): array {
		$allowed = [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' ];
		$out = [];
		foreach ( $allowed as $key ) {
			if ( isset( $address[ $key ] ) && is_scalar( $address[ $key ] ) ) {
				$val = (string) $address[ $key ];
				$out[ $key ] = ( $key === 'email' ) ? sanitize_email( $val ) : sanitize_text_field( $val );
			}
		}
		return $out;
	}

	/**
	 * Run an order status change with every WooCommerce email switched off
	 * (order emails and stock notifications), and switch them back on
	 * afterwards, also when it throws.
	 *
	 * @param callable $change Makes the status change.
	 * @return mixed What $change returns.
	 */
	public static function without_order_emails( callable $change ) {
		global $wp_filter;
		$off     = static function () {
			return false;
		};
		$filters = [];
		$mailer  = function_exists( 'WC' ) ? WC()->mailer() : null;
		if ( $mailer ) {
			foreach ( (array) $mailer->get_emails() as $email ) {
				if ( is_object( $email ) && ! empty( $email->id ) ) {
					$filters[] = 'woocommerce_email_enabled_' . $email->id;
				}
			}
		}
		foreach ( $filters as $filter ) {
			add_filter( $filter, $off, PHP_INT_MAX );
		}
		// WooCommerce's email dispatch (sent now or queued for later) and the stock
		// notifications that mail directly are detached wherever they are hooked.
		$callbacks = [ [ 'WC_Emails', 'send_transactional_email' ], [ 'WC_Emails', 'queue_transactional_email' ] ];
		if ( is_object( $mailer ) ) {
			foreach ( [ 'low_stock', 'no_stock', 'backorder' ] as $method ) {
				$callbacks[] = [ $mailer, $method ];
			}
		}
		$detached = [];
		foreach ( array_keys( (array) $wp_filter ) as $hook ) {
			foreach ( $callbacks as $callback ) {
				$priority = has_action( $hook, $callback );
				if ( false === $priority ) {
					continue;
				}
				$accepted = 1;
				foreach ( (array) ( $wp_filter[ $hook ]->callbacks[ $priority ] ?? [] ) as $entry ) {
					if ( isset( $entry['function'] ) && $entry['function'] === $callback ) {
						$accepted = (int) $entry['accepted_args'];
						break;
					}
				}
				remove_action( $hook, $callback, $priority );
				$detached[] = [ $hook, $callback, $priority, $accepted ];
			}
		}
		try {
			return $change();
		} finally {
			foreach ( $filters as $filter ) {
				remove_filter( $filter, $off, PHP_INT_MAX );
			}
			// Only what was detached above is put back, at its own priority and arity.
			foreach ( $detached as $d ) {
				add_action( $d[0], $d[1], $d[2], $d[3] );
			}
		}
	}

	/**
	 * Why an order's status must not be changed by these tools, or null.
	 * Subscriptions share the order classes but are not orders.
	 *
	 * @param \WC_Order $order Order.
	 * @return array|null Error envelope.
	 */
	private static function order_status_change_refusal( $order ) {
		if ( 'shop_order' !== $order->get_type() ) {
			return Envelope::error( 'not_a_shop_order', sprintf( 'Record %d is a %s, not an order; its status is not changed here.', $order->get_id(), $order->get_type() ), [ 'id' => $order->get_id(), 'type' => $order->get_type() ] );
		}
		if ( in_array( $order->get_status(), self::ORDER_STATUS_LOCKED, true ) ) {
			return Envelope::error( 'order_status_locked', sprintf( 'Order %d is %s; its status is not changed here.', $order->get_id(), $order->get_status() ), [ 'id' => $order->get_id(), 'status' => $order->get_status() ] );
		}
		return null;
	}

	/** Statuses that treat an order as paid: stock is reduced and the order is fulfilled. */
	const PAID_TARGET_STATUSES = [ 'processing', 'completed' ];

	/**
	 * Refuse moving an unpaid order (or creating one) straight into a paid status unless the
	 * caller passed allow_unpaid as the boolean true.
	 *
	 * @param \WC_Order|null $order      Order, or null for an order being created.
	 * @param string         $new_status Requested status.
	 * @param array          $args       Tool arguments.
	 * @return array|null Error envelope.
	 */
	public static function unpaid_order_refusal( $order, $new_status, array $args ) {
		if ( ! in_array( (string) $new_status, self::PAID_TARGET_STATUSES, true ) ) {
			return null;
		}
		if ( $order instanceof \WC_Order && ( $order->is_paid() || $order->get_date_paid( 'edit' ) ) ) {
			return null;
		}
		if ( array_key_exists( 'allow_unpaid', $args ) && true === $args['allow_unpaid'] ) {
			return null;
		}
		$which = $order instanceof \WC_Order ? sprintf( 'Order %d has not been paid', (int) $order->get_id() ) : 'A new order has not been paid';
		return Envelope::error( 'order_unpaid', sprintf( '%s. Setting it to %s treats it as paid: stock is reduced and it is fulfilled. Pass allow_unpaid: true only when payment was taken another way. Nothing was changed.', $which, $new_status ), [ 'status' => (string) $new_status, 'field' => 'allow_unpaid' ] );
	}

	/**
	 * Refuse a product price of 0, or a cut of more than 90% from the current regular price,
	 * unless the caller passed allow_large_drop as the boolean true.
	 *
	 * @param \WC_Product $product Product.
	 * @param array       $args    Tool arguments.
	 * @return array|null Error envelope.
	 */
	public static function large_price_drop_refusal( $product, array $args ) {
		if ( array_key_exists( 'allow_large_drop', $args ) && true === $args['allow_large_drop'] ) {
			return null;
		}
		$old_regular = (float) $product->get_regular_price( 'edit' );
		$new_regular = isset( $args['regular_price'] ) ? self::clean_price( $args['regular_price'] ) : null;
		$base        = ( null !== $new_regular && '' !== $new_regular ) ? (float) $new_regular : $old_regular;
		$checks      = [];
		if ( null !== $new_regular && '' !== $new_regular ) {
			$checks['regular_price'] = [ (float) $new_regular, $old_regular ];
		}
		$new_sale = isset( $args['sale_price'] ) ? self::clean_price( $args['sale_price'] ) : null;
		if ( null !== $new_sale && '' !== $new_sale ) {
			$checks['sale_price'] = [ (float) $new_sale, $base ];
		}
		foreach ( $checks as $field => $pair ) {
			list( $new, $ref ) = $pair;
			if ( $new <= 0 || ( $ref > 0 && $new < $ref * 0.1 ) ) {
				return Envelope::error( 'large_price_drop', sprintf( '%s %s is %s the regular price (%s). Pass allow_large_drop: true only when the user confirmed this price. Nothing was changed.', $field, wc_format_decimal( $new ), $new <= 0 ? 'zero, far below' : 'more than 90% below', wc_format_decimal( $ref ) ), [ 'field' => $field, 'price' => (string) wc_format_decimal( $new ), 'regular_price' => (string) wc_format_decimal( $ref ) ] );
			}
		}
		return null;
	}

	/** Seconds a coupon confirm token stays valid. */
	const COUPON_CONFIRM_TTL = 600;

	/**
	 * Why a coupon's settings carry a high liability: at least 90% off, a fixed discount of 500
	 * or more, free shipping, or 50% or more off with unlimited or 1,000+ uses. Empty when none.
	 *
	 * @return string[]
	 */
	public static function coupon_liability( $type, $amount, $free_shipping, $usage_limit ) {
		$amount  = (float) $amount;
		$limit   = (int) $usage_limit;
		$reasons = [];
		if ( 'percent' === $type && $amount >= 90 ) {
			$reasons[] = 'at least 90% off';
		}
		if ( in_array( $type, [ 'fixed_cart', 'fixed_product' ], true ) && $amount >= 500 ) {
			$reasons[] = 'a fixed discount of 500 or more';
		}
		if ( $free_shipping ) {
			$reasons[] = 'free shipping';
		}
		if ( 'percent' === $type && $amount >= 50 && ( $limit <= 0 || $limit >= 1000 ) ) {
			$reasons[] = '50% or more off with ' . ( $limit <= 0 ? 'unlimited uses' : 'at least 1,000 uses' );
		}
		return $reasons;
	}

	/** Arguments in one canonical order, without the token itself. */
	private static function confirm_canonical( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		unset( $value['confirm_token'] );
		if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}
		return array_map( [ __CLASS__, 'confirm_canonical' ], $value );
	}

	/** The confirm token for these exact arguments, this tool and this user. */
	public static function coupon_confirm_token( $tool, array $args ) {
		return hash_hmac( 'sha256', (string) $tool . '|' . (int) get_current_user_id() . '|' . wp_json_encode( self::confirm_canonical( $args ) ), wp_salt( 'auth' ) );
	}

	/**
	 * A high-liability coupon write needs a round trip: the first call returns a token for the
	 * exact arguments and changes nothing; the same arguments with that token, within the time
	 * limit and once, go ahead.
	 *
	 * @return array|null Error envelope, or null to go ahead.
	 */
	private static function coupon_confirm_gate( $tool, array $args, array $reasons ) {
		if ( ! $reasons ) {
			return null;
		}
		$want = self::coupon_confirm_token( $tool, $args );
		$key  = 'royal_mcp_wc_confirm_' . md5( $want );
		$sent = isset( $args['confirm_token'] ) && is_string( $args['confirm_token'] ) ? $args['confirm_token'] : '';
		if ( '' !== $sent && hash_equals( $want, $sent ) && false !== \Royal_MCP\MCP\Support\Durable::take( $key ) ) {
			return null;
		}
		\Royal_MCP\MCP\Support\Durable::set( $key, 1, self::COUPON_CONFIRM_TTL );
		return Envelope::error(
			'confirm_required',
			sprintf( 'This coupon carries a high liability (%s). Show the user exactly what it does, then call again with the same arguments plus confirm_token within %d minutes. Nothing was changed.', implode( '; ', $reasons ), (int) ( self::COUPON_CONFIRM_TTL / 60 ) ),
			[ 'confirm_token' => $want, 'reasons' => $reasons, 'expires_in' => self::COUPON_CONFIRM_TTL ]
		);
	}

	/**
	 * Return the order's current billing or shipping address as an associative array —
	 * used by wc_update_order to merge partial address updates with existing values.
	 */
	private static function current_address( \WC_Order $order, string $type ): array {
		$getter_prefix = 'get_' . $type . '_';
		return [
			'first_name' => $order->{$getter_prefix . 'first_name'}(),
			'last_name'  => $order->{$getter_prefix . 'last_name'}(),
			'company'    => $order->{$getter_prefix . 'company'}(),
			'address_1'  => $order->{$getter_prefix . 'address_1'}(),
			'address_2'  => $order->{$getter_prefix . 'address_2'}(),
			'city'       => $order->{$getter_prefix . 'city'}(),
			'state'      => $order->{$getter_prefix . 'state'}(),
			'postcode'   => $order->{$getter_prefix . 'postcode'}(),
			'country'    => $order->{$getter_prefix . 'country'}(),
			'email'      => ( $type === 'billing' ) ? $order->get_billing_email() : '',
			'phone'      => ( $type === 'billing' ) ? $order->get_billing_phone() : '',
		];
	}

	/**
	 * Lets a site add fields to the rows the order and customer read tools return.
	 * Runs after the tool's capability check, so it only shapes rows the caller
	 * may already see. A filter that returns anything but an array leaves the row
	 * as built.
	 *
	 * Filters:
	 *   royal_mcp_wc_order_fields    ( array $fields, WC_Order $order, string 'summary'|'detail' )
	 *   royal_mcp_wc_customer_fields ( array $fields, WP_User $user, WC_Customer $customer )
	 *
	 * @param string $hook       Filter name.
	 * @param array  $fields     Row as built by the tool.
	 * @param mixed  ...$context Extra filter arguments.
	 * @return array
	 */
	private static function with_field_filter( $hook, array $fields, ...$context ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- callers pass only the royal_mcp_wc_* filter names listed above
		$filtered = apply_filters( $hook, $fields, ...$context );
		return is_array( $filtered ) ? $filtered : $fields;
	}

	private static function format_order_summary( $order ) {
		return [
			'id'         => $order->get_id(),
			'status'     => $order->get_status(),
			'total'      => $order->get_total(),
			'currency'   => $order->get_currency(),
			'items'      => $order->get_item_count(),
			'customer'   => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
			'date'       => $order->get_date_created() ? $order->get_date_created()->format( 'Y-m-d H:i:s' ) : null,
		];
	}

	/**
	 * Build a one-line human summary for the wc_get_order envelope.
	 * Consumes the flat array from format_order_detail() so both stay in sync.
	 */
	private static function summarize_order( array $d ) : string {
		$item_count  = is_array( $d['items'] ?? null ) ? count( $d['items'] ) : 0;
		$fee_count   = is_array( $d['fee_lines'] ?? null ) ? count( $d['fee_lines'] ) : 0;
		$ship_count  = is_array( $d['shipping_lines'] ?? null ) ? count( $d['shipping_lines'] ) : 0;
		$parts       = [ sprintf( '%d item%s', $item_count, $item_count === 1 ? '' : 's' ) ];
		if ( $fee_count > 0 ) {
			$parts[] = sprintf( '%d fee%s', $fee_count, $fee_count === 1 ? '' : 's' );
		}
		if ( $ship_count > 0 ) {
			$parts[] = sprintf( '%d shipping', $ship_count );
		}
		$pay = $d['payment_method_title'] !== '' ? $d['payment_method_title'] : ( $d['payment_method'] ?: 'no payment method' );
		return sprintf(
			'Order #%d: %s, %s %s (%s), payment: %s%s',
			(int) $d['id'],
			(string) $d['status'],
			(string) $d['total'],
			(string) $d['currency'],
			implode( ' + ', $parts ),
			$pay,
			! empty( $d['date_paid'] ) ? sprintf( ', paid %s', $d['date_paid'] ) : ''
		);
	}

	private static function format_order_detail( $order ) {
		$items = [];
		foreach ( $order->get_items() as $item ) {
			$items[] = [
				'name'     => $item->get_name(),
				'quantity' => $item->get_quantity(),
				'total'    => $item->get_total(),
				'sku'      => $item->get_product() ? $item->get_product()->get_sku() : '',
			];
		}
		// Fees and shipping are separate WC item types — get_items() defaults
		// to 'line_item' (products only) and never enumerates them. Without
		// this a fee's existence is only provable via total − subtotal delta,
		// and shipping method is invisible to LLM clients doing verification.
		$fee_lines = [];
		foreach ( $order->get_items( 'fee' ) as $fee ) {
			$fee_lines[] = [
				'name'  => $fee->get_name(),
				'total' => $fee->get_total(),
			];
		}
		$shipping_lines = [];
		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			$shipping_lines[] = [
				'method_title' => $ship->get_method_title(),
				'method_id'    => $ship->get_method_id(),
				'total'        => $ship->get_total(),
			];
		}
		return [
			'id'                   => $order->get_id(),
			'status'               => $order->get_status(),
			'total'                => $order->get_total(),
			'subtotal'             => $order->get_subtotal(),
			'tax'                  => $order->get_total_tax(),
			'shipping'             => $order->get_shipping_total(),
			'currency'             => $order->get_currency(),
			// payment_method now holds the raw gateway ID (bacs, cheque, stripe,
			// ...) — matches WC's own REST API shape and lets clients verify a
			// write regardless of whether that gateway is enabled on the site.
			// get_payment_method_title() returns empty when the gateway is
			// not registered, which made read-after-write unreliable on
			// demo/staging installs where BACS/COD aren't enabled.
			'payment_method'       => $order->get_payment_method(),
			'payment_method_title' => $order->get_payment_method_title(),
			'customer_name'        => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
			'billing_city'         => $order->get_billing_city(),
			'billing_country'      => $order->get_billing_country(),
			'items'                => $items,
			'fee_lines'            => $fee_lines,
			'shipping_lines'       => $shipping_lines,
			'date_created'         => $order->get_date_created() ? $order->get_date_created()->format( 'Y-m-d H:i:s' ) : null,
			'date_paid'            => $order->get_date_paid() ? $order->get_date_paid()->format( 'Y-m-d H:i:s' ) : null,
		];
	}

	private static function get_store_stats( $period ) {
		$periods = [
			'today' => '-1 day',
			'week'  => '-7 days',
			'month' => '-30 days',
			'year'  => '-365 days',
		];
		$after = gmdate( 'Y-m-d', strtotime( $periods[ $period ] ?? $periods['month'] ) );

		// Orders are read in batches, so a large store does not hold every order in memory at once.
		$revenue     = 0;
		$order_count = 0;
		$batch       = 500;
		$max_batches = 400;
		$partial     = false;
		$started     = microtime( true );
		$time_limit  = (int) apply_filters( 'royal_mcp_store_stats_seconds', 20 );
		global $wpdb;
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		for ( $page = 1; ; $page++ ) {
			if ( $page > $max_batches || ( microtime( true ) - $started ) > $time_limit ) {
				$partial = true;
				break;
			}
			// Ids only; the totals come from one query per batch, not from loading each order.
			$ids = array_map( 'intval', (array) wc_get_orders( [
				'limit'      => $batch,
				'page'       => $page,
				'orderby'    => 'ID',
				'order'      => 'ASC',
				'status'     => [ 'completed', 'processing' ],
				'type'       => 'shop_order',
				'date_after' => $after,
				'return'     => 'ids',
			] ) );
			if ( $ids ) {
				$in = implode( ',', $ids );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integer ids only
				$totals = $hpos ? $wpdb->get_col( "SELECT total_amount FROM {$wpdb->prefix}wc_orders WHERE id IN ({$in})" ) : $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_order_total' AND post_id IN ({$in})" );
				foreach ( (array) $totals as $total ) {
					$revenue += (float) $total;
				}
				$order_count += count( $ids );
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			if ( count( $ids ) < $batch ) {
				break;
			}
		}

		$product_count = wp_count_posts( 'product' );

		return [
			'period'         => $period,
			'revenue'        => round( $revenue, 2 ),
			'order_count'    => $order_count,
			'average_order'  => $order_count > 0 ? round( $revenue / $order_count, 2 ) : 0,
			'total_products' => (int) $product_count->publish,
			'currency'       => get_woocommerce_currency(),
		] + ( $partial ? [ 'partial' => true, 'note' => sprintf( 'Only the first %d orders of the period were added up, to stay within the time limit.', $order_count ) ] : [] );
	}

	private static function format_variation( $variation ) {
		$attributes = [];
		foreach ( $variation->get_attributes() as $name => $value ) {
			$attributes[] = [ 'name' => $name, 'option' => $value ];
		}
		return [
			'id'             => $variation->get_id(),
			'parent_id'      => $variation->get_parent_id(),
			'status'         => $variation->get_status(),
			'sku'            => $variation->get_sku(),
			'price'          => $variation->get_price(),
			'regular_price'  => $variation->get_regular_price(),
			'sale_price'     => $variation->get_sale_price(),
			'stock_status'   => $variation->get_stock_status(),
			'stock_quantity' => $variation->get_stock_quantity(),
			'manage_stock'   => $variation->get_manage_stock(),
			'weight'         => $variation->get_weight(),
			'dimensions'     => [
				'length' => $variation->get_length(),
				'width'  => $variation->get_width(),
				'height' => $variation->get_height(),
			],
			'description'    => $variation->get_description(),
			'image_id'       => $variation->get_image_id(),
			'attributes'     => $attributes,
			'date_created'   => $variation->get_date_created() ? $variation->get_date_created()->format( 'Y-m-d H:i:s' ) : null,
			'date_modified'  => $variation->get_date_modified() ? $variation->get_date_modified()->format( 'Y-m-d H:i:s' ) : null,
		];
	}

	/**
	 * A price as WooCommerce stores it, or null when the value is not a
	 * price. Numbers and dot-decimal strings only, so "100,00" is never read
	 * as 10000 and "abc" never clears a price; '' clears it.
	 */
	private static function clean_price( $raw ) {
		if ( null === $raw || '' === $raw ) {
			return '';
		}
		if ( is_int( $raw ) || ( is_float( $raw ) && is_finite( $raw ) ) ) {
			$num = (float) $raw;
		} elseif ( is_string( $raw ) && preg_match( '/^\d{1,10}(\.\d{1,6})?$/', trim( $raw ) ) ) {
			$num = (float) trim( $raw );
		} else {
			return null;
		}
		return $num < 0 ? null : (string) wc_format_decimal( $num );
	}

	/** A stock quantity (whole number, 0 or more), or null. */
	private static function clean_stock( $raw ) {
		if ( is_int( $raw ) ) {
			return $raw >= 0 ? $raw : null;
		}
		if ( is_float( $raw ) && is_finite( $raw ) && $raw >= 0 && floor( $raw ) === $raw ) {
			return (int) $raw;
		}
		if ( is_string( $raw ) && preg_match( '/^\d{1,10}$/', trim( $raw ) ) ) {
			return (int) trim( $raw );
		}
		return null;
	}

	/**
	 * Why the prices / stock in $args can't be written, or ''. $regular_now
	 * and $sale_now are the stored values, for the sale-above-regular check
	 * when only one side changes.
	 */
	private static function price_fields_error( array $args, $regular_now = '', $sale_now = '' ) {
		foreach ( [ 'regular_price', 'sale_price' ] as $f ) {
			if ( isset( $args[ $f ] ) && null === self::clean_price( $args[ $f ] ) ) {
				return sprintf( '%s must be a number, 0 or more, with a dot for decimals (for example 19.99).', $f );
			}
		}
		if ( isset( $args['stock_quantity'] ) && null === self::clean_stock( $args['stock_quantity'] ) ) {
			return 'stock_quantity must be a whole number, 0 or more.';
		}
		$regular = isset( $args['regular_price'] ) ? self::clean_price( $args['regular_price'] ) : (string) $regular_now;
		$sale    = isset( $args['sale_price'] ) ? self::clean_price( $args['sale_price'] ) : (string) $sale_now;
		if ( '' !== $regular && '' !== $sale && (float) $sale > (float) $regular ) {
			return sprintf( 'sale_price (%s) is higher than regular_price (%s).', $sale, $regular );
		}
		return '';
	}

	/**
	 * A stock quantity without manage_stock means "manage stock": WooCommerce drops the
	 * quantity of a variation that does not manage its own stock.
	 */
	private static function with_stock_managed( array $fields ) {
		if ( isset( $fields['manage_stock'] ) && null !== self::bool_arg( $fields['manage_stock'] ) ) {
			$fields['manage_stock'] = self::bool_arg( $fields['manage_stock'] );
		}
		if ( isset( $fields['stock_quantity'] ) && null !== self::clean_stock( $fields['stock_quantity'] ) && ! isset( $fields['manage_stock'] ) ) {
			$fields['manage_stock'] = true;
		}
		return $fields;
	}

	/** True or false for a yes/no argument in any common spelling; null for anything else. */
	private static function bool_arg( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) && ( 0 === $value || 1 === $value ) ) {
			return 1 === $value;
		}
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			return filter_var( trim( $value ), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		}
		return null;
	}

	/** Why a variation's stock fields cannot be applied, or '' when they can. */
	private static function stock_fields_error( array $fields ) {
		if ( ! isset( $fields['manage_stock'] ) ) {
			return '';
		}
		$manage = self::bool_arg( $fields['manage_stock'] );
		if ( null === $manage ) {
			return 'manage_stock must be true or false. A variation that should follow its parent product gets manage_stock false.';
		}
		if ( false === $manage && isset( $fields['stock_quantity'] ) ) {
			return 'stock_quantity cannot be set with manage_stock false: a variation keeps a quantity only while it manages its own stock.';
		}
		return '';
	}

	private static function apply_variation_fields( \WC_Product_Variation $variation, array $args ) {
		$args = self::with_stock_managed( $args );
		if ( isset( $args['attributes'] ) ) {
			$variation->set_attributes( self::parse_variation_attributes( $args['attributes'] ) );
		}
		if ( isset( $args['regular_price'] ) && null !== self::clean_price( $args['regular_price'] ) ) {
			$variation->set_regular_price( self::clean_price( $args['regular_price'] ) );
		}
		if ( isset( $args['sale_price'] ) && null !== self::clean_price( $args['sale_price'] ) ) {
			$variation->set_sale_price( self::clean_price( $args['sale_price'] ) );
		}
		if ( isset( $args['sku'] ) ) {
			$variation->set_sku( sanitize_text_field( $args['sku'] ) );
		}
		if ( isset( $args['status'] ) ) {
			$variation->set_status( in_array( $args['status'], [ 'publish', 'private' ], true ) ? $args['status'] : 'publish' );
		}
		if ( isset( $args['manage_stock'] ) ) {
			$variation->set_manage_stock( (bool) $args['manage_stock'] );
		}
		if ( isset( $args['stock_quantity'] ) && null !== self::clean_stock( $args['stock_quantity'] ) ) {
			$variation->set_stock_quantity( self::clean_stock( $args['stock_quantity'] ) );
		}
		if ( isset( $args['stock_status'] ) ) {
			$variation->set_stock_status( sanitize_text_field( $args['stock_status'] ) );
		}
		if ( isset( $args['weight'] ) ) {
			$variation->set_weight( sanitize_text_field( $args['weight'] ) );
		}
		if ( isset( $args['dimensions'] ) ) {
			if ( isset( $args['dimensions']['length'] ) ) {
				$variation->set_length( sanitize_text_field( $args['dimensions']['length'] ) );
			}
			if ( isset( $args['dimensions']['width'] ) ) {
				$variation->set_width( sanitize_text_field( $args['dimensions']['width'] ) );
			}
			if ( isset( $args['dimensions']['height'] ) ) {
				$variation->set_height( sanitize_text_field( $args['dimensions']['height'] ) );
			}
		}
		if ( isset( $args['description'] ) ) {
			$variation->set_description( \Royal_MCP\MCP\Support\SafeText::rich_html( $args['description'] ) );
		}
		if ( isset( $args['image_id'] ) ) {
			$variation->set_image_id( intval( $args['image_id'] ) );
		}
	}

	private static function parse_variation_attributes( array $attributes ) {
		$parsed = [];
		foreach ( $attributes as $attr ) {
			if ( empty( $attr['name'] ) || ! isset( $attr['option'] ) ) {
				continue;
			}
			// sanitize_title converts "Color" -> "color", "pa_Color" -> "pa_color"
			$parsed[ sanitize_title( $attr['name'] ) ] = sanitize_text_field( $attr['option'] );
		}
		return $parsed;
	}

	private static function format_coupon_summary( $coupon ) {
		return [
			'id'            => $coupon->get_id(),
			'code'          => $coupon->get_code(),
			'discount_type' => $coupon->get_discount_type(),
			'amount'        => $coupon->get_amount(),
			'usage_count'   => $coupon->get_usage_count(),
			'usage_limit'   => $coupon->get_usage_limit(),
			'date_expires'  => $coupon->get_date_expires() ? $coupon->get_date_expires()->format( 'Y-m-d' ) : null,
		];
	}

	private static function format_coupon_detail( $coupon ) {
		return [
			'id'                          => $coupon->get_id(),
			'code'                        => $coupon->get_code(),
			'description'                 => $coupon->get_description(),
			'discount_type'               => $coupon->get_discount_type(),
			'amount'                      => $coupon->get_amount(),
			'individual_use'              => $coupon->get_individual_use(),
			'product_ids'                 => $coupon->get_product_ids(),
			'excluded_product_ids'        => $coupon->get_excluded_product_ids(),
			'usage_limit'                 => $coupon->get_usage_limit(),
			'usage_limit_per_user'        => $coupon->get_usage_limit_per_user(),
			'limit_usage_to_x_items'      => $coupon->get_limit_usage_to_x_items(),
			'usage_count'                 => $coupon->get_usage_count(),
			'free_shipping'               => $coupon->get_free_shipping(),
			'product_categories'          => $coupon->get_product_categories(),
			'excluded_product_categories' => $coupon->get_excluded_product_categories(),
			'exclude_sale_items'          => $coupon->get_exclude_sale_items(),
			'minimum_amount'              => $coupon->get_minimum_amount(),
			'maximum_amount'              => $coupon->get_maximum_amount(),
			'email_restrictions'          => $coupon->get_email_restrictions(),
			'_subscription_length'        => (int) get_post_meta( $coupon->get_id(), '_subscription_length', true ),
			'date_expires'                => $coupon->get_date_expires() ? $coupon->get_date_expires()->format( 'Y-m-d H:i:s' ) : null,
			'date_expires_iso'            => $coupon->get_date_expires() ? gmdate( 'c', $coupon->get_date_expires()->getTimestamp() ) : null,
			'date_created'                => $coupon->get_date_created() ? $coupon->get_date_created()->format( 'Y-m-d H:i:s' ) : null,
			'date_created_iso'            => $coupon->get_date_created() ? gmdate( 'c', $coupon->get_date_created()->getTimestamp() ) : null,
			'date_modified'               => $coupon->get_date_modified() ? $coupon->get_date_modified()->format( 'Y-m-d H:i:s' ) : null,
			'date_modified_iso'           => $coupon->get_date_modified() ? gmdate( 'c', $coupon->get_date_modified()->getTimestamp() ) : null,
		];
	}

	private static function apply_coupon_fields( $coupon, $args ) {
		$allowed_types = [ 'percent', 'fixed_cart', 'fixed_product' ];
		if ( isset( $args['discount_type'] ) && in_array( $args['discount_type'], $allowed_types, true ) ) {
			$coupon->set_discount_type( $args['discount_type'] );
		}
		if ( isset( $args['amount'] ) ) {
			$coupon->set_amount( sanitize_text_field( $args['amount'] ) );
		}
		if ( isset( $args['description'] ) ) {
			// WC admin allows HTML in coupon descriptions; some themes render
			// them on cart/checkout with formatting preserved. Matches admin behavior.
			$coupon->set_description( wp_kses_post( $args['description'] ) );
		}
		if ( isset( $args['date_expires'] ) ) {
			$raw = sanitize_text_field( $args['date_expires'] );
			if ( '' === $raw ) {
				$coupon->set_date_expires( null ); // null clears the expiry date in WC 3.x+
			} else {
				$timestamp = strtotime( $raw );
				if ( false === $timestamp ) {
					throw new \Exception( 'Invalid date_expires format' );
				}
				$coupon->set_date_expires( $timestamp );
			}
		}
		if ( isset( $args['usage_limit'] ) ) {
			$coupon->set_usage_limit( intval( $args['usage_limit'] ) );
		}
		if ( isset( $args['usage_limit_per_user'] ) ) {
			$coupon->set_usage_limit_per_user( intval( $args['usage_limit_per_user'] ) );
		}
		if ( isset( $args['limit_usage_to_x_items'] ) ) {
			$coupon->set_limit_usage_to_x_items( intval( $args['limit_usage_to_x_items'] ) );
		}
		if ( isset( $args['individual_use'] ) ) {
			$coupon->set_individual_use( (bool) $args['individual_use'] );
		}
		if ( isset( $args['free_shipping'] ) ) {
			$coupon->set_free_shipping( (bool) $args['free_shipping'] );
		}
		if ( isset( $args['exclude_sale_items'] ) ) {
			$coupon->set_exclude_sale_items( (bool) $args['exclude_sale_items'] );
		}
		if ( isset( $args['minimum_amount'] ) ) {
			$coupon->set_minimum_amount( sanitize_text_field( $args['minimum_amount'] ) );
		}
		if ( isset( $args['maximum_amount'] ) ) {
			$coupon->set_maximum_amount( sanitize_text_field( $args['maximum_amount'] ) );
		}
		if ( isset( $args['product_ids'] ) && is_array( $args['product_ids'] ) ) {
			$coupon->set_product_ids( array_values( array_filter( array_map( 'intval', $args['product_ids'] ), function( $v ) { return $v > 0; } ) ) );
		}
		if ( isset( $args['excluded_product_ids'] ) && is_array( $args['excluded_product_ids'] ) ) {
			$coupon->set_excluded_product_ids( array_values( array_filter( array_map( 'intval', $args['excluded_product_ids'] ), function( $v ) { return $v > 0; } ) ) );
		}
		if ( isset( $args['product_categories'] ) && is_array( $args['product_categories'] ) ) {
			$coupon->set_product_categories( array_values( array_filter( array_map( 'intval', $args['product_categories'] ), function( $v ) { return $v > 0; } ) ) );
		}
		if ( isset( $args['excluded_product_categories'] ) && is_array( $args['excluded_product_categories'] ) ) {
			$coupon->set_excluded_product_categories( array_values( array_filter( array_map( 'intval', $args['excluded_product_categories'] ), function( $v ) { return $v > 0; } ) ) );
		}
		if ( isset( $args['email_restrictions'] ) && is_array( $args['email_restrictions'] ) ) {
			$emails = array_values( array_filter( array_map( 'sanitize_email', $args['email_restrictions'] ), 'is_email' ) );
			$coupon->set_email_restrictions( $emails );
		}
	}

}
