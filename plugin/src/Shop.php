<?php

namespace Goo1\Builder;

/**
 * Elements for WooCommerce. Prices, stock, cart and checkout stay with WooCommerce,
 * the builder only decides where they appear and how they look.
 */
final class Shop {

	private const PAGES = [ 'cart' => 'woocommerce_cart', 'checkout' => 'woocommerce_checkout', 'account' => 'woocommerce_my_account' ];
	private const BASE  = 'M3 3h1.700l1.800 7h6l1.500-5H5.200M7.500 13a.8.8 0 100-.010M11.500 13a.8.8 0 100-.010';

	public static function active(): bool {
		return class_exists( 'WooCommerce', false );
	}

	public function register(): void {
		add_action( 'init', [ $this, 'start' ], 5 );
	}

	public function start(): void {
		if ( ! self::active() ) {
			return;
		}
		$blocks = [
			'price'      => [ [], fn() => self::price() ],
			'addtocart'  => [ [], fn() => self::add_to_cart() ],
			'gallery'    => [ [], fn() => self::gallery() ],
			'details'    => [ [], fn() => self::details() ],
			'rating'     => [ [], fn() => self::rating() ],
			'summary'    => [ [], fn() => self::summary() ],
			'sale'       => [ [], fn( $a, $content ) => self::product()?->is_on_sale() ? $content : '' ],
			'cart'       => [ [ 'show' ], fn( $a ) => self::cart( $a['show'] ) ],
			'sorting'    => [ [], fn() => self::sorting() ],
			'filter'     => [ [ 'by', 'attribute' ], fn( $a ) => Filter::render( $a ) ],
			'breadcrumb' => [ [], fn() => self::printed( fn() => woocommerce_breadcrumb() ) ],
			'shop'       => [ [ 'page' ], fn( $a ) => self::page( $a['page'] ) ],
			'products'   => [ [ 'source', 'term', 'count', 'offset', 'order' ], fn( $a, $content, $block ) => Blocks::loop( self::query( $a ), $block, 'current' === $a['source'] ) ],
		];
		foreach ( $blocks as $name => [ $attributes, $render ] ) {
			Blocks::add( $name, $attributes, $render );
		}
		Filter::register();
		add_filter( 'gwb_field', [ $this, 'field' ], 5, 3 );
		add_filter( 'gwb_field_names', [ $this, 'field_names' ], 5, 2 );
		add_filter( 'woocommerce_add_to_cart_fragments', fn( $fragments ) => [ '.gwb-cart .gp-count' => self::count(), '.gwb-cart .gp-total' => self::total() ] + (array) $fragments );
	}

	private static function product(): ?\WC_Product {
		$product = $GLOBALS['product'] ?? null;
		if ( ! $product instanceof \WC_Product || get_the_ID() !== $product->get_id() ) {
			$product = 'product' === get_post_type() ? wc_get_product( get_the_ID() ) : null;
			if ( $product ) {
				$GLOBALS['product'] = $product;
			}
		}
		return $product ?: null;
	}

	private static function printed( \Closure $print ): string {
		ob_start();
		$print();
		return (string) ob_get_clean();
	}

	/* ---------- templates ---------- */

	/** Called before a section takes the place of a product page or a list of products. */
	public static function prepare(): void {
		// For themes that know nothing about WooCommerce it puts the shop into a normal page.
		remove_action( 'template_redirect', [ 'WC_Template_Loader', 'unsupported_theme_init' ] );
		// In block themes it takes messages and much more from the hooks of the product page and hangs them onto its own blocks.
		add_filter( 'woocommerce_disable_compatibility_layer', '__return_true' );
		// The gallery of the builder needs none of these scripts.
		foreach ( [ 'zoom', 'lightbox', 'slider' ] as $feature ) {
			remove_theme_support( "wc-product-gallery-$feature" );
		}
	}

	public static function is_product(): bool {
		return self::active() && is_singular( 'product' );
	}

	/** Prints the main section of a page of the shop, with everything other plugins expect there. */
	public static function main( callable $section ): void {
		if ( ! self::is_product() ) {
			woocommerce_output_all_notices();
			echo $section(); // phpcs:ignore -- compiled from checked values
			return;
		}
		do_action( 'woocommerce_before_single_product' );
		if ( post_password_required() ) {
			echo get_the_password_form(); // phpcs:ignore -- HTML of WordPress
			return;
		}
		echo $section(); // phpcs:ignore -- compiled from checked values
		// What search engines read about the product.
		WC()->structured_data->generate_product_data( self::product() );
		do_action( 'woocommerce_after_single_product' );
	}

