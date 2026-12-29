<?php

namespace Goo1\Builder;

/**
 * Filters for the shop and the pages of its categories. They are plain links and one form, so they work
 * without scripts. WooCommerce does the work: price, rating and attributes use its own addresses.
 */
final class Filter {

	/** Parts of the address that stay when a filter changes. Attributes come on top of them. */
	private const KEPT = [ 's', 'post_type', 'orderby', 'min_price', 'max_price', 'rating_filter', 'in_stock', 'on_sale' ];

	private const PRICE = [ 'min_price', 'max_price' ];

	public static function register(): void {
		add_action( 'woocommerce_product_query', [ self::class, 'narrow' ] );
		add_filter( 'wp_robots', fn( array $robots ): array => self::here() && self::chosen() ? [ 'noindex' => true, 'follow' => true ] + $robots : $robots );
	}

	/** The two filters WooCommerce does not have. */
	public static function narrow( \WP_Query $query ): void {
		$given = self::given();
		if ( isset( $given['in_stock'] ) ) {
			$query->set( 'tax_query', [ ...(array) $query->get( 'tax_query' ), [ 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => 'outofstock', 'operator' => 'NOT IN' ] ] );
		}
		if ( isset( $given['on_sale'] ) ) {
			$sale = wc_get_product_ids_on_sale();
			$in   = array_filter( (array) $query->get( 'post__in' ) );
			$query->set( 'post__in', ( $in ? array_intersect( $in, $sale ) : $sale ) ?: [ 0 ] );
		}
	}

	private static function here(): bool {
		return is_shop() || is_product_taxonomy();
	}

	/** @return array<string, string> The filters and the order in the address. */
	private static function given(): array {
		$given = [];
		foreach ( $_GET as $name => $value ) {
			if ( is_string( $name ) && is_string( $value ) && '' !== $value && ( in_array( $name, self::KEPT, true ) || preg_match( '/^(filter|query_type)_./', $name ) ) ) {
				$given[ $name ] = sanitize_text_field( wp_unslash( $value ) );
			}
		}
		return $given;
	}

	/** @return array<string, string> Without the order, the search and what only explains another filter. */
	private static function chosen(): array {
		return array_filter( self::given(), fn( $name ) => ! in_array( $name, [ 's', 'post_type', 'orderby' ], true ) && ! str_starts_with( $name, 'query_type_' ), ARRAY_FILTER_USE_KEY );
	}

	/** The first page of the current list, without filters. */
	private static function base(): string {
		$term = is_product_taxonomy() ? get_queried_object() : null;
		$url  = $term instanceof \WP_Term ? get_term_link( $term ) : '';
		return is_string( $url ) && '' !== $url ? $url : self::shop();
	}

	private static function shop(): string {
		// The address of the page itself redirects on websites with plain links and would lose the filters.
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === wc_get_page_id( 'shop' ) ? home_url( '/' ) : (string) get_post_type_archive_link( 'product' );
	}

	/** @param array<string, ?string> $change null removes a filter. */
	private static function url( array $change, string $base = '' ): string {
		$new = array_filter( array_merge( self::given(), $change ), fn( $value ) => null !== $value && '' !== $value );
		return add_query_arg( array_map( 'rawurlencode', $new ), $base ?: self::base() );
	}

