<?php

namespace Goo1\Builder;

/**
 * Stores pages and delivers them.
 *
 * The compiled HTML is the page's own content, wrapped in one block that names the
 * stylesheet. The editable tree lies in a hidden child post, which visitors never load.
 */
final class Pages {

	private const TREE  = 'gwb_doc';
	private const BLOCK = 'gwb/page';

	/** @var list<int> sections whose files are loaded */
	private array $loaded = [];

	public function register(): void {
		add_action( 'init', [ $this, 'types' ] );
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_action( 'wp', [ $this, 'protect_html' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ], 100 );
		add_filter( 'wp_insert_post_data', [ $this, 'keep_content' ], 10, 3 );
		add_action( 'wp_restore_post_revision', [ $this, 'restore' ], 10, 2 );
		add_action( 'before_delete_post', [ $this, 'delete' ] );
	}

	public function types(): void {
		register_post_type( self::TREE, [
			'public'          => false,
			'supports'        => [ 'revisions' ],
			'capability_type' => 'page',
			'can_export'      => true,
		] );
		// The block keeps wpautop away and lets dynamic blocks inside it render on their own.
		register_block_type( self::BLOCK, [
			'api_version'     => 3,
			'attributes'      => [
				'css' => [ 'type' => 'string' ],
				'doc' => [ 'type' => 'string' ],
				'js'  => [ 'type' => 'array' ],
				'parts' => [ 'type' => 'array' ],
			],
			'supports'        => [ 'inserter' => false, 'className' => false ],
			'render_callback' => fn( array $attributes, string $content ): string => Fields::fill( trim( $content, "\n" ) ),
		] );
	}

	/* ---------- editing ---------- */

	public function routes(): void {
		$args = [
			'permission_callback' => fn( \WP_REST_Request $request ) => self::editable( (int) $request['id'] ),
			'args'                => [ 'id' => [ 'type' => 'integer' ] ],
		];
		register_rest_route( 'gwb/v1', '/pages', [
			'methods'             => 'GET',
			'permission_callback' => fn() => current_user_can( 'edit_posts' ),
			'callback'            => fn( \WP_REST_Request $request ) => self::list( trim( $request['search'] ), (int) $request['except'] ),
			'args'                => [ 'search' => [ 'type' => 'string', 'default' => '' ], 'except' => [ 'type' => 'integer', 'default' => 0 ] ],
		] );
		register_rest_route( 'gwb/v1', '/pages/(?P<id>\d+)', [
			$args + [ 'methods' => 'GET', 'callback' => fn( \WP_REST_Request $request ) => $this->load( (int) $request['id'] ) ],
			array_replace( $args, [
				'methods'  => 'POST',
				'callback' => fn( \WP_REST_Request $request ) => $this->save( (int) $request['id'], $request['root'], $request['version'], array_filter( [ 'post_title' => $request['title'], 'post_status' => $request['publish'] ? 'publish' : null ], 'is_string' ) ),
				'args'     => $args['args'] + [
					'root'    => [ 'type' => 'array', 'required' => true ],
					'version' => [ 'type' => 'string', 'required' => true, 'description' => 'The version this change is based on, empty for a new page.' ],
					'title'   => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'publish' => [ 'type' => 'boolean', 'default' => false ],
				],
			] ),
		] );
		register_rest_route( 'gwb/v1', '/pages/(?P<id>\d+)/draft', [
			array_replace( $args, [
				'methods'  => 'POST',
				'callback' => fn( \WP_REST_Request $request ) => $this->save_draft( (int) $request['id'], $request['root'], $request['design'], $request['design_version'] ),
				'args'     => $args['args'] + [
					'root'           => [ 'type' => 'array', 'required' => true ],
					'design'         => [ 'type' => [ 'object', 'null' ] ],
					'design_version' => [ 'type' => 'string', 'default' => '' ],
				],
			] ),
			$args + [ 'methods' => 'DELETE', 'callback' => fn( \WP_REST_Request $request ) => $this->delete_draft( (int) $request['id'] ) ],
		] );
		register_rest_route( 'gwb/v1', '/pages/(?P<id>\d+)/lock', $args + [ 'methods' => 'POST', 'callback' => fn( \WP_REST_Request $request ) => [ 'user' => self::lock( (int) $request['id'] ) ] ] );
	}

