<?php

namespace Goo1\Builder;

/**
 * Colors, fonts, sizes and classes of the whole website, compiled into one small stylesheet.
 *
 * @phpstan-type Token array{id: string, name: string, value: string}
 * @phpstan-type Data array{colors: list<Token>, fonts: list<Token>, sizes: list<Token>, classes: list<array{name: string, styles: array<string, array<string, string>>}>, css: string}
 */
final class Design {

	public const OPTION  = 'gwb_design';
	private const FILE   = 'gwb_design_css';
	private const DRAFT  = 'gwb_design_draft';

	/** Groups of tokens and the style property whose values they accept. */
	private const TOKENS = [ 'colors' => [ 'color', 'color' ], 'fonts' => [ 'font', 'font-family' ], 'sizes' => [ 'size', 'font-size' ] ];

	private const START = [
		'colors'  => [
			[ 'id' => 'text', 'name' => 'Text', 'value' => '#1f1f24' ],
			[ 'id' => 'background', 'name' => 'Background', 'value' => '#ffffff' ],
			[ 'id' => 'link', 'name' => 'Accent', 'value' => '#b83200' ],
		],
		'fonts'   => [
			[ 'id' => 'body', 'name' => 'Text', 'value' => 'system-ui, sans-serif' ],
			[ 'id' => 'heading', 'name' => 'Headings', 'value' => 'system-ui, sans-serif' ],
		],
		'sizes'   => [
			[ 'id' => 's', 'name' => 'Small', 'value' => '8px' ],
			[ 'id' => 'm', 'name' => 'Medium', 'value' => '16px' ],
			[ 'id' => 'l', 'name' => 'Large', 'value' => 'clamp(1.5rem, 1rem + 2vw, 2.5rem)' ],
			[ 'id' => 'xl', 'name' => 'Extra large', 'value' => 'clamp(2.5rem, 1.5rem + 5vw, 6rem)' ],
		],
		'classes' => [],
		'css'     => '',
	];

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ], 99 );
		// Fonts come from the font library of WordPress.
		add_action( 'save_post_wp_font_face', [ $this, 'fonts_changed' ], 10, 2 );
		add_action( 'after_delete_post', [ $this, 'fonts_changed' ], 10, 2 );
	}

	public function fonts_changed( int $id, \WP_Post $post ): void {
		if ( 'wp_font_face' === $post->post_type ) {
			self::build();
		}
	}

	public function routes(): void {
		register_rest_route( 'gwb/v1', '/design', [
			[ 'methods' => 'GET', 'permission_callback' => [ Access::class, 'full' ], 'callback' => fn() => self::load() ],
			[
				'methods'             => 'POST',
				'permission_callback' => [ Access::class, 'full' ],
				'callback'            => fn( \WP_REST_Request $request ) => self::save( $request['design'], $request['version'] ),
				'args'                => [ 'design' => [ 'type' => 'object', 'required' => true ], 'version' => [ 'type' => 'string', 'required' => true ] ],
			],
		] );
	}

	/** @return Data */
	public static function get(): array {
		/** @var Data */
		return array_replace( self::START, array_filter( (array) get_option( self::OPTION, [] ), fn( $value, $key ) => isset( self::START[ $key ] ), ARRAY_FILTER_USE_BOTH ) );
	}

	/** @return array{design: array<string, mixed>, version: string} */
	public static function load(): array {
		$design = self::get();
		return [ 'design' => self::for_json( $design ), 'version' => self::version( $design ) ];
	}

	/** @param array<string, mixed> $design */
	private static function version( array $design ): string {
		return Files::hash( (string) wp_json_encode( $design ) );
	}

	/**
	 * @param Data $design
	 * @return array<string, mixed>
	 */
	private static function for_json( array $design ): array {
		// Empty PHP arrays would become JSON lists.
		$design['classes'] = array_map( fn( $class ) => [ 'styles' => (object) array_map( fn( $set ) => (object) $set, $class['styles'] ) ] + $class, $design['classes'] );
		return $design;
	}

	/**
	 * @param array<mixed> $given
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function save( array $given, ?string $version = null ): array|\WP_Error {
		$old = self::get();
		if ( null !== $version && $version !== self::version( $old ) ) {
			return new \WP_Error( 'gwb_conflict', __( 'Someone else has changed the design in the meantime.', 'goo1-builder' ), [ 'status' => 409 ] );
		}
		$design = self::clean( $given );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$design['css'] = $old['css'];
		}
		update_option( self::OPTION, $design, false );
		self::keep_draft( null, '' );
		if ( ! self::build() ) {
			return new \WP_Error( 'gwb_css', __( 'The stylesheet could not be written to the uploads folder.', 'goo1-builder' ), [ 'status' => 500 ] );
		}
		return self::load();
	}

	/**
	 * @param array<mixed> $given
	 * @return Data
	 */
	public static function clean( array $given ): array {
		$elements = Elements::get();
		$out      = [ 'colors' => [], 'fonts' => [], 'sizes' => [], 'classes' => [], 'css' => '' ];
		foreach ( self::TOKENS as $group => [ , $property ] ) {
			foreach ( array_slice( array_filter( (array) ( $given[ $group ] ?? [] ), 'is_array' ), 0, 100 ) as $token ) {
				[ 'id' => $id, 'name' => $name, 'value' => $value ] = $token + [ 'id' => '', 'name' => '', 'value' => '' ];
				if ( is_string( $id ) && is_string( $name ) && is_string( $value ) && preg_match( '/^[a-z0-9][a-z0-9-]{0,29}$/D', $id )
					&& ! in_array( $id, array_column( $out[ $group ], 'id' ), true ) && $elements->valid_style( $property, $value ) ) {
					$out[ $group ][] = [ 'id' => $id, 'name' => mb_substr( sanitize_text_field( $name ), 0, 60 ), 'value' => $value ];
				}
			}
		}
		foreach ( array_slice( array_filter( (array) ( $given['classes'] ?? [] ), 'is_array' ), 0, 500 ) as $class ) {
			$name = $class['name'] ?? '';
			if ( ! is_string( $name ) || ! preg_match( '/^-?[_a-zA-Z][_a-zA-Z0-9-]{0,99}$/D', $name ) || in_array( $name, array_column( $out['classes'], 'name' ), true ) ) {
				continue;
			}
			$styles           = Cleaner::styles( $elements, [ '' => $elements->class_properties() ], is_array( $class['styles'] ?? null ) ? $class['styles'] : [] );
			$out['classes'][] = [ 'name' => $name, 'styles' => $styles ];
		}
		// It can be printed into a style tag, so it must not be able to close it.
		$css        = is_string( $given['css'] ?? null ) ? mb_scrub( $given['css'], 'UTF-8' ) : '';
		$out['css'] = (string) preg_replace( '~<(?=[/!a-z])~i', '', substr( $css, 0, 200000 ) );
		return $out;
	}

	/* ---------- unsaved changes ---------- */

	/** @param array<mixed>|null $design */
	public static function keep_draft( ?array $design, string $version ): void {
		$user = get_current_user_id();
		if ( ! $user ) {
			return;
		}
		if ( null === $design ) {
			delete_user_meta( $user, self::DRAFT );
		} else {
			update_user_meta( $user, self::DRAFT, wp_slash( [ 'version' => $version, 'design' => self::clean( $design ) ] ) );
		}
	}

	/** @return array<string, mixed>|null Unsaved changes of the current user that still fit the current design. */
	public static function draft(): ?array {
		$draft = Access::full() ? get_user_meta( get_current_user_id(), self::DRAFT, true ) : null;
		return is_array( $draft ) && self::version( self::get() ) === $draft['version'] ? self::for_json( $draft['design'] ) : null;
	}

	/* ---------- output ---------- */

	/** @param Data $design */
	public static function css( array $design ): string {
		$list = [];
		foreach ( self::TOKENS as $group => [ $prefix ] ) {
			foreach ( $design[ $group ] as $token ) {
				$list[] = "--gwb-$prefix-{$token['id']}:{$token['value']}";
			}
		}
		return ( $list ? ':root{' . implode( ';', $list ) . '}' : '' ) . ( new Compiler( Elements::get() ) )->classes_css( $design['classes'] ) . $design['css'];
	}

	/** Writes the stylesheet. Called whenever the design or the installed fonts change. */
	public static function build( bool $renew = false ): bool {
		$css      = self::fonts_css() . self::css( self::get() );
		$file     = 'site-' . Files::hash( $css );
		$previous = (string) get_option( self::FILE, '' );
		if ( ! Files::write( $file, $css, $renew ) ) {
			return false;
		}
		update_option( self::FILE, $file, true );
		Files::clean_up( 'site', $file, $previous );
		return true;
	}

	/** Addresses of the fonts installed on this website. Browsers load a font only when it is used. */
	public static function fonts_css(): string {
		$css = '';
		foreach ( self::faces() as $face ) {
			$sources = [];
			foreach ( (array) ( $face['src'] ?? [] ) as $url ) {
				$type      = [ 'woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype' ][ strtolower( pathinfo( (string) wp_parse_url( (string) $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ) ] ?? '';
				$sources[] = 'url("' . esc_url_raw( (string) $url ) . '")' . ( $type ? " format(\"$type\")" : '' );
			}
			$family = self::family( $face );
			if ( ! $sources || '' === $family ) {
				continue;
			}
			$css .= "@font-face{font-family:\"$family\";src:" . implode( ',', $sources );
			foreach ( [ 'fontStyle' => 'font-style', 'fontWeight' => 'font-weight', 'fontStretch' => 'font-stretch', 'unicodeRange' => 'unicode-range' ] as $key => $property ) {
				if ( is_scalar( $face[ $key ] ?? null ) && preg_match( '/^[a-zA-Z0-9 %+?,.-]+$/D', (string) $face[ $key ] ) ) {
					$css .= ";$property:{$face[ $key ]}";
				}
			}
			$css .= ';font-display:swap}';
		}
		return $css;
	}

	/** @return list<string> Names of the installed fonts. */
	public static function families(): array {
		return array_values( array_unique( array_filter( array_map( self::family( ... ), self::faces() ) ) ) );
	}

	/** @param array<string, mixed> $face */
	private static function family( array $face ): string {
		return (string) preg_replace( '/[^a-zA-Z0-9 _-]/', '', explode( ',', is_string( $face['fontFamily'] ?? null ) ? $face['fontFamily'] : '' )[0] );
	}

	/** @return list<array<string, mixed>> */
	private static function faces(): array {
		$posts = get_posts( [ 'post_type' => 'wp_font_face', 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'ID', 'order' => 'ASC', 'update_post_term_cache' => false ] );
		return array_values( array_filter( array_map( fn( \WP_Post $post ) => json_decode( $post->post_content, true ), $posts ), 'is_array' ) );
	}

	public function enqueue(): void {
		if ( ! Pages::built( is_singular() ? get_post( get_queried_object_id() ) : null ) && 'goo1-base' !== get_template() && ! apply_filters( 'gwb_is_builder_page', false ) && ! apply_filters( 'gwb_has_design', false ) ) {
			return;
		}
		if ( Editor::is_canvas() ) {
			// The editor brings the rest itself and keeps it up to date.
			wp_register_style( 'gwb-design', false, [], null );
			wp_enqueue_style( 'gwb-design' );
			wp_add_inline_style( 'gwb-design', self::fonts_css() );
			return;
		}
		$file = (string) get_option( self::FILE, '' );
		if ( '' === $file || ! is_file( Files::path( $file ) ) ) {
			$file = self::build() ? (string) get_option( self::FILE, '' ) : '';
		}
		if ( '' !== $file ) {
			Files::enqueue( 'gwb-design', $file );
		}
	}
}
