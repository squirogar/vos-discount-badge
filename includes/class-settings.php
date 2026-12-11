<?php
defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings: a single option (array) in the database, sanitized on save.
 * Screen at WooCommerce > Discount badges.
 */
class VOS_DB_Settings {

	const OPTION = 'vos_db_settings';
	const GROUP  = 'vos_db_settings_group';
	const PAGE   = 'vos-discount-badge';

	const FONT_SIZE_MIN = 10;
	const FONT_SIZE_MAX = 32;
	const RANGE_MAX     = 10;

	/** @var array|null Settings already merged with the defaults (per-request memo). */
	private static $cache = null;

	/** @var string|false Settings screen hook. */
	private static $hook = false;

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );

		// options.php requires manage_options by default; manage_woocommerce is enough here.
		add_filter(
			'option_page_capability_' . self::GROUP,
			function () {
				return 'manage_woocommerce';
			}
		);
	}

	/* ---------------------------------------------------------------------
	 * Available values and options
	 * ------------------------------------------------------------------ */

	public static function defaults() {
		return array(
			'shape'       => 'pill',
			'font_size'   => 14,
			'font_style'  => 'bold',
			'font_family' => 'system',
			'animation'   => 'none',
			'range_count' => 1,
			// One color for each possible interval (10); the first N are used.
			'range_colors' => array( '#d63638', '#e8590c', '#f08c00', '#2f9e44', '#1c7ed6', '#7048e8', '#c2255c', '#0b7285', '#5f3dc4', '#495057' ),
			'analytics'   => 1,
			'analytics_skip_admins' => 1,
			'delete_on_uninstall' => 0,
			'color_mode'   => 'range',
			// Rules by parent category, in priority order: array( array( 'term_id' => int, 'color' => '#hex' ), ... ).
			'category_rules'         => array(),
			'category_default_color' => '#d63638',
		);
	}

	/** Valid slugs of each option. They are not translated: the front end uses them too. */
	const SHAPES      = array( 'pill', 'rectangle', 'circle', 'pennant', 'ribbon', 'semicircle', 'starburst', 'corner' );
	const FONT_STYLES = array( 'normal', 'bold', 'italic' );
	const ANIMATIONS  = array( 'none', 'pulse', 'shine', 'shake' );
	const COLOR_MODES = array( 'range', 'category' );

	/** CSS stacks of the system fonts (slug => stack). No external fonts. */
	const FONT_STACKS = array(
		'system'    => 'system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif',
		'arial'     => 'Arial, Helvetica, sans-serif',
		'verdana'   => 'Verdana, Geneva, sans-serif',
		'trebuchet' => '"Trebuchet MS", Tahoma, sans-serif',
		'georgia'   => 'Georgia, "Times New Roman", Times, serif',
		'mono'      => 'ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace',
	);

	/* Translatable labels (only used in the admin). */

	/** @return string[] Shapes (slug => label). */
	public static function shape_labels() {
		return array(
			'pill'       => __( 'Pill', 'vos-discount-badge' ),
			'rectangle'  => __( 'Rectangle', 'vos-discount-badge' ),
			'circle'     => __( 'Circle', 'vos-discount-badge' ),
			'pennant'    => __( 'Pointed tag', 'vos-discount-badge' ),
			'ribbon'     => __( 'Vertical ribbon', 'vos-discount-badge' ),
			'semicircle' => __( 'Semicircle', 'vos-discount-badge' ),
			'starburst'  => __( 'Wavy star', 'vos-discount-badge' ),
			'corner'     => __( 'Corner triangle', 'vos-discount-badge' ),
		);
	}

	/** @return string[] Text styles (slug => label). */
	public static function font_style_labels() {
		return array(
			'normal' => __( 'Normal', 'vos-discount-badge' ),
			'bold'   => __( 'Bold', 'vos-discount-badge' ),
			'italic' => __( 'Italic', 'vos-discount-badge' ),
		);
	}

	/** @return string[] System fonts (slug => label). */
	public static function font_family_labels() {
		return array(
			'system'    => __( 'System (default)', 'vos-discount-badge' ),
			'arial'     => 'Arial',
			'verdana'   => 'Verdana',
			'trebuchet' => 'Trebuchet',
			'georgia'   => __( 'Georgia (serif)', 'vos-discount-badge' ),
			'mono'      => __( 'Monospace', 'vos-discount-badge' ),
		);
	}

	/** @return string[] Animations (slug => label). */
	public static function animation_labels() {
		return array(
			'none'  => __( 'No animation', 'vos-discount-badge' ),
			'pulse' => __( 'Pulse', 'vos-discount-badge' ),
			'shine' => __( 'Shine', 'vos-discount-badge' ),
			'shake' => __( 'Gentle shake', 'vos-discount-badge' ),
		);
	}

	/** @return string[] Color modes (slug => label). */
	public static function color_mode_labels() {
		return array(
			'range'    => __( 'By percentage range', 'vos-discount-badge' ),
			'category' => __( 'By category', 'vos-discount-badge' ),
		);
	}

	/**
	 * Text of a percentage range, e.g. "21% – 40%".
	 *
	 * @param int|string $from Lower bound.
	 * @param int|string $to   Upper bound.
	 * @return string
	 */
	public static function range_label( $from, $to ) {
		/* translators: 1: lower bound of a percentage range, 2: upper bound. */
		return sprintf( __( '%1$s%% – %2$s%%', 'vos-discount-badge' ), $from, $to );
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	/** Full settings or a single value. */
	public static function get( $key = null ) {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		if ( null === $key ) {
			return self::$cache;
		}
		return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null;
	}

	/**
	 * Whether the person viewing the page now has to be measured. Requires analytics to be enabled and,
	 * if so requested, that the visitor is not a shop manager.
	 */
	public static function analytics_tracking_active() {
		static $memo = array();

		$skip_admins = (bool) self::get( 'analytics_skip_admins' );
		$key         = (int) self::analytics_enabled() . (int) $skip_admins;
		if ( ! isset( $memo[ $key ] ) ) {
			$memo[ $key ] = self::analytics_enabled() && ! ( $skip_admins && current_user_can( 'manage_woocommerce' ) );
		}
		return $memo[ $key ];
	}

	/** Whether all data should be deleted when the plugin is uninstalled. */
	public static function delete_on_uninstall() {
		return (bool) self::get( 'delete_on_uninstall' );
	}

	/** Whether click analytics is enabled. */
	public static function analytics_enabled() {
		return (bool) self::get( 'analytics' );
	}

	/** Saved value if it is still a valid option; otherwise the default value. */
	private static function choice( $key, $slugs ) {
		$value = (string) self::get( $key );
		return in_array( $value, $slugs, true ) ? $value : self::defaults()[ $key ];
	}

	public static function shape() {
		return self::choice( 'shape', self::SHAPES );
	}

	public static function font_style() {
		return self::choice( 'font_style', self::FONT_STYLES );
	}

	public static function font_family() {
		return self::choice( 'font_family', array_keys( self::FONT_STACKS ) );
	}

	public static function animation() {
		return self::choice( 'animation', self::ANIMATIONS );
	}

	public static function font_size() {
		$size = absint( self::get( 'font_size' ) );
		if ( ! $size ) {
			$size = self::defaults()['font_size'];
		}
		return max( self::FONT_SIZE_MIN, min( self::FONT_SIZE_MAX, $size ) );
	}

	/** Number of intervals (1 to 10). */
	public static function range_count() {
		$count = absint( self::get( 'range_count' ) );
		if ( ! $count ) {
			$count = self::defaults()['range_count'];
		}
		return max( 1, min( self::RANGE_MAX, $count ) );
	}

	/** The 10 saved colors (valid hex; if one is missing, the default). */
	public static function range_colors() {
		$saved    = self::get( 'range_colors' );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = self::defaults()['range_colors'];
		$out      = array();

		for ( $i = 0; $i < self::RANGE_MAX; $i++ ) {
			$hex       = isset( $saved[ $i ] ) ? sanitize_hex_color( (string) $saved[ $i ] ) : '';
			$out[ $i ] = $hex ? $hex : $defaults[ $i ];
		}
		return $out;
	}

	/**
	 * Automatically calculated ranges: N runs of contiguous integers covering 1-100,
	 * with no gaps or overlaps (e.g. with 3: 1-33, 34-66, 67-100).
	 *
	 * @return array[] Each element: array( 'from' => int, 'to' => int ).
	 */
	public static function ranges() {
		$count = self::range_count();
		$out   = array();
		$prev  = 0;

		for ( $i = 1; $i <= $count; $i++ ) {
			$end   = (int) floor( $i * 100 / $count );
			$out[] = array(
				'from' => $prev + 1,
				'to'   => $end,
			);
			$prev  = $end;
		}
		return $out;
	}

	/**
	 * All the ranges ranges() can generate with 1 to 10 intervals, as "from-to".
	 * They are used to validate the keys that reach analytics: this way only a few dozen
	 * possible range keys exist, not thousands.
	 *
	 * @return string[]
	 */
	public static function possible_range_labels() {
		static $labels = null;

		if ( null === $labels ) {
			$found = array();
			for ( $count = 1; $count <= self::RANGE_MAX; $count++ ) {
				$prev = 0;
				for ( $i = 1; $i <= $count; $i++ ) {
					$end                                = (int) floor( $i * 100 / $count );
					$found[ ( $prev + 1 ) . '-' . $end ] = true;
					$prev                               = $end;
				}
			}
			$labels = array_keys( $found );
		}
		return $labels;
	}

	/**
	 * Interval number (1-based) a whole-number percentage belongs to.
	 * Equivalent to finding the first run whose end is >= the percentage.
	 */
	public static function range_index( $percent ) {
		$count   = self::range_count();
		$percent = max( 1, min( 100, (int) $percent ) );
		return max( 1, min( $count, intdiv( $percent * $count + 99, 100 ) ) );
	}

	public static function color_mode() {
		return self::choice( 'color_mode', self::COLOR_MODES );
	}

	/** Color for products without a category rule. */
	public static function category_default_color() {
		$hex = sanitize_hex_color( (string) self::get( 'category_default_color' ) );
		return $hex ? $hex : self::defaults()['category_default_color'];
	}

	/** Saved rules, in priority order (only entries with a valid ID and color). */
	public static function category_rules() {
		$saved = self::get( 'category_rules' );
		$out   = array();

		if ( ! is_array( $saved ) ) {
			return $out;
		}
		foreach ( $saved as $rule ) {
			$term_id = isset( $rule['term_id'] ) ? absint( $rule['term_id'] ) : 0;
			$hex     = isset( $rule['color'] ) ? sanitize_hex_color( (string) $rule['color'] ) : '';
			if ( $term_id && $hex ) {
				$out[] = array(
					'term_id' => $term_id,
					'color'   => $hex,
				);
			}
		}
		return $out;
	}

	/** Top-level category of a term (a subcategory resolves to its parent). */
	private static function root_category_id( $term_id ) {
		static $memo = array();

		if ( ! isset( $memo[ $term_id ] ) ) {
			$ancestors         = get_ancestors( $term_id, 'product_cat', 'taxonomy' );
			$memo[ $term_id ] = $ancestors ? (int) end( $ancestors ) : (int) $term_id;
		}
		return $memo[ $term_id ];
	}

	/**
	 * ID of the parent category of the first rule (by priority) that matches the
	 * product, or 0 if none matches.
	 */
	public static function category_rule_id( $product ) {
		static $memo = array();

		if ( ! $product instanceof WC_Product ) {
			return 0;
		}
		$product_id = $product->get_id();
		if ( isset( $memo[ $product_id ] ) ) {
			return $memo[ $product_id ];
		}

		$roots = array();
		foreach ( $product->get_category_ids() as $term_id ) {
			$roots[ self::root_category_id( (int) $term_id ) ] = true;
		}

		$found = 0;
		foreach ( self::category_rules() as $rule ) {
			if ( isset( $roots[ $rule['term_id'] ] ) ) {
				$found = $rule['term_id'];
				break;
			}
		}

		$memo[ $product_id ] = $found;
		return $found;
	}

	/**
	 * Badge color CSS class according to the active mode.
	 *
	 * @param int             $percent Whole-number percentage.
	 * @param WC_Product|null $product Product (only needed in category mode).
	 */
	public static function color_class( $percent, $product = null ) {
		if ( 'category' === self::color_mode() ) {
			$term_id = self::category_rule_id( $product );
			return $term_id ? 'vos-db-badge--cat-' . $term_id : 'vos-db-badge--cat-default';
		}
		return 'vos-db-badge--range-' . self::range_index( $percent );
	}

	/**
	 * Analytics key of a badge: percentage range (range:21-40) or, in category
	 * mode, the parent category whose color it uses (cat:12; cat:0 = default color).
	 *
	 * @param int             $percent Whole-number percentage.
	 * @param WC_Product|null $product Product (needed in category mode).
	 * @return string
	 */
	public static function analytics_key( $percent, $product = null ) {
		if ( 'category' === self::color_mode() ) {
			return 'cat:' . (int) self::category_rule_id( $product );
		}

		$ranges = self::ranges();
		$range  = $ranges[ self::range_index( $percent ) - 1 ];
		return 'range:' . $range['from'] . '-' . $range['to'];
	}

	/**
	 * Inline CSS: typography variables and the color of each active interval.
	 * All values come from closed lists, bounded integers or validated hex.
	 */
	public static function inline_css() {
		$style = self::font_style();

		$css = sprintf(
			':root{--vos-db-font-size:%dpx;--vos-db-font-family:%s;--vos-db-font-weight:%d;--vos-db-font-style:%s;}',
			self::font_size(),
			self::FONT_STACKS[ self::font_family() ],
			'bold' === $style ? 700 : 400,
			'italic' === $style ? 'italic' : 'normal'
		);

		if ( 'category' === self::color_mode() ) {
			$css .= sprintf( '.vos-db-badge--cat-default{--vos-db-color:%s;}', self::category_default_color() );
			foreach ( self::category_rules() as $rule ) {
				$css .= sprintf( '.vos-db-badge--cat-%d{--vos-db-color:%s;}', $rule['term_id'], $rule['color'] );
			}
			return $css;
		}

		$count = self::range_count();
		foreach ( self::range_colors() as $i => $hex ) {
			if ( $i >= $count ) {
				break;
			}
			$css .= sprintf( '.vos-db-badge--range-%d{--vos-db-color:%s;}', $i + 1, $hex );
		}

		return $css;
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	public static function menu() {
		self::$hook = add_submenu_page(
			'woocommerce',
			__( 'Discount badges', 'vos-discount-badge' ),
			__( 'Discount badges', 'vos-discount-badge' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * @param mixed $input Data submitted by the form.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$out   = self::defaults();
		$input = is_array( $input ) ? $input : array();

		$lists = array(
			'shape'       => self::SHAPES,
			'font_style'  => self::FONT_STYLES,
			'font_family' => array_keys( self::FONT_STACKS ),
			'animation'   => self::ANIMATIONS,
		);
		foreach ( $lists as $key => $slugs ) {
			$value = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : '';
			if ( in_array( $value, $slugs, true ) ) {
				$out[ $key ] = $value;
			}
		}

		$size = isset( $input['font_size'] ) ? absint( $input['font_size'] ) : 0;
		if ( $size ) {
			$out['font_size'] = max( self::FONT_SIZE_MIN, min( self::FONT_SIZE_MAX, $size ) );
		}

		$count = isset( $input['range_count'] ) ? absint( $input['range_count'] ) : 0;
		if ( $count ) {
			$out['range_count'] = max( 1, min( self::RANGE_MAX, $count ) );
		}

		$colors = ( isset( $input['range_colors'] ) && is_array( $input['range_colors'] ) ) ? $input['range_colors'] : array();
		for ( $i = 0; $i < self::RANGE_MAX; $i++ ) {
			$hex = isset( $colors[ $i ] ) ? sanitize_hex_color( (string) $colors[ $i ] ) : '';
			if ( $hex ) {
				$out['range_colors'][ $i ] = strtolower( $hex );
			}
		}

		// Checkbox: if it does not arrive in the form, it is unchecked.
		$out['analytics'] = empty( $input['analytics'] ) ? 0 : 1;
		$out['analytics_skip_admins'] = empty( $input['analytics_skip_admins'] ) ? 0 : 1;
		$out['delete_on_uninstall'] = empty( $input['delete_on_uninstall'] ) ? 0 : 1;

		$mode = isset( $input['color_mode'] ) ? sanitize_key( $input['color_mode'] ) : '';
		if ( in_array( $mode, self::COLOR_MODES, true ) ) {
			$out['color_mode'] = $mode;
		}

		$default_color = isset( $input['category_default_color'] ) ? sanitize_hex_color( (string) $input['category_default_color'] ) : '';
		if ( $default_color ) {
			$out['category_default_color'] = strtolower( $default_color );
		}

		// Rules: only existing parent categories, no duplicates, in the order received.
		$out['category_rules'] = array();
		$seen                  = array();
		$rules                 = ( isset( $input['category_rules'] ) && is_array( $input['category_rules'] ) ) ? $input['category_rules'] : array();
		foreach ( $rules as $rule ) {
			$term_id = isset( $rule['term_id'] ) ? absint( $rule['term_id'] ) : 0;
			if ( ! $term_id || isset( $seen[ $term_id ] ) ) {
				continue;
			}
			$term = get_term( $term_id, 'product_cat' );
			if ( ! $term instanceof WP_Term || 0 !== (int) $term->parent ) {
				continue;
			}
			$hex                     = isset( $rule['color'] ) ? sanitize_hex_color( (string) $rule['color'] ) : '';
			$seen[ $term_id ]        = true;
			$out['category_rules'][] = array(
				'term_id' => $term_id,
				'color'   => $hex ? strtolower( $hex ) : $out['category_default_color'],
			);
		}

		self::$cache = null;
		return $out;
	}

	public static function enqueue( $hook ) {
		if ( ! self::$hook || $hook !== self::$hook ) {
			return;
		}

		// The badge CSS is reused for the previews.
		wp_enqueue_style( 'vos-db-badge', VOS_DB_URL . 'assets/css/badge.css', array(), vos_db_asset_version( 'assets/css/badge.css' ) );
		wp_add_inline_style( 'vos-db-badge', self::inline_css() );
		wp_enqueue_style( 'vos-db-admin', VOS_DB_URL . 'assets/css/admin.css', array( 'vos-db-badge' ), vos_db_asset_version( 'assets/css/admin.css' ) );

		// WordPress color picker (included in core, no external dependencies).
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'vos-db-admin', VOS_DB_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable', 'wp-color-picker' ), vos_db_asset_version( 'assets/js/admin.js' ), true );

		wp_localize_script(
			'vos-db-admin',
			'vosDbAdmin',
			array(
				'fonts' => self::FONT_STACKS,
				'i18n'  => array(
					'noRule'     => __( 'No rule (default color)', 'vos-discount-badge' ),
					// Template with {from} and {to}, which the JS replaces when it recalculates the ranges.
					'rangeLabel' => self::range_label( '{from}', '{to}' ),
				),
			)
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$shape     = self::shape();
		$animation = self::animation();
		$name      = esc_attr( self::OPTION );

		echo '<div class="wrap"><h1>' . esc_html__( 'Discount badges', 'vos-discount-badge' ) . '</h1><div class="vos-db-layout"><div class="vos-db-main">';
		echo '<form method="post" action="options.php" id="vos-db-form">';
		settings_fields( self::GROUP );

		// Shape.
		echo '<h2>' . esc_html__( 'Shape', 'vos-discount-badge' ) . '</h2><div class="vos-db-shapes">';
		foreach ( self::shape_labels() as $slug => $label ) {
			self::render_option( 'shape', $slug, $label, $shape, VOS_DB_Renderer::badge_html( 25, $slug, 'none' ) );
		}
		echo '</div>';

		// Color: by percentage range or by category.
		$mode   = self::color_mode();
		$count  = self::range_count();
		$ranges = self::ranges();
		$colors = self::range_colors();

		echo '<h2>' . esc_html__( 'Color', 'vos-discount-badge' ) . '</h2><p>';
		foreach ( self::color_mode_labels() as $slug => $label ) {
			printf(
				'<label style="margin-right:24px"><input type="radio" class="vos-db-mode" name="%s[color_mode]" value="%s" %s> %s</label>',
				$name, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				esc_attr( $slug ),
				checked( $mode, $slug, false ),
				esc_html( $label )
			);
		}
		echo '</p>';

		// Panel: ranges.
		printf( '<div class="vos-db-panel vos-db-panel-range"%s>', 'range' === $mode ? '' : ' style="display:none"' );
		printf(
			'<p><label for="vos-db-range-count">%s</label> <input type="number" id="vos-db-range-count" name="%s[range_count]" value="%d" min="1" max="%d" step="1" class="small-text"></p>',
			esc_html__( 'Number of intervals', 'vos-discount-badge' ),
			$name, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			(int) $count,
			(int) self::RANGE_MAX
		);
		echo '<p class="description">' . esc_html__( 'Ranges are calculated automatically by splitting 1% to 100% into parts that are as equal as possible, with no gaps or overlaps.', 'vos-discount-badge' ) . '</p>';
		printf(
			'<table class="widefat striped vos-db-ranges"><thead><tr><th>%s</th><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody>',
			esc_html__( 'Interval', 'vos-discount-badge' ),
			esc_html__( 'Range', 'vos-discount-badge' ),
			esc_html__( 'Color', 'vos-discount-badge' ),
			esc_html__( 'Preview', 'vos-discount-badge' )
		);

		for ( $i = 0; $i < self::RANGE_MAX; $i++ ) {
			$range = isset( $ranges[ $i ] ) ? $ranges[ $i ] : array(
				'from' => 1,
				'to'   => 1,
			);
			printf(
				'<tr class="vos-db-range-row" data-index="%1$d"%2$s><td>%1$d</td><td class="vos-db-range-label">%3$s</td><td><input type="text" class="vos-db-color" name="%4$s[range_colors][%5$d]" value="%6$s"></td><td>%7$s</td></tr>',
				(int) ( $i + 1 ),
				$i >= $count ? ' style="display:none"' : '',
				esc_html( self::range_label( $range['from'], $range['to'] ) ),
				$name, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				(int) $i,
				esc_attr( $colors[ $i ] ),
				VOS_DB_Renderer::badge_html( $range['to'], $shape, 'none' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped in badge_html().
			);
		}
		echo '</tbody></table></div>';

		// Panel: categories.
		printf( '<div class="vos-db-panel vos-db-panel-category"%s>', 'category' === $mode ? '' : ' style="display:none"' );
		self::render_category_panel();
		echo '</div>';

		// Typography.
		echo '<h2>' . esc_html__( 'Typography', 'vos-discount-badge' ) . '</h2><table class="form-table" role="presentation"><tbody>';

		printf(
			'<tr><th scope="row"><label for="vos-db-font-size">%s</label></th><td><input type="number" id="vos-db-font-size" name="%s[font_size]" value="%d" min="%d" max="%d" step="1" class="small-text"> px</td></tr>',
			esc_html__( 'Size', 'vos-discount-badge' ),
			$name, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			(int) self::font_size(),
			(int) self::FONT_SIZE_MIN,
			(int) self::FONT_SIZE_MAX
		);

		printf(
			'<tr><th scope="row"><label for="vos-db-font-style">%s</label></th><td>%s</td></tr>',
			esc_html__( 'Style', 'vos-discount-badge' ),
			self::select_html( 'vos-db-font-style', 'font_style', self::font_style_labels(), self::font_style() ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in select_html().
		);

		printf(
			'<tr><th scope="row"><label for="vos-db-font-family">%s</label></th><td>%s<p class="description">%s</p></td></tr>',
			esc_html__( 'Font', 'vos-discount-badge' ),
			self::select_html( 'vos-db-font-family', 'font_family', self::font_family_labels(), self::font_family() ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in select_html().
			esc_html__( 'System fonts only; no external font is loaded.', 'vos-discount-badge' )
		);

		echo '</tbody></table>';

		// Animation (the preview uses the active shape).
		echo '<h2>' . esc_html__( 'Animation', 'vos-discount-badge' ) . '</h2><div class="vos-db-shapes">';
		foreach ( self::animation_labels() as $slug => $label ) {
			self::render_option( 'animation', $slug, $label, $animation, VOS_DB_Renderer::badge_html( 25, $shape, $slug ) );
		}
		echo '</div>';

		// Analytics.
		echo '<h2>' . esc_html__( 'Analytics', 'vos-discount-badge' ) . '</h2>';
		printf(
			'<p><label><input type="checkbox" name="%s[analytics]" value="1" %s> %s</label></p>',
			esc_attr( self::OPTION ),
			checked( self::analytics_enabled(), true, false ),
			esc_html__( 'Enable click analytics', 'vos-discount-badge' )
		);
		echo '<p class="description">' . esc_html__( 'Counts clicks on products with a badge or ribbon, without storing personal data. It uses a first-party session cookie (30 minutes); depending on your country it may require a cookie notice.', 'vos-discount-badge' ) . '</p>';
		printf(
			'<p><label><input type="checkbox" name="%s[analytics_skip_admins]" value="1" %s> %s</label></p>',
			esc_attr( self::OPTION ),
			checked( (bool) self::get( 'analytics_skip_admins' ), true, false ),
			esc_html__( 'Do not count visits from administrators and shop managers', 'vos-discount-badge' )
		);
		printf(
			'<p><a href="%s">%s</a></p>',
			esc_url( VOS_DB_Stats_Page::url() ),
			esc_html__( 'View badge statistics', 'vos-discount-badge' )
		);

		// Data on uninstall.
		echo '<h2>' . esc_html__( 'Data', 'vos-discount-badge' ) . '</h2>';
		printf(
			'<p><label><input type="checkbox" name="%s[delete_on_uninstall]" value="1" %s> %s</label></p>',
			esc_attr( self::OPTION ),
			checked( self::delete_on_uninstall(), true, false ),
			esc_html__( 'Delete all data when the plugin is uninstalled', 'vos-discount-badge' )
		);
		echo '<p class="description">' . esc_html__( 'Removes the settings, ribbon campaigns and statistics when you delete the plugin from the Plugins screen. Left unchecked (default), the data is kept in case you reinstall it.', 'vos-discount-badge' ) . '</p>';

		submit_button();
		echo '</form></div>';

		self::render_live_preview();
		echo '</div></div>';
	}

	/** Panel of color rules by parent category. */
	private static function render_category_panel() {
		$name  = esc_attr( self::OPTION );
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => 0,
				'hide_empty' => false,
			)
		);

		$parents = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$parents[ (int) $term->term_id ] = $term->name;
			}
		}

		echo '<p class="description">' . esc_html__( 'Parent categories only. If a product is in several, the first one in this list is used; drag the rows to change the priority. A product that is only in a subcategory takes the color of its parent category.', 'vos-discount-badge' ) . '</p>';

		echo '<ul id="vos-db-rules" class="vos-db-rules">';
		$i = 0;
		foreach ( self::category_rules() as $rule ) {
			if ( ! isset( $parents[ $rule['term_id'] ] ) ) {
				continue;
			}
			echo self::rule_row_html( $i++, $rule['term_id'], $parents[ $rule['term_id'] ], $rule['color'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in rule_row_html().
		}
		echo '</ul>';

		echo '<p class="vos-db-rules-empty description">' . esc_html__( 'No rules: every category uses the default color.', 'vos-discount-badge' ) . '</p>';

		echo '<p><select id="vos-db-rule-select">';
		foreach ( $parents as $term_id => $term_name ) {
			printf( '<option value="%d">%s</option>', (int) $term_id, esc_html( $term_name ) );
		}
		printf(
			'</select> <button type="button" class="button" id="vos-db-rule-add">%s</button></p>',
			esc_html__( 'Add category', 'vos-discount-badge' )
		);

		printf(
			'<p><label for="vos-db-cat-default"><strong>%s</strong> %s</label><br><input type="text" id="vos-db-cat-default" class="vos-db-color" name="%s[category_default_color]" value="%s"></p>',
			esc_html__( 'Default color', 'vos-discount-badge' ),
			esc_html__( '(all other categories)', 'vos-discount-badge' ),
			$name, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			esc_attr( self::category_default_color() )
		);

		// Inert template for the rows that the JS adds.
		echo '<template id="vos-db-rule-template">' . self::rule_row_html( '__INDEX__', '__TERM__', '__NAME__', '__COLOR__' ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in rule_row_html().
	}

	/** Row of a category rule (everything escaped). */
	private static function rule_row_html( $index, $term_id, $term_name, $color ) {
		$field = esc_attr( self::OPTION ) . '[category_rules][' . esc_attr( (string) $index ) . ']';

		return sprintf(
			'<li class="vos-db-rule" data-term="%1$s"><span class="vos-db-rule-handle dashicons dashicons-menu" title="%5$s"></span><span class="vos-db-rule-order"></span><span class="vos-db-rule-name">%2$s</span><input type="hidden" name="%3$s[term_id]" value="%1$s"><input type="text" class="vos-db-color" name="%3$s[color]" value="%4$s"><button type="button" class="button-link vos-db-rule-remove">%6$s</button></li>',
			esc_attr( (string) $term_id ),
			esc_html( $term_name ),
			$field,
			esc_attr( $color ),
			esc_attr__( 'Drag to change the priority', 'vos-discount-badge' ),
			esc_html__( 'Remove', 'vos-discount-badge' )
		);
	}

	/** Side panel with the badge over a sample image; the JS updates it without saving. */
	private static function render_live_preview() {
		echo '<aside class="vos-db-live"><h2>' . esc_html__( 'Live preview', 'vos-discount-badge' ) . '</h2>';
		printf(
			'<div class="vos-db-live-stage"><span class="vos-db-wrap vos-db-live-image" data-label="%s">',
			esc_attr__( 'Product image', 'vos-discount-badge' )
		);
		echo VOS_DB_Renderer::badge_html( 25 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped in badge_html().
		echo '</span></div>';
		printf(
			'<p><label for="vos-db-live-percent">%s</label> <input type="number" id="vos-db-live-percent" value="25" min="1" max="100" step="1" class="small-text"> %%</p>',
			esc_html__( 'Test percentage', 'vos-discount-badge' )
		);
		printf(
			'<p class="vos-db-live-cat-field" style="display:none"><label for="vos-db-live-cat">%s</label><br><select id="vos-db-live-cat"></select></p>',
			esc_html__( 'Test category', 'vos-discount-badge' )
		);
		echo '<p class="description">' . esc_html__( 'Changes show up here instantly, without saving. They are applied to your shop when you click Save Changes.', 'vos-discount-badge' ) . '</p>';
		echo '</aside>';
	}

	/**
	 * Radio option with preview.
	 *
	 * @param string $key     Setting key.
	 * @param string $slug    Option value.
	 * @param string $label   Label.
	 * @param string $current Active value.
	 * @param string $preview Preview HTML (already escaped).
	 */
	private static function render_option( $key, $slug, $label, $current, $preview ) {
		printf(
			'<label class="vos-db-shape-option"><span class="vos-db-shape-preview">%s</span><span><input type="radio" name="%s[%s]" value="%s" %s> %s</span></label>',
			$preview, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped in badge_html().
			esc_attr( self::OPTION ),
			esc_attr( $key ),
			esc_attr( $slug ),
			checked( $current, $slug, false ),
			esc_html( $label )
		);
	}

	/** <select> with slug => label options, everything escaped. */
	private static function select_html( $id, $key, $options, $current ) {
		$html = sprintf( '<select id="%s" name="%s[%s]">', esc_attr( $id ), esc_attr( self::OPTION ), esc_attr( $key ) );
		foreach ( $options as $slug => $label ) {
			$html .= sprintf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $slug ),
				selected( $current, $slug, false ),
				esc_html( $label )
			);
		}
		return $html . '</select>';
	}
}