	/** @return list<string> */
	private static function types_edited(): array {
		/** Post types the builder can edit. */
		return [ ...array_values( (array) apply_filters( 'gwb_post_types', [ 'page', 'post' ] ) ), Parts::TYPE ];
	}

	/** @return list<int> Sections a page uses. */
	public static function parts( ?\WP_Post $post ): array {
		return self::attributes( $post )['parts'] ?? [];
	}

	public static function editable( int $id ): bool {
		if ( ! in_array( get_post_type( $id ), self::types_edited(), true ) || ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}
		// Other builders print their own version of a page, and our first save would replace the content.
		// Without the whole editor there is nothing to do on a page that has no elements yet.
		return self::built( get_post( $id ) ) || ( Access::full() && '' === self::other( $id ) );
	}

	/** The other builder that prints this page, empty if there is none. */
	public static function other( int $id ): string {
		if ( 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
			return 'elementor';
		}
		return defined( 'BRICKS_VERSION' ) && 'wordpress' !== get_post_meta( $id, '_bricks_editor_mode', true ) && get_post_meta( $id, '_bricks_page_content_2', true ) ? 'bricks-builder' : '';
	}

	/** @return array<int, array<string, mixed>> The stored tree, empty if there is none. */
	public function root( int $id ): array {
		$tree = $this->tree( $id );
		try {
			return $tree ? Document::decode( $tree->post_content ) : [];
		} catch ( \UnexpectedValueException ) {
			return [];
		}
	}

	/** @return array<string, mixed>|\WP_Error */
	public function load( int $id ): array|\WP_Error {
		$tree = $this->tree( $id );
		try {
			$root = $tree ? Document::decode( $tree->post_content ) : [];
		} catch ( \UnexpectedValueException $e ) {
			return new \WP_Error( 'gwb_document', $e->getMessage(), [ 'status' => 409 ] );
		}
		$draft = $tree ? self::draft( $tree ) : null;
		return [
			'root'    => Document::for_json( $root ),
			'version' => $tree ? Files::hash( $tree->post_content ) : '',
			'draft'   => $draft && $draft->post_content !== $tree->post_content ? [
				'root' => Document::for_json( Document::decode( $draft->post_content ) ),
				'time' => get_post_modified_time( 'c', true, $draft ),
			] : null,
		];
	}

	/** Unsaved changes of the current user, if they are newer than the page. */
	private static function draft( \WP_Post $tree ): ?\WP_Post {
		$draft = wp_get_post_autosave( $tree->ID, get_current_user_id() );
		return $draft && $draft->post_modified_gmt >= $tree->post_modified_gmt ? $draft : null;
	}

	/**
	 * Keeps unsaved changes without touching the page visitors see.
	 *
	 * @param array<mixed>      $root
	 * @param array<mixed>|null $design
	 * @return array{saved: bool}|\WP_Error
	 */
	private function save_draft( int $id, array $root, ?array $design = null, string $design_version = '' ): array|\WP_Error {
		if ( Access::full() ) {
			Design::keep_draft( $design, $design_version );
		}
		try {
			$json = Document::encode( self::clean( $root ) );
		} catch ( \LengthException ) {
			return self::too_large();
		}
		return self::unfiltered( function () use ( $id, $json ) {
			$tree = $this->tree( $id );
			if ( ! $tree ) {
				$created = wp_insert_post( wp_slash( self::tree_fields( $id, Document::encode( [] ) ) ), true );
				$tree    = is_wp_error( $created ) ? null : get_post( $created );
			}
			if ( ! $tree instanceof \WP_Post ) {
				return new \WP_Error( 'gwb_draft', __( 'The changes could not be stored.', 'goo1-builder' ), [ 'status' => 500 ] );
			}
			$old   = wp_get_post_autosave( $tree->ID, get_current_user_id() );
			$saved = $old
				? wp_update_post( wp_slash( [ 'ID' => $old->ID, 'post_content' => $json ] ), true )
				: _wp_put_post_revision( [ 'ID' => $tree->ID, 'post_content' => $json, 'post_author' => get_current_user_id() ] + $tree->to_array(), true );
			return is_wp_error( $saved ) ? $saved : [ 'saved' => true ];
		} );
	}

