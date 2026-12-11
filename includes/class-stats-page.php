<?php
defined( 'ABSPATH' ) || exit;

/**
 * Screen WooCommerce > Badge statistics.
 *
 * Shows, for a period, the click rate per session of each percentage range, category color
 * and ribbon campaign:
 *
 *   click rate = sessions with at least one click / sessions that saw that key
 *
 * A session that sees several ranges or campaigns counts in each one, so the rows
 * must not be added together.
 */
class VOS_DB_Stats_Page {

	const PAGE = 'vos-discount-badge-stats';

	/** Minimum sessions for a rate to be considered reliable. */
	const MIN_SESSIONS = 100;

	/** Available periods, in days. */
	const PERIODS = array( 7, 30, 90, 365 );

	/** @var string|false */
	private static $hook = false;

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function url( $days = 30 ) {
		return add_query_arg(
			array(
				'page' => self::PAGE,
				'days' => (int) $days,
			),
			admin_url( 'admin.php' )
		);
	}

	public static function menu() {
		self::$hook = add_submenu_page(
			'woocommerce',
			__( 'Badge statistics', 'vos-discount-badge' ),
			__( 'Badge statistics', 'vos-discount-badge' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function enqueue( $hook ) {
		if ( self::$hook && $hook === self::$hook ) {
			wp_enqueue_style( 'vos-db-admin', VOS_DB_URL . 'assets/css/admin.css', array(), vos_db_asset_version( 'assets/css/admin.css' ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Screen
	 * ------------------------------------------------------------------ */

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		if ( ! in_array( $days, self::PERIODS, true ) ) {
			$days = 30;
		}

		echo '<div class="wrap vos-db-stats"><h1>' . esc_html__( 'Badge statistics', 'vos-discount-badge' ) . '</h1>';

		if ( ! VOS_DB_Settings::analytics_enabled() ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				sprintf(
					/* translators: %s: link to the plugin settings screen. */
					esc_html__( 'Analytics is turned off, so no new data is being recorded. You can turn it on in %s.', 'vos-discount-badge' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=' . VOS_DB_Settings::PAGE ) ) . '">' . esc_html__( 'Discount badges', 'vos-discount-badge' ) . '</a>'
				) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the text and the link are escaped when built.
			);
		}

		// Period selector.
		echo '<p class="vos-db-periods">' . esc_html__( 'Period:', 'vos-discount-badge' ) . ' ';
		$links = array();
		foreach ( self::PERIODS as $period ) {
			$label = 365 === $period
				? __( 'Last year', 'vos-discount-badge' )
				/* translators: %d: number of days. */
				: sprintf( __( 'Last %d days', 'vos-discount-badge' ), $period );

			$links[] = $period === $days
				? '<strong>' . esc_html( $label ) . '</strong>'
				: '<a href="' . esc_url( self::url( $period ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo implode( ' | ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '</p>';

		$rows   = VOS_DB_Stats::summary( $days );
		$tables = array(
			'range' => array( __( 'By percentage range', 'vos-discount-badge' ), __( 'Discount range', 'vos-discount-badge' ) ),
			'cat'   => array( __( 'By category color', 'vos-discount-badge' ), __( 'Category', 'vos-discount-badge' ) ),
			'camp'  => array( __( 'By ribbon campaign', 'vos-discount-badge' ), __( 'Campaign', 'vos-discount-badge' ) ),
		);

		$groups = array(
			'range' => array(),
			'cat'   => array(),
			'camp'  => array(),
		);
		foreach ( $rows as $key => $data ) {
			$type = strstr( $key, ':', true );
			if ( isset( $groups[ $type ] ) ) {
				$groups[ $type ][ $key ] = $data;
			}
		}

		if ( ! array_filter( $groups ) ) {
			echo '<p>' . esc_html__( 'There is no data for this period yet. It will appear once visitors see and click products with a badge or ribbon.', 'vos-discount-badge' ) . '</p>';
			echo '</div>';
			return;
		}

		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					/* translators: %d: minimum number of sessions for a reliable rate. */
					__( 'The click rate is the percentage of sessions that saw that option and clicked a product that has it (image or title). A session that sees several options counts in each one, so the rows do not add up. With fewer than %d sessions the rate is not reliable.', 'vos-discount-badge' ),
					self::MIN_SESSIONS
				)
			)
		);

		foreach ( $tables as $type => $info ) {
			if ( $groups[ $type ] ) {
				self::render_table( $type, $info[0], $info[1], $groups[ $type ] );
			}
		}

		echo '</div>';
	}

	/**
	 * @param string $type  range, cat or camp.
	 * @param string $title Section title.
	 * @param string $col   Title of the first column.
	 * @param array  $group Rows (key => sessions/clicks/sessions with a click).
	 */
	private static function render_table( $type, $title, $col, $group ) {
		$items = array();
		foreach ( $group as $key => $data ) {
			$label = self::label( $key );
			$rate  = $data['sessions'] > 0 ? min( 100, $data['click_sessions'] / $data['sessions'] * 100 ) : 0;

			$items[] = array(
				'key'      => $key,
				'label'    => $label['text'],
				'color'    => $label['color'],
				'sort'     => $label['sort'],
				'sessions' => $data['sessions'],
				'clicks'   => $data['clicks'],
				'csess'    => $data['click_sessions'],
				'rate'     => $rate,
				'reliable' => $data['sessions'] >= self::MIN_SESSIONS,
			);
		}

		// Ranges by lower bound; categories and campaigns by sessions.
		if ( 'range' === $type ) {
			usort(
				$items,
				function ( $a, $b ) {
					return $a['sort'] <=> $b['sort'];
				}
			);
		} else {
			usort(
				$items,
				function ( $a, $b ) {
					return $b['sessions'] <=> $a['sessions'];
				}
			);
		}

		// Best rate among the reliable rows (only if there is something to compare with).
		$best     = null;
		$reliable = array_filter(
			$items,
			function ( $i ) {
				return $i['reliable'];
			}
		);
		if ( count( $reliable ) >= 2 ) {
			$best = max( array_column( $reliable, 'rate' ) );
		}
		$max_rate = max( 1, max( array_column( $items, 'rate' ) ) );

		echo '<h2>' . esc_html( $title ) . '</h2>';
		echo '<table class="widefat striped vos-db-stats-table"><thead><tr>';
		printf(
			'<th>%s</th><th class="num">%s</th><th class="num">%s</th><th class="num">%s</th><th class="num">%s</th>',
			esc_html( $col ),
			esc_html__( 'Sessions', 'vos-discount-badge' ),
			esc_html__( 'Sessions with a click', 'vos-discount-badge' ),
			esc_html__( 'Click rate', 'vos-discount-badge' ),
			esc_html__( 'Clicks', 'vos-discount-badge' )
		);
		echo '</tr></thead><tbody>';

		foreach ( $items as $item ) {
			$swatch = $item['color'] ? '<span class="vos-db-swatch" style="background:' . esc_attr( $item['color'] ) . '"></span>' : '';
			$notes  = '';
			if ( ! $item['reliable'] ) {
				$notes .= sprintf(
					' <span class="vos-db-note vos-db-note-low" title="%s">%s</span>',
					/* translators: %d: minimum number of sessions for a reliable rate. */
					esc_attr( sprintf( __( 'Fewer than %d sessions: the rate is not reliable', 'vos-discount-badge' ), self::MIN_SESSIONS ) ),
					esc_html__( 'low data', 'vos-discount-badge' )
				);
			}
			if ( null !== $best && $item['reliable'] && $item['rate'] === $best ) {
				$notes .= ' <span class="vos-db-note vos-db-note-best">' . esc_html__( 'best rate', 'vos-discount-badge' ) . '</span>';
			}

			printf(
				'<tr class="%1$s"><td>%2$s%3$s%4$s</td><td class="num">%5$s</td><td class="num">%6$s</td><td class="num"><span class="vos-db-rate">%7$s</span><span class="vos-db-bar"><span style="width:%8$s%%"></span></span></td><td class="num">%9$s</td></tr>',
				$item['reliable'] ? '' : 'vos-db-low',
				$swatch, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				esc_html( $item['label'] ),
				$notes, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				esc_html( number_format_i18n( $item['sessions'] ) ),
				esc_html( number_format_i18n( $item['csess'] ) ),
				/* translators: %s: percentage number, e.g. 12.5 */
				esc_html( sprintf( __( '%s%%', 'vos-discount-badge' ), number_format_i18n( $item['rate'], 1 ) ) ),
				esc_attr( (string) round( $item['rate'] / $max_rate * 100 ) ),
				esc_html( number_format_i18n( $item['clicks'] ) )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * Human-readable label of a measurement key.
	 *
	 * @param string $key range:21-40, cat:12 or camp:45.
	 * @return array text, color (hex or ''), sort (sort key).
	 */
	private static function label( $key ) {
		list( $type, $value ) = array_pad( explode( ':', $key, 2 ), 2, '' );

		if ( 'range' === $type ) {
			list( $from, $to ) = array_map( 'intval', array_pad( explode( '-', $value, 2 ), 2, 0 ) );

			// Current color of that range, if it still matches one of the configured ones.
			$color  = '';
			$colors = VOS_DB_Settings::range_colors();
			foreach ( VOS_DB_Settings::ranges() as $i => $range ) {
				if ( $range['from'] === $from && $range['to'] === $to ) {
					$color = $colors[ $i ];
				}
			}

			return array(
				'text'  => VOS_DB_Settings::range_label( $from, $to ),
				'color' => $color,
				'sort'  => $from,
			);
		}

		$id = (int) $value;

		if ( 'cat' === $type ) {
			if ( 0 === $id ) {
				return array(
					'text'  => __( 'Default color (no rule)', 'vos-discount-badge' ),
					'color' => VOS_DB_Settings::category_default_color(),
					'sort'  => 0,
				);
			}

			$term  = get_term( $id, 'product_cat' );
			$color = '';
			foreach ( VOS_DB_Settings::category_rules() as $rule ) {
				if ( $rule['term_id'] === $id ) {
					$color = $rule['color'];
				}
			}
			return array(
				/* translators: %d: category ID. */
				'text'  => ( $term instanceof WP_Term ) ? $term->name : sprintf( __( 'Category #%d (deleted)', 'vos-discount-badge' ), $id ),
				'color' => $color,
				'sort'  => $id,
			);
		}

		// Campaign.
		$post = get_post( $id );
		if ( ! $post || VOS_DB_Campaigns::POST_TYPE !== $post->post_type ) {
			return array(
				/* translators: %d: campaign ID. */
				'text'  => sprintf( __( 'Campaign #%d (deleted)', 'vos-discount-badge' ), $id ),
				'color' => '',
				'sort'  => $id,
			);
		}

		$data = VOS_DB_Campaigns::get( $id );
		/* translators: %d: campaign ID. */
		$text = '' !== $post->post_title ? $post->post_title : sprintf( __( 'Campaign #%d', 'vos-discount-badge' ), $id );
		if ( '' !== $data['text'] ) {
			/* translators: 1: campaign title, 2: ribbon text. */
			$text = sprintf( __( '%1$s — “%2$s”', 'vos-discount-badge' ), $text, $data['text'] );
		}
		return array(
			'text'  => $text,
			'color' => $data['bg'],
			'sort'  => $id,
		);
	}
}
