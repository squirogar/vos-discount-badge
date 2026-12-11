<?php
defined( 'ABSPATH' ) || exit;

/**
 * Calculates the discount percentage to show in the badge.
 *
 * - simple: % between the regular price and the current price.
 * - variable: largest % among the variations.
 * - grouped: average (unrounded) of the children on sale.
 * - external/affiliate: not applicable.
 * - out of stock: not applicable (out-of-stock variations and children do not count; backorder counts as available).
 *
 * Rounding happens once, at the end, and the minimum is evaluated on the already rounded value.
 */
class VOS_DB_Calculator {

	/** Minimum percentage (integer, already rounded) to show the badge. */
	const MIN_PERCENT = 1;

	/** @var array<int, float|null> Per-request memo. */
	private static $raw_cache = array();

	/**
	 * Whole-number percentage for the badge, or null if it should not be shown.
	 *
	 * @param WC_Product|int $product Product or ID.
	 * @return int|null
	 */
	public static function get_percent( $product ) {
		$product = is_numeric( $product ) ? wc_get_product( $product ) : $product;
		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		$raw = self::get_raw_percent( $product );
		if ( null === $raw ) {
			return null;
		}

		// PHP's round() rounds .5 up for positive values.
		$percent = (int) round( $raw );
		if ( $percent < self::MIN_PERCENT ) {
			return null;
		}

		return min( $percent, 100 );
	}

	/**
	 * Unrounded percentage, or null if not applicable.
	 *
	 * @param WC_Product $product Product.
	 * @return float|null
	 */
	public static function get_raw_percent( $product ) {
		$id = $product->get_id();
		if ( array_key_exists( $id, self::$raw_cache ) ) {
			return self::$raw_cache[ $id ];
		}

		if ( $product->is_type( 'external' ) ) {
			$raw = null;
		} elseif ( ! $product->is_type( 'grouped' ) && ! $product->is_in_stock() ) {
			// Out of stock: no badge. A grouped product depends on the stock of its children.
			// is_in_stock() is also true for backorder.
			$raw = null;
		} elseif ( $product->is_type( 'variable' ) ) {
			$raw = self::variable_percent( $product );
		} elseif ( $product->is_type( 'grouped' ) ) {
			$raw = self::grouped_percent( $product );
		} else {
			$raw = self::calc( (float) $product->get_regular_price(), (float) $product->get_price() );
		}

		self::$raw_cache[ $id ] = $raw;
		return $raw;
	}

	/**
	 * Discount % between a regular price and the current price.
	 *
	 * @return float|null
	 */
	private static function calc( $regular, $price ) {
		if ( $regular <= 0 || $price < 0 || $price >= $regular ) {
			return null;
		}
		return ( $regular - $price ) / $regular * 100;
	}

	/**
	 * Largest % among the in-stock variations (uses get_variation_prices(), which is cached).
	 *
	 * Discounted variations are sorted from largest to smallest discount and the first one
	 * in stock is returned (backorder counts as available).
	 */
	private static function variable_percent( $product ) {
		$prices = $product->get_variation_prices();
		if ( empty( $prices['regular_price'] ) || empty( $prices['price'] ) ) {
			return null;
		}

		$candidates = array();
		foreach ( $prices['regular_price'] as $variation_id => $regular ) {
			if ( ! isset( $prices['price'][ $variation_id ] ) ) {
				continue;
			}
			$pct = self::calc( (float) $regular, (float) $prices['price'][ $variation_id ] );
			if ( null !== $pct ) {
				$candidates[ $variation_id ] = $pct;
			}
		}

		arsort( $candidates );

		// A variation's stock is its own _stock_status meta (WooCommerce keeps it in sync even when
		// the parent manages stock). Reading it directly, with a single query for all candidates,
		// avoids instantiating every full variation.
		update_meta_cache( 'post', array_keys( $candidates ) );
		foreach ( $candidates as $variation_id => $pct ) {
			if ( 'outofstock' !== get_post_meta( $variation_id, '_stock_status', true ) ) {
				return $pct;
			}
		}
		return null;
	}

	/**
	 * Average of the children on sale (children without a discount do not count).
	 */
	private static function grouped_percent( $product ) {
		$sum   = 0.0;
		$count = 0;

		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( ! $child || 'publish' !== $child->get_status() || $child->is_type( 'grouped' ) ) {
				continue;
			}
			$pct = self::get_raw_percent( $child );
			if ( null !== $pct ) {
				$sum += $pct;
				++$count;
			}
		}

		return $count > 0 ? $sum / $count : null;
	}
}
