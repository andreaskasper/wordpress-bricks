<?php

namespace Goo1\Builder;

/** The parts of a page that are different on every request: menus, lists of posts, the content of a post. */
final class Blocks {

	private int $menus = 0;

	private static int $loops = 0;

	/** @var array<int, true> posts whose content is being printed */
	private array $open = [];

	public function register(): void {
		add_action( 'init', [ $this, 'types' ] );
		add_action( 'rest_api_init', [ $this, 'routes' ] );
	}

	public function types(): void {
		$blocks = [
			'menu'     => [ [ 'menu', 'open' ], fn( $a ) => $this->menu( $a ) ],
			'posts'    => [ [ 'source', 'type', 'term', 'count', 'offset', 'order' ], fn( $a, $content, $block ) => self::loop( $this->query( $a ), $block, 'current' === $a['source'] ) ],
			'pages'    => [ [], fn() => $this->pages() ],
			'content'  => [ [], fn() => $this->content() ],
			'comments' => [ [], fn() => $this->comments() ],
		];
		foreach ( $blocks as $name => [ $attributes, $render ] ) {
			self::add( $name, $attributes, $render );
		}
	}

	/** @param list<string> $attributes */
	public static function add( string $name, array $attributes, callable $render ): void {
		register_block_type( "gwb/$name", [
			'api_version'       => 3,
			'attributes'        => array_fill_keys( $attributes, [ 'type' => 'string', 'default' => '' ] ),
			'supports'          => [ 'inserter' => false, 'className' => false ],
			// The template of a list is printed once for every post.
			'skip_inner_blocks' => in_array( $name, [ 'posts', 'products' ], true ),
			'render_callback'   => $render,
		] );
	}

	/** Whether a list is being printed. */
	public static function in_loop(): bool {
		return self::$loops > 0;
	}

	/** @param array<string, string> $attributes */
	private function menu( array $attributes ): string {
		$menu = wp_get_nav_menu_object( (int) $attributes['menu'] ) ?: ( wp_get_nav_menus()[0] ?? null );
		if ( ! $menu ) {
			return '';
		}
		$class = fn( array $atts ): array => [ 'class' => trim( 'gp-link ' . ( $atts['class'] ?? '' ) ) ] + $atts;
		add_filter( 'nav_menu_link_attributes', $class );
		$id   = 'gwb-menu-' . ++$this->menus;
		$list = (string) wp_nav_menu( [
			'menu'        => $menu->term_id,
			'container'   => '',
			'echo'        => false,
			'fallback_cb' => false,
			'items_wrap'  => ( 'never' === $attributes['open'] ? '<ul class="gp-list">' : "<ul class=\"gp-list\" id=\"$id\" popover>" ) . '%3$s</ul>',
		] );
		remove_filter( 'nav_menu_link_attributes', $class );
		if ( '' === $list || 'never' === $attributes['open'] ) {
			return $list;
		}
		// The browser opens and closes the menu itself, also with the Escape key.
		return "<button type=\"button\" class=\"gp-toggle\" popovertarget=\"$id\" aria-label=\"" . esc_attr__( 'Menu', 'goo1-builder' ) . '"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M2 3.250h12v1.500H2zM2 7.250h12v1.500H2zM2 11.250h12v1.500H2z"/></svg></button>' . $list;
	}

