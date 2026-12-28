<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Server;
use Royal_MCP\MCP\Undo_Store;
use Royal_MCP\MCP\Support\Envelope;
use Royal_MCP\MCP\Support\Post_Access;
use Royal_MCP\MCP\Support\SafeText;
use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * The Events Calendar: read events, venues and organizers, create events and
 * change them.
 *
 * Writes go through the plugin's own event repository, so local times, UTC
 * times, duration and its own tables stay in step. The repository leaves out
 * a date it does not accept without saying so, so every write sends the whole
 * set of dates and reads the event back.
 *
 * Recurring events can be read; changing one is refused, because a change
 * applies to a series and is made in the event editor.
 */
class EventsCalendar {

	const EVENT     = 'tribe_events';
	const VENUE     = 'tribe_venue';
	const ORGANIZER = 'tribe_organizer';
	const CATEGORY  = 'tribe_events_cat';

	/** Statuses a tool may set. */
	const STATUSES = [ 'draft', 'pending', 'publish', 'private' ];

	/** State fields that are text columns of the post. */
	const POST_FIELDS = [ 'post_title', 'post_content', 'post_excerpt', 'post_status' ];

	/** State fields saved together. */
	const DATE_FIELDS = [ 'start', 'end', 'start_utc', 'end_utc', 'timezone', 'timezone_abbr', 'all_day' ];

	/** Everything The Events Calendar stores about when an event is, apart from the all-day mark. */
	const DATE_META = [ '_EventStartDate', '_EventEndDate', '_EventStartDateUTC', '_EventEndDateUTC', '_EventDuration', '_EventTimezone', '_EventTimezoneAbbr' ];

	const MAP_META = [ 'show_map' => '_EventShowMap', 'show_map_link' => '_EventShowMapLink' ];

	const MAX_ORGANIZERS = 20;

	public static function is_available() {
		return class_exists( '\Tribe__Events__Main' ) && function_exists( 'tribe_events' )
			&& function_exists( 'tribe_beginning_of_day' ) && function_exists( 'tribe_end_of_day' )
			&& class_exists( '\Tribe__Timezones' ) && post_type_exists( self::EVENT );
	}

	/** The capability a post type of the plugin uses, or one only administrators have while it is unknown. */
	public static function cap( $type, $cap ) {
		$object = get_post_type_object( $type );
		return $object && isset( $object->cap->$cap ) ? (string) $object->cap->$cap : 'manage_options';
	}

