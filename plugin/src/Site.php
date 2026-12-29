<?php

namespace Goo1\Builder;

/** Puts sections in place of the header, the footer and the templates of the theme. */
final class Site {

	private const OPTION = 'gwb_places';
	private const BLANK  = 'gwb-blank';
	private const WIDE   = 'gwb-wide';
	private const CREATE = 'gwb_place';

	/** Section that fills the main part of the current page. */
	private static int $main = 0;

	/** @var array<string, int> Sections that take part in the current page, by place. */
	private static array $used = [];

	public function register(): void {
		add_action( 'admin_post_' . self::CREATE, [ $this, 'create' ] );
		add_action( 'template_redirect', [ $this, 'start' ], 5 );
		add_action( 'init', fn() => Blocks::add( 'main', [], function (): string {
			ob_start();
			self::main();
			return (string) ob_get_clean();
		} ) );
		add_filter( 'theme_page_templates', fn( array $templates ): array => $templates + [ self::WIDE => __( 'Bricks: full width, without title', 'goo1-builder' ), self::BLANK => __( 'Bricks: without header and footer', 'goo1-builder' ) ] );
	}

	/** @return array<string, string> Places a section can fill, with their names. */
	public static function places(): array {
		$places = [
			'header' => __( 'Header', 'goo1-builder' ),
			'footer' => __( 'Footer', 'goo1-builder' ),
		];
		foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			/* translators: %s: type of post, for example "Post" */
			$places[ "single-$type->name" ] = sprintf( __( 'Single view: %s', 'goo1-builder' ), $type->labels->singular_name );
			if ( 'post' === $type->name || $type->has_archive ) {
				/* translators: %s: type of post, for example "Posts" */
				$places[ "archive-$type->name" ] = sprintf( __( 'List: %s', 'goo1-builder' ), $type->labels->name );
			}
		}
		return $places + [
			'search' => __( 'Search results', 'goo1-builder' ),
			'notfound' => __( 'Page not found', 'goo1-builder' ),
		];
	}

	/** @return array<string, int> */
	public static function assigned(): array {
		// Asking for an option that does not exist would cost visitors a query.
		$places = maybe_unserialize( wp_load_alloptions()[ self::OPTION ] ?? [] );
		return array_filter( array_map( 'intval', is_array( $places ) ? $places : [] ) );
	}

	/** @return array<string, int> */
	public static function clean( mixed $given ): array {
		$out = [];
		foreach ( is_array( $given ) ? array_intersect_key( $given, self::places() ) : [] as $place => $id ) {
			if ( is_scalar( $id ) && Parts::TYPE === get_post_type( (int) $id ) ) {
				$out[ $place ] = (int) $id;
			}
		}
		return $out;
	}

	public static function section( string $place ): int {
		$id = self::assigned()[ $place ] ?? 0;
		return $id && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/** @return array<string, int> */
	public static function used(): array {
		return self::$used;
	}

	/** Type of post a template is made for. */
	public static function type_of( int $part ): string {
		$place = array_search( $part, self::assigned(), true );
		$type  = is_string( $place ) && preg_match( '/^(?:single|archive)-(.+)$/D', $place, $m ) ? $m[1] : 'post';
		return post_type_exists( $type ) ? $type : 'post';
	}

	/** Place of the current request. */
	private static function place(): string {
		if ( is_404() ) {
			return 'notfound';
		}
		if ( is_search() ) {
			return 'search';
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			// A page made with the builder is complete. Other posts keep their template around the content.
			return $post instanceof \WP_Post && ! ( 'page' === $post->post_type && Pages::built( $post ) ) ? "single-$post->post_type" : '';
		}
		if ( is_post_type_archive() ) {
			return 'archive-' . ( (array) get_query_var( 'post_type' ) )[0];
		}
		$term = get_queried_object();
		if ( $term instanceof \WP_Term ) {
			return 'archive-' . ( get_taxonomy( $term->taxonomy )->object_type[0] ?? 'post' );
		}
		return is_home() || is_archive() ? 'archive-post' : '';
	}

	/* ---------- output ---------- */

	public function start(): void {
		if ( is_feed() || is_embed() || is_robots() || is_favicon() ) {
			return;
		}
		$chosen = is_singular() ? get_page_template_slug( get_queried_object_id() ) : '';
		$blank  = is_singular( Parts::TYPE ) || self::BLANK === $chosen;
		$wide   = ! $blank && self::WIDE === $chosen;
		if ( ! $blank ) {
			self::$main = $wide ? 0 : self::section( self::place() );
			$header     = self::section( 'header' );
			$footer     = self::section( 'footer' );
			if ( $header ) {
				add_action( 'get_header', fn( $name ) => $this->replace( 'header', $header, (string) $name ), 1 );
			}
			if ( $footer ) {
				add_action( 'get_footer', fn( $name ) => $this->replace( 'footer', $footer, (string) $name ), 1 );
			}
			// Themes made of blocks have no header.php.
			add_filter( 'pre_render_block', function ( $html, array $block ) use ( $header, $footer ) {
				if ( null !== $html || 'core/template-part' !== $block['blockName'] ) {
					return $html;
				}
				$area = $block['attrs']['area'] ?? $block['attrs']['tagName'] ?? $block['attrs']['slug'] ?? '';
				$id   = str_starts_with( $area, 'header' ) ? $header : ( str_starts_with( $area, 'footer' ) ? $footer : 0 );
				return $id ? self::part( $id ) : $html;
			}, 10, 2 );
			if ( self::$main && Shop::active() && is_woocommerce() ) {
				Shop::prepare();
			}
			$used = array_filter( [ 'header' => $header, self::place() => self::$main, 'footer' => $footer ] );
			self::$used = $used;
			if ( $used ) {
				add_filter( 'gwb_has_design', '__return_true' );
				add_action( 'wp_enqueue_scripts', function () use ( $used ): void {
					_prime_post_caches( array_values( $used ), false, false );
					$pages = new Pages();
					foreach ( array_filter( array_map( 'get_post', $used ) ) as $post ) {
						$pages->load_files( $post );
					}
				}, 99 );
			}
		}
		if ( $blank || $wide || self::$main ) {
			add_filter( 'template_include', fn( $template ): string => $this->template( (string) $template, $blank ? 'blank' : ( $wide ? 'wide' : 'site' ) ), 99 );
		}
	}

	private function template( string $template, string $kind ): string {
		if ( 'template-canvas.php' === basename( $template ) ) {
			// A theme made of blocks: WordPress prints this instead of the template it has found.
			$GLOBALS['_wp_current_template_content'] = 'blank' === $kind
				? '<!-- wp:post-content /-->'
				: '<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /--><!-- wp:html --><main id="content"' . ( Shop::is_product() ? ' class="product"' : '' ) . '><!-- /wp:html -->' . ( 'wide' === $kind ? '<!-- wp:post-content /-->' : '<!-- wp:gwb/main /-->' ) . '<!-- wp:html --></main><!-- /wp:html --><!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->';
			return $template;
		}
		return dirname( __DIR__ ) . "/templates/$kind.php";
	}

	/** Prints the section for the main part, called by templates/site.php. */
	public static function main(): void {
		// The loop lets the content of the post and the editor find their place.
		if ( is_singular() && have_posts() ) {
			the_post();
		}
		if ( Shop::active() && is_woocommerce() ) {
			Shop::main( fn() => self::part( self::$main ) );
		} else {
			echo self::part( self::$main ); // phpcs:ignore -- compiled from checked values
		}
	}

	private static function part( int $id ): string {
		// Like the_content, but without the filters that change posts.
		return do_shortcode( shortcode_unautop( do_blocks( "<!-- wp:gwb/part {\"id\":$id} /-->" ) ) );
	}

	/** Prints a section and keeps the file of the theme from printing its own. */
	private function replace( string $which, int $id, string $name ): void {
		$html = self::part( $id );
		require dirname( __DIR__ ) . "/templates/$which.php";
		// WordPress loads the file only once. Its output is thrown away here, and its hooks have run already.
		foreach ( 'header' === $which ? [ 'wp_head', 'wp_body_open' ] : [ 'wp_footer' ] as $hook ) {
			remove_all_actions( $hook );
		}
		ob_start();
		locate_template( array_filter( [ '' !== $name ? "$which-$name.php" : '', "$which.php" ] ), true, true );
		ob_end_clean();
	}

	/* ---------- settings ---------- */

	public static function create_url( string $place ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::CREATE . "&place=$place" ), self::CREATE );
	}

	/** Creates a section with a useful start for its place and opens it. */
	public function create(): void {
		check_admin_referer( self::CREATE );
		$place = sanitize_key( $_GET['place'] ?? '' );
		$name  = self::places()[ $place ] ?? null;
		if ( ! current_user_can( 'manage_options' ) || null === $name ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'goo1-builder' ), 403 );
		}
		$part = self::make( $place );
		if ( is_wp_error( $part ) ) {
			wp_die( $part );
		}
		wp_safe_redirect( Editor::url( $part['id'] ) );
		exit;
	}

	/**
	 * A section with a useful start for its place.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function make( string $place ): array|\WP_Error {
		$starts = json_decode( strtr( (string) file_get_contents( dirname( __DIR__ ) . '/templates/start.json' ), [
			'"You may also like"' => wp_json_encode( __( 'You may also like', 'goo1-builder' ) ),
			'"Sale {{post.saving}}"' => wp_json_encode( __( 'Sale', 'goo1-builder' ) . ' {{post.saving}}' ),
		] ), true );
		$part   = Parts::create( self::places()[ $place ] ?? $place, $starts[ $place ] ?? $starts[ strtok( $place, '-' ) ] );
		if ( ! is_wp_error( $part ) ) {
			update_option( self::OPTION, [ $place => $part['id'] ] + self::assigned(), true );
		}
		return $part;
	}

	public static function option(): string {
		return self::OPTION;
	}
}
