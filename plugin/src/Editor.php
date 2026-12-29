<?php

namespace Goo1\Builder;

/** The editor page, the page shown inside it, and the links that lead there. */
final class Editor {

	private const EDIT   = 'gwb_edit';
	private const NEW    = 'gwb_new';
	private const CANVAS = 'gwb_canvas';

	public function register(): void {
		add_action( 'admin_action_' . self::EDIT, [ $this, 'page' ] );
		add_action( 'admin_action_' . self::NEW, [ $this, 'create' ] );
		add_filter( 'page_row_actions', [ $this, 'row_link' ], 10, 2 );
		add_filter( 'post_row_actions', [ $this, 'row_link' ], 10, 2 );
		add_filter( 'display_post_states', [ $this, 'label' ], 10, 2 );
		add_action( 'admin_bar_menu', [ $this, 'bar_links' ], 81 );
		add_action( 'load-post.php', [ $this, 'hide_core_editor' ] );
		add_action( 'edit_form_after_title', [ $this, 'button' ] );
		// Before WordPress prepares the admin bar and keeps its place free.
		add_action( 'template_redirect', [ $this, 'canvas' ], -1 );
	}

	public static function url( int $id ): string {
		return admin_url( 'admin.php?action=' . self::EDIT . "&post=$id" );
	}

	public static function new_url(): string {
		return wp_nonce_url( admin_url( 'admin.php?action=' . self::NEW ), self::NEW );
	}

	/* ---------- links ---------- */

	/**
	 * @param array<string, string> $actions
	 * @return array<string, string>
	 */
	public function row_link( array $actions, \WP_Post $post ): array {
		if ( 'trash' !== $post->post_status && Pages::editable( $post->ID ) ) {
			$actions['gwb'] = sprintf( '<a href="%s">%s</a>', esc_url( self::url( $post->ID ) ), esc_html__( 'Edit with Bricks', 'goo1-builder' ) );
		}
		return $actions;
	}

	/**
	 * @param array<string, string> $states
	 * @return array<string, string>
	 */
	public function label( array $states, \WP_Post $post ): array {
		return Pages::built( $post ) ? $states + [ 'gwb' => 'Bricks' ] : $states;
	}

	public function bar_links( \WP_Admin_Bar $bar ): void {
		$id = is_singular() ? get_queried_object_id() : 0;
		if ( $id && Pages::editable( $id ) ) {
			$bar->add_node( [ 'id' => 'gwb-edit', 'title' => esc_html__( 'Edit with Bricks', 'goo1-builder' ), 'href' => self::url( $id ) ] );
		}
		if ( current_user_can( 'edit_pages' ) && Access::full() ) {
			$bar->add_node( [ 'id' => 'gwb-new', 'parent' => 'new-content', 'title' => esc_html__( 'Page with Bricks', 'goo1-builder' ), 'href' => self::new_url() ] );
		}
	}

	/** The core editor cannot show our block and could damage it. Title and settings stay available. */
	public function hide_core_editor(): void {
		$post = get_post( (int) ( $_GET['post'] ?? 0 ) );
		if ( $post && Pages::built( $post ) ) {
			remove_post_type_support( $post->post_type, 'editor' );
		}
	}

	public function button( \WP_Post $post ): void {
		if ( Pages::editable( $post->ID ) ) {
			printf( '<p style="margin:16px 0"><a class="button button-primary%s" href="%s">%s</a></p>', Pages::built( $post ) ? ' button-hero' : ' button-large', esc_url( self::url( $post->ID ) ), esc_html__( 'Edit with Bricks', 'goo1-builder' ) );
		}
	}

