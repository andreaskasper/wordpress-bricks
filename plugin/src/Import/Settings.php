<?php

namespace Goo1\Builder\Import;

/** Reads the settings of an Elementor element and translates single values. */
final class Settings {

	public const SUFFIX = [ 'base' => '', 'md' => '_tablet', 'sm' => '_mobile' ];

	/** @param array<mixed> $values */
	public function __construct( public array $values, public readonly Kit $kit ) {}

	/**
	 * @param array<mixed> $settings
	 * @return list<array<string, mixed>>
	 */
	public static function items( array $settings, string $key ): array {
		return array_values( array_filter( is_array( $settings[ $key ] ?? null ) ? $settings[ $key ] : [], 'is_array' ) );
	}

	/** @return list<Settings> */
	public function list( string $key ): array {
		return array_map( fn( $item ) => new self( $item, $this->kit ), self::items( $this->values, $key ) );
	}

	public function text( string $key, string $default = '' ): string {
		$value = $this->values[ $key ] ?? null;
		return is_scalar( $value ) && ! is_bool( $value ) ? (string) $value : $default;
	}

	/** Whether something is set, also for one of the screen sizes. */
	public function has( string $key ): bool {
		foreach ( self::SUFFIX as $suffix ) {
			$value = $this->values[ $key . $suffix ] ?? null;
			if ( is_array( $value ) ? array_filter( array_diff_key( $value, [ 'unit' => 1, 'isLinked' => 1, 'sizes' => 1 ] ), fn( $v ) => '' !== $v && null !== $v ) : ( null !== $value && '' !== $value ) ) {
				return true;
			}
		}
		return false;
	}

	/** The global value a setting is linked to. Null: never linked, '': the link was removed. */
	public function link( string $key ): ?string {
		$link = $this->values['__globals__'][ $key ] ?? null;
		return is_string( $link ) ? ( preg_match( '/[?&]id=([a-zA-Z0-9_-]+)/', $link, $m ) ? $m[1] : '' ) : null;
	}

	public static function number( float $value ): string {
		$text = number_format( $value, 4, '.', '' );
		$text = rtrim( rtrim( $text, '0' ), '.' );
		return '-0' === $text ? '0' : $text;
	}

	private static function size( mixed $size, mixed $unit ): ?string {
		if ( ! is_scalar( $size ) || '' === trim( (string) $size ) ) {
			return null;
		}
		$size = trim( (string) $size );
		if ( 'custom' === $unit || ! is_numeric( $size ) ) {
			return preg_match( '/^[0-9.]+$/', $size ) ? null : $size;
		}
		return self::number( (float) $size ) . ( is_string( $unit ) && '' !== $unit ? $unit : 'px' );
	}

	public function length( string $key, string $breakpoint = 'base' ): ?string {
		$value = $this->values[ $key . self::SUFFIX[ $breakpoint ] ] ?? null;
		return is_array( $value ) ? self::size( $value['size'] ?? null, $value['unit'] ?? 'px' ) : self::size( $value, 'px' );
	}

	/** @return array<string, string> Sides or corners that are set. */
	public function sides( string $key, string $breakpoint = 'base' ): array {
		$value = $this->values[ $key . self::SUFFIX[ $breakpoint ] ] ?? null;
		$out   = [];
		foreach ( is_array( $value ) ? [ 'top', 'right', 'bottom', 'left' ] : [] as $side ) {
			$size = self::size( $value[ $side ] ?? null, $value['unit'] ?? 'px' );
			if ( null !== $size ) {
				$out[ $side ] = $size;
			}
		}
		return $out;
	}