	public static function get_tools() {
		$paging = [
			'search'   => [ 'type' => 'string', 'description' => 'Only items whose name or text contains this.' ],
			'page'     => [ 'type' => 'integer', 'description' => 'Page number, 1-indexed (default 1).' ],
			'per_page' => [ 'type' => 'integer', 'description' => 'Items per page (default 20, max 100).' ],
		];
		$fields = [
			'title'           => [ 'type' => 'string', 'description' => 'Event name.' ],
			'description'     => [ 'type' => 'string', 'description' => 'Event text (HTML or blocks), filtered like post content.' ],
			'excerpt'         => [ 'type' => 'string', 'description' => 'Short summary.' ],
			'start'           => [ 'type' => 'string', 'description' => 'Start in the event\'s own time zone, e.g. "2027-03-14 19:30". A value with an offset (2027-03-14T19:30:00+01:00) is converted. All-day events take a date only.' ],
			'end'             => [ 'type' => 'string', 'description' => 'End, same format as start.' ],
			'timezone'        => [ 'type' => 'string', 'description' => 'Time zone of start and end, e.g. Europe/Paris or UTC+2.' ],
			'all_day'         => [ 'type' => 'boolean', 'description' => 'The event lasts whole days.' ],
			'venue_id'        => [ 'type' => 'integer', 'description' => 'Venue (from tec_list_venues). 0 removes the venue.' ],
			'organizer_ids'   => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ], 'description' => 'Organizers (from tec_list_organizers); replaces the current ones. An empty list removes them.' ],
			'categories'      => [ 'type' => 'array', 'items' => [ 'type' => [ 'string', 'integer' ] ], 'description' => 'Existing event categories by ID, slug or name; replaces the current ones. New ones are not created here (use wp_create_term with taxonomy tribe_events_cat).' ],
			'cost'            => [ 'type' => 'string', 'description' => 'Price as shown, e.g. "25" or "10 - 40"; 0 shows as free, empty shows nothing.' ],
			'currency_symbol' => [ 'type' => 'string', 'description' => 'Currency symbol shown with the cost, e.g. $.' ],
			'website'         => [ 'type' => 'string', 'description' => 'Event website (http or https). Empty removes it.' ],
		];
		$create = $fields;
		$create['timezone']['description'] .= ' Default: the site\'s time zone.';
		$create['end']['description']      .= ' Required unless all_day is true (then the default is the start day).';
		$create['status']                   = [ 'type' => 'string', 'enum' => self::STATUSES, 'description' => 'Default draft. Publish only when the user asked for it; a draft venue or organizer of the event is published with it.' ];
		$create['featured_media']           = [ 'type' => 'integer', 'description' => 'Media library image ID for the event image.' ];

		$update = $fields;
		$update['start']['description']    .= ' Given alone, the event keeps its length.';
		$update['timezone']['description'] .= ' Given alone, the clock times stay the same.';
		$update['status']                   = [ 'type' => 'string', 'enum' => self::STATUSES, 'description' => 'New status. Publishing also publishes a draft venue or organizer of the event.' ];

		return [
			[
				'name'        => 'tec_list_events',
				'description' => 'List events of The Events Calendar with their times, venue and organizers. Upcoming (and running) events by default, soonest first; past events latest first. Times are in each event\'s time zone, with UTC beside them. Read-only.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'when'         => [ 'type' => 'string', 'enum' => [ 'upcoming', 'past', 'all' ], 'description' => 'Default upcoming. Ignored when from or to is given.' ],
						'from'         => [ 'type' => 'string', 'description' => 'Only events running on or after this date (YYYY-MM-DD, site time).' ],
						'to'           => [ 'type' => 'string', 'description' => 'Only events running on or before this date (YYYY-MM-DD, site time).' ],
						'venue_id'     => [ 'type' => 'integer', 'description' => 'Only events at this venue.' ],
						'organizer_id' => [ 'type' => 'integer', 'description' => 'Only events of this organizer.' ],
						'category'     => [ 'type' => [ 'string', 'integer' ], 'description' => 'Only events in this event category (ID, slug or name).' ],
						'status'       => [ 'type' => 'string', 'enum' => [ 'publish', 'draft', 'pending', 'private', 'future', 'any' ], 'description' => 'Default publish. Others need an account that edits events; without rights to other people\'s events only your own are listed.' ],
					] + $paging,
				],
			],
			[
				'name'        => 'tec_get_event',
				'description' => 'Get one event of The Events Calendar: text, times (event time zone and UTC), venue with address, organizers, cost, website, categories, tags and image, plus its content_hash for a later write. Read-only.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [ 'event_id' => [ 'type' => 'integer', 'description' => 'Event ID.' ] ],
					'required'   => [ 'event_id' ],
				],
			],
			[
				'name'        => 'tec_list_venues',
				'description' => 'List venues of The Events Calendar: ID, name, address, phone and website. Read-only.',
				'inputSchema' => [ 'type' => 'object', 'properties' => $paging ],
			],
			[
				'name'        => 'tec_list_organizers',
				'description' => 'List organizers of The Events Calendar: ID, name and website. Email and phone are shown only for organizers you can edit. Read-only.',
				'inputSchema' => [ 'type' => 'object', 'properties' => $paging ],
			],
			[
				'name'        => 'tec_create_event',
				'description' => 'Create an event in The Events Calendar, as a draft unless status says otherwise. Times are read in the event\'s time zone. The reply shows the event as it was saved. Returns an undo token (undo moves the event to the trash).',
				'inputSchema' => [ 'type' => 'object', 'properties' => $create, 'required' => [ 'title', 'start' ] ],
			],
			[
				'name'        => 'tec_update_event',
				'description' => 'Change an event of The Events Calendar: name, text, times, venue, organizers, categories, cost, website or status. Only the fields given change. Recurring events are refused (edit those in WordPress). dry_run true shows the change without saving. Returns an undo token.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [ 'event_id' => [ 'type' => 'integer', 'description' => 'Event ID.' ] ] + $update + [ 'dry_run' => [ 'type' => 'boolean', 'description' => 'Preview the change without saving it. Default false.' ] ],
					'required'   => [ 'event_id' ],
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		self::check_access();
		$args = is_array( $args ) ? $args : [];
		switch ( $name ) {
			case 'tec_list_events':
				return self::list_events( $args );
			case 'tec_get_event':
				return self::describe( self::event_arg( $args ), true );
			case 'tec_list_venues':
				return self::list_linked( self::VENUE, 'venues', $args );
			case 'tec_list_organizers':
				return self::list_linked( self::ORGANIZER, 'organizers', $args );
			case 'tec_create_event':
				return self::create( $args );
			case 'tec_update_event':
				return self::update_event( $args );
			default:
				throw new Tool_Refusal( 'unknown_tool', 'Unknown Events Calendar tool: ' . sanitize_key( (string) $name ) );
		}
	}

	/** The account check comes first, so an account that could never use these tools is not told what is installed. */
	public static function check_access() {
		if ( ! current_user_can( 'read' ) ) {
			throw new Tool_Refusal( 'forbidden', 'You do not have permission to use Events Calendar tools.' );
		}
		if ( ! self::is_available() ) {
			throw new Tool_Refusal( 'not_available', 'The Events Calendar is not active on this site.' );
		}
	}

	// ------------------------------------------------------------------
	// Reads
	// ------------------------------------------------------------------

	private static function list_events( array $args ) {
		list( $page, $per_page ) = self::paging( $args );
		$status = isset( $args['status'] ) && '' !== $args['status'] ? self::choice( $args['status'], [ 'publish', 'draft', 'pending', 'private', 'future', 'any' ], 'status' ) : 'publish';
		$when   = isset( $args['when'] ) && '' !== $args['when'] ? self::choice( $args['when'], [ 'upcoming', 'past', 'all' ], 'when' ) : 'upcoming';
		$from   = self::day_arg( $args, 'from' );
		$to     = self::day_arg( $args, 'to' );
		if ( '' !== $from && '' !== $to && $from > $to ) {
			throw new Tool_Refusal( 'invalid_args', 'from is later than to.' );
		}

		$query = tribe_events();
		if ( 'publish' !== $status ) {
			if ( ! current_user_can( self::cap( self::EVENT, 'edit_posts' ) ) ) {
				throw new Tool_Refusal( 'forbidden', 'Your account can list published events only.' );
			}
			if ( ! current_user_can( self::cap( self::EVENT, 'edit_others_posts' ) ) || ! current_user_can( self::cap( self::EVENT, 'read_private_posts' ) ) ) {
				$query->where( 'author', get_current_user_id() );
			}
		}
		$query->where( 'post_status', 'any' === $status ? [ 'publish', 'draft', 'pending', 'private', 'future' ] : [ $status ] );
		$zone  = \Tribe__Timezones::wp_timezone_string();
		$order = 'ASC';
		if ( '' !== $from || '' !== $to ) {
			if ( '' !== $from ) {
				$query->where( 'ends_after', $from . ' 00:00:00', $zone );
			}
			if ( '' !== $to ) {
				$query->where( 'starts_before', gmdate( 'Y-m-d', strtotime( $to . ' +1 day UTC' ) ) . ' 00:00:00', $zone );
			}
		} elseif ( 'upcoming' === $when ) {
			$query->where( 'ends_after', 'now' );
		} elseif ( 'past' === $when ) {
			$query->where( 'ends_before', 'now' );
			$order = 'DESC';
		}
		foreach ( [ 'venue_id' => [ 'venue', self::VENUE ], 'organizer_id' => [ 'organizer', self::ORGANIZER ] ] as $key => $by ) {
			if ( isset( $args[ $key ] ) && '' !== $args[ $key ] ) {
				$query->where( $by[0], self::linked_id( $args[ $key ], $by[1], $key ) );
			}
		}
		if ( isset( $args['category'] ) && '' !== $args['category'] ) {
			$query->where( 'event_category', self::category_ids( [ $args['category'] ] ) );
		}
		if ( isset( $args['search'] ) && is_string( $args['search'] ) && '' !== trim( $args['search'] ) ) {
			$search = SafeText::field( $args['search'] );
			$query->search( $search );
			$hidden = self::hidden_text_matches( $search );
			if ( $hidden ) {
				$query->not_in( $hidden );
			}
		}
		$query->order_by( 'event_date', $order )->per_page( $per_page )->page( $page );
		$total = (int) $query->found();
		$rows  = [];
		foreach ( $total > ( $page - 1 ) * $per_page ? $query->all() : [] as $post ) {
			$post = get_post( $post );
			if ( $post instanceof \WP_Post && Post_Access::can_read( $post ) ) {
				$rows[] = self::describe( $post, false );
			}
		}
		return [
			'events'         => $rows,
			'page'           => $page,
			'per_page'       => $per_page,
			'total'          => $total,
			'total_pages'    => (int) max( 1, ceil( $total / $per_page ) ),
			'site_time_zone' => $zone,
		];
	}

	/** Password-protected events the caller cannot read, unless the title itself holds the search words: hidden text must not decide a match. */
	private static function hidden_text_matches( $search ) {
		$ids = get_posts( [ 'post_type' => self::EVENT, 'post_status' => 'any', 'has_password' => true, 'fields' => 'ids', 'numberposts' => -1, 'suppress_filters' => true ] );
		return array_values( array_filter( array_map( 'intval', $ids ), static function ( $id ) use ( $search ) {
			$post = get_post( $id );
			return $post instanceof \WP_Post && Post_Access::content_withheld( $post ) && false === SafeText::ci_pos( (string) $post->post_title, $search );
		} ) );
	}

	/** An event as the tools show it. */
	private static function describe( \WP_Post $post, $full ) {
		$state = self::state( $post->ID );
		$out   = [
			'event_id'       => (int) $post->ID,
			'title'          => $state['post_title'],
			'status'         => $state['post_status'],
			'url'            => (string) get_permalink( $post ),
			'start'          => $state['start'],
			'end'            => $state['end'],
			'timezone'       => $state['timezone'],
			'start_utc'      => $state['start_utc'],
			'end_utc'        => $state['end_utc'],
			'all_day'        => $state['all_day'],
			'recurring'      => self::is_recurring( $post->ID ),
			'event_status'   => (string) get_post_meta( $post->ID, '_tribe_events_status', true ),
			'venues'         => [],
			'organizers'     => [],
			'cost'           => $state['cost'],
			'currency_symbol' => $state['currency_symbol'],
			'website'        => $state['website'],
			'categories'     => self::terms( $post->ID, self::CATEGORY ),
		];
		foreach ( [ 'venues' => 'venue_ids', 'organizers' => 'organizer_ids' ] as $key => $ids ) {
			foreach ( $state[ $ids ] as $id ) {
				$linked = get_post( $id );
				// A linked draft shows by ID only to an account that cannot open it.
				$out[ $key ][] = $linked instanceof \WP_Post && self::may_see_linked( $linked ) ? self::describe_linked( $linked, $full ) : [ 'id' => $id ];
			}
		}
		if ( $full ) {
			$withheld              = Post_Access::content_withheld( $post );
			$out['description']    = $withheld ? null : $state['post_content'];
			$out['excerpt']        = $withheld ? null : $state['post_excerpt'];
			$out['tags']           = self::terms( $post->ID, 'post_tag' );
			$out['featured_media'] = (int) get_post_thumbnail_id( $post );
			if ( $withheld ) {
				$out['password_protected'] = true;
			}
		}
		return $out;
	}

	private static function list_linked( $type, $key, array $args ) {
		list( $page, $per_page ) = self::paging( $args );
		$statuses = [ 'publish' ];
		if ( current_user_can( self::cap( $type, 'edit_others_posts' ) ) ) {
			$statuses = [ 'publish', 'draft', 'pending', 'private' ];
		}
		$query = new \WP_Query( ( 1 === count( $statuses ) ? [ 'has_password' => false ] : [] ) + [
			'post_type'      => $type,
			'post_status'    => $statuses,
			's'              => isset( $args['search'] ) && is_string( $args['search'] ) ? SafeText::field( $args['search'] ) : '',
			'orderby'        => [ 'title' => 'ASC', 'ID' => 'ASC' ],
			'posts_per_page' => $per_page,
			'paged'          => $page,
		] );
		$rows = [];
		foreach ( $query->posts as $post ) {
			if ( self::may_see_linked( $post ) ) {
				$rows[] = self::describe_linked( $post, true );
			}
		}
		return [
			$key          => $rows,
			'page'        => $page,
			'per_page'    => $per_page,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) max( 1, $query->max_num_pages ),
		];
	}

	/** Venues and organizers are shown on public events, so a published one may be read; others need edit rights. */
	public static function may_see_linked( \WP_Post $post ) {
		return in_array( $post->post_type, [ self::VENUE, self::ORGANIZER ], true )
			&& ( ( 'publish' === $post->post_status && '' === (string) $post->post_password ) || current_user_can( 'edit_post', $post->ID ) );
	}

	/** A venue or organizer as the tools show it. */
	public static function describe_linked( \WP_Post $post, $full ) {
		$meta = static function ( $key ) use ( $post ) {
			$value = get_post_meta( $post->ID, $key, true );
			return is_scalar( $value ) ? (string) $value : '';
		};
		$out = [ 'id' => (int) $post->ID, 'name' => (string) $post->post_title, 'status' => (string) $post->post_status ];
		if ( self::VENUE === $post->post_type ) {
			$out['city']    = $meta( '_VenueCity' );
			$out['country'] = $meta( '_VenueCountry' );
			if ( $full ) {
				$region = $meta( '_VenueStateProvince' );
				$out   += [
					'address'     => $meta( '_VenueAddress' ),
					'region'      => '' !== $region ? $region : ( '' !== $meta( '_VenueState' ) ? $meta( '_VenueState' ) : $meta( '_VenueProvince' ) ),
					'postal_code' => $meta( '_VenueZip' ),
					'phone'       => $meta( '_VenuePhone' ),
					'website'     => $meta( '_VenueURL' ),
				];
			}
			return $out;
		}
		if ( $full ) {
			$out['website'] = $meta( '_OrganizerWebsite' );
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$out['email'] = $meta( '_OrganizerEmail' );
				$out['phone'] = $meta( '_OrganizerPhone' );
			} elseif ( '' !== $meta( '_OrganizerEmail' ) . $meta( '_OrganizerPhone' ) ) {
				$out['contact_details'] = 'hidden: your account cannot edit this organizer';
			}
		}
		return $out;
	}

	private static function terms( $id, $taxonomy ) {
		$terms = get_the_terms( $id, $taxonomy );
		$out   = [];
		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			$out[] = [ 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug ];
		}
		return $out;
	}

	public static function is_recurring( $id ) {
		if ( function_exists( 'tribe_is_recurring_event' ) && tribe_is_recurring_event( $id ) ) {
			return true;
		}
		$rules = get_post_meta( $id, '_EventRecurrence', true );
		return is_array( $rules ) && ! empty( $rules['rules'] );
	}

	/** Everything the tools can change about an event, as stored. */
	public static function state( $id ) {
		clean_post_cache( $id );
		$post = get_post( $id );
		$meta = static function ( $key ) use ( $id ) {
			$value = get_post_meta( $id, $key, true );
			return is_scalar( $value ) ? (string) $value : '';
		};
		$ids  = static function ( $key ) use ( $id ) {
			$out = [];
			$values = (array) get_post_meta( $id, $key );
			array_walk_recursive( $values, static function ( $v ) use ( &$out ) {
				if ( (int) $v > 0 ) {
					$out[] = (int) $v;
				}
			} );
			return array_values( array_unique( $out ) );
		};
		$cats = wp_get_object_terms( $id, self::CATEGORY, [ 'fields' => 'ids', 'orderby' => 'term_id' ] );
		return [
			'post_title'      => (string) $post->post_title,
			'post_content'    => (string) $post->post_content,
			'post_excerpt'    => (string) $post->post_excerpt,
			'post_status'     => (string) $post->post_status,
			'start'           => $meta( '_EventStartDate' ),
			'end'             => $meta( '_EventEndDate' ),
			'start_utc'       => $meta( '_EventStartDateUTC' ),
			'end_utc'         => $meta( '_EventEndDateUTC' ),
			'timezone'        => $meta( '_EventTimezone' ),
			'timezone_abbr'   => $meta( '_EventTimezoneAbbr' ),
			'all_day'         => tribe_is_truthy( $meta( '_EventAllDay' ) ),
			'venue_ids'       => $ids( '_EventVenueID' ),
			'organizer_ids'   => $ids( '_EventOrganizerID' ),
			'category_ids'    => is_array( $cats ) ? array_map( 'intval', $cats ) : [],
			'cost'            => $meta( '_EventCost' ),
			'currency_symbol' => $meta( '_EventCurrencySymbol' ),
			'website'         => $meta( '_EventURL' ),
			'show_map'        => tribe_is_truthy( $meta( '_EventShowMap' ) ),
			'show_map_link'   => tribe_is_truthy( $meta( '_EventShowMapLink' ) ),
		];
	}

	// ------------------------------------------------------------------
	// Writes
	// ------------------------------------------------------------------

	/**
	 * Create an event.
	 *
	 * @param array         $args   tec_create_event arguments.
	 * @param \WP_Post|null $source Event whose values fill in everything $args leaves out.
	 */
	public static function create( array $args, ?\WP_Post $source = null ) {
		$status  = isset( $args['status'] ) && '' !== $args['status'] ? self::choice( $args['status'], self::STATUSES, 'status' ) : 'draft';
		$refusal = Post_Access::create_refusal( self::EVENT, $status );
		if ( '' !== $refusal ) {
			throw new Tool_Refusal( 'forbidden', $refusal );
		}
		$empty = [
			'post_title' => '', 'post_content' => '', 'post_excerpt' => '', 'post_status' => $status,
			'start' => '', 'end' => '', 'start_utc' => '', 'end_utc' => '', 'timezone' => \Tribe__Timezones::wp_timezone_string(), 'timezone_abbr' => '', 'all_day' => false,
			'venue_ids' => [], 'organizer_ids' => [], 'category_ids' => [], 'cost' => '', 'currency_symbol' => '', 'website' => '',
		];
		$copied = $source ? array_diff_key( self::state( $source->ID ), [ 'post_status' => 1 ] ) : [];
		$set    = self::wanted( $args, $copied + $empty );
		if ( $source ) {
			$set += $copied;
			if ( empty( $args['start'] ) ) {
				unset( $set['start'] );
			}
		}
		if ( '' === ( $set['post_title'] ?? '' ) ) {
			throw new Tool_Refusal( 'invalid_args', 'title is required.' );
		}
		if ( ! isset( $set['start'] ) ) {
			throw new Tool_Refusal( 'invalid_args', 'start is required.' );
		}
		$image = 0;
		if ( isset( $args['featured_media'] ) && ! in_array( $args['featured_media'], [ 0, '0', '' ], true ) ) {
			$image = (int) Post_Access::id_value( $args['featured_media'] );
			if ( $image <= 0 || 'attachment' !== get_post_type( $image ) || ! wp_attachment_is_image( $image ) || ! current_user_can( 'read_post', $image ) ) {
				throw new Tool_Refusal( 'invalid_args', 'featured_media must be the ID of an image in the media library.' );
			}
		}
		$set['post_status'] = $status;
		if ( ! $source && ! empty( $set['venue_ids'] ) ) {
			// The event editor starts with both ticked.
			$set += [ 'show_map' => true, 'show_map_link' => true ];
		}
		$fields = self::repository_fields( $set );
		if ( $source && '' !== (string) $source->post_password ) {
			$fields['post_password'] = wp_slash( $source->post_password );
		}
		if ( $source && ! $image ) {
			$image = (int) get_post_thumbnail_id( $source );
		}
		if ( $image ) {
			$fields['_thumbnail_id'] = $image;
		}
		$position = $source ? get_post_meta( $source->ID, '_EventCurrencyPosition', true ) : '';
		if ( is_string( $position ) && '' !== $position ) {
			$fields['_EventCurrencyPosition'] = wp_slash( $position );
		}
		$drafts = self::unpublished_links( $set );
		$post   = self::exactly( $set, null, 0, static function () use ( $fields ) {
			return tribe_events()->set_args( $fields )->create();
		} );
		if ( ! $post instanceof \WP_Post ) {
			throw new Tool_Refusal( 'not_saved', 'The Events Calendar did not create the event.' );
		}
		if ( $source ) {
			wp_set_object_terms( $post->ID, array_column( self::terms( $source->ID, 'post_tag' ), 'id' ), 'post_tag' );
		}
		$undo   = Server::create_undo_fields( $post->ID, self::EVENT );
		$struct = array_merge( self::describe( get_post( $post->ID ), true ), self::differences( $set, self::state( $post->ID ) ) );
		$struct += self::newly_published( $drafts );
		$verb    = $source ? sprintf( 'Copied event %d to new', $source->ID ) : 'Created';
		if ( empty( $undo['undo_token'] ) ) {
			return Envelope::success( sprintf( '%s event %d (%s).', $verb, $post->ID, $struct['status'] ), array_merge( $struct, $undo ) );
		}
		return Envelope::success(
			sprintf( '%s event %d (%s), %s to %s %s.', $verb, $post->ID, $struct['status'], $struct['start'], $struct['end'], $struct['timezone'] ),
			$struct,
			[ 'token' => $undo['undo_token'], 'expires_at' => $undo['undo_expires_at'], 'summary' => $undo['undo_summary'], 'ttl_hours' => Undo_Store::ttl_hours() ]
		);
	}

	private static function update_event( array $args ) {
		$post = self::event_arg( $args );
		$id   = (int) $post->ID;
		self::assert_can_change( $post );
		$before = self::state( $id );
		$set    = self::wanted( $args, $before );
		if ( isset( $args['status'] ) && '' !== $args['status'] ) {
			$status  = self::choice( $args['status'], self::STATUSES, 'status' );
			$refusal = Post_Access::status_change_refusal( $post, $status );
			if ( '' !== $refusal ) {
				throw new Tool_Refusal( 'forbidden', $refusal );
			}
			$set['post_status'] = $status;
		}
		if ( ! empty( $set['venue_ids'] ) && ! $before['venue_ids'] && ! metadata_exists( 'post', $id, '_EventShowMap' ) ) {
			// A first venue gets the map the event editor would show.
			$set += [ 'show_map' => true, 'show_map_link' => true ];
		}
		$changes = [];
		foreach ( $set as $field => $value ) {
			if ( $before[ $field ] !== $value ) {
				$changes[ $field ] = $value;
			}
		}
		if ( Server::wants_dry_run( $args ) ) {
			return [ 'dry_run' => true, 'event_id' => $id, 'would_change' => (bool) $changes, 'current' => self::public_names( array_intersect_key( $before, $changes ) ), 'proposed' => self::public_names( $changes ) ];
		}
		if ( ! $changes ) {
			return Envelope::success( 'Nothing changed: the event already has these values.', [ 'event_id' => $id, 'changed' => [] ] );
		}
		$drafts = self::unpublished_links( $changes + $before );
		$saved   = self::apply( $id, $changes, $before );
		$after   = self::state( $id );
		$written = [];
		$prior   = [];
		foreach ( array_keys( $before ) as $field ) {
			if ( $before[ $field ] !== $after[ $field ] ) {
				$prior[ $field ]   = $before[ $field ];
				$written[ $field ] = $after[ $field ];
			}
		}
		if ( ! $saved && ! $prior ) {
			throw new Tool_Refusal( 'not_saved', sprintf( 'The Events Calendar did not save event %d. Nothing was changed.', $id ) );
		}
		$undo = null;
		if ( $prior ) {
			$undo = Undo_Store::store( [
				'op'           => 'tec_update_event',
				'summary'      => sprintf( 'Restore %s of event %d.', implode( ', ', array_keys( self::public_names( $prior ) ) ), $id ),
				'target'       => [ 'post_id' => $id ],
				'pre_op_state' => [ 'prior_values' => $prior, 'applied_values' => $written ],
			] );
		}
		$struct = array_merge(
			self::describe( get_post( $id ), true ),
			[ 'changed' => array_keys( self::public_names( $prior ) ) ],
			self::differences( $changes, $after ),
			self::calendar_note( $id, $after ),
			self::newly_published( $drafts )
		);
		return Envelope::success( $prior ? sprintf( 'Updated event %d: %s.', $id, implode( ', ', $struct['changed'] ) ) : sprintf( 'Event %d was not changed: WordPress did not keep the new values.', $id ), $struct, $undo );
	}

	/** Undo of tec_update_event. */
	public static function undo( array $snapshot, $force = false ) {
		if ( ! self::is_available() ) {
			throw new Tool_Refusal( 'not_available', 'The Events Calendar is no longer active, so this change cannot be undone.' );
		}
		$id   = (int) ( $snapshot['target']['post_id'] ?? 0 );
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || self::EVENT !== $post->post_type || 'trash' === $post->post_status ) {
			throw new Tool_Refusal( 'already_removed', sprintf( 'Event %d no longer exists or is in the trash.', $id ) );
		}
		self::assert_can_change( $post );
		$pre   = (array) ( $snapshot['pre_op_state'] ?? [] );
		$prior = array_intersect_key( (array) ( $pre['prior_values'] ?? [] ), self::state( $id ) );
		$now   = self::state( $id );
		foreach ( $force ? [] : (array) ( $pre['applied_values'] ?? [] ) as $field => $value ) {
			if ( array_key_exists( $field, $now ) && $now[ $field ] !== $value ) {
				throw new Tool_Refusal( 'edited_since_write', sprintf( 'Cannot undo: the %s of event %d changed again after this change. The undo token stays valid: undo again with force: true to restore the earlier values anyway.', implode( '', array_keys( self::public_names( [ $field => 1 ] ) ) ), $id ) );
			}
		}
		if ( isset( $prior['post_status'] ) ) {
			$refusal = Post_Access::status_change_refusal( $post, $prior['post_status'] );
			if ( '' !== $refusal ) {
				throw new Tool_Refusal( 'forbidden', $refusal );
			}
		}
		$gone = [];
		foreach ( [ 'venue_ids', 'organizer_ids', 'category_ids' ] as $field ) {
			foreach ( $prior[ $field ] ?? [] as $i => $linked ) {
				if ( ! ( 'category_ids' === $field ? get_term( $linked, self::CATEGORY ) instanceof \WP_Term : get_post( $linked ) instanceof \WP_Post ) ) {
					$gone[] = sprintf( '%s %d', [ 'venue_ids' => 'venue', 'organizer_ids' => 'organizer', 'category_ids' => 'category' ][ $field ], $linked );
					unset( $prior[ $field ][ $i ] );
				}
			}
			if ( isset( $prior[ $field ] ) ) {
				$prior[ $field ] = array_values( $prior[ $field ] );
			}
		}
		if ( $gone && ! $force ) {
			throw new Tool_Refusal( 'cannot_restore', sprintf( 'Cannot undo: event %d used %s, deleted since. Nothing was changed. The undo token stays valid: undo again with force: true to restore everything else.', $id, implode( ', ', $gone ) ) );
		}
		if ( ! self::apply( $id, $prior, $now ) && self::state( $id ) === $now ) {
			throw new Tool_Refusal( 'not_saved', sprintf( 'The Events Calendar did not save event %d. Nothing was changed; the undo token stays valid.', $id ) );
		}
		$left = self::differences( $prior, self::state( $id ) );
		return Envelope::success(
			isset( $left['saved_differently'] ) ? sprintf( 'Restored event %d, except: %s.', $id, implode( ', ', $left['saved_differently'] ) ) : sprintf( 'Restored event %d.', $id ),
			array_merge( self::calendar_note( $id, self::state( $id ) ), [ 'undone' => true, 'op' => 'tec_update_event', 'target' => [ 'post_id' => $id ], 'restored' => array_keys( self::public_names( $prior ) ) ], $gone ? [ 'deleted_since' => $gone ] : [], isset( $left['saved_differently'] ) ? [ 'not_restored' => $left['saved_differently'] ] : [] )
		);
	}

	private static function assert_can_change( \WP_Post $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			throw new Tool_Refusal( 'forbidden', 'You do not have permission to edit this event.' );
		}
		if ( self::is_recurring( $post->ID ) ) {
			throw new Tool_Refusal( 'recurring_event', sprintf( 'Event %d is part of a recurring series. Change it in WordPress under Events, where you choose whether one date or the whole series changes.', $post->ID ) );
		}
		if ( '' === (string) get_post_meta( $post->ID, '_EventStartDate', true ) || '' === (string) get_post_meta( $post->ID, '_EventEndDate', true ) ) {
			throw new Tool_Refusal( 'no_dates', sprintf( 'Event %d has no start or end date, so The Events Calendar cannot save changes to it here. Give it dates in WordPress under Events first.', $post->ID ) );
		}
	}

	/**
	 * Save state fields on an event through the plugin's repository.
	 *
	 * @return bool Whether the plugin reported the event as saved.
	 */
	private static function apply( $id, array $set, array $current ) {
		if ( array_intersect_key( $set, array_flip( self::DATE_FIELDS ) ) ) {
			foreach ( self::DATE_FIELDS as $field ) {
				$set[ $field ] = array_key_exists( $field, $set ) ? $set[ $field ] : $current[ $field ];
			}
			// The repository only ever switches all-day on.
			if ( ! $set['all_day'] ) {
				delete_post_meta( $id, '_EventAllDay' );
			}
		}
		// Nor does it take away the last venue or organizer.
		foreach ( [ 'venue_ids' => '_EventVenueID', 'organizer_ids' => '_EventOrganizerID' ] as $field => $key ) {
			if ( isset( $set[ $field ] ) && [] === $set[ $field ] ) {
				delete_post_meta( $id, $key );
			}
		}
		$result = self::exactly( $set, $current, (int) $id, static function () use ( $id, $set ) {
			return tribe_events()->where( 'post_status', 'any' )->where( 'post__in', [ (int) $id ] )->set_args( self::repository_fields( $set ) )->save();
		} );
		return is_array( $result ) && true === ( $result[ $id ] ?? null );
	}

	/**
	 * Run a repository save with the dates and map settings of $set written as
	 * they are. The repository works them out again from the site's settings on
	 * every save, also when they were not part of the change.
	 *
	 * @param array      $set     State fields being saved.
	 * @param array|null $current Stored state, null for a new event.
	 * @param int        $id      Event being saved, 0 for a new one. Other events saved meanwhile are left alone.
	 */
	private static function exactly( array $set, ?array $current, $id, callable $save ) {
		$done   = false;
		$filter = static function ( $postarr, $post_id = 0 ) use ( $set, $current, $id, &$done ) {
			if ( $done || ! is_array( $postarr ) || (int) $post_id !== $id ) {
				return $postarr;
			}
			$done = true;
			$meta = array_diff_key( (array) ( $postarr['meta_input'] ?? [] ), array_flip( self::DATE_META ), [ '_EventAllDay' => 1 ] );
			if ( isset( $set['start'] ) ) {
				$meta += self::date_meta( $set );
			}
			foreach ( self::MAP_META as $field => $key ) {
				if ( isset( $set[ $field ] ) ) {
					$meta[ $key ] = $set[ $field ] ? '1' : '';
				} elseif ( $current ) {
					unset( $meta[ $key ] );
				}
			}
			$postarr['meta_input'] = $meta;
			return $postarr;
		};
		add_filter( 'tribe_repository_events_update_postarr', $filter, PHP_INT_MAX, 2 );
		try {
			return $save();
		} finally {
			remove_filter( 'tribe_repository_events_update_postarr', $filter, PHP_INT_MAX );
		}
	}

	/** The stored form of an event's dates. */
	private static function date_meta( array $set ) {
		$start = new \DateTime( $set['start_utc'], new \DateTimeZone( 'UTC' ) );
		$end   = new \DateTime( $set['end_utc'], new \DateTimeZone( 'UTC' ) );
		return [
			'_EventStartDate'    => $set['start'],
			'_EventEndDate'      => $set['end'],
			'_EventStartDateUTC' => $set['start_utc'],
			'_EventEndDateUTC'   => $set['end_utc'],
			'_EventDuration'     => $end->getTimestamp() - $start->getTimestamp(),
			'_EventTimezone'     => $set['timezone'],
			'_EventTimezoneAbbr' => $set['timezone_abbr'],
		] + ( empty( $set['all_day'] ) ? [] : [ '_EventAllDay' => 'yes' ] );
	}

	/** State fields under the names the repository takes, slashed the way wp_insert_post() expects. */
	private static function repository_fields( array $set ) {
		$out = [];
		foreach ( self::POST_FIELDS as $field ) {
			if ( isset( $set[ $field ] ) ) {
				$out[ $field ] = wp_slash( $set[ $field ] );
			}
		}
		if ( isset( $set['start'], $set['end'] ) ) {
			$out['timezone']   = $set['timezone'];
			$out['start_date'] = $set['start'];
			$out['end_date']   = $set['end'];
			if ( ! empty( $set['all_day'] ) ) {
				$out['all_day'] = true;
			}
		}
		foreach ( [ 'venue_ids' => 'venue', 'organizer_ids' => 'organizer' ] as $field => $alias ) {
			if ( ! empty( $set[ $field ] ) ) {
				$out[ $alias ] = $set[ $field ];
			}
		}
		if ( isset( $set['category_ids'] ) ) {
			$out['category'] = $set['category_ids'];
		}
		foreach ( [ 'cost' => 'cost', 'currency_symbol' => 'currency_symbol', 'website' => 'url' ] as $field => $alias ) {
			if ( isset( $set[ $field ] ) ) {
				$out[ $alias ] = wp_slash( $set[ $field ] );
			}
		}
		return $out;
	}

	/** The arguments of a create or update as checked state fields (status is handled by the caller). */
	private static function wanted( array $args, array $current ) {
		$set = [];
		foreach ( [ 'title' => 'post_title', 'description' => 'post_content', 'excerpt' => 'post_excerpt', 'cost' => 'cost', 'currency_symbol' => 'currency_symbol', 'website' => 'website' ] as $key => $field ) {
			if ( ! array_key_exists( $key, $args ) || null === $args[ $key ] ) {
				continue;
			}
			if ( ! is_string( $args[ $key ] ) && ! ( 'cost' === $key && ( is_int( $args[ $key ] ) || is_float( $args[ $key ] ) ) ) ) {
				throw new Tool_Refusal( 'invalid_args', $key . ' must be text.' );
			}
			$value = (string) $args[ $key ];
			if ( 'description' === $key ) {
				$set[ $field ] = $value;
			} elseif ( 'excerpt' === $key ) {
				$set[ $field ] = wp_kses_post( $value );
			} elseif ( 'website' === $key ) {
				$set[ $field ] = self::web_address( $value, 'website' );
			} else {
				$set[ $field ] = 'title' === $key ? self::stored_title( $value ) : SafeText::field( $value );
			}
		}
		if ( isset( $set['post_title'] ) && '' === $set['post_title'] ) {
			throw new Tool_Refusal( 'invalid_args', 'title cannot be empty.' );
		}
		if ( isset( $args['venue_id'] ) && '' !== $args['venue_id'] ) {
			$set['venue_ids'] = in_array( $args['venue_id'], [ 0, '0' ], true ) ? [] : [ self::linked_id( $args['venue_id'], self::VENUE, 'venue_id' ) ];
		}
		if ( isset( $args['organizer_ids'] ) ) {
			if ( ! is_array( $args['organizer_ids'] ) || count( $args['organizer_ids'] ) > self::MAX_ORGANIZERS ) {
				throw new Tool_Refusal( 'invalid_args', sprintf( 'organizer_ids must be a list of up to %d organizer IDs.', self::MAX_ORGANIZERS ) );
			}
			$set['organizer_ids'] = [];
			foreach ( $args['organizer_ids'] as $value ) {
				$set['organizer_ids'][] = self::linked_id( $value, self::ORGANIZER, 'organizer_ids' );
			}
			$set['organizer_ids'] = array_values( array_unique( $set['organizer_ids'] ) );
		}
		if ( isset( $args['categories'] ) ) {
			$taxonomy = get_taxonomy( self::CATEGORY );
			if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
				throw new Tool_Refusal( 'forbidden', 'You do not have permission to set event categories.' );
			}
			if ( ! is_array( $args['categories'] ) ) {
				throw new Tool_Refusal( 'invalid_args', 'categories must be a list.' );
			}
			$set['category_ids'] = self::category_ids( $args['categories'] );
		}
		return $set + self::wanted_dates( $args, $current );
	}

	/** A title as WordPress stores it for this account. */
	public static function stored_title( $value ) {
		return (string) wp_unslash( sanitize_post_field( 'post_title', wp_slash( SafeText::field( $value ) ), 0, 'db' ) );
	}

	/** start, end, their UTC times, timezone and all_day as one checked set, or nothing when none was given. */
	private static function wanted_dates( array $args, array $current ) {
		$given = [];
		foreach ( [ 'start', 'end', 'timezone', 'all_day' ] as $key ) {
			$given[ $key ] = isset( $args[ $key ] ) && '' !== $args[ $key ];
		}
		if ( ! array_filter( $given ) ) {
			return [];
		}
		$name = $given['timezone'] ? self::timezone_arg( $args['timezone'] ) : ( '' !== $current['timezone'] ? $current['timezone'] : \Tribe__Timezones::wp_timezone_string() );
		$name = self::fixed_offset( $name );
		$zone = \Tribe__Timezones::build_timezone_object( $name );
		if ( $given['all_day'] && ! in_array( $args['all_day'], [ true, false, 1, 0, '1', '0', 'true', 'false' ], true ) ) {
			throw new Tool_Refusal( 'invalid_args', 'all_day must be true or false.' );
		}
		$all_day = $given['all_day'] ? in_array( $args['all_day'], [ true, 1, '1', 'true' ], true ) : $current['all_day'];
		if ( ! $all_day && $current['all_day'] && ( ! $given['start'] || ! $given['end'] ) ) {
			throw new Tool_Refusal( 'invalid_args', 'Turning all_day off needs a start and an end with times.' );
		}
		$start = $given['start'] ? self::moment( $args['start'], 'start', $zone, $all_day ) : self::clock_time( $current['start'], $zone, 'start' );
		if ( $given['end'] ) {
			$end = self::moment( $args['end'], 'end', $zone, $all_day );
		} elseif ( '' !== $current['end'] && '' !== $current['start'] ) {
			if ( ! $given['start'] ) {
				$end = self::clock_time( $current['end'], $zone, 'end' );
			} else {
				// Same length on the clock, so a move across a daylight saving change keeps the end time.
				$length = strtotime( $current['end'] . ' UTC' ) - strtotime( $current['start'] . ' UTC' );
				$end    = self::clock_time( gmdate( 'Y-m-d H:i:s', strtotime( $start->format( 'Y-m-d H:i:s' ) . ' UTC' ) + $length ), $zone, 'end' );
			}
		} elseif ( $all_day && $start ) {
			$end = clone $start;
		} else {
			$end = null;
		}
		if ( ! $start || ! $end ) {
			throw new Tool_Refusal( 'invalid_args', $start ? 'end is required (or set all_day to true).' : 'start is required.' );
		}
		if ( $all_day && ( ! $current['all_day'] || $given['start'] || $given['end'] ) ) {
			$last   = ( ! $given['end'] && $current['all_day'] ? ( clone $start )->modify( sprintf( '+%d days', self::day_span( $current ) ) ) : $end )->format( 'Y-m-d' );
			$first  = $start->format( 'Y-m-d' );
			$start  = new \DateTime( (string) tribe_beginning_of_day( $first ), $zone );
			$end    = new \DateTime( (string) tribe_end_of_day( $last ), $zone );
			// Kept as written: where the clocks skip midnight, the day still starts at 00:00.
			$bounds = [ (string) tribe_beginning_of_day( $first ), (string) tribe_end_of_day( $last ) ];
		}
		if ( $end < $start ) {
			throw new Tool_Refusal( 'invalid_args', 'end is before start.' );
		}
		return [
			'start'     => $bounds[0] ?? $start->format( 'Y-m-d H:i:s' ),
			'end'       => $bounds[1] ?? $end->format( 'Y-m-d H:i:s' ),
			'start_utc' => gmdate( 'Y-m-d H:i:s', $start->getTimestamp() ),
			'end_utc'   => gmdate( 'Y-m-d H:i:s', $end->getTimestamp() ),
			'timezone'  => $name,
			'timezone_abbr' => (string) \Tribe__Timezones::abbr( clone $start, $zone ),
			'all_day'   => $all_day,
		];
	}

	/** Days after the first that a stored all-day event lasts. */
	private static function day_span( array $current ) {
		$seconds = strtotime( $current['end'] . ' UTC' ) - strtotime( $current['start'] . ' UTC' );
		return (int) max( 0, round( $seconds / DAY_IN_SECONDS ) - 1 );
	}

	/** A stored or worked-out time in a zone, null when there is none. Refused when the clocks skip it there. */
	private static function clock_time( $value, \DateTimeZone $zone, $key ) {
		if ( '' === (string) $value ) {
			return null;
		}
		$moment = new \DateTime( (string) $value, $zone );
		if ( $moment->format( 'H:i:s' ) !== substr( (string) $value, 11 ) && '00:00:00' !== substr( (string) $value, 11 ) ) {
			throw new Tool_Refusal( 'invalid_args', sprintf( '%1$s would be %2$s, a time the clocks skip that day in %3$s. Give %1$s as well, with another time.', $key, $value, $zone->getName() ) );
		}
		return $moment;
	}

	/** UTC+2 as +02:00. The Events Calendar would turn it into a named zone, which may keep other hours in summer. */
	private static function fixed_offset( $name ) {
		if ( ! preg_match( '/^UTC([+-])(\d{1,2})(?:\.(\d{1,2}))?$/', $name, $m ) ) {
			return $name;
		}
		$minutes = (int) $m[2] * 60 + (int) round( 60 * (float) ( '0.' . ( $m[3] ?? '0' ) ) );
		return $minutes ? sprintf( '%s%02d:%02d', $m[1], intdiv( $minutes, 60 ), $minutes % 60 ) : 'UTC';
	}

	/** A date and time argument in the event's time zone. */
	private static function moment( $value, $key, \DateTimeZone $zone, $all_day ) {
		$form = sprintf( '%s must be %s.', $key, $all_day ? 'a date like 2027-03-14 for an all-day event' : 'a date and time like "2027-03-14 19:30"' );
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?\s?(Z|[+-]\d{2}:?\d{2})?)?$/', trim( $value ), $m ) ) {
			throw new Tool_Refusal( 'invalid_args', $form );
		}
		$timed = isset( $m[4] ) && '' !== $m[4];
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[1] < 1000 || ( $timed && ( (int) $m[4] > 23 || (int) $m[5] > 59 || (int) ( $m[6] ?? 0 ) > 59 ) ) ) {
			throw new Tool_Refusal( 'invalid_args', sprintf( '%s is not a real date and time.', $key ) );
		}
		if ( ! $timed && ! $all_day ) {
			throw new Tool_Refusal( 'invalid_args', $form );
		}
		$text = $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . ( $timed ? $m[4] . ':' . $m[5] . ':' . ( empty( $m[6] ) ? '00' : $m[6] ) : '00:00:00' );
		if ( empty( $m[7] ) || $all_day ) {
			// An all-day event is on the date as written, whatever the offset.
			$moment = new \DateTime( $text, $zone );
			if ( $timed && ! $all_day && $moment->format( 'Y-m-d H:i:s' ) !== $text ) {
				throw new Tool_Refusal( 'invalid_args', sprintf( '%s: the clocks skip this time on that day in %s. Choose another time.', $key, $zone->getName() ) );
			}
			return $moment;
		}
		$moment = ( new \DateTime( $text . ( 'Z' === $m[7] ? ' +00:00' : ' ' . $m[7] ) ) )->setTimezone( $zone );
		if ( ( new \DateTime( $moment->format( 'Y-m-d H:i:s' ), $zone ) )->getTimestamp() !== $moment->getTimestamp() ) {
			throw new Tool_Refusal( 'invalid_args', sprintf( '%s: the clocks show this time twice on that day in %s, and The Events Calendar can only store the first. Choose another time.', $key, $zone->getName() ) );
		}
		return $moment;
	}

	private static function timezone_arg( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( in_array( $value, timezone_identifiers_list( \DateTimeZone::ALL_WITH_BC ), true ) ) {
			return $value;
		}
		if ( preg_match( '/^UTC([+-])(\d{1,2})(?:\.(25|5|75))?$/', $value, $m ) && (int) $m[2] <= 14 ) {
			return $value;
		}
		if ( preg_match( '/^[+-](0\d|1[0-4]):[0-5]\d$/', $value ) ) {
			return $value;
		}
		throw new Tool_Refusal( 'invalid_args', 'timezone must be a name like Europe/Paris or an offset like UTC+2.' );
	}

	/** Wanted values WordPress or the plugin saved differently, by argument name. */
	private static function differences( array $wanted, array $saved ) {
		$out = [];
		foreach ( $wanted as $field => $value ) {
			if ( is_array( $value ) ) {
				sort( $value );
				sort( $saved[ $field ] );
			}
			$same = $value === $saved[ $field ] || ( is_string( $value ) && in_array( $field, self::POST_FIELDS, true )
				&& html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) === html_entity_decode( $saved[ $field ], ENT_QUOTES, 'UTF-8' ) );
			if ( ! $same ) {
				$out[] = $field;
			}
		}
		return $out ? [ 'saved_differently' => array_keys( self::public_names( array_flip( $out ) ) ) ] : [];
	}

	/** A warning when the calendar's own table still holds other dates than the event. */
	private static function calendar_note( $id, array $state ) {
		global $wpdb;
		if ( ! class_exists( '\TEC\Events\Custom_Tables\V1\Tables\Events' ) ) {
			return [];
		}
		$table = \TEC\Events\Custom_Tables\V1\Tables\Events::table_name( true );
		$quiet = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name comes from The Events Calendar itself.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT start_date, end_date FROM {$table} WHERE post_id = %d", $id ), ARRAY_A );
		$wpdb->suppress_errors( $quiet );
		return is_array( $row ) && ( $row['start_date'] !== $state['start'] || $row['end_date'] !== $state['end'] )
			? [ 'calendar_note' => 'The Events Calendar did not take these dates into its calendar. Open the event in WordPress, check its dates and time zone, and save it there.' ] : [];
	}

	/** Venues and organizers of an event that are not published. */
	private static function unpublished_links( array $state ) {
		return array_values( array_filter( array_merge( $state['venue_ids'] ?? [], $state['organizer_ids'] ?? [] ), static function ( $id ) {
			return 'publish' !== get_post_status( $id );
		} ) );
	}

	/** The Events Calendar publishes an event's venue and organizers along with it: which ones that happened to. */
	private static function newly_published( array $ids ) {
		$out = [];
		foreach ( $ids as $id ) {
			clean_post_cache( $id );
			if ( 'publish' === get_post_status( $id ) ) {
				$out[] = $id;
			}
		}
		return $out ? [ 'also_published' => $out, 'also_published_note' => 'The Events Calendar published these venues or organizers with the event. Undo does not turn them back into drafts.' ] : [];
	}

	/** State fields under the names the tools use. */
	private static function public_names( array $state ) {
		$names = [ 'post_title' => 'title', 'post_content' => 'description', 'post_excerpt' => 'excerpt', 'post_status' => 'status', 'category_ids' => 'categories' ];
		$out   = [];
		// The UTC times follow from the others, so they are named only when nothing else about the dates is.
		unset( $state['timezone_abbr'] );
		$state = array_intersect_key( $state, [ 'start' => 1, 'end' => 1, 'timezone' => 1 ] ) ? array_diff_key( $state, [ 'start_utc' => 1, 'end_utc' => 1 ] ) : $state;
		foreach ( $state as $field => $value ) {
			$out[ $names[ $field ] ?? $field ] = $value;
		}
		return $out;
	}

	// ------------------------------------------------------------------
	// Argument checks
	// ------------------------------------------------------------------

	/** The event a call names, if the account may read it. */
	public static function event_arg( array $args, $key = 'event_id' ) {
		$id   = Post_Access::id_value( $args[ $key ] ?? null );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || self::EVENT !== $post->post_type || ! Post_Access::can_read( $post ) ) {
			throw new Tool_Refusal( 'not_found', $id ? sprintf( 'Event %d was not found.', $id ) : $key . ' must be an event ID.' );
		}
		if ( 'trash' === $post->post_status ) {
			throw new Tool_Refusal( 'not_found', sprintf( 'Event %d is in the trash.', $id ) );
		}
		return $post;
	}

	/** A venue or organizer ID the account may see. */
	public static function linked_id( $value, $type, $key ) {
		$id   = Post_Access::id_value( $value );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || $type !== $post->post_type || 'trash' === $post->post_status || ! self::may_see_linked( $post ) ) {
			throw new Tool_Refusal( 'invalid_args', sprintf( '%s: no %s with ID %s.', $key, self::VENUE === $type ? 'venue' : 'organizer', $id ? $id : 'given' ) );
		}
		return $id;
	}

	/** Existing event categories by ID, slug or name. */
	private static function category_ids( array $values ) {
		$out = [];
		foreach ( $values as $value ) {
			$term = null;
			if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
				$term = get_term( (int) $value, self::CATEGORY );
			}
			if ( ! $term instanceof \WP_Term && is_string( $value ) && '' !== trim( $value ) ) {
				$term = get_term_by( 'slug', sanitize_title( $value ), self::CATEGORY );
				$term = $term instanceof \WP_Term ? $term : get_term_by( 'name', SafeText::field( $value ), self::CATEGORY );
			}
			if ( ! $term instanceof \WP_Term ) {
				throw new Tool_Refusal( 'invalid_args', sprintf( 'There is no event category "%s". Create it first with wp_create_term (taxonomy tribe_events_cat).', is_scalar( $value ) ? SafeText::field( (string) $value ) : '' ) );
			}
			$out[] = (int) $term->term_id;
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out;
	}

	/** An http(s) address, or '' to remove it. */
	public static function web_address( $value, $key ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$url = esc_url_raw( $value, [ 'http', 'https' ] );
		if ( '' === $url || ! preg_match( '#^https?://[^/\s]+#i', $url ) ) {
			throw new Tool_Refusal( 'invalid_args', $key . ' must be an http or https address.' );
		}
		if ( preg_match( '/%[0-9a-f]{2}/i', $url ) ) {
			throw new Tool_Refusal( 'invalid_args', $key . ': The Events Calendar cannot store an address with percent codes such as %20 and would break the link. Use an address without them.' );
		}
		return $url;
	}

	private static function choice( $value, array $allowed, $key ) {
		if ( ! is_string( $value ) || ! in_array( $value, $allowed, true ) ) {
			throw new Tool_Refusal( 'invalid_args', sprintf( '%s must be one of: %s.', $key, implode( ', ', $allowed ) ) );
		}
		return $value;
	}

	private static function day_arg( array $args, $key ) {
		if ( ! isset( $args[ $key ] ) || '' === $args[ $key ] ) {
			return '';
		}
		$value = $args[ $key ];
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			throw new Tool_Refusal( 'invalid_args', $key . ' must be a date like 2027-03-14.' );
		}
		return $value;
	}

	private static function paging( array $args ) {
		$number = static function ( $key, $default, $max ) use ( $args ) {
			return (int) max( 1, min( is_scalar( $args[ $key ] ?? null ) && '' !== $args[ $key ] ? (float) $args[ $key ] : $default, $max ) );
		};
		return [ $number( 'page', 1, 100000 ), $number( 'per_page', 20, 100 ) ];
	}
}
