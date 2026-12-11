<?php
defined( 'ABSPATH' ) || exit;

/**
 * Click analytics: daily aggregates, no personal data.
 *
 * Each row is a day and a measurement key:
 * - range:<from>-<to>  percentage range of the badge (e.g. range:21-40).
 * - cat:<id>            parent category whose color the badge has (cat:0 = default color).
 * - camp:<id>           temporary ribbon campaign.
 *
 * Columns:
 * - sessions        sessions that saw that key (denominator of the click rate).
 * - clicks          total clicks on products with that key.
 * - click_sessions  sessions with at least one click (numerator of the click rate).
 *
 * The browser reports through a public REST endpoint (see assets/js/stats.js); everything
 * that arrives is validated here and bots are discarded.
 */
class VOS_DB_Stats {

	const DB_VERSION     = '1';
	const DB_OPTION      = 'vos_db_db_version';
	const REST_NAMESPACE = 'vos-db/v1';
	const CRON_HOOK      = 'vos_db_purge_stats';
	const RETENTION_DAYS = 400;
	const MAX_KEYS       = 30;
	const MAX_BODY       = 4096; // bytes
	const KEY_PATTERN    = '/^(?:range:[0-9]{1,3}-[0-9]{1,3}|cat:[0-9]{1,10}|camp:[0-9]{1,10})$/';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'init', array( __CLASS__, 'schedule_purge' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'purge' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vos_db_stats';
	}

	/* ---------------------------------------------------------------------
	 * Database
	 * ------------------------------------------------------------------ */

