<?php
defined( 'ABSPATH' ) || exit;

/**
 * Temporary ribbon campaigns.
 *
 * Each campaign is an entry of a custom post type (WooCommerce > Temporary ribbons).
 * Data is stored in post meta (not loaded on every request, unlike an autoloaded option).
 *
 * Meta:
 * - _vos_db_text     Ribbon text (max. 30 characters).
 * - _vos_db_bg       Background color (hex).
 * - _vos_db_fg       Text color (hex).
 * - _vos_db_start    Start, UTC timestamp.
 * - _vos_db_end      End, UTC timestamp.
 * - _vos_db_products Product IDs.
 * - _vos_db_cats     Product category IDs (subcategories included).
 * - _vos_db_tags     Product tag IDs.
 * - _vos_db_priority Priority (lowest number wins when several campaigns match).
 *
 * A campaign is active if it is published and now is within [start, end).
 */
class VOS_DB_Campaigns {

	const POST_TYPE        = 'vos_db_campaign';
	const NONCE_ACTION     = 'vos_db_save_campaign';
	const NONCE_NAME       = 'vos_db_campaign_nonce';
	const TEXT_MAX         = 30;
	const DEFAULT_BG       = '#d63638';
	const DEFAULT_FG       = '#ffffff';
	const DEFAULT_PRIORITY = 10;
	const CACHE_KEY        = 'vos_db_active_campaigns';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );

		// The list of active campaigns is cached; any campaign change invalidates it.
		add_action( 'before_delete_post', array( __CLASS__, 'flush_for_post' ) );
		add_action( 'trashed_post', array( __CLASS__, 'flush_for_post' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'flush_for_post' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'flush_on_transition' ), 10, 3 );

		if ( ! is_admin() ) {
			return;
		}

		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
	}

	/* ---------------------------------------------------------------------
	 * Post type
	 * ------------------------------------------------------------------ */

	public static function register_post_type() {
		$cap = 'manage_woocommerce';

		/*
		 * Only the PRIMITIVE capabilities are redirected to manage_woocommerce. The "meta"
		 * capabilities (edit_post, read_post, delete_post) must NOT point to a real capability:
		 * WordPress would register that capability as a meta capability site-wide and
		 * current_user_can( 'manage_woocommerce' ) would always return false.
		 */
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Temporary ribbons', 'vos-discount-badge' ),
					'singular_name'      => __( 'Ribbon campaign', 'vos-discount-badge' ),
					'menu_name'          => __( 'Temporary ribbons', 'vos-discount-badge' ),
					'all_items'          => __( 'Temporary ribbons', 'vos-discount-badge' ),
					'add_new'            => __( 'Add campaign', 'vos-discount-badge' ),
					'add_new_item'       => __( 'Add ribbon campaign', 'vos-discount-badge' ),
					'edit_item'          => __( 'Edit ribbon campaign', 'vos-discount-badge' ),
					'new_item'           => __( 'New campaign', 'vos-discount-badge' ),
					'view_item'          => __( 'View campaign', 'vos-discount-badge' ),
					'search_items'       => __( 'Search campaigns', 'vos-discount-badge' ),
					'not_found'          => __( 'No campaigns found.', 'vos-discount-badge' ),
					'not_found_in_trash' => __( 'No campaigns found in the Trash.', 'vos-discount-badge' ),
					'view_items'               => __( 'View campaigns', 'vos-discount-badge' ),
					'filter_items_list'        => __( 'Filter campaigns list', 'vos-discount-badge' ),
					'items_list_navigation'    => __( 'Campaigns list navigation', 'vos-discount-badge' ),
					'items_list'               => __( 'Campaigns list', 'vos-discount-badge' ),
					'item_published'           => __( 'Campaign published.', 'vos-discount-badge' ),
					'item_published_privately' => __( 'Campaign published privately.', 'vos-discount-badge' ),
					'item_reverted_to_draft'   => __( 'Campaign reverted to draft.', 'vos-discount-badge' ),
					'item_scheduled'           => __( 'Campaign scheduled.', 'vos-discount-badge' ),
					'item_updated'             => __( 'Campaign updated.', 'vos-discount-badge' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'woocommerce',
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'map_meta_cap'        => true,
				'capability_type'     => array( 'vos_db_campaign', 'vos_db_campaigns' ),
				'capabilities'        => array(
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'delete_posts'           => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'create_posts'           => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'delete_others_posts'    => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
				),
			)
		);
	}

	public static function title_placeholder( $title, $post ) {
		return ( $post && self::POST_TYPE === $post->post_type ) ? __( 'Internal campaign name', 'vos-discount-badge' ) : $title;
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	/**
	 * Data of a campaign, already normalized.
	 *
	 * @param int $post_id Campaign ID.
	 * @return array
	 */
	public static function get( $post_id ) {
		$bg = sanitize_hex_color( (string) get_post_meta( $post_id, '_vos_db_bg', true ) );
		$fg = sanitize_hex_color( (string) get_post_meta( $post_id, '_vos_db_fg', true ) );

		$products = get_post_meta( $post_id, '_vos_db_products', true );
		$products = is_array( $products ) ? array_values( array_filter( array_map( 'absint', $products ) ) ) : array();

		$cats = get_post_meta( $post_id, '_vos_db_cats', true );
		$cats = is_array( $cats ) ? array_values( array_filter( array_map( 'absint', $cats ) ) ) : array();
		$tags = get_post_meta( $post_id, '_vos_db_tags', true );
		$tags = is_array( $tags ) ? array_values( array_filter( array_map( 'absint', $tags ) ) ) : array();

		$priority = absint( get_post_meta( $post_id, '_vos_db_priority', true ) );

		return array(
			'text'     => (string) get_post_meta( $post_id, '_vos_db_text', true ),
			'bg'       => $bg ? $bg : self::DEFAULT_BG,
			'fg'       => $fg ? $fg : self::DEFAULT_FG,
			'start'    => (int) get_post_meta( $post_id, '_vos_db_start', true ),
			'end'      => (int) get_post_meta( $post_id, '_vos_db_end', true ),
			'products' => $products,
			'cats'     => $cats,
			'tags'     => $tags,
			'priority' => $priority ? $priority : self::DEFAULT_PRIORITY,
		);
	}

	/**
	 * Computed status of a campaign: draft, incomplete, scheduled, active or ended.
	 */
	public static function status( $post_id ) {
		if ( 'publish' !== get_post_status( $post_id ) ) {
			return 'draft';
		}

		$data = self::get( $post_id );
		if ( ! self::is_complete( $data ) ) {
			return 'incomplete';
		}

		$now = time();
		if ( $now < $data['start'] ) {
			return 'scheduled';
		}
		return $now < $data['end'] ? 'active' : 'ended';
	}

	/** A campaign is usable if it has text, a valid period and at least one product, category or tag. */
	private static function is_complete( $data ) {
		if ( '' === $data['text'] || ! $data['start'] || ! $data['end'] || $data['end'] <= $data['start'] ) {
			return false;
		}
		return ! empty( $data['products'] ) || ! empty( $data['cats'] ) || ! empty( $data['tags'] );
	}

	/** @var array[]|null Active campaigns of this request (memo). */
	private static $active = null;

	/**
	 * Campaigns active right now, sorted by priority (lowest number first); on equal
	 * priority the one that started most recently wins.
	 *
	 * The result is stored in a transient that expires exactly when the next campaign starts
	 * or ends (or in 24 h if there is none), and is invalidated when a campaign is saved,
	 * published, unpublished, trashed or deleted.
	 *
	 * @return array[] Each element includes 'id'.
	 */
	public static function get_active() {
		if ( null !== self::$active ) {
			return self::$active;
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			self::$active = $cached;
			return $cached;
		}

		$ids = get_posts(
			array(
				'post_type'     => self::POST_TYPE,
				'post_status'   => 'publish',
				'numberposts'   => -1,
				'fields'        => 'ids',
				'no_found_rows' => true,
			)
		);

		$now    = time();
		$next   = $now + DAY_IN_SECONDS; // Next moment at which the list may change.
		$active = array();
		foreach ( $ids as $id ) {
			$data = self::get( (int) $id );
			if ( ! self::is_complete( $data ) ) {
				continue;
			}
			if ( $now < $data['start'] ) {
				$next = min( $next, $data['start'] );
				continue;
			}
			if ( $now >= $data['end'] ) {
				continue;
			}
			$next       = min( $next, $data['end'] );
			$data['id'] = (int) $id;
			$active[]   = $data;
		}

		usort(
			$active,
			function ( $a, $b ) {
				return array( $a['priority'], -$a['start'], $a['id'] ) <=> array( $b['priority'], -$b['start'], $b['id'] );
			}
		);

		set_transient( self::CACHE_KEY, $active, max( 1, $next - $now ) );

		self::$active = $active;
		return $active;
	}

	/** Discards the cached list of active campaigns. */
	public static function flush_cache() {
		delete_transient( self::CACHE_KEY );
		self::$active = null;
	}

	public static function flush_for_post( $post_id ) {
		if ( self::POST_TYPE === get_post_type( $post_id ) ) {
			self::flush_cache();
		}
	}

	public static function flush_on_transition( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post && self::POST_TYPE === $post->post_type ) {
			self::flush_cache();
		}
	}

	/**
	 * Active campaign that applies to a product (the highest priority one), or null.
	 * It applies if the product is chosen, or if it is in a chosen category (or a subcategory of
	 * a chosen category) or tag.
	 *
	 * @param WC_Product $product Product.
	 * @return array|null
	 */
	public static function for_product( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		$active = self::get_active();
		if ( ! $active ) {
			return null;
		}

		$product_id = $product->get_id();

		// Product categories together with their ancestors, and tags.
		$cats = array();
		foreach ( $product->get_category_ids() as $term_id ) {
			$cats[ (int) $term_id ] = true;
			foreach ( get_ancestors( (int) $term_id, 'product_cat', 'taxonomy' ) as $ancestor_id ) {
				$cats[ (int) $ancestor_id ] = true;
			}
		}
		$tags = array_flip( array_map( 'intval', $product->get_tag_ids() ) );

		foreach ( $active as $campaign ) {
			if ( in_array( $product_id, $campaign['products'], true ) ) {
				return $campaign;
			}
			if ( $campaign['cats'] && array_intersect_key( array_flip( $campaign['cats'] ), $cats ) ) {
				return $campaign;
			}
			if ( $campaign['tags'] && array_intersect_key( array_flip( $campaign['tags'] ), $tags ) ) {
				return $campaign;
			}
		}
		return null;
	}

	public static function status_label( $status ) {
		$labels = array(
			'draft'      => __( 'Draft', 'vos-discount-badge' ),
			'incomplete' => __( 'Incomplete', 'vos-discount-badge' ),
			'scheduled'  => __( 'Scheduled', 'vos-discount-badge' ),
			'active'     => __( 'Active', 'vos-discount-badge' ),
			'ended'      => __( 'Ended', 'vos-discount-badge' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/* ---------------------------------------------------------------------
	 * Admin: assets
	 * ------------------------------------------------------------------ */

	public static function enqueue( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}

		// WooCommerce product search (selectWoo) and the core color picker.
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'wp-color-picker' );

		// Badge/ribbon CSS (for the preview) with the typography variables.
		wp_enqueue_style( 'vos-db-badge', VOS_DB_URL . 'assets/css/badge.css', array(), vos_db_asset_version( 'assets/css/badge.css' ) );
		wp_add_inline_style( 'vos-db-badge', VOS_DB_Settings::inline_css() );
		wp_enqueue_style( 'vos-db-admin', VOS_DB_URL . 'assets/css/admin.css', array( 'vos-db-badge' ), vos_db_asset_version( 'assets/css/admin.css' ) );

		wp_enqueue_script( 'vos-db-campaign', VOS_DB_URL . 'assets/js/campaign.js', array( 'jquery', 'wp-color-picker' ), vos_db_asset_version( 'assets/js/campaign.js' ), true );
		wp_localize_script(
			'vos-db-campaign',
			'vosDbCampaign',
			array( 'placeholder' => __( 'Ribbon text', 'vos-discount-badge' ) )
		);
	}

	/* ---------------------------------------------------------------------
	 * Admin: meta box
	 * ------------------------------------------------------------------ */

	public static function add_meta_box() {
		add_meta_box( 'vos-db-campaign', __( 'Temporary ribbon', 'vos-discount-badge' ), array( __CLASS__, 'render_meta_box' ), self::POST_TYPE, 'normal', 'high' );
	}

	public static function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$c      = self::get( $post->ID );
		$format = 'Y-m-d\TH:i';
		$start  = $c['start'] ? wp_date( $format, $c['start'] ) : '';
		$end    = $c['end'] ? wp_date( $format, $c['end'] ) : '';

		echo '<p class="description">' . esc_html__( 'The ribbon appears in the shop, archives, shortcodes and product blocks, but not on the single product page.', 'vos-discount-badge' ) . '</p>';

		// Preview.
		$placeholder = __( 'Ribbon text', 'vos-discount-badge' );
		printf(
			'<div class="vos-db-campaign-preview"><span class="vos-db-wrap vos-db-live-image" data-label="%s"><span class="vos-db-ribbon" id="vos-db-ribbon-preview" style="--vos-db-ribbon-bg:%s;--vos-db-ribbon-fg:%s">%s</span></span></div>',
			esc_attr__( 'Product image', 'vos-discount-badge' ),
			esc_attr( $c['bg'] ),
			esc_attr( $c['fg'] ),
			esc_html( '' !== $c['text'] ? $c['text'] : $placeholder )
		);

		// Text.
		printf(
			'<div class="vos-db-campaign-field"><label for="vos-db-text"><strong>%s</strong></label><br><input type="text" id="vos-db-text" name="vos_db_text" value="%s" maxlength="%d" class="regular-text"> <span class="description">%s</span></div>',
			esc_html( $placeholder ),
			esc_attr( $c['text'] ),
			(int) self::TEXT_MAX,
			/* translators: %d: maximum number of characters. */
			esc_html( sprintf( __( 'Maximum %d characters.', 'vos-discount-badge' ), self::TEXT_MAX ) )
		);

		// Colors.
		printf(
			'<div class="vos-db-campaign-field vos-db-campaign-row"><div><label for="vos-db-bg"><strong>%s</strong></label><br><input type="text" id="vos-db-bg" name="vos_db_bg" value="%s"></div><div><label for="vos-db-fg"><strong>%s</strong></label><br><input type="text" id="vos-db-fg" name="vos_db_fg" value="%s"></div></div>',
			esc_html__( 'Background color', 'vos-discount-badge' ),
			esc_attr( $c['bg'] ),
			esc_html__( 'Text color', 'vos-discount-badge' ),
			esc_attr( $c['fg'] )
		);

		// Period.
		printf(
			'<div class="vos-db-campaign-field vos-db-campaign-row"><div><label for="vos-db-start"><strong>%s</strong></label><br><input type="datetime-local" id="vos-db-start" name="vos_db_start" value="%s"></div><div><label for="vos-db-end"><strong>%s</strong></label><br><input type="datetime-local" id="vos-db-end" name="vos_db_end" value="%s"></div></div>',
			esc_html__( 'Start', 'vos-discount-badge' ),
			esc_attr( $start ),
			esc_html__( 'End', 'vos-discount-badge' ),
			esc_attr( $end )
		);
		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: site time zone, e.g. America/Santiago. */
					__( 'Times use the site time zone (%s). Text, start, end and at least one product, category or tag are required; outside the period the ribbon is not shown.', 'vos-discount-badge' ),
					wp_timezone_string()
				)
			)
		);

		if ( $c['start'] && $c['end'] && $c['end'] <= $c['start'] ) {
			echo '<p class="vos-db-campaign-warning">' . esc_html__( 'The end date must be after the start date. Until it is, the campaign will not be shown.', 'vos-discount-badge' ) . '</p>';
		}

		// Products.
		printf(
			'<div class="vos-db-campaign-field"><label for="vos-db-products"><strong>%s</strong></label><br>',
			esc_html__( 'Products', 'vos-discount-badge' )
		);
		printf(
			'<select class="wc-product-search" id="vos-db-products" name="vos_db_products[]" multiple="multiple" style="width:100%%" data-placeholder="%s" data-action="woocommerce_json_search_products">',
			esc_attr__( 'Search products by name or SKU…', 'vos-discount-badge' )
		);
		foreach ( $c['products'] as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				printf(
					'<option value="%d" selected="selected">%s</option>',
					(int) $product_id,
					esc_html( wp_strip_all_tags( $product->get_formatted_name() ) )
				);
			}
		}
		echo '</select></div>';

		// Categories and tags (optional).
		self::render_term_select( 'vos-db-cats', 'vos_db_cats', 'product_cat', __( 'Categories (optional)', 'vos-discount-badge' ), __( 'Choose categories…', 'vos-discount-badge' ), $c['cats'], __( 'Includes the subcategories of the chosen categories.', 'vos-discount-badge' ) );
		self::render_term_select( 'vos-db-tags', 'vos_db_tags', 'product_tag', __( 'Tags (optional)', 'vos-discount-badge' ), __( 'Choose tags…', 'vos-discount-badge' ), $c['tags'], '' );

		// Priority.
		printf(
			'<div class="vos-db-campaign-field"><label for="vos-db-priority"><strong>%s</strong></label><br><input type="number" id="vos-db-priority" name="vos_db_priority" value="%d" min="1" max="999" step="1" class="small-text"> <span class="description">%s</span></div>',
			esc_html__( 'Priority', 'vos-discount-badge' ),
			(int) $c['priority'],
			esc_html__( 'If a product is in several active campaigns at once, the one with the lowest number is used.', 'vos-discount-badge' )
		);
	}

	/**
	 * Multiple term selector (categories or tags).
	 *
	 * @param string $id          The id attribute.
	 * @param string $name        Field name (without []).
	 * @param string $taxonomy    Taxonomy.
	 * @param string $label       Visible label.
	 * @param string $placeholder Selector placeholder text.
	 * @param int[]  $selected    Selected IDs.
	 * @param string $help        Optional help text.
	 */
	private static function render_term_select( $id, $name, $taxonomy, $label, $placeholder, $selected, $help ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}

		printf(
			'<div class="vos-db-campaign-field"><label for="%s"><strong>%s</strong></label><br><select class="wc-enhanced-select" id="%s" name="%s[]" multiple="multiple" style="width:100%%" data-placeholder="%s">',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $placeholder )
		);

		foreach ( $terms as $term ) {
			// Subcategories with their path: "Parent › Child".
			$path = $term->name;
			if ( $term->parent ) {
				$names = array();
				foreach ( array_reverse( get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
					$ancestor = get_term( $ancestor_id, $taxonomy );
					if ( $ancestor instanceof WP_Term ) {
						$names[] = $ancestor->name;
					}
				}
				$names[] = $term->name;
				$path    = implode( ' › ', $names );
			}

			printf(
				'<option value="%d"%s>%s</option>',
				(int) $term->term_id,
				selected( in_array( (int) $term->term_id, $selected, true ), true, false ),
				esc_html( $path )
			);
		}

		echo '</select>';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Admin: guardado
	 * ------------------------------------------------------------------ */

	public static function save( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		// The submitted form must be this campaign's own (not another entry's
		// that is being saved in the same request).
		if ( ! isset( $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== (int) $post_id ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Text.
		$text = isset( $_POST['vos_db_text'] ) ? sanitize_text_field( wp_unslash( $_POST['vos_db_text'] ) ) : '';
		update_post_meta( $post_id, '_vos_db_text', mb_substr( $text, 0, self::TEXT_MAX ) );

		// Colors.
		$bg = isset( $_POST['vos_db_bg'] ) ? sanitize_hex_color( wp_unslash( $_POST['vos_db_bg'] ) ) : '';
		$fg = isset( $_POST['vos_db_fg'] ) ? sanitize_hex_color( wp_unslash( $_POST['vos_db_fg'] ) ) : '';
		update_post_meta( $post_id, '_vos_db_bg', strtolower( $bg ? $bg : self::DEFAULT_BG ) );
		update_post_meta( $post_id, '_vos_db_fg', strtolower( $fg ? $fg : self::DEFAULT_FG ) );

		// Period (interpreted in the site time zone and stored in UTC).
		$start = isset( $_POST['vos_db_start'] ) ? self::to_timestamp( sanitize_text_field( wp_unslash( $_POST['vos_db_start'] ) ) ) : 0;
		$end   = isset( $_POST['vos_db_end'] ) ? self::to_timestamp( sanitize_text_field( wp_unslash( $_POST['vos_db_end'] ) ) ) : 0;
		update_post_meta( $post_id, '_vos_db_start', $start );
		update_post_meta( $post_id, '_vos_db_end', $end );

		// Products.
		$products = isset( $_POST['vos_db_products'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['vos_db_products'] ) ) : array();
		$products = array_values( array_unique( array_filter( $products ) ) );
		if ( $products ) {
			update_post_meta( $post_id, '_vos_db_products', $products );
		} else {
			delete_post_meta( $post_id, '_vos_db_products' );
		}

		// Categories and tags.
		foreach ( array(
			'vos_db_cats' => '_vos_db_cats',
			'vos_db_tags' => '_vos_db_tags',
		) as $field => $meta_key ) {
			$ids = isset( $_POST[ $field ] ) ? array_map( 'absint', (array) wp_unslash( $_POST[ $field ] ) ) : array();
			$ids = array_values( array_unique( array_filter( $ids ) ) );
			if ( $ids ) {
				update_post_meta( $post_id, $meta_key, $ids );
			} else {
				delete_post_meta( $post_id, $meta_key );
			}
		}

		// Priority.
		$priority = isset( $_POST['vos_db_priority'] ) ? absint( wp_unslash( $_POST['vos_db_priority'] ) ) : 0;
		update_post_meta( $post_id, '_vos_db_priority', $priority ? min( 999, $priority ) : self::DEFAULT_PRIORITY );

		self::flush_cache();
	}

	/**
	 * Value of a datetime-local input (site time) to a UTC timestamp; 0 if invalid.
	 */
	private static function to_timestamp( $value ) {
		$value = trim( (string) $value, " \t\n\r\0\x0B" );
		if ( '' === $value ) {
			return 0;
		}

		foreach ( array( 'Y-m-d\TH:i', 'Y-m-d\TH:i:s' ) as $format ) {
			$date = date_create_immutable_from_format( $format, $value, wp_timezone() );
			if ( $date ) {
				return $date->getTimestamp();
			}
		}
		return 0;
	}

	/* ---------------------------------------------------------------------
	 * Admin: listado
	 * ------------------------------------------------------------------ */

	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				continue;
			}
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['vos_text']     = __( 'Text', 'vos-discount-badge' );
				$out['vos_period']   = __( 'Period', 'vos-discount-badge' );
				$out['vos_status']   = __( 'Status', 'vos-discount-badge' );
				$out['vos_products'] = __( 'Scope', 'vos-discount-badge' );
			}
		}
		return $out;
	}

	public static function column( $column, $post_id ) {
		$c = self::get( $post_id );

		switch ( $column ) {
			case 'vos_text':
				echo esc_html( $c['text'] );
				break;
			case 'vos_period':
				if ( $c['start'] && $c['end'] ) {
					$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
					echo esc_html( wp_date( $format, $c['start'] ) . ' – ' . wp_date( $format, $c['end'] ) );
				} else {
					echo '—';
				}
				break;
			case 'vos_status':
				echo esc_html( self::status_label( self::status( $post_id ) ) );
				break;
			case 'vos_products':
				$parts = array();
				if ( $c['products'] ) {
					$n       = count( $c['products'] );
					/* translators: %d: number of products. */
					$parts[] = sprintf( _n( '%d product', '%d products', $n, 'vos-discount-badge' ), $n );
				}
				if ( $c['cats'] ) {
					$n       = count( $c['cats'] );
					/* translators: %d: number of categories. */
					$parts[] = sprintf( _n( '%d category', '%d categories', $n, 'vos-discount-badge' ), $n );
				}
				if ( $c['tags'] ) {
					$n       = count( $c['tags'] );
					/* translators: %d: number of tags. */
					$parts[] = sprintf( _n( '%d tag', '%d tags', $n, 'vos-discount-badge' ), $n );
				}
				echo esc_html( $parts ? implode( ' · ', $parts ) : '—' );
				break;
		}
	}
}