	public function radius( string $key, string $breakpoint = 'base' ): ?string {
		$set = $this->sides( $key, $breakpoint );
		if ( ! $set ) {
			return null;
		}
		$set += [ 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0' ];
		$all  = [ $set['top'], $set['right'], $set['bottom'], $set['left'] ];
		return 1 === count( array_unique( $all ) ) ? $all[0] : implode( ' ', $all );
	}

	/** #rrggbb or #rrggbbaa. */
	public static function hex( mixed $value, float $opacity = 1.0 ): ?string {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		if ( preg_match( '/^#([0-9a-f]{3,4})$/', $value, $m ) ) {
			$value = '#' . preg_replace( '/./', '$0$0', $m[1] );
		} elseif ( preg_match( '/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,\/]+([\d.]+)(%?))?\s*\)$/', $value, $m ) ) {
			$alpha = isset( $m[4] ) ? (float) $m[4] / ( '%' === ( $m[5] ?? '' ) ? 100 : 1 ) : 1.0;
			$value = sprintf( '#%02x%02x%02x', min( 255, (int) round( (float) $m[1] ) ), min( 255, (int) round( (float) $m[2] ) ), min( 255, (int) round( (float) $m[3] ) ) ) . ( $alpha < 1 ? sprintf( '%02x', (int) round( $alpha * 255 ) ) : '' );
		} elseif ( 'transparent' === $value ) {
			return $value;
		}
		if ( ! preg_match( '/^#[0-9a-f]{6}([0-9a-f]{2})?$/', $value, $m ) ) {
			return null;
		}
		$alpha = ( isset( $m[1] ) ? hexdec( $m[1] ) / 255 : 1 ) * $opacity;
		return substr( $value, 0, 7 ) . ( $alpha < 0.998 ? sprintf( '%02x', (int) round( max( 0, $alpha ) * 255 ) ) : '' );
	}

	/** A color. Without own value it is the given one of the kit, as Elementor does it. */
	public function color( string $key, string $default = '', ?float $opacity = null ): ?string {
		$id    = $this->link( $key );
		$value = $this->text( $key );
		if ( null === $id && preg_match( '/^var\(\s*--e-global-color-([a-zA-Z0-9_-]+)/', $value, $m ) ) {
			$id = $m[1];
		}
		if ( ! $id && '' === $value && null === $id && '' !== $default ) {
			if ( str_starts_with( $default, '#' ) ) {
				return self::hex( $default, $opacity ?? 1.0 );
			}
			$id = $this->kit->defaults ? $default : null;
		}
		if ( $id && isset( $this->kit->colors[ $id ] ) ) {
			return null === $opacity ? 'var(--gwb-color-' . Kit::token( $id ) . ')' : self::hex( $this->kit->colors[ $id ]['value'], $opacity );
		}
		return self::hex( $value, $opacity ?? 1.0 );
	}

	/** @return array<string, array<string, string>> Own type settings per screen size. */
	public function typography( string $prefix ): array {
		if ( 'custom' !== $this->text( "{$prefix}_typography" ) ) {
			return [];
		}
		$out    = [];
		$family = trim( (string) preg_replace( '/[^a-zA-Z0-9 _-]/', '', $this->text( "{$prefix}_font_family" ) ) );
		if ( '' !== $family ) {
			$this->kit->families[ $family ]  = true;
			$out['base']['font-family'] = "\"$family\", " . ( preg_match( '/slab|serif|playfair|merriweather|lora|garamond|georgia|times/i', $family ) && ! preg_match( '/sans/i', $family ) ? 'serif' : 'sans-serif' );
		}
		$weight = $this->text( "{$prefix}_font_weight" );
		$out['base']['font-weight']     = [ 'normal' => '400', 'bold' => '700' ][ $weight ] ?? $weight;
		$out['base']['font-style']      = str_replace( 'oblique', 'italic', $this->text( "{$prefix}_font_style" ) );
		$out['base']['text-transform']  = $this->text( "{$prefix}_text_transform" );
		$out['base']['text-decoration'] = $this->text( "{$prefix}_text_decoration" );
		$font = null;
		foreach ( self::SUFFIX as $breakpoint => $suffix ) {
			$font = $this->length( "{$prefix}_font_size", $breakpoint ) ?? $font;
			$out[ $breakpoint ]['font-size']      = (string) $this->length( "{$prefix}_font_size", $breakpoint );
			$out[ $breakpoint ]['letter-spacing'] = (string) $this->length( "{$prefix}_letter_spacing", $breakpoint );
			$out[ $breakpoint ]['line-height']    = $this->line_height( $this->values[ "{$prefix}_line_height$suffix" ] ?? null, $font );
			$out[ $breakpoint ] = array_filter( $out[ $breakpoint ], fn( $value ) => '' !== $value );
		}
		return array_filter( $out );
	}

	/** Only the ratio to the size of the text follows when that changes. */
	private function line_height( mixed $value, ?string $font ): string {
		if ( ! is_array( $value ) || ! is_numeric( $value['size'] ?? null ) ) {
			return '';
		}
		$size = (float) $value['size'];
		return match ( $value['unit'] ?? 'em' ) {
			'px'    => null === $font || str_ends_with( $font, 'px' ) ? self::number( round( $size / max( 1, (float) ( $font ?? 16 ) ), 3 ) ) : '',
			'%'     => self::number( $size / 100 ),
			'em', '' => self::number( $size ),
			default => '',
		};
	}

	public function shadow( string $key, bool $text = false ): ?string {
		$value = $this->values[ $key ] ?? null;
		if ( 'yes' !== $this->text( "{$key}_type" ) || ! is_array( $value ) ) {
			return null;
		}
		$color = self::hex( $value['color'] ?? 'rgba(0,0,0,0.5)' ) ?? '#00000080';
		$sizes = array_map( fn( $name ) => self::number( is_numeric( $value[ $name ] ?? null ) ? (float) $value[ $name ] : 0 ) . 'px', $text ? [ 'horizontal', 'vertical', 'blur' ] : [ 'horizontal', 'vertical', 'blur', 'spread' ] );
		return ( ! $text && 'inset' === trim( $this->text( "{$key}_position" ) ) ? 'inset ' : '' ) . implode( ' ', $sizes ) . " $color";
	}

	/**
	 * Address, target and rel. An empty address is kept, or the element would use its example.
	 *
	 * @return array{url: string, target?: string, rel?: string}
	 */
	public function target( string $key = 'link' ): array {
		$link = $this->values[ $key ] ?? null;
		$url  = is_array( $link ) && is_string( $link['url'] ?? null ) ? trim( $link['url'] ) : '';
		if ( '' === $url ) {
			return [ 'url' => '' ];
		}
		$new = ! empty( $link['is_external'] );
		$rel = trim( ( $new ? 'noopener ' : '' ) . ( ! empty( $link['nofollow'] ) ? 'nofollow' : '' ) );
		return [ 'url' => $url ] + ( $new ? [ 'target' => '_blank' ] : [] ) + ( '' !== $rel ? [ 'rel' => $rel ] : [] );
	}
}