	/** @return array{deleted: bool} */
	private function delete_draft( int $id ): array {
		Design::keep_draft( null, '' );
		$tree  = $this->tree( $id );
		$draft = $tree ? wp_get_post_autosave( $tree->ID, get_current_user_id() ) : false;
		return [ 'deleted' => $draft && wp_delete_post_revision( $draft->ID ) ];
	}

	/** Claims the page for the current user. Returns who else is working on it. */
	public static function lock( int $id ): string {
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$other = wp_check_post_lock( $id );
		if ( $other ) {
			return get_userdata( $other )->display_name ?? '?';
		}
		wp_set_post_lock( $id );
		return '';
	}

	/** Whether the page was made with the builder. */
	public static function built( ?\WP_Post $post ): bool {
		return $post && self::attributes( $post );
	}

	/**
	 * @param array<mixed> $root
	 * @param string|null  $version The version the change is based on. Null overwrites whatever is there.
	 * @param array{post_title?: string, post_status?: string} $fields More fields of the page to change.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function save( int $id, array $root, ?string $version = null, array $fields = [] ): array|\WP_Error {
		$tree = $this->tree( $id );
		if ( null !== $version && $version !== ( $tree ? Files::hash( $tree->post_content ) : '' ) ) {
			return new \WP_Error( 'gwb_conflict', __( 'Someone else has changed this page in the meantime.', 'goo1-builder' ), [ 'status' => 409 ] );
		}
		if ( isset( $fields['post_status'] ) && ! current_user_can( 'publish_post', $id ) ) {
			return new \WP_Error( 'gwb_publish', __( 'You are not allowed to publish this page.', 'goo1-builder' ), [ 'status' => 403 ] );
		}
		try {
			$root = self::clean( $root );
			if ( $tree && ! Access::full() ) {
				$root = Access::merge( Document::decode( $tree->post_content ), $root, Elements::get() );
			}
		} catch ( \LengthException ) {
			return self::too_large();
		}
		[ 'css' => $css, 'html' => $html, 'json' => $json, 'file' => $file, 'content' => $content ] = self::compile( $id, $root );
		if ( '' !== $file && ! Files::write( $file, $css ) ) {
			return new \WP_Error( 'gwb_css', __( 'The stylesheet could not be written to the uploads folder.', 'goo1-builder' ), [ 'status' => 500 ] );
		}
		$previous = self::attributes( get_post( $id ) )['css'] ?? '';

		$saved = self::unfiltered( function () use ( $id, $tree, $json, $content, $fields ) {
			$saved = wp_insert_post( wp_slash( [ 'ID' => $tree->ID ?? 0 ] + self::tree_fields( $id, $json ) ), true );
			if ( ! is_wp_error( $saved ) ) {
				if ( ! $tree ) {
					// WordPress keeps no revision of a first version. Restoring the page needs it.
					wp_save_post_revision( $saved );
				}
				$saved = wp_update_post( wp_slash( [ 'ID' => $id, 'post_content' => $content, 'page_template' => '' ] + $fields ), true );
			}
			return $saved;
		} );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$this->delete_draft( $id );
		Files::clean_up( (string) $id, $file, $previous );
		return [ 'root' => Document::for_json( $root ), 'version' => Files::hash( $json ), 'html' => $html, 'css' => $css, 'status' => get_post_status( $id ) ];
	}

	/**
	 * @param array<int, array<string, mixed>> $root
	 * @return array{css: string, html: string, json: string, file: string, content: string}
	 */
	private static function compile( int $id, array $root ): array {
		$compiler   = new Compiler( Elements::get() );
		$css        = $compiler->css( $root );
		$html       = $compiler->html( $root );
		$json       = Document::encode( $root );
		$file       = '' === $css ? '' : $id . '-' . Files::hash( $css );
		$attributes = array_filter( [ 'css' => $file, 'doc' => Files::hash( $json ), 'js' => $compiler->scripts( $root ), 'parts' => Compiler::parts( $root ) ] );
		return [ 'css' => $css, 'html' => $html, 'json' => $json, 'file' => $file, 'content' => get_comment_delimited_block_content( self::BLOCK, $attributes, "\n$html\n" ) ];
	}

