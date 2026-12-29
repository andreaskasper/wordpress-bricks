<?php

namespace Goo1\Builder;

/** Sections used on several pages. Pages only hold a reference, so a change shows everywhere at once. */
final class Parts {

	public const TYPE   = 'gwb_part';
	private const BLOCK = 'gwb/part';

	/** @var array<int, true> parts being printed, so one inside itself does not run forever */
	private array $open = [];

	public function register(): void {
		add_action( 'init', [ $this, 'types' ] );
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_action( 'template_redirect', [ $this, 'hide' ], 1 );
	}

	public function types(): void {
		register_post_type( self::TYPE, [
			'labels'              => [
				'name'          => __( 'Bricks sections', 'goo1-builder' ),
				'singular_name' => __( 'Bricks section', 'goo1-builder' ),
				'edit_item'     => __( 'Edit section', 'goo1-builder' ),
				'search_items'  => __( 'Search sections', 'goo1-builder' ),
				'not_found'     => __( 'No sections yet. In the editor, select an element and save it as a section.', 'goo1-builder' ),
			],
			'public'              => false,
			// The editor shows a section on its own page. Visitors are turned away in hide().
			'publicly_queryable'  => true,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => 'themes.php',
			'show_in_admin_bar'   => false,
			'rewrite'             => false,
			'query_var'           => false,
			'supports'            => [ 'title', 'editor', 'revisions' ],
			'capability_type'     => 'page',
			'capabilities'        => [ 'create_posts' => 'do_not_allow' ],
			'map_meta_cap'        => true,
		] );
		register_block_type( self::BLOCK, [
			'api_version'     => 3,
			'attributes'      => [ 'id' => [ 'type' => 'integer', 'default' => 0 ] ],
			'supports'        => [ 'inserter' => false, 'className' => false ],
			'render_callback' => fn( array $attributes ): string => $this->render( $attributes['id'] ),
		] );
	}

	public function hide(): void {
		if ( is_singular( self::TYPE ) && ! current_user_can( 'edit_post', get_queried_object_id() ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
		}
	}

	private function render( int $id ): string {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || self::TYPE !== $post->post_type || 'publish' !== $post->post_status || isset( $this->open[ $id ] ) ) {
			return '';
		}
		$this->open[ $id ] = true;
		Forms::section( $id );
		$html              = do_blocks( $post->post_content );
		unset( $this->open[ $id ] );
		return $html;
	}

	public function routes(): void {
		register_rest_route( 'gwb/v1', '/parts', [
			'methods'             => 'GET',
			'permission_callback' => fn() => current_user_can( 'edit_posts' ),
			'callback'            => fn() => self::all(),
		] );
		register_rest_route( 'gwb/v1', '/parts', [
			'methods'             => 'POST',
			'permission_callback' => fn() => Access::full() && current_user_can( 'publish_pages' ),
			'callback'            => fn( \WP_REST_Request $request ) => self::create( $request['title'], $request['root'] ),
			'args'                => [
				'title' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
				'root'  => [ 'type' => 'array', 'required' => true ],
			],
		] );
	}

	/**
	 * @param array<mixed> $root
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create( string $title, array $root ): array|\WP_Error {
		$id = wp_insert_post( wp_slash( [ 'post_type' => self::TYPE, 'post_status' => 'publish', 'post_title' => $title ] ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$saved = ( new Pages() )->save( $id, $root );
		if ( is_wp_error( $saved ) ) {
			wp_delete_post( $id, true );
			return $saved;
		}
		return [ 'id' => $id, 'title' => $title, 'root' => $saved['root'] ];
	}

	/** @return list<array{id: int, title: string, root: list<array<string, mixed>>}> */
	public static function all(): array {
		$pages = new Pages();
		$out   = [];
		foreach ( get_posts( [ 'post_type' => self::TYPE, 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
			$page = $pages->load( $post->ID );
			if ( ! is_wp_error( $page ) ) {
				$out[] = [ 'id' => $post->ID, 'title' => $post->post_title, 'root' => $page['root'] ];
			}
		}
		return $out;
	}
}