	/** An unsaved page of the shop starts with its content, so nobody loses the checkout by accident. */
	public static function first_content( int $id ): string {
		if ( self::active() && $id > 0 ) {
			foreach ( [ 'cart' => 'cart', 'checkout' => 'checkout', 'account' => 'myaccount' ] as $name => $page ) {
				if ( wc_get_page_id( $page ) === $id ) {
					return $name;
				}
			}
		}
		return '';
	}

	/* ---------- a product ---------- */

	private static function price(): string {
		$price = (string) self::product()?->get_price_html();
		return '' === $price ? '' : "<p class=\"price\">$price</p>";
	}

	private static function summary(): string {
		$product = self::product();
		return $product ? wp_kses_post( trim( (string) apply_filters( 'woocommerce_short_description', $product->get_short_description() ) ) ) : '';
	}

	private static function add_to_cart(): string {
		$product = self::product();
		if ( ! $product ) {
			return '';
		}
		// The whole form with number and variations belongs to the product's own page.
		$own = ! Blocks::in_loop() && ( defined( 'REST_REQUEST' ) || is_admin() || get_queried_object_id() === $product->get_id() );
		return self::printed( fn() => $own ? woocommerce_template_single_add_to_cart() : woocommerce_template_loop_add_to_cart() );
	}

	private static function gallery(): string {
		$product = self::product();
		if ( ! $product ) {
			return '';
		}
		$ids = array_values( array_unique( array_filter( [ (int) $product->get_image_id(), ...array_map( 'intval', $product->get_gallery_image_ids() ) ], 'wp_attachment_is_image' ) ) );
		if ( ! $ids ) {
			return '<ul class="gp-stage images"><li class="gp-image woocommerce-product-gallery__image--placeholder">' . wc_placeholder_img( 'woocommerce_single', [ 'class' => 'wp-post-image' ] ) . '</li></ul>';
		}
		_prime_post_caches( $ids, false, true );
		$stage = '';
		$small = '';
		foreach ( $ids as $i => $id ) {
			$name   = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ?: $product->get_name();
			$image  = wp_get_attachment_image( $id, 'woocommerce_single', false, [ 'alt' => $name ] + ( $i ? [ 'loading' => 'lazy' ] : [ 'loading' => false, 'fetchpriority' => 'high', 'class' => 'wp-post-image' ] ) );
			$stage .= '<li class="gp-image woocommerce-product-gallery__image"><a href="' . esc_url( (string) wp_get_attachment_image_url( $id, 'full' ) ) . "\">$image</a></li>";
			/* translators: %s: number of the picture */
			$label  = esc_attr( sprintf( __( 'Picture %s', 'goo1-builder' ), number_format_i18n( $i + 1 ) ) );
			$small .= "<button type=\"button\" class=\"gp-thumb\" aria-label=\"$label\"" . ( $i ? '' : ' aria-current="true"' ) . '>' . wp_get_attachment_image( $id, 'woocommerce_gallery_thumbnail', false, [ 'alt' => '', 'loading' => 'lazy' ] ) . '</button>';
		}
		return "<ul class=\"gp-stage images\">$stage</ul>" . ( count( $ids ) > 1 ? "<div class=\"gp-thumbs\">$small</div>" : '' );
	}

	/** Description, properties and reviews, and whatever other plugins add to them. */
	private static function details(): string {
		if ( ! self::product() ) {
			return '';
		}
		$none = fn() => '';
		add_filter( 'woocommerce_product_description_heading', $none );
		add_filter( 'woocommerce_product_additional_information_heading', $none );
		$html = '';
		foreach ( (array) apply_filters( 'woocommerce_product_tabs', [] ) as $key => $tab ) {
			if ( ! is_array( $tab ) || ! is_callable( $tab['callback'] ?? null ) ) {
				continue;
			}
			$text = self::printed( fn() => call_user_func( $tab['callback'], $key, $tab ) );
			if ( '' !== trim( $text ) ) {
				$title = wp_kses_post( apply_filters( "woocommerce_product_{$key}_tab_title", $tab['title'] ?? '', $key ) );
				$html .= '<details class="gp-item" id="tab-' . esc_attr( $key ) . '"' . ( '' === $html ? ' open' : '' ) . "><summary class=\"gp-title\">$title</summary><div class=\"gp-text\">$text</div></details>";
			}
		}
		remove_filter( 'woocommerce_product_description_heading', $none );
		remove_filter( 'woocommerce_product_additional_information_heading', $none );
		return $html;
	}

