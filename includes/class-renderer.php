<?php
defined( 'ABSPATH' ) || exit;

/**
 * Badge rendering for classic themes (shop loop, archives, shortcodes, related products).
 *
 * The badge is injected by wrapping the product image in a container with
 * position:relative, so it is anchored to the image without depending on the theme CSS.
 */
class VOS_DB_Renderer {

	/** Container of the standard WooCommerce gallery (single product page). */
	const GALLERY_PATTERN = '/<div\b[^>]*\bclass="[^"]*\bwoocommerce-product-gallery\b[^"]*"[^>]*>/';

	/** Container of the "Product image" block (block themes). */
	const BLOCK_IMAGE_PATTERN = '/<div\b[^>]*\bclass="[^"]*\bwc-block-components-product-image\b[^"]*"[^>]*>/';

	/** @var int ID of the product of the current loop item (0 outside the loop). */
	private static $current_id = 0;

	/** @var bool Avoids duplicating the badge if the theme requests the image more than once. */
	private static $wrapped = false;

	/** @var string|null HTML of the single product badge while the gallery is being captured. */
	private static $gallery_badge = null;

	public static function init() {
		// Hide the native "Sale!" badge.
		add_filter( 'woocommerce_sale_flash', '__return_empty_string', 99 );

		// Classic loop: content-product.php fires these hooks for every product.
		add_action( 'woocommerce_before_shop_loop_item', array( __CLASS__, 'loop_start' ), 1 );
		add_action( 'woocommerce_after_shop_loop_item', array( __CLASS__, 'loop_end' ), 99 );
		add_filter( 'woocommerce_product_get_image', array( __CLASS__, 'wrap_loop_image' ), 10, 2 );

		// Block themes: the classic hooks do not run, so the blocks are intercepted.
		add_filter( 'render_block', array( __CLASS__, 'filter_block' ), 10, 3 );

		// Single product page: the gallery output is captured (priority 20) to insert the badge.
		add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'gallery_start' ), 19 );
		add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'gallery_end' ), 21 );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue() {
		wp_enqueue_style(
			'vos-db-badge',
			VOS_DB_URL . 'assets/css/badge.css',
			array(),
			vos_db_asset_version( 'assets/css/badge.css' )
		);
		wp_add_inline_style( 'vos-db-badge', VOS_DB_Settings::inline_css() );

		// Click analytics: always on WooCommerce pages (a listing can start empty
		// and be filled via AJAX); elsewhere, only if some badge or ribbon ends up being rendered.
		if ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) {
			self::enqueue_stats();
		}
	}

	/** @var bool The analytics script has already been enqueued in this request. */
	private static $stats_enqueued = false;

	/** Enqueues the analytics script (only once and only if the visitor has to be measured). */
	private static function enqueue_stats() {
		if ( self::$stats_enqueued || ! VOS_DB_Settings::analytics_tracking_active() ) {
			return;
		}
		self::$stats_enqueued = true;

		wp_enqueue_script( 'vos-db-stats', VOS_DB_URL . 'assets/js/stats.js', array(), vos_db_asset_version( 'assets/js/stats.js' ), true );
		wp_add_inline_script(
			'vos-db-stats',
			'window.vosDbStats = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( VOS_DB_Stats::REST_NAMESPACE . '/event' ) ),
					'ttl'      => 30 * MINUTE_IN_SECONDS,
				)
			) . ';',
			'before'
		);
	}

	public static function loop_start() {
		global $product;
		self::$current_id = ( $product instanceof WC_Product ) ? $product->get_id() : 0;
		self::$wrapped    = false;
	}

	public static function loop_end() {
		self::$current_id = 0;
		self::$wrapped    = false;
	}

	/**
	 * @param string     $image   Image HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function wrap_loop_image( $image, $product ) {
		if ( self::$wrapped || ! self::$current_id || ! $product instanceof WC_Product ) {
			return $image;
		}
		if ( $product->get_id() !== self::$current_id ) {
			return $image;
		}

		$html = self::overlay_html( $product, true );
		if ( '' === $html ) {
			return $image;
		}

		self::$wrapped = true;

		return '<span class="vos-db-wrap">' . $html . $image . '</span>';
	}

	/**
	 * Starts capturing the gallery if the product has a badge.
	 */
	public static function gallery_start() {
		global $product;
		self::$gallery_badge = null;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$percent = VOS_DB_Calculator::get_percent( $product );
		if ( null === $percent ) {
			return;
		}

		self::$gallery_badge = self::product_badge_html( $product, $percent );
		ob_start();
	}

	/**
	 * Inserts the badge as a direct child of the gallery container
	 * (sibling of the slider, so it does not move with the slides).
	 * If the theme does not use the standard WooCommerce gallery, the HTML is returned untouched.
	 */
	public static function gallery_end() {
		if ( null === self::$gallery_badge ) {
			return;
		}

		$html  = ob_get_clean();
		$badge = self::$gallery_badge;

		self::$gallery_badge = null;

		$html = self::inject( (string) $html, self::GALLERY_PATTERN, $badge );

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce HTML + badge already escaped.
	}

	/**
	 * Block themes: inserts the badge in the product image block and in the single
	 * product template gallery, and removes the native "Sale" block.
	 *
	 * @param string        $content Block output.
	 * @param array         $block   Parsed block.
	 * @param WP_Block|null $instance Block instance (with the post context).
	 * @return string
	 */
	public static function filter_block( $content, $block, $instance = null ) {
		if ( is_admin() || empty( $block['blockName'] ) ) {
			return $content;
		}

		// The temporary ribbon only goes in listings: not in the single product page gallery.
		$with_ribbon = false;

		switch ( $block['blockName'] ) {
			case 'woocommerce/product-sale-badge':
				return '';
			case 'woocommerce/product-image':
				$pattern     = self::BLOCK_IMAGE_PATTERN;
				$with_ribbon = true;
				break;
			case 'woocommerce/product-image-gallery':
				$pattern = self::GALLERY_PATTERN;
				break;
			default:
				return $content;
		}

		if ( '' === $content || false !== strpos( $content, 'vos-db-badge' ) || false !== strpos( $content, 'vos-db-ribbon' ) ) {
			return $content;
		}

		$product = self::block_product( $instance );
		if ( ! $product ) {
			return $content;
		}

		// If the image block is the one of the single product page's own product, no ribbon.
		if ( $with_ribbon && function_exists( 'is_product' ) && is_product() && (int) get_queried_object_id() === $product->get_id() ) {
			$with_ribbon = false;
		}

		$html = self::overlay_html( $product, $with_ribbon );
		if ( '' === $html ) {
			return $content;
		}

		return self::inject( $content, $pattern, $html );
	}

	/**
	 * Product from the block context (postId) or, if missing, from the current post.
	 *
	 * @param WP_Block|null $instance Block instance.
	 * @return WC_Product|null
	 */
	private static function block_product( $instance ) {
		$id = 0;
		if ( $instance instanceof WP_Block && ! empty( $instance->context['postId'] ) ) {
			$id = (int) $instance->context['postId'];
		}
		if ( ! $id ) {
			$id = (int) get_the_ID();
		}
		if ( ! $id || 'product' !== get_post_type( $id ) ) {
			return null;
		}

		$product = wc_get_product( $id );
		return $product instanceof WC_Product ? $product : null;
	}

	/**
	 * Inserts the badge right after the first tag that matches the pattern.
	 * If it does not match (different markup), the HTML is returned untouched.
	 */
	private static function inject( $html, $pattern, $badge ) {
		return preg_replace_callback(
			$pattern,
			function ( $m ) use ( $badge ) {
				return $m[0] . $badge;
			},
			$html,
			1
		);
	}

	/**
	 * HTML overlaid on a product's image: discount badge and, if requested,
	 * the ribbon of the active campaign that applies to it. Empty string if there is nothing to show.
	 *
	 * @param WC_Product $product     Producto.
	 * @param bool       $with_ribbon Include the temporary ribbon.
	 * @return string
	 */
	private static function overlay_html( $product, $with_ribbon ) {
		$html = '';

		$percent = VOS_DB_Calculator::get_percent( $product );
		if ( null !== $percent ) {
			$html .= self::product_badge_html( $product, $percent );
		}

		if ( $with_ribbon ) {
			$campaign = VOS_DB_Campaigns::for_product( $product );
			if ( $campaign ) {
				$html .= self::ribbon_html( $campaign );
			}
		}

		return $html;
	}

	/**
	 * Temporary ribbon of a campaign (colors already validated as hex).
	 *
	 * @param array $campaign Campaign data (VOS_DB_Campaigns::get()).
	 * @return string
	 */
	public static function ribbon_html( $campaign ) {
		$key = ( VOS_DB_Settings::analytics_tracking_active() && ! empty( $campaign['id'] ) ) ? 'camp:' . (int) $campaign['id'] : null;

		return sprintf(
			'<span class="vos-db-ribbon"%s style="--vos-db-ribbon-bg:%s;--vos-db-ribbon-fg:%s">%s</span>',
			self::key_attr( $key ),
			esc_attr( $campaign['bg'] ),
			esc_attr( $campaign['fg'] ),
			esc_html( $campaign['text'] )
		);
	}

	/** data-vos-key attribute (empty if there is no key). */
	private static function key_attr( $key ) {
		if ( null === $key || '' === $key ) {
			return '';
		}

		// There is something to measure on this page: make sure the script is loaded.
		self::enqueue_stats();

		return ' data-vos-key="' . esc_attr( $key ) . '"';
	}

	/**
	 * Badge of a specific product (the color may depend on its categories).
	 *
	 * @param WC_Product $product Product.
	 * @param int        $percent Whole-number percentage.
	 * @return string
	 */
	public static function product_badge_html( $product, $percent ) {
		$key = VOS_DB_Settings::analytics_tracking_active() ? VOS_DB_Settings::analytics_key( $percent, $product ) : null;

		return self::badge_html( $percent, null, null, VOS_DB_Settings::color_class( $percent, $product ), $key );
	}

	/**
	 * @param int         $percent   Whole-number percentage.
	 * @param string|null $shape     Shape (slug). Defaults to the one set in the settings.
	 * @param string|null $animation Animation (slug). Defaults to the one set in the settings.
	 * @param string|null $color_class Color CSS class. Defaults to the one for the active mode (without a product: range or default color).
	 * @param string|null $key       Analytics key (data-vos-key); null in the admin previews.
	 * @return string
	 */
	public static function badge_html( $percent, $shape = null, $animation = null, $color_class = null, $key = null ) {
		if ( null === $shape ) {
			$shape = VOS_DB_Settings::shape();
		}
		if ( null === $animation ) {
			$animation = VOS_DB_Settings::animation();
		}

		if ( null === $color_class ) {
			$color_class = VOS_DB_Settings::color_class( $percent );
		}

		$class = 'vos-db-badge vos-db-badge--' . sanitize_html_class( $shape ) . ' ' . sanitize_html_class( $color_class );
		if ( 'none' !== $animation ) {
			$class .= ' vos-db-badge--anim-' . sanitize_html_class( $animation );
		}

		return sprintf(
			'<span class="%s"%s><span class="vos-db-badge__shape"><span class="vos-db-badge__text">%s</span></span></span>',
			esc_attr( $class ),
			self::key_attr( $key ),
			esc_html( '-' . (int) $percent . '%' )
		);
	}
}