	/** Compiles every page again from what is stored and writes all stylesheets anew. Returns how many pages there are. */
	public function rebuild(): int {
		global $wpdb;
		$count = 0;
		foreach ( get_posts( [ 'post_type' => self::TREE, 'post_status' => 'private', 'numberposts' => -1, 'fields' => 'id=>parent' ] ) as $tree => $id ) {
			$post = get_post( (int) $id );
			if ( ! $post || ! self::built( $post ) ) {
				continue;
			}
			try {
				$new = self::compile( $post->ID, Document::decode( (string) get_post_field( 'post_content', (int) $tree, 'raw' ) ) );
			} catch ( \UnexpectedValueException ) {
				continue;
			}
			$previous = self::attributes( $post )['css'] ?? '';
			if ( '' !== $new['file'] && ! Files::write( $new['file'], $new['css'], true ) ) {
				continue;
			}
			if ( $new['content'] !== $post->post_content ) {
				// Nobody has edited the page, so it keeps its date and gets no revision.
				$wpdb->update( $wpdb->posts, [ 'post_content' => $new['content'] ], [ 'ID' => $post->ID ] );
				Files::clean_up( (string) $post->ID, $new['file'], $previous );
			}
			// Caches of whole pages listen to this.
			clean_post_cache( $post->ID );
			++$count;
		}
		Design::build( true );
		return $count;
	}

	/**
	 * Pages the current user can open in the editor: the ones changed last, or those with these words in the title.
	 *
	 * @return list<array{title: string, type: string, url: string}>
	 */
	private static function list( string $search, int $except ): array {
		$common = [ 'orderby' => 'modified', 'order' => 'DESC', 'numberposts' => 30 ];
		if ( '' === $search ) {
			$ids = array_map( 'intval', get_posts( $common + [ 'post_type' => self::TREE, 'post_status' => 'private', 'fields' => 'id=>parent' ] ) );
			_prime_post_caches( $ids, false );
		} else {
			$ids = get_posts( $common + [ 'post_type' => self::types_edited(), 'post_status' => [ 'publish', 'draft', 'private', 'pending', 'future' ], 's' => $search, 'search_columns' => [ 'post_title' ], 'fields' => 'ids' ] );
		}
		$out = [];
		foreach ( $ids as $id ) {
			if ( $id !== $except && 'trash' !== get_post_status( $id ) && self::editable( $id ) ) {
				$out[] = [ 'title' => get_post( $id )->post_title ?? '', 'type' => get_post_type_object( (string) get_post_type( $id ) )->labels->singular_name ?? '', 'url' => Editor::url( $id ) ];
			}
		}
		return array_slice( $out, 0, '' === $search ? 6 : 12 );
	}

	/** @return array<string, mixed> */
	private static function tree_fields( int $id, string $json ): array {
		return [ 'post_type' => self::TREE, 'post_status' => 'private', 'post_parent' => $id, 'post_title' => "gwb $id", 'post_content' => $json ];
	}

	/**
	 * @param array<mixed> $root
	 * @return list<array<string, mixed>>
	 */
	private static function clean( array $root ): array {
		return ( new Cleaner( Elements::get(), self::filter( ... ) ) )->clean( $root );
	}

	private static function too_large(): \WP_Error {
		return new \WP_Error( 'gwb_size', __( 'The page has too many or too deeply nested elements.', 'goo1-builder' ), [ 'status' => 413 ] );
	}

	/**
	 * Runs a change without the HTML filter of WordPress. It would damage the JSON, and
	 * every value has been checked by then.
	 *
	 * @template T
	 * @param \Closure(): T $change
	 * @return T
	 */
	public static function unfiltered( \Closure $change ): mixed {
		$filtered = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		kses_remove_filters();
		try {
			return $change();
		} finally {
			if ( $filtered ) {
				kses_init_filters();
			}
		}
	}