	private static function rating( bool $example = false ): string {
		$product = self::product();
		$count   = $product && wc_review_ratings_enabled() ? $product->get_review_count() : 0;
		if ( ! $product || ( $count < 1 && ! $example ) ) {
			return '';
		}
		$rating = $count ? (float) $product->get_average_rating() : 4.5;
		/* translators: %s: average rating, for example 4.5 */
		$label = esc_attr( sprintf( __( '%s out of 5 stars', 'goo1-builder' ), number_format_i18n( $rating, 1 ) ) );
		return "<span class=\"gp-stars\" role=\"img\" aria-label=\"$label\" style=\"--gwb-rating:" . round( $rating * 20 ) . '%"></span><a class="gp-count" href="' . esc_url( (string) get_permalink( $product->get_id() ) ) . '#reviews">('
			. number_format_i18n( $count ) . ')<span class="screen-reader-text"> ' . esc_html__( 'Reviews', 'goo1-builder' ) . '</span></a>';
	}

	/* ---------- lists ---------- */

	/** @param array<string, string> $attributes */
	public static function query( array $attributes ): \WP_Query {
		global $wp_query;
		$attributes += array_fill_keys( [ 'source', 'term', 'count', 'offset', 'order' ], '' );
		if ( 'current' === $attributes['source'] && ! $wp_query->is_singular() && ! defined( 'REST_REQUEST' ) ) {
			return $wp_query;
		}
		$count   = '' === $attributes['count'] ? 4 : max( 1, min( 100, (int) $attributes['count'] ) );
		$product = self::product();
		$own     = $product ? $product->get_id() : 0;
		$only    = match ( $attributes['source'] ) {
			'sale'       => wc_get_product_ids_on_sale(),
			'related'    => $own ? wc_get_related_products( $own, $count + max( 0, (int) $attributes['offset'] ) ) : [],
			'upsells'    => $product ? $product->get_upsell_ids() : [],
			'crosssells' => WC()->cart ? WC()->cart->get_cross_sells() : [],
			default      => null,
		};
		[ $by, $direction ] = match ( $attributes['order'] ) {
			'popular'   => [ 'popularity', 'DESC' ],
			'rating'    => [ 'rating', 'DESC' ],
			'cheapest'  => [ 'price', 'ASC' ],
			'expensive' => [ 'price', 'DESC' ],
			'title'     => [ 'title', 'ASC' ],
			'manual'    => [ 'menu_order', 'ASC' ],
			'random'    => [ 'rand', 'ASC' ],
			default     => [ 'date', 'DESC' ],
		};
		$shop = WC()->query;
		$args = $shop->get_catalog_ordering_args( $by, $direction ) + [
			'post_type'           => 'product',
			'post_status'         => 'publish',
			'posts_per_page'      => $count,
			'offset'              => max( 0, (int) $attributes['offset'] ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			// Hidden products and, if the shop wants that, those out of stock.
			'tax_query'           => $shop->get_tax_query(),
		];
		if ( null !== $only ) {
			$args['post__in'] = array_diff( array_map( 'intval', $only ), [ $own ] ) ?: [ 0 ];
		} elseif ( $own && is_singular() ) {
			$args['post__not_in'] = [ $own ];
		}
		if ( 'featured' === $attributes['source'] ) {
			$args['tax_query'][] = [ 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => 'featured' ];
		}
		$term = (int) $attributes['term'] ? get_term( (int) $attributes['term'] ) : null;
		if ( $term instanceof \WP_Term ) {
			$args['tax_query'][] = [ 'taxonomy' => $term->taxonomy, 'terms' => $term->term_id ];
		}
		/** Changes which products a list shows. */
		$query = new \WP_Query( apply_filters( 'gwb_products_query', $args, $attributes ) );
		$shop->remove_ordering_args();
		return $query;
	}

	private static function sorting(): string {
		if ( defined( 'REST_REQUEST' ) ) {
			return '<p class="woocommerce-result-count">' . esc_html__( 'Number of products', 'goo1-builder' ) . '</p><form><select class="orderby"><option>' . esc_html__( 'Sorting', 'goo1-builder' ) . '</option></select></form>';
		}
		return self::printed( function (): void {
			woocommerce_result_count();
			woocommerce_catalog_ordering();
		} );
	}

	/* ---------- cart, checkout, account ---------- */

	private static function count(): string {
		$count = defined( 'REST_REQUEST' ) && ! WC()->cart ? 2 : ( WC()->cart ? WC()->cart->get_cart_contents_count() : 0 );
		return '<span class="gp-count">' . ( $count ? esc_html( number_format_i18n( $count ) ) : '' ) . '</span>';
	}

	private static function total(): string {
		return '<span class="gp-total">' . ( WC()->cart ? wp_kses_post( WC()->cart->get_cart_subtotal() ) : wc_price( 0 ) ) . '</span>';
	}

	private static function cart( string $show ): string {
		return '<a class="gp-link" href="' . esc_url( wc_get_cart_url() ) . '"><svg class="gp-icon" viewBox="0 0 16 16" aria-hidden="true"><path d="' . self::BASE . '"/></svg><span class="gp-name">' . esc_html__( 'Cart', 'goo1-builder' ) . '</span>'
			. ( 'total' !== $show ? self::count() : '' ) . ( in_array( $show, [ 'total', 'both' ], true ) ? self::total() : '' ) . '</a>';
	}

	private static function page( string $page ): string {
		if ( ! defined( 'REST_REQUEST' ) ) {
			return do_shortcode( '[' . ( self::PAGES[ $page ] ?? self::PAGES['cart'] ) . ']' );
		}
		// The real one needs a filled cart. For choosing colors and fonts an example is enough.
		$titles = [ 'checkout' => __( 'Checkout', 'goo1-builder' ), 'account' => __( 'Account', 'goo1-builder' ) ];
		return '<h2>' . esc_html( $titles[ $page ] ?? __( 'Cart', 'goo1-builder' ) ) . '</h2><p>' . esc_html__( 'This is an example. Visitors see the content of WooCommerce here.', 'goo1-builder' ) . '</p><table class="shop_table"><tbody><tr><th>' . esc_html__( 'Product', 'goo1-builder' ) . '</th><td>' . wc_price( 19 ) . '</td></tr><tr><th>' . esc_html__( 'Total', 'goo1-builder' ) . '</th><td>' . wc_price( 19 ) . '</td></tr></tbody></table><p><label>' . esc_html__( 'Name', 'goo1-builder' ) . '</label><input class="input-text"></p><p><button type="button" class="button">' . esc_html__( 'Next', 'goo1-builder' ) . '</button></p>';
	}

	/* ---------- dynamic values ---------- */

	public function field( mixed $value, string $name, ?\WP_Post $post ): mixed {
		if ( 'archive.title' === $name && ( is_shop() || is_product_taxonomy() ) && ! is_search() ) {
			return woocommerce_page_title( false );
		}
		$product = $post && 'product' === $post->post_type && ( 'post.excerpt' === $name || in_array( $name, self::NAMES, true ) ) && ! post_password_required( $post ) ? wc_get_product( $post ) : null;
		if ( ! $product ) {
			return $value;
		}
		$regular = (float) $product->get_regular_price();
		$price   = (float) $product->get_price();
		return match ( $name ) {
			// WordPress would shorten the long description instead.
			'post.excerpt'  => $product->get_short_description(),
			'post.price'    => $product instanceof \WC_Product_Variable ? wc_format_price_range( $product->get_variation_price( 'min', true ), $product->get_variation_price( 'max', true ) ) : ( '' === $product->get_price() ? '' : wc_price( (float) wc_get_price_to_display( $product ) ) ),
			'post.saving'   => $regular > 0 && $price < $regular && $product->is_on_sale() ? '-' . round( 100 - 100 * $price / $regular ) . '%' : '',
			'post.sku'      => $product->get_sku(),
			'post.stock'    => (string) ( $product->get_availability()['availability'] ?? '' ),
			'post.weight'   => $product->has_weight() ? wc_format_weight( (float) $product->get_weight() ) : '',
			'post.size'     => $product->has_dimensions() ? wc_format_dimensions( array_map( 'strval', (array) $product->get_dimensions( false ) ) ) : '',
			default         => $value,
		};
	}

	private const NAMES = [ 'post.price', 'post.saving', 'post.sku', 'post.stock', 'post.weight', 'post.size' ];

	/**
	 * @param array<string, string> $names
	 * @return array<string, string>
	 */
	public function field_names( array $names, string $type ): array {
		return 'product' !== $type ? $names : $names + array_combine( self::NAMES, [
			__( 'Price', 'goo1-builder' ),
			__( 'Saving in percent', 'goo1-builder' ),
			__( 'Product number', 'goo1-builder' ),
			__( 'Stock', 'goo1-builder' ),
			__( 'Weight', 'goo1-builder' ),
			__( 'Size of the product', 'goo1-builder' ),
		] );
	}

	/** @return array<string, string> HTML of the elements that look different for every product of a list, for the editor. */
	public static function previews( bool $list ): array {
		if ( ! self::active() || ! self::product() ) {
			return [];
		}
		if ( ! has_action( 'woocommerce_simple_add_to_cart' ) ) {
			WC()->frontend_includes(); // The administration goes without them.
		}
		return [ 'block.price' => self::price(), 'block.rating' => self::rating( true ), 'block.summary' => self::summary(), 'block.addtocart' => $list ? self::printed( fn() => woocommerce_template_loop_add_to_cart() ) : self::add_to_cart() ];
	}
}
