<?php

namespace Goo1\Builder\Import;

/** Colors and fonts of the website in Elementor, turned into the design of this builder. */
final class Kit {

	private const COLORS = [ 'primary' => '#6EC1E4', 'secondary' => '#54595F', 'text' => '#7A7A7A', 'accent' => '#61CE70' ];
	private const FONTS  = [ 'primary' => [ 'Roboto', '600' ], 'secondary' => [ 'Roboto Slab', '400' ], 'text' => [ 'Roboto', '400' ], 'accent' => [ 'Roboto', '500' ] ];

	/** @var array<string, array{name: string, value: string}> */
	public array $colors = [];

	/** @var array<string, array{name: string, class: string, styles: array<string, array<string, string>>}> */
	public array $fonts = [];

	/** @var array<string, true> names of the fonts used */
	public array $families = [];

	public readonly Settings $settings;

	/**
	 * @param array<mixed> $settings Page settings of the kit.
	 * @param bool         $defaults      Whether widgets without own colors use those of the kit.
	 * @param bool         $type_defaults The same for fonts.
	 */
	public function __construct( array $settings = [], public readonly bool $defaults = true, public readonly bool $type_defaults = true ) {
		foreach ( self::COLORS as $id => $value ) {
			$this->colors[ $id ] = [ 'name' => ucfirst( $id ), 'value' => $value ];
		}
		foreach ( [ 'system_colors', 'custom_colors' ] as $list ) {
			foreach ( Settings::items( $settings, $list ) as $item ) {
				$value = Settings::hex( $item['color'] ?? null );
				if ( is_string( $item['_id'] ?? null ) && null !== $value ) {
					$this->colors[ $item['_id'] ] = [ 'name' => self::title( $item ), 'value' => $value ];
				}
			}
		}
		$this->settings = new Settings( $settings, $this );
		foreach ( self::FONTS as $id => [ $family, $weight ] ) {
			$this->fonts[ $id ] = [ 'name' => ucfirst( $id ), 'class' => "e-$id", 'styles' => [ 'base' => [ 'font-family' => "\"$family\", sans-serif", 'font-weight' => $weight ] ] ];
		}
		$used = array_fill_keys( array_column( $this->fonts, 'class' ), true );
		foreach ( [ 'system_typography', 'custom_typography' ] as $list ) {
			foreach ( Settings::items( $settings, $list ) as $item ) {
				$id = $item['_id'] ?? null;
				if ( ! is_string( $id ) || '' === $id ) {
					continue;
				}
				$class = $this->fonts[ $id ]['class'] ?? '';
				if ( '' === $class ) {
					$slug  = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( self::title( $item ) ) ), '-' );
					$class = '' === $slug || isset( $used[ "e-$slug" ] ) ? 'e-' . preg_replace( '/[^a-z0-9]/', '', strtolower( $id ) ) : "e-$slug";
				}
				$used[ $class ]     = true;
				$this->fonts[ $id ] = [ 'name' => self::title( $item ), 'class' => $class, 'styles' => ( new Settings( $item, $this ) )->typography( 'typography' ) ];
			}
		}
	}

	/** @param array<mixed> $item */
	private static function title( array $item ): string {
		return is_string( $item['title'] ?? null ) && '' !== trim( $item['title'] ) ? trim( $item['title'] ) : (string) $item['_id'];
	}

	public static function token( string $id ): string {
		return 'e-' . substr( (string) preg_replace( '/[^a-z0-9-]/', '', strtolower( $id ) ), 0, 28 );
	}

	/** Width of the content in Elementor, in pixels. */
	public function width(): string {
		return $this->settings->length( 'container_width' ) ?? '1140px';
	}

	/** @return array<string, string> Space between widgets where nothing else is set. */
	public function gap(): array {
		$value = new Settings( is_array( $this->settings->values['space_between_widgets'] ?? null ) ? $this->settings->values['space_between_widgets'] : [], $this );
		$gap   = [];
		foreach ( [ 'row', 'column' ] as $axis ) {
			$size         = $value->text( $axis, $value->text( 'size' ) );
			$gap[ $axis ] = is_numeric( $size ) ? ( (float) $size ? Settings::number( (float) $size ) . $value->text( 'unit', 'px' ) : '0' ) : '20px';
		}
		return $gap;
	}

	/**
	 * Adds the colors and fonts to a design. What an earlier import added is replaced, everything else stays.
	 *
	 * @param array<string, mixed> $design
	 * @param bool                 $fresh  Whether nobody has changed the design yet. Then its basics are filled too.
	 * @return array<string, mixed>
	 */
	public function design( array $design, bool $fresh ): array {
		$own = fn( string $key, string $field ) => array_values( array_filter( $design[ $key ] ?? [], fn( $item ) => ! str_starts_with( $item[ $field ] ?? '', 'e-' ) ) );
		$out = [ 'colors' => $own( 'colors', 'id' ), 'classes' => $own( 'classes', 'name' ) ] + $design;
		foreach ( $this->colors as $id => $color ) {
			$out['colors'][] = [ 'id' => self::token( $id ) ] + $color;
		}
		foreach ( $this->fonts as $font ) {
			$out['classes'][] = [ 'name' => $font['class'], 'styles' => $font['styles'] ];
		}
		if ( $fresh ) {
			$basics = [
				'text'       => $this->settings->color( 'body_color' ) ?? $this->colors['text']['value'],
				'background' => $this->settings->color( 'body_background_color' ),
				'link'       => $this->settings->color( 'link_normal_color' ) ?? $this->colors['accent']['value'],
				'body'       => $this->settings->typography( 'body_typography' )['base']['font-family'] ?? $this->fonts['text']['styles']['base']['font-family'] ?? null,
				'heading'    => $this->fonts['primary']['styles']['base']['font-family'] ?? null,
			];
			foreach ( [ 'colors', 'fonts' ] as $group ) {
				foreach ( $out[ $group ] as &$token ) {
					$token['value'] = $basics[ $token['id'] ] ?? $token['value'];
				}
				unset( $token );
			}
		}
		$css        = (string) preg_replace( '~/\* Elementor \*/.*?/\* End of Elementor \*/\n?~s', '', $design['css'] ?? '' );
		$rules      = $this->rich_css();
		$out['css'] = $css . ( '' === $rules ? '' : ( '' === $css || str_ends_with( $css, "\n" ) ? '' : "\n" ) . "/* Elementor */\n$rules/* End of Elementor */\n" );
		return $out;
	}

	/** Links and headings inside texts have no element of their own. */
	private function rich_css(): string {
		$css   = '';
		$media = [ 'base' => '%s', 'md' => '@media (max-width:1024px){%s}', 'sm' => '@media (max-width:767px){%s}' ];
		foreach ( [ 'a' => 'link_normal', 'a:hover' => 'link_hover', 'h1' => 'h1', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h4', 'h5' => 'h5', 'h6' => 'h6' ] as $tag => $key ) {
			$styles = $this->settings->typography( "{$key}_typography" );
			$color  = $this->settings->color( "{$key}_color" );
			if ( null !== $color ) {
				$styles['base'] = [ 'color' => $color ] + ( $styles['base'] ?? [] );
			}
			foreach ( $media as $breakpoint => $wrap ) {
				$set = $styles[ $breakpoint ] ?? [];
				if ( $set ) {
					$css .= sprintf( $wrap, ".e-html $tag{" . implode( ';', array_map( fn( $name, $value ) => "$name:$value", array_keys( $set ), $set ) ) . '}' ) . "\n";
				}
			}
		}
		return $css;
	}
}