	/** Creates the table when the plugin is activated. */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				day date NOT NULL,
				metric_key varchar(60) NOT NULL,
				sessions int(10) unsigned NOT NULL DEFAULT 0,
				clicks int(10) unsigned NOT NULL DEFAULT 0,
				click_sessions int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day,metric_key)
			) {$charset};"
		);

		update_option( self::DB_OPTION, self::DB_VERSION );
	}

	/** Also creates the table if the plugin was updated by copying files, without reactivating it. */
	public static function maybe_install() {
		if ( get_option( self::DB_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function schedule_purge() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/** Deletes data older than the retention period. */
	public static function purge() {
		global $wpdb;
		$table  = self::table();
		$cutoff = wp_date( 'Y-m-d', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabla propia.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE day < %s", $cutoff ) );
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	/**
	 * Totals per key for the last N days (including today).
	 *
	 * @param int $days Number of days.
	 * @return array[] key => array( sessions, clicks, click_sessions ), as integers.
	 */
	public static function summary( $days ) {
		global $wpdb;
		$table  = self::table();
		$cutoff = wp_date( 'Y-m-d', time() - ( max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );

		// Own table (prefix + literal): no user data in the name. Values go through prepare().
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT metric_key, SUM(sessions) AS sessions, SUM(clicks) AS clicks, SUM(click_sessions) AS click_sessions
				FROM {$table} WHERE day >= %s GROUP BY metric_key",
				$cutoff
			),
			ARRAY_A
		);
		// phpcs:enable

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['metric_key'] ] = array(
				'sessions'       => (int) $row['sessions'],
				'clicks'         => (int) $row['clicks'],
				'click_sessions' => (int) $row['click_sessions'],
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * REST endpoint
	 * ------------------------------------------------------------------ */

	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/event',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_event' ),
				'permission_callback' => '__return_true', // Public: it only writes validated counters.
			)
		);
	}

	/**
	 * JSON body (sent as text/plain with sendBeacon):
	 * { "t": "view" | "click", "k": [keys], "f": [keys whose click is the first of the session] }
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_event( $request ) {
		// Analytics disabled or bot visit: silently ignored.
		if ( ! VOS_DB_Settings::analytics_enabled() || self::is_bot() ) {
			return new WP_REST_Response( null, 204 );
		}

		// A legitimate event weighs a few hundred bytes.
		$body = (string) $request->get_body();
		if ( strlen( $body ) > self::MAX_BODY ) {
			return new WP_REST_Response( null, 413 );
		}

		// If the browser states the request origin, it must be this same site.
		if ( ! self::origin_allowed() ) {
			return new WP_REST_Response( null, 403 );
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return new WP_REST_Response( null, 400 );
		}

		$type = isset( $data['t'] ) ? $data['t'] : '';
		$keys = self::clean_keys( isset( $data['k'] ) ? $data['k'] : array() );
		if ( ! in_array( $type, array( 'view', 'click' ), true ) || ! $keys ) {
			return new WP_REST_Response( null, 400 );
		}

		$first = array_flip( self::clean_keys( isset( $data['f'] ) ? $data['f'] : array() ) );

		foreach ( $keys as $key ) {
			if ( 'view' === $type ) {
				self::bump( $key, 1, 0, 0 );
			} else {
				self::bump( $key, 0, 1, isset( $first[ $key ] ) ? 1 : 0 );
			}
		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Checks the Origin header (browsers send it on POST requests).
	 * Without the header it is allowed, because it cannot be verified; with the header, its host must be
	 * the site's. The allowed hosts can be extended with the vos_db_allowed_origin_hosts filter.
	 */
	private static function origin_allowed() {
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( '' === $origin ) {
			return true;
		}

		$host = wp_parse_url( $origin, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false; // Origin: null u origen ilegible.
		}

		$allowed = array_filter(
			array(
				wp_parse_url( home_url(), PHP_URL_HOST ),
				wp_parse_url( site_url(), PHP_URL_HOST ),
			)
		);
		$allowed = array_map( 'strtolower', (array) apply_filters( 'vos_db_allowed_origin_hosts', $allowed ) );

		return in_array( strtolower( $host ), $allowed, true );
	}

	/**
	 * A key is known if it corresponds to something that exists: a range the plugin can
	 * generate, a product category (or 0 = default color) or a ribbon campaign.
	 * This way nobody can inflate the table with made-up keys. Numbers must come in
	 * canonical form (no leading zeros) so that one key has no variants.
	 *
	 * @param string $key Key with a valid format (KEY_PATTERN).
	 * @return bool
	 */
	private static function is_known_key( $key ) {
		list( $type, $value ) = explode( ':', $key, 2 );

		if ( 'range' === $type ) {
			return in_array( $value, VOS_DB_Settings::possible_range_labels(), true );
		}

		$id = (int) $value;
		if ( (string) $id !== $value ) {
			return false;
		}

		if ( 'cat' === $type ) {
			return 0 === $id || get_term( $id, 'product_cat' ) instanceof WP_Term;
		}
		if ( 'camp' === $type ) {
			return VOS_DB_Campaigns::POST_TYPE === get_post_type( $id );
		}
		return false;
	}

	/**
	 * Keeps only keys with a valid and known format, without repeats and with a maximum.
	 *
	 * @param mixed $keys Received value.
	 * @return string[]
	 */
	private static function clean_keys( $keys ) {
		if ( ! is_array( $keys ) ) {
			return array();
		}

		$out = array();
		foreach ( $keys as $key ) {
			if ( is_string( $key ) && preg_match( self::KEY_PATTERN, $key ) && self::is_known_key( $key ) ) {
				$out[ $key ] = true;
			}
		}
		return array_slice( array_keys( $out ), 0, self::MAX_KEYS );
	}

	private static function is_bot() {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === $agent ) {
			return true;
		}
		return (bool) preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|pingdom|monitor|curl|wget|python-requests|facebookexternalhit/i', $agent );
	}

	/** Adds to the day's counters (insert or update in a single query). */
	private static function bump( $key, $sessions, $clicks, $click_sessions ) {
		global $wpdb;
		$table = self::table();

		// Own table (prefix + literal): no user data in the name. Values go through prepare().
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (day, metric_key, sessions, clicks, click_sessions)
				VALUES (%s, %s, %d, %d, %d)
				ON DUPLICATE KEY UPDATE sessions = sessions + %d, clicks = clicks + %d, click_sessions = click_sessions + %d",
				wp_date( 'Y-m-d' ),
				$key,
				$sessions,
				$clicks,
				$click_sessions,
				$sessions,
				$clicks,
				$click_sessions
			)
		);
		// phpcs:enable
	}
}
