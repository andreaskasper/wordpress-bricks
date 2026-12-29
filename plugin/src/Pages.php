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

	/** Cached pages may still link an old stylesheet, so it stays this long. */
	private const KEEP_CSS = 30 * DAY_IN_SECONDS;

	public function register(): void {
		add_action( 'init', [ $this, 'types' ] );
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_action( 'wp', [ $this, 'protect_html' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ], 100 );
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
			],
			'supports'        => [ 'inserter' => false, 'className' => false ],
			'render_callback' => fn( array $attributes, string $content ): string => trim( $content, "\n" ),
		] );
	}

	/* ---------- editing ---------- */

	public function routes(): void {
		$args = [
			'permission_callback' => fn( \WP_REST_Request $request ) => self::editable( (int) $request['id'] ),
			'args'                => [ 'id' => [ 'type' => 'integer' ] ],
		];
		register_rest_route( 'gwb/v1', '/pages/(?P<id>\d+)', [
			$args + [ 'methods' => 'GET', 'callback' => fn( \WP_REST_Request $request ) => $this->load( (int) $request['id'] ) ],
			array_replace( $args, [
				'methods'  => 'POST',
				'callback' => fn( \WP_REST_Request $request ) => $this->save( (int) $request['id'], $request['root'], $request['version'] ),
				'args'     => $args['args'] + [
					'root'    => [ 'type' => 'array', 'required' => true ],
					'version' => [ 'type' => 'string', 'required' => true, 'description' => 'The version this change is based on, empty for a new page.' ],
				],
			] ),
		] );
	}

	public static function editable( int $id ): bool {
		/** Post types the builder can edit. */
		$types = (array) apply_filters( 'gwb_post_types', [ 'page', 'post' ] );
		return in_array( get_post_type( $id ), $types, true ) && current_user_can( 'edit_post', $id );
	}

	/** @return array<string, mixed>|\WP_Error */
	public function load( int $id ): array|\WP_Error {
		$tree = $this->tree( $id );
		try {
			$root = $tree ? Document::decode( $tree->post_content ) : [];
		} catch ( \UnexpectedValueException $e ) {
			return new \WP_Error( 'gwb_document', $e->getMessage(), [ 'status' => 409 ] );
		}
		return [ 'root' => Document::for_json( $root ), 'version' => $tree ? self::hash( $tree->post_content ) : '' ];
	}

	/**
	 * @param array<mixed> $root
	 * @param string|null  $version The version the change is based on. Null overwrites whatever is there.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function save( int $id, array $root, ?string $version = null ): array|\WP_Error {
		$tree = $this->tree( $id );
		if ( null !== $version && $version !== ( $tree ? self::hash( $tree->post_content ) : '' ) ) {
			return new \WP_Error( 'gwb_conflict', __( 'Someone else has changed this page in the meantime.', 'goo1-builder' ), [ 'status' => 409 ] );
		}
		$elements = Elements::get();
		$compiler = new Compiler( $elements );
		try {
			$root = ( new Cleaner( $elements, self::filter( ... ) ) )->clean( $root );
		} catch ( \LengthException $e ) {
			return new \WP_Error( 'gwb_size', __( 'The page has too many or too deeply nested elements.', 'goo1-builder' ), [ 'status' => 413 ] );
		}
		$css  = $compiler->css( $root );
		$html = $compiler->html( $root );
		$json = Document::encode( $root );
		$file = '' === $css ? '' : $id . '-' . self::hash( $css );
		if ( '' !== $file && ! self::write( $file, $css ) ) {
			return new \WP_Error( 'gwb_css', __( 'The stylesheet could not be written to the uploads folder.', 'goo1-builder' ), [ 'status' => 500 ] );
		}
		$previous   = self::attributes( get_post( $id ) )['css'] ?? '';
		$attributes = array_filter( [ 'css' => $file, 'doc' => self::hash( $json ), 'js' => $compiler->scripts( $root ) ] );
		$content    = get_comment_delimited_block_content( self::BLOCK, $attributes, "\n$html\n" );

		// Every value is checked by now. The core filter would damage the JSON.
		$filtered = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		kses_remove_filters();
		try {
			$saved = wp_insert_post( wp_slash( [
				'ID'           => $tree->ID ?? 0,
				'post_type'    => self::TREE,
				'post_status'  => 'private',
				'post_parent'  => $id,
				'post_title'   => "gwb $id",
				'post_content' => $json,
			] ), true );
			if ( ! is_wp_error( $saved ) ) {
				if ( ! $tree ) {
					// WordPress keeps no revision of a first version. Restoring the page needs it.
					wp_save_post_revision( $saved );
				}
				$saved = wp_update_post( wp_slash( [ 'ID' => $id, 'post_content' => $content ] ), true );
			}
		} finally {
			if ( $filtered ) {
				kses_init_filters();
			}
		}
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		self::clean_up( $id, $file, $previous );
		return [ 'root' => Document::for_json( $root ), 'version' => self::hash( $json ), 'html' => $html, 'css' => $css ];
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

	/** Brings back the tree that belongs to a restored revision of the page. */
	public function restore( int $id, int $revision ): void {
		$hash = self::attributes( get_post( $revision ) )['doc'] ?? '';
		$tree = $hash ? $this->tree( $id ) : null;
		if ( ! $tree || self::hash( $tree->post_content ) === $hash ) {
			return;
		}
		foreach ( wp_get_post_revisions( $tree->ID ) as $old ) {
			if ( $old instanceof \WP_Post && self::hash( $old->post_content ) === $hash ) {
				$this->save( $id, Document::decode( $old->post_content ) );
				return;
			}
		}
	}

	public function delete( int $id ): void {
		$tree = in_array( get_post_type( $id ), [ self::TREE, 'revision' ], true ) ? null : $this->tree( $id );
		if ( $tree ) {
			wp_delete_post( $tree->ID, true );
			array_map( 'wp_delete_file', self::files( $id ) );
		}
	}

	/* ---------- front end ---------- */

	public function enqueue(): void {
		$page       = is_singular() ? get_queried_object() : null;
		$attributes = $page instanceof \WP_Post ? self::attributes( $page ) : [];
		if ( ! $page instanceof \WP_Post || ! $attributes ) {
			return;
		}
		$file = $attributes['css'] ?? '';
		if ( $file && ! is_file( self::path( $file ) ) ) {
			// The uploads folder was not moved along, or somebody emptied it.
			$css  = $this->recompile( $page->ID );
			$file = '' !== $css && self::write( $file, $css ) ? $file : '';
		}
		if ( $file ) {
			// The name changes with the content, so the address needs no version.
			wp_enqueue_style( 'gwb-page', wp_upload_dir()['baseurl'] . "/gwb/$file.css", [], null );
		}
		foreach ( $attributes['js'] ?? [] as $handle ) {
			wp_enqueue_script( $handle );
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

	/** @return array{css?: string, doc?: string, js?: list<non-empty-string>} Empty for pages without the builder. */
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
		return $out;
	}

	/* ---------- files ---------- */

	private static function hash( string $content ): string {
		return substr( hash( 'sha256', $content ), 0, 12 );
	}

	private static function path( string $file ): string {
		return wp_upload_dir( null, false )['basedir'] . "/gwb/$file.css";
	}

	private static function write( string $file, string $css ): bool {
		$path = self::path( $file );
		if ( is_file( $path ) ) {
			return touch( $path );
		}
		// Nobody may see a half written file.
		$part = $path . '.' . bin2hex( random_bytes( 4 ) );
		return wp_mkdir_p( dirname( $path ) ) && false !== file_put_contents( $part, $css ) && rename( $part, $path );
	}

	/** @return list<string> */
	private static function files( int $id ): array {
		return glob( self::path( "$id-*" ) ) ?: [];
	}

	private static function clean_up( int $id, string $current, string $previous ): void {
		// Its time starts when it is replaced, not when it was written.
		if ( '' !== $previous && $previous !== $current && is_file( self::path( $previous ) ) ) {
			touch( self::path( $previous ) );
			clearstatcache(); // PHP remembers the old time otherwise.
		}
		foreach ( self::files( $id ) as $path ) {
			if ( basename( $path, '.css' ) !== $current && filemtime( $path ) < time() - self::KEEP_CSS ) {
				wp_delete_file( $path );
			}
		}
	}
}