	private static function filter( string $kind, string $html ): string {
		if ( 'html' === $kind && current_user_can( 'unfiltered_html' ) ) {
			return $html;
		}
		if ( 'inline' === $kind ) {
			$text = [ 'class' => true, 'lang' => true ];
			$html = wp_kses( $html, [ 'a' => [ 'href' => true, 'target' => true, 'rel' => true ] + $text, 'strong' => $text, 'b' => $text, 'em' => $text, 'i' => $text, 'u' => $text, 's' => $text, 'small' => $text, 'mark' => $text, 'sub' => $text, 'sup' => $text, 'code' => $text, 'span' => $text, 'br' => [] ] );
		} else {
			$html = wp_kses_post( $html );
		}
		return force_balance_tags( $html );
	}

	private function tree( int $id ): ?\WP_Post {
		$posts = get_posts( [ 'post_type' => self::TREE, 'post_parent' => $id, 'post_status' => 'private', 'numberposts' => 1, 'orderby' => 'ID', 'order' => 'ASC' ] );
		return $posts[0] ?? null;
	}

	/**
	 * Quick edit and other plugins save the whole page again. For users without the right to
	 * HTML, WordPress would then remove icons from content that did not change.
	 *
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $post
	 * @param array<string, mixed> $raw
	 * @return array<string, mixed>
	 */
	public function keep_content( array $data, array $post, array $raw ): array {
		$old = ! empty( $post['ID'] ) && 'revision' !== $data['post_type'] ? get_post( (int) $post['ID'] ) : null;
		if ( $old && self::built( $old ) && is_string( $raw['post_content'] ?? null ) && wp_unslash( $raw['post_content'] ) === $old->post_content ) {
			$data['post_content'] = wp_slash( $old->post_content );
		}
		return $data;
	}

	/** Brings back the tree that belongs to a restored revision of the page. */
	public function restore( int $id, int $revision ): void {
		$hash = self::attributes( get_post( $revision ) )['doc'] ?? '';
		$tree = $hash ? $this->tree( $id ) : null;
		if ( ! $tree || Files::hash( $tree->post_content ) === $hash ) {
			return;
		}
		foreach ( wp_get_post_revisions( $tree->ID ) as $old ) {
			if ( $old instanceof \WP_Post && Files::hash( $old->post_content ) === $hash ) {
				$this->save( $id, Document::decode( $old->post_content ) );
				return;
			}
		}
	}

	public function delete( int $id ): void {
		$tree = in_array( get_post_type( $id ), [ self::TREE, 'revision' ], true ) ? null : $this->tree( $id );
		if ( $tree ) {
			wp_delete_post( $tree->ID, true );
			array_map( 'wp_delete_file', Files::all( (string) $id ) );
		}
	}

	/* ---------- front end ---------- */

	public function enqueue(): void {
		$page = is_singular() ? get_queried_object() : null;
		if ( $page instanceof \WP_Post && ! Editor::is_canvas() ) {
			$this->load_files( $page );
		}
		if ( 'hello-elementor' === get_template() && $page instanceof \WP_Post && ( self::built( $page ) || Editor::is_canvas() ) ) {
			// This theme makes every page narrow that was not made with Elementor.
			wp_register_style( 'gwb-hello', false, [], null ); // phpcs:ignore -- no file, no version
			wp_enqueue_style( 'gwb-hello' );
			wp_add_inline_style( 'gwb-hello', 'html body:not([class*=elementor-page-]) .site-main{max-width:none;padding-inline:0}' );
		}
	}

