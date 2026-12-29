<?php

namespace Goo1\Builder;

/**
 * Values that belong to a post or the website, written as {{post.title}} in a text or an address.
 * They are filled in on every request.
 */
final class Fields {

	private const NAME = '\{\{([a-z]+(?:\.[a-zA-Z0-9_-]+){1,2})\}\}';

	public static function used( string $html ): bool {
		return str_contains( $html, '{{' );
	}

	/** Fills in all values for the current post. */
	public static function fill( string $html ): string {
		if ( ! self::used( $html ) ) {
			return $html;
		}
		// Pictures bring their size and smaller versions along. Without a picture the whole tag goes.
		$html = (string) preg_replace_callback( '~<img\b[^>]*? src="\{\{(post\.image|site\.logo)\}\}"[^>]*>~', fn( $m ) => self::image( $m[0], $m[1] ), $html );
		$html = (string) preg_replace_callback( '~ (href|src|poster|action)="([^"]*\{\{[^"]*)"~', function ( $m ) {
			$url = (string) preg_replace_callback( '~' . self::NAME . '~', fn( $n ) => self::value( $n[1] ), html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5 ) );
			return " $m[1]=\"" . esc_url( $url ) . '"';
		}, $html );
		// Brackets are written out, so a value can neither be a shortcode nor name another value.
		return (string) preg_replace_callback( '~' . self::NAME . '~', fn( $m ) => str_replace( [ '[', '{' ], [ '&#091;', '&#123;' ], esc_html( self::value( $m[1] ) ) ), $html );
	}

	/** Fills in the values of a text that is not HTML. */
	public static function text( string $text ): string {
		return (string) preg_replace_callback( '~' . self::NAME . '~', fn( $m ) => self::value( $m[1] ), $text );
	}

	/** A value as plain text. */
	public static function value( string $name ): string {
		[ $group, $key, $sub ] = explode( '.', $name ) + [ '', '', '' ];
		$post                  = get_post();
		$value                 = match ( $group ) {
			'site'    => match ( $key ) {
				'name'    => get_bloginfo( 'name' ),
				'tagline' => get_bloginfo( 'description' ),
				'url'     => home_url( '/' ),
				'year'    => wp_date( 'Y' ),
				'logo'    => wp_get_attachment_image_url( self::logo(), 'full' ),
				default   => '',
			},
			'archive' => match ( $key ) {
				'title'       => is_search() ? get_search_query( false ) : ( is_home() ? single_post_title( '', false ) : get_the_archive_title() ),
				'description' => get_the_archive_description(),
				default       => '',
			},
			'search'  => 'query' === $key ? get_search_query( false ) : '',
			'post'    => $post ? self::post( $post, $key, $sub ) : '',
			default   => '',
		};
		/** Changes a value or adds an own one, for example {{shop.phone}}. */
		$value = apply_filters( 'gwb_field', $value, $name, $post );
		return is_scalar( $value ) ? trim( html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES | ENT_HTML5 ) ) : '';
	}

	private static function post( \WP_Post $post, string $key, string $sub ): mixed {
		if ( 'meta' === $key ) {
			return in_array( $sub, self::meta_keys( $post->post_type ), true ) && ! post_password_required( $post ) ? get_post_meta( $post->ID, $sub, true ) : '';
		}
		return match ( $key ) {
			'title'      => get_the_title( $post ),
			'url'        => get_permalink( $post ),
			'excerpt'    => get_the_excerpt( $post ),
			'date'       => get_the_date( '', $post ),
			'modified'   => get_the_modified_date( '', $post ),
			'author'     => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'authorurl'  => get_author_posts_url( (int) $post->post_author ),
			'image'      => get_the_post_thumbnail_url( $post, 'large' ),
			'categories' => self::terms( $post, true ),
			'tags'       => self::terms( $post, false ),
			'comments'   => get_comments_number( $post ),
			default      => '',
		};
	}

	/** Names of the categories or tags, whatever they are called for this type of post. */
	private static function terms( \WP_Post $post, bool $hierarchical ): string {
		foreach ( get_object_taxonomies( $post, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->hierarchical === $hierarchical && 'post_format' !== $taxonomy->name ) {
				$terms = get_the_terms( $post, $taxonomy->name );
				return is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '';
			}
		}
		return '';
	}

	/**
	 * Custom fields that may be shown: those WordPress or a plugin registered for its public interface,
	 * and those somebody allowed. Others may hold internal data.
	 *
	 * @return list<string>
	 */
	public static function meta_keys( string $type ): array {
		static $known = [];
		if ( ! isset( $known[ $type ] ) ) {
			$registered = get_registered_meta_keys( 'post', $type ) + get_registered_meta_keys( 'post' );
			$keys       = array_keys( array_filter( $registered, fn( $args ) => ! empty( $args['show_in_rest'] ) ) );
			$allowed    = preg_split( '/[\s,]+/', (string) get_option( 'gwb_meta_keys', '' ), -1, PREG_SPLIT_NO_EMPTY ) ?: [];
			/** Names of custom fields that may be used as {{post.meta.name}}. */
			$known[ $type ] = array_values( array_filter( (array) apply_filters( 'gwb_meta_keys', array_merge( $keys, $allowed ), $type ), fn( $key ) => is_string( $key ) && preg_match( '/^[a-zA-Z0-9_-]+$/D', $key ) ) );
		}
		return $known[ $type ];
	}

	private static function logo(): int {
		return (int) ( get_theme_mod( 'custom_logo' ) ?: get_option( 'site_logo' ) ?: get_option( 'site_icon' ) );
	}

	private static function image( string $tag, string $name ): string {
		$id    = 'site.logo' === $name ? self::logo() : (int) get_post_thumbnail_id();
		$image = $id ? wp_get_attachment_image_src( $id, 'site.logo' === $name ? 'full' : 'large' ) : false;
		if ( ! $image ) {
			return '';
		}
		$tag    = (string) preg_replace( '~ (?:src|srcset|sizes|width|height)="[^"]*"~', '', $tag );
		$srcset = (string) wp_get_attachment_image_srcset( $id, 'site.logo' === $name ? 'full' : 'large' );
		$new    = ' src="' . esc_url( $image[0] ) . "\" width=\"$image[1]\" height=\"$image[2]\"" . ( $srcset ? ' srcset="' . esc_attr( $srcset ) . '" sizes="(max-width: ' . $image[1] . "px) 100vw, $image[1]px\"" : '' );
		if ( str_contains( $tag, ' alt=""' ) ) {
			$tag = str_replace( ' alt=""', ' alt="' . esc_attr( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) . '"', $tag );
		}
		return '<img' . $new . substr( $tag, 4 );
	}

	/** @return array<string, string> English labels by name. */
	public static function names( string $type ): array {
		$names = [
			'post.title'          => __( 'Title', 'goo1-builder' ),
			'post.excerpt'        => __( 'Excerpt', 'goo1-builder' ),
			'post.date'           => __( 'Date', 'goo1-builder' ),
			'post.modified'       => __( 'Last change', 'goo1-builder' ),
			'post.author'         => __( 'Author', 'goo1-builder' ),
			'post.categories'     => __( 'Categories', 'goo1-builder' ),
			'post.tags'           => __( 'Tags', 'goo1-builder' ),
			'post.comments'       => __( 'Number of comments', 'goo1-builder' ),
			'post.url'            => __( 'Address of the post', 'goo1-builder' ),
			'post.authorurl'      => __( 'Address of the author', 'goo1-builder' ),
			'post.image'          => __( 'Featured image', 'goo1-builder' ),
			'archive.title'       => __( 'Title of the archive', 'goo1-builder' ),
			'archive.description' => __( 'Description of the archive', 'goo1-builder' ),
			'search.query'        => __( 'Search term', 'goo1-builder' ),
			'site.name'           => __( 'Name of the website', 'goo1-builder' ),
			'site.tagline'        => __( 'Tagline of the website', 'goo1-builder' ),
			'site.year'           => __( 'Current year', 'goo1-builder' ),
			'site.url'            => __( 'Address of the website', 'goo1-builder' ),
			'site.logo'           => __( 'Logo of the website', 'goo1-builder' ),
		];
		foreach ( self::meta_keys( $type ) as $key ) {
			$names[ "post.meta.$key" ] = $key;
		}
		/** Names of own values, so the editor offers them. */
		return (array) apply_filters( 'gwb_field_names', $names, $type );
	}

	/** @return array<string, string> All values for the current post, for the editor. */
	public static function values( string $type ): array {
		$out = [];
		foreach ( self::names( $type ) as $name => $label ) {
			$out[ $name ] = self::value( $name );
		}
		return $out;
	}
}