	private static function link( string $text, string $url, bool $on = false, ?int $number = null ): string {
		return '<li><a class="gp-link" rel="nofollow" href="' . esc_url( $url ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . esc_html( $text )
			. ( null === $number ? '' : ' <span class="gp-number">(' . esc_html( number_format_i18n( $number ) ) . ')</span>' ) . '</a></li>';
	}

	/** @param array<string, string> $attributes */
	public static function render( array $attributes ): string {
		$by = $attributes['by'];
		if ( defined( 'REST_REQUEST' ) ) {
			return self::example( $by, self::taxonomy( (int) $attributes['attribute'] ) );
		}
		if ( ! self::here() ) {
			return '';
		}
		if ( 'price' === $by ) {
			return self::price( self::given(), self::base() );
		}
		$links = match ( $by ) {
			'attribute' => self::terms( self::taxonomy( (int) $attributes['attribute'] ) ),
			'rating'    => self::ratings(),
			'offers'    => self::offers(),
			'chosen'    => self::active(),
			default     => self::categories(),
		};
		return '' === $links ? '' : "<ul class=\"gp-list\">$links</ul>";
	}

	private static function categories(): string {
		$now   = is_product_category() ? get_queried_object() : null;
		$now   = $now instanceof \WP_Term ? $now : null;
		$find  = fn( int $parent ): array => is_array( $terms = get_terms( [ 'taxonomy' => 'product_cat', 'parent' => $parent, 'hide_empty' => true ] ) ) ? $terms : [];
		$terms = $find( $now->term_id ?? 0 );
		// The lowest level shows its neighbors.
		$terms = $terms || ! $now ? $terms : $find( $now->parent );
		$links = $now && $terms ? self::link( __( 'All products', 'goo1-builder' ), self::url( [], self::shop() ) ) : '';
		foreach ( $terms as $term ) {
			$url    = get_term_link( $term );
			$links .= is_string( $url ) ? self::link( $term->name, self::url( [], $url ), $now && $now->term_id === $term->term_id ) : '';
		}
		return $links;
	}

	/** The taxonomy of an attribute, the first one if none was chosen. */
	private static function taxonomy( int $id ): string {
		$id = $id ?: (int) ( array_values( wc_get_attribute_taxonomies() )[0]->attribute_id ?? 0 );
		return $id ? wc_attribute_taxonomy_name_by_id( $id ) : '';
	}

	private static function terms( string $taxonomy ): string {
		$terms = '' !== $taxonomy && taxonomy_exists( $taxonomy ) ? get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => true ] ) : [];
		if ( ! $terms || ! is_array( $terms ) ) {
			return '';
		}
		$name   = substr( $taxonomy, 3 );
		$chosen = \WC_Query::get_layered_nav_chosen_attributes()[ $taxonomy ]['terms'] ?? [];
		$counts = self::counts( $terms, $taxonomy );
		$links  = '';
		foreach ( $terms as $term ) {
			$on = in_array( $term->slug, $chosen, true );
			if ( ! $on && null !== $counts && empty( $counts[ $term->term_id ] ) ) {
				continue;
			}
			$list   = $on ? array_diff( $chosen, [ $term->slug ] ) : [ ...$chosen, $term->slug ];
			$links .= self::link( $term->name, self::url( [ "filter_$name" => self::slugs( $list ), "query_type_$name" => $list ? 'or' : null ] ), $on, null === $counts ? null : (int) ( $counts[ $term->term_id ] ?? 0 ) );
		}
		return $links;
	}

	/** @param array<string> $slugs WordPress stores other alphabets encoded, WooCommerce reads them decoded. */
	private static function slugs( array $slugs ): string {
		return implode( ',', array_map( 'rawurldecode', $slugs ) );
	}

	/**
	 * How many products each value would show, or null if WooCommerce cannot tell.
	 *
	 * @param array<\WP_Term> $terms
	 * @return array<int, int>|null
	 */
	private static function counts( array $terms, string $taxonomy ): ?array {
		/** @var class-string $class */
		$class = 'Automattic\WooCommerce\Internal\ProductAttributesLookup\Filterer';
		// Its numbers know neither price nor sale. No number is better than a wrong one.
		if ( array_intersect_key( self::given(), array_flip( [ ...self::PRICE, 'on_sale' ] ) ) || ! class_exists( $class ) ) {
			return null;
		}
		$count = [ wc_get_container()->get( $class ), 'get_filtered_term_product_counts' ];
		return is_callable( $count ) ? array_map( 'intval', (array) $count( wp_list_pluck( $terms, 'term_id' ), $taxonomy, 'or' ) ) : null;
	}

	private static function ratings(): string {
		$links = '';
		foreach ( [ 4, 3, 2 ] as $stars ) {
			$value  = implode( ',', range( $stars, 5 ) );
			$on     = $value === ( self::given()['rating_filter'] ?? '' );
			$links .= self::link( self::stars( $stars ), self::url( [ 'rating_filter' => $on ? null : $value ] ), $on );
		}
		return $links;
	}

	private static function stars( int $stars ): string {
		/* translators: %s: number of stars */
		return sprintf( __( '%s stars or more', 'goo1-builder' ), number_format_i18n( $stars ) );
	}

	private static function offers(): string {
		$links = '';
		foreach ( [ 'in_stock' => __( 'In stock', 'goo1-builder' ), 'on_sale' => __( 'On sale', 'goo1-builder' ) ] as $name => $text ) {
			$on     = isset( self::given()[ $name ] );
			$links .= self::link( $text, self::url( [ $name => $on ? null : '1' ] ), $on );
		}
		return $links;
	}

	/** Everything that is chosen, to be taken away one by one. */
	private static function active(): string {
		$given = self::chosen();
		$links = '';
		$off   = function ( string $text, array $change ) use ( &$links ): void {
			/* translators: %s: name of a filter */
			$links .= '<li><a class="gp-link" rel="nofollow" href="' . esc_url( self::url( $change ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Remove filter: %s', 'goo1-builder' ), $text ) ) . '">' . esc_html( $text ) . ' <span aria-hidden="true">×</span></a></li>';
		};
		$price = array_map( fn( $name ) => is_numeric( $given[ $name ] ?? '' ) ? html_entity_decode( wp_strip_all_tags( wc_price( (float) $given[ $name ] ) ) ) : '', self::PRICE );
		if ( '' !== implode( '', $price ) ) {
			/* translators: %s: price or symbol of the currency */
			$text = [ __( 'From %s', 'goo1-builder' ), __( 'To %s', 'goo1-builder' ) ];
			$off( '' === $price[1] ? sprintf( $text[0], $price[0] ) : ( '' === $price[0] ? sprintf( $text[1], $price[1] ) : implode( ' – ', $price ) ), array_fill_keys( self::PRICE, null ) );
		}
		foreach ( \WC_Query::get_layered_nav_chosen_attributes() as $taxonomy => $data ) {
			$name = substr( (string) $taxonomy, 3 );
			foreach ( $data['terms'] as $slug ) {
				$term = get_term_by( 'slug', $slug, (string) $taxonomy );
				$rest = array_diff( $data['terms'], [ $slug ] );
				if ( $term instanceof \WP_Term ) {
					$off( $term->name, [ "filter_$name" => self::slugs( $rest ), "query_type_$name" => $rest ? 'or' : null ] );
				}
			}
		}
		if ( isset( $given['rating_filter'] ) ) {
			$off( self::stars( (int) min( explode( ',', $given['rating_filter'] ) ) ), [ 'rating_filter' => null ] );
		}
		if ( isset( $given['in_stock'] ) ) {
			$off( __( 'In stock', 'goo1-builder' ), [ 'in_stock' => null ] );
		}
		if ( isset( $given['on_sale'] ) ) {
			$off( __( 'On sale', 'goo1-builder' ), [ 'on_sale' => null ] );
		}
		$none = array_fill_keys( array_keys( array_filter( self::given(), fn( $name ) => ! in_array( $name, [ 's', 'post_type', 'orderby' ], true ), ARRAY_FILTER_USE_KEY ) ), null );
		return '' === $links ? '' : $links . self::link( __( 'Remove all filters', 'goo1-builder' ), self::url( $none ) );
	}

	/** @param array<string, string> $given */
	private static function price( array $given, string $base ): string {
		// A form drops what its address has after the question mark.
		wp_parse_str( (string) wp_parse_url( $base, PHP_URL_QUERY ), $own );
		$hidden = '';
		foreach ( array_diff_key( $given, array_flip( self::PRICE ) ) + $own as $name => $value ) {
			$hidden .= is_string( $value ) ? '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( $value ) . '">' : '';
		}
		$inputs = '';
		$symbol = html_entity_decode( get_woocommerce_currency_symbol() );
		/* translators: %s: price or symbol of the currency */
		foreach ( [ 'min_price' => __( 'From %s', 'goo1-builder' ), 'max_price' => __( 'To %s', 'goo1-builder' ) ] as $name => $label ) {
			$value   = $given[ $name ] ?? '';
			$inputs .= '<label class="gp-label">' . esc_html( sprintf( $label, $symbol ) ) . ' <input class="gp-input" type="number" min="0" step="any" inputmode="decimal" name="' . $name . '" value="' . esc_attr( is_numeric( $value ) ? $value : '' ) . '"></label>';
		}
		return '<form class="gp-form" method="get" action="' . esc_url( strtok( $base, '?' ) ?: $base ) . '">' . $hidden . $inputs . '<button class="gp-button">' . esc_html__( 'Apply', 'goo1-builder' ) . '</button></form>';
	}

	private static function example( string $by, string $taxonomy ): string {
		if ( 'price' === $by ) {
			return self::price( [], '' );
		}
		$names = fn( string $of ): array => is_array( $terms = get_terms( [ 'taxonomy' => $of, 'number' => 6, 'parent' => 0, 'hide_empty' => false ] ) ) ? wp_list_pluck( $terms, 'name' ) : [];
		$texts = match ( $by ) {
			'attribute' => ( '' !== $taxonomy ? $names( $taxonomy ) : [] ) ?: [ __( 'The shop has no attributes yet.', 'goo1-builder' ) ],
			'rating'    => array_map( self::stars( ... ), [ 4, 3, 2 ] ),
			'offers'    => [ __( 'In stock', 'goo1-builder' ), __( 'On sale', 'goo1-builder' ) ],
			'chosen'    => [ __( 'In stock', 'goo1-builder' ) . ' ×', __( 'Remove all filters', 'goo1-builder' ) ],
			default     => $names( 'product_cat' ),
		};
		return '<ul class="gp-list">' . implode( '', array_map( fn( $text ) => self::link( $text, '' ), $texts ) ) . '</ul>';
	}

	/** @return list<array{string, string}> */
	public static function attributes(): array {
		return Shop::active() ? array_values( array_map( fn( $attribute ) => [ (string) $attribute->attribute_id, (string) $attribute->attribute_label ], wc_get_attribute_taxonomies() ) ) : [];
	}
}