	public function create(): void {
		check_admin_referer( self::NEW );
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this page.', 'goo1-builder' ), 403 );
		}
		$id = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => __( 'New page', 'goo1-builder' ) ], true );
		if ( is_wp_error( $id ) ) {
			wp_die( $id );
		}
		wp_safe_redirect( self::url( $id ) );
		exit;
	}

	/* ---------- the page being edited ---------- */

	public static function is_canvas(): bool {
		$id = (int) ( $_GET[ self::CANVAS ] ?? 0 );
		return $id && get_queried_object_id() === $id && Pages::editable( $id );
	}

	public function canvas(): void {
		$id = (int) ( $_GET[ self::CANVAS ] ?? 0 );
		if ( ! self::is_canvas() ) {
			return;
		}
		nocache_headers();
		show_admin_bar( false );
		add_filter( 'gwb_is_builder_page', '__return_true' );
		// The editor fills in the content itself.
		add_filter( 'the_content', fn( $content ) => get_the_ID() === $id && in_the_loop() ? '<!--gwb:start--><!--gwb:end-->' : $content, PHP_INT_MAX );
	}

	/* ---------- the editor ---------- */

	public function page(): void {
		$id   = (int) ( $_GET['post'] ?? 0 );
		$post = get_post( $id );
		if ( ! $post || ! Pages::editable( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this page.', 'goo1-builder' ), 403 );
		}
		if ( 'auto-draft' === $post->post_status ) {
			// The page was just created and WordPress would throw it away.
			wp_update_post( [ 'ID' => $id, 'post_status' => 'draft', 'post_title' => __( 'New page', 'goo1-builder' ) ] );
			$post = get_post( $id );
			assert( $post instanceof \WP_Post );
		}
		$page   = ( new Pages() )->load( $id );
		$sample = Blocks::sample( $id );
		if ( $sample ) {
			$GLOBALS['post'] = $sample;
		}
		$type = $sample->post_type ?? 'post';
		if ( is_wp_error( $page ) ) {
			wp_die( $page );
		}
		$shop = Pages::built( $post ) || $page['root'] ? '' : Shop::first_content( $id );
		if ( $shop ) {
			$page['root'] = [ [ 'id' => 'shop01', 'type' => 'shop', 'props' => [ 'page' => $shop ], 'styles' => (object) [] ] ];
		}
		$view = 'publish' === $post->post_status ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post );
		if ( Parts::TYPE === $post->post_type ) {
			$view = home_url( '/?post_type=' . Parts::TYPE . "&p=$id" );
		}
		$data = [
			'page'       => $page,
			'title'      => $post->post_title,
			'status'     => $post->post_status,
			'publish'    => current_user_can( 'publish_post', $id ),
			'upload'     => current_user_can( 'upload_files' ),
			// Content from before the builder is replaced on the first save.
			'replaces'   => ! Pages::built( $post ) && '' !== trim( $post->post_content ),
			'lockedBy'   => Pages::lock( $id ),
			'canvas'     => add_query_arg( self::CANVAS, $id, $view ),
			'view'       => $view,
			'back'       => admin_url( 'edit.php?post_type=' . $post->post_type ),
			'api'        => rest_url( "gwb/v1/pages/$id" ),
			'media'      => rest_url( 'wp/v2/media' ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'locale'     => str_replace( '_', '-', get_user_locale() ),
			'id'         => $id,
			'full'       => Access::full(),
			'design'     => Design::load(),
			'designDraft' => Design::draft(),
			'css'        => current_user_can( 'unfiltered_html' ),
			'fonts'      => Design::families(),
			'fontPage'   => current_user_can( 'edit_theme_options' ) ? admin_url( 'font-library.php' ) : '',
			'site'       => rest_url( 'gwb/v1' ),
			'edit'       => self::url( 0 ),
			'parts'      => Parts::all(),
			'options'    => Blocks::options(),
			'fields'     => Fields::names( $type ),
			'values'     => (object) ( Fields::values( $type ) + Shop::previews( false ) ),
			'definition' => Elements::get()->export(),
			'strings'    => self::strings(),
		];
		$file = fn( string $name ): string => esc_url( plugins_url( "build/$name", PLUGIN_FILE ) . '?ver=' . filemtime( dirname( PLUGIN_FILE ) . "/build/$name" ) );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		printf(
			'<!doctype html><html lang="%s"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="referrer" content="same-origin"><title>%s</title><link rel="stylesheet" href="%s"></head><body><div id="app"></div><script type="application/json" id="data">%s</script><script src="%s"></script></body></html>',
			esc_attr( str_replace( '_', '-', get_user_locale() ) ),
			esc_html( $post->post_title . ' – Bricks' ),
			$file( 'editor.css' ), // phpcs:ignore
			wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ),
			$file( 'editor.js' )
		);
		exit;
	}

	/** @return array<string, string> Texts of the editor by their English original. */
	private static function strings(): array {
		return require __DIR__ . '/strings.php';
	}
}