	/** @param array<string, string> $attributes */
	private function query( array $attributes ): \WP_Query {
		global $wp_query;
		if ( 'current' === $attributes['source'] && ! $wp_query->is_singular() && ! defined( 'REST_REQUEST' ) ) {
			return $wp_query;
		}
		$type  = '' === $attributes['type'] ? 'post' : $attributes['type'];
		$count = '' === $attributes['count'] ? 6 : max( 1, min( 100, (int) $attributes['count'] ) );
		$args  = [
			'post_type'           => is_post_type_viewable( $type ) ? $type : 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => $count,
			'offset'              => max( 0, (int) $attributes['offset'] ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'post__not_in'        => is_singular() ? [ get_queried_object_id() ] : [],
		];
		$args += match ( $attributes['order'] ) {
			'oldest' => [ 'orderby' => 'date', 'order' => 'ASC' ],
			'title'  => [ 'orderby' => 'title', 'order' => 'ASC' ],
			'manual' => [ 'orderby' => [ 'menu_order' => 'ASC', 'date' => 'DESC' ] ],
			'random' => [ 'orderby' => 'rand' ],
			default  => [ 'orderby' => 'date', 'order' => 'DESC' ],
		};
		$term = (int) $attributes['term'] ? get_term( (int) $attributes['term'] ) : null;
		if ( $term instanceof \WP_Term ) {
			$args['tax_query'] = [ [ 'taxonomy' => $term->taxonomy, 'terms' => $term->term_id ] ];
		}
		if ( 'related' === $attributes['source'] && is_singular() ) {
			$args['tax_query'] = [ 'relation' => 'OR' ];
			foreach ( get_object_taxonomies( (string) get_post_type( get_queried_object_id() ), 'objects' ) as $taxonomy ) {
				$terms = $taxonomy->public ? get_the_terms( get_queried_object_id(), $taxonomy->name ) : [];
				if ( $terms && is_array( $terms ) ) {
					$args['tax_query'][] = [ 'taxonomy' => $taxonomy->name, 'terms' => wp_list_pluck( $terms, 'term_id' ) ];
				}
			}
		}
		/** Changes which posts a list shows. */
		return new \WP_Query( apply_filters( 'gwb_posts_query', $args, $attributes ) );
	}

	/** Prints the content of the block once for every post. */
	public static function loop( \WP_Query $query, \WP_Block $block, bool $message ): string {
		$html   = '';
		$before = $GLOBALS['post'] ?? null;
		++self::$loops;
		update_post_thumbnail_cache( $query );
		foreach ( array_filter( (array) $query->posts, fn( $post ) => $post instanceof \WP_Post ) as $post ) {
			$GLOBALS['post'] = $post;
			setup_postdata( $post );
			$inner = 0;
			$item  = '';
			foreach ( $block->parsed_block['innerContent'] as $piece ) {
				$item .= is_string( $piece ) ? $piece : render_block( $block->parsed_block['innerBlocks'][ $inner++ ] );
			}
			$html .= Fields::fill( $item );
		}
		--self::$loops;
		$GLOBALS['post'] = $before;
		if ( $before instanceof \WP_Post ) {
			setup_postdata( $before );
		}
		return '' === $html && $message ? '<p>' . esc_html__( 'Nothing found.', 'goo1-builder' ) . '</p>' : $html;
	}

	private function pages(): string {
		return defined( 'REST_REQUEST' )
			? '<span class="page-numbers current">1</span><a class="page-numbers" href="#">2</a><a class="page-numbers next" href="#">→</a>'
			: (string) paginate_links( [ 'prev_text' => '<span aria-hidden="true">←</span><span class="screen-reader-text">' . esc_html__( 'Previous page', 'goo1-builder' ) . '</span>', 'next_text' => '<span class="screen-reader-text">' . esc_html__( 'Next page', 'goo1-builder' ) . '</span><span aria-hidden="true">→</span>' ] );
	}

	private function content(): string {
		$post = get_post();
		if ( ! $post || isset( $this->open[ $post->ID ] ) || Parts::TYPE === $post->post_type || ( doing_filter( 'the_content' ) && get_queried_object_id() === $post->ID ) ) {
			return '';
		}
		$this->open[ $post->ID ] = true;
		$html                    = (string) apply_filters( 'the_content', get_the_content( null, false, $post ) );
		$html                   .= wp_link_pages( [ 'echo' => false ] );
		unset( $this->open[ $post->ID ] );
		return $html;
	}

	private function comments(): string {
		if ( ! is_singular() || ( ! comments_open() && ! get_comments_number() ) ) {
			return defined( 'REST_REQUEST' ) ? '<p>' . esc_html__( 'The comments of the post appear here.', 'goo1-builder' ) . '</p>' : '';
		}
		// Themes made of blocks have no comments.php. WordPress then uses its own, with a notice.
		add_filter( 'deprecated_file_trigger_error', '__return_false' );
		ob_start();
		comments_template();
		remove_filter( 'deprecated_file_trigger_error', '__return_false' );
		return (string) ob_get_clean();
	}

	/* ---------- for the editor ---------- */

	public function routes(): void {
		register_rest_route( 'gwb/v1', '/blocks', [
			'methods'             => 'POST',
			'permission_callback' => fn( \WP_REST_Request $request ) => Pages::editable( (int) $request['page'] ),
			'callback'            => fn( \WP_REST_Request $request ) => $this->preview( (int) $request['page'], $request['name'], $request['attributes'] ),
			'args'                => [
				'page'       => [ 'type' => 'integer', 'required' => true ],
				'name'       => [ 'type' => 'string', 'required' => true ],
				'attributes' => [ 'type' => 'object', 'default' => [], 'additionalProperties' => [ 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_.-]*$' ] ],
			],
		] );
	}

	/**
	 * What a block shows. A list of posts returns the values of its posts instead, and the editor
	 * fills them into the template that is being changed.
	 *
	 * @param array<string, string> $attributes
	 * @return array<string, mixed>|\WP_Error
	 */
	private function preview( int $page, string $name, array $attributes ): array|\WP_Error {
		if ( ! in_array( $name, Elements::get()->blocks(), true ) ) {
			return new \WP_Error( 'gwb_block', __( 'Unknown element.', 'goo1-builder' ), [ 'status' => 400 ] );
		}
		$sample = self::sample( $page );
		if ( 'gwb/posts' === $name || 'gwb/products' === $name ) {
			$items = [];
			if ( $sample ) {
				$GLOBALS['post'] = $sample;
			}
			$found = 'gwb/products' === $name ? Shop::query( $attributes ) : $this->query( $attributes + array_fill_keys( [ 'source', 'type', 'term', 'count', 'offset', 'order' ], '' ) );
			foreach ( (array) $found->posts as $post ) {
				if ( $post instanceof \WP_Post ) {
					$GLOBALS['post'] = $post;
					$items[]         = Fields::values( $post->post_type ) + Shop::previews( true );
				}
			}
			return [ 'items' => $items ];
		}
		if ( $sample ) {
			// A page cannot contain itself.
			$this->open[ $page ] = true;
			$GLOBALS['post'] = $sample;
			setup_postdata( $sample );
		}
		return [ 'html' => Fields::fill( render_block( [ 'blockName' => $name, 'attrs' => $attributes, 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ] ) ) ];
	}

	/** The post a template is shown with while it is being edited. For a page this is the page itself. */
	public static function sample( int $page ): ?\WP_Post {
		if ( Parts::TYPE !== get_post_type( $page ) ) {
			return get_post( $page );
		}
		$type  = Site::type_of( $page );
		$posts = get_posts( [ 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1 ] );
		return $posts[0] ?? null;
	}

	/** @return array<string, list<array{string, string}>> What people choose from in the editor. */
	public static function options(): array {
		$types = array_filter( get_post_types( [ 'public' => true ], 'objects' ), fn( $type ) => 'attachment' !== $type->name );
		$terms = [];
		foreach ( get_taxonomies( [ 'public' => true ], 'objects' ) as $taxonomy ) {
			$found = 'post_format' === $taxonomy->name ? [] : get_terms( [ 'taxonomy' => $taxonomy->name, 'number' => 300, 'hide_empty' => false ] );
			foreach ( is_array( $found ) ? $found : [] as $term ) {
				$terms[] = [ (string) $term->term_id, $taxonomy->labels->singular_name . ': ' . $term->name ];
			}
		}
		return [
			'menus'      => array_values( array_map( fn( $menu ) => [ (string) $menu->term_id, $menu->name ], wp_get_nav_menus() ) ),
			'types'      => array_values( array_map( fn( $type ) => [ $type->name, $type->labels->name ], $types ) ),
			'terms'      => $terms,
			'attributes' => Filter::attributes(),
		];
	}
}