	/** Loads what a page and the sections in it need. */
	public function load_files( \WP_Post $post ): void {
		$attributes = self::attributes( $post );
		if ( ! $attributes || wp_style_is( "gwb-$post->ID", 'enqueued' ) ) {
			return;
		}
		$file = $attributes['css'] ?? '';
		if ( $file && ! is_file( Files::path( $file ) ) ) {
			// The uploads folder was not moved along, or somebody emptied it.
			$css  = $this->recompile( $post->ID );
			$file = '' !== $css && Files::write( $file, $css ) ? $file : '';
		}
		if ( $file ) {
			Files::enqueue( "gwb-$post->ID", $file );
		}
		foreach ( $attributes['js'] ?? [] as $handle ) {
			self::register_script( $handle );
			wp_enqueue_script( $handle );
		}
		$parts = array_diff( $attributes['parts'] ?? [], $this->loaded );
		if ( $parts ) {
			array_push( $this->loaded, ...$parts );
			_prime_post_caches( $parts, false, false );
			foreach ( array_filter( array_map( 'get_post', $parts ) ) as $part ) {
				$this->load_files( $part );
			}
		}
	}

	/** The scripts of the plugin are registered only on pages that use them. */
	private static function register_script( string $handle ): void {
		$texts = [
			'gwb-video'     => [],
			'gwb-form'      => [ 'failed' => __( 'Your message could not be sent. Please check your connection and try again.', 'goo1-builder' ) ],
			'gwb-popup'     => [ 'close' => __( 'Close', 'goo1-builder' ) ],
			'gwb-gallery'   => [],
			'gwb-entrance'  => [],
			'gwb-slideshow' => [],
			'gwb-carousel'  => [ 'back' => __( 'Previous', 'goo1-builder' ), 'next' => __( 'Next', 'goo1-builder' ), 'pause' => __( 'Pause', 'goo1-builder' ) ],
		][ $handle ] ?? null;
		if ( '' === $handle || null === $texts || wp_script_is( $handle, 'registered' ) ) {
			return;
		}
		$file = 'assets/' . substr( $handle, 4 ) . '.js';
		wp_register_script( $handle, plugins_url( $file, PLUGIN_FILE ) ?: false, [], (string) filemtime( dirname( PLUGIN_FILE ) . "/$file" ), [ 'strategy' => 'defer' ] );
		if ( $texts ) {
			wp_add_inline_script( $handle, 'window.gwbText={...window.gwbText,...' . wp_json_encode( $texts, JSON_HEX_TAG ) . '}', 'before' );
		}
	}

	private function recompile( int $id ): string {
		$tree = $this->tree( $id );
		try {
			return $tree ? ( new Compiler( Elements::get() ) )->css( Document::decode( $tree->post_content ) ) : '';
		} catch ( \UnexpectedValueException ) {
			return '';
		}
	}

	/**
	 * WordPress would turn straight quotes into curly ones and :) into an image. The page
	 * must look like in the editor. Block themes do this over the whole template, so it is
	 * switched off for the whole request.
	 */
	public function protect_html(): void {
		$page = is_singular() ? get_queried_object() : null;
		if ( $page instanceof \WP_Post && self::attributes( $page ) ) {
			add_filter( 'run_wptexturize', '__return_false' );
			wptexturize( '', true );
			add_filter( 'pre_option_use_smilies', fn() => '0' );
			remove_filter( 'the_content', 'capital_P_dangit', 11 );
		}
	}

	/** @return array{css?: string, doc?: string, js?: list<non-empty-string>, parts?: list<int>} Empty for pages without the builder. */
	private static function attributes( ?\WP_Post $post ): array {
		if ( ! $post || ! preg_match( '/^<!-- wp:gwb\/page (\{.*?\}) -->/', $post->post_content, $match ) ) {
			return [];
		}
		$data = json_decode( $match[1], true );
		$out  = [];
		foreach ( [ 'css' => '/^[0-9]+-[0-9a-f]{12}$/D', 'doc' => '/^[0-9a-f]{12}$/D' ] as $name => $pattern ) {
			if ( is_string( $data[ $name ] ?? null ) && preg_match( $pattern, $data[ $name ] ) ) {
				$out[ $name ] = $data[ $name ];
			}
		}
		if ( is_array( $data['js'] ?? null ) ) {
			$out['js'] = array_values( array_filter( $data['js'], fn( $handle ) => is_string( $handle ) && '' !== $handle ) );
		}
		if ( is_array( $data['parts'] ?? null ) ) {
			$out['parts'] = array_values( array_filter( $data['parts'], 'is_int' ) );
		}
		return $out;
	}
}
