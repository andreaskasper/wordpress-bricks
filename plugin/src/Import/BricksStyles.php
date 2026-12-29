<?php

namespace Goo1\Builder\Import;

/**
 * Turns the settings of Bricks Builder for the look of an element into CSS declarations. Their
 * names are made of property, screen size and state: "_padding:tablet_portrait:hover".
 * Rules are ordered by screen size, state and property.
 *
 * @phpstan-type Rules array<string, array<string, array<string, string>>>
 */
final class BricksStyles {

	/** Settings that are a single value and the property they stand for. */
	private const LENGTHS = [
		'_width' => 'width', '_widthMin' => 'min-width', '_widthMax' => 'max-width', '_height' => 'height', '_heightMin' => 'min-height', '_heightMax' => 'max-height',
		'_top' => 'top', '_right' => 'right', '_bottom' => 'bottom', '_left' => 'left', '_columnGap' => 'column-gap', '_rowGap' => 'row-gap', '_flexBasis' => 'flex-basis',
		'_fontSize' => 'font-size', '_basis' => 'flex-basis',
	];
	private const WORDS   = [
		'_display' => 'display', '_position' => 'position', '_direction' => 'flex-direction', '_flexDirection' => 'flex-direction', '_flexWrap' => 'flex-wrap', '_justifyContent' => 'justify-content', '_alignItems' => 'align-items', '_alignSelf' => 'align-self',
		'_justifyContentGrid' => 'justify-content', '_alignItemsGrid' => 'align-items', '_justifyItemsGrid' => 'justify-items', '_alignContentGrid' => 'align-content', '_alignContent' => 'align-content', '_justifySelf' => 'justify-self',
		'_flexGrow' => 'flex-grow', '_flexShrink' => 'flex-shrink', '_order' => 'order', '_zIndex' => 'z-index', '_opacity' => 'opacity', '_overflow' => 'overflow', '_visibility' => 'visibility', '_objectFit' => 'object-fit', '_objectPosition' => 'object-position',
		'_gridTemplateColumns' => 'grid-template-columns', '_gridTemplateRows' => 'grid-template-rows', '_gridAutoColumns' => 'grid-auto-columns', '_gridAutoRows' => 'grid-auto-rows', '_gridAutoFlow' => 'grid-auto-flow',
		'_cursor' => 'cursor', '_pointerEvents' => 'pointer-events', '_mixBlendMode' => 'mix-blend-mode', '_isolation' => 'isolation', '_cssTransition' => 'transition', '_transformOrigin' => 'transform-origin', '_textDecoration' => 'text-decoration', '_whiteSpace' => 'white-space',
	];

	public function __construct( private BricksKit $kit ) {}

	/**
	 * Picks settings and gives them other names. Screen size and state stay.
	 *
	 * @param array<mixed>          $settings
	 * @param array<string, string> $names
	 * @return array<string, mixed>
	 */
	public static function renamed( array $settings, array $names ): array {
		$out = [];
		foreach ( $settings as $key => $value ) {
			$parts = explode( ':', (string) $key, 2 );
			if ( isset( $names[ $parts[0] ] ) ) {
				$out[ $names[ $parts[0] ] . ( isset( $parts[1] ) ? ":$parts[1]" : '' ) ] = $value;
			}
		}
		return $out;
	}

	/**
	 * @param array<mixed> $settings
	 * @return Rules
	 */
	public function read( array $settings ): array {
		$groups = [];
		foreach ( $settings as $key => $value ) {
			if ( ! is_string( $key ) || '_' !== $key[0] || null === $value || '' === $value || [] === $value || ! preg_match( '/^(\w+)(?::(\w+))?(:.+)?$/D', $key, $m ) ) {
				continue;
			}
			[ $size, $state ] = [ $m[2] ?? '', $m[3] ?? '' ];
			if ( '' !== $size && ! isset( $this->kit->breakpoints[ $size ] ) ) {
				[ $size, $state ] = [ '', ":$size$state" ];
			}
			$place = '' === $size ? 'base' : $this->kit->breakpoints[ $size ];
			if ( '' !== $place ) {
				// Phones held upright come last, so that they win over phones on their side.
				$groups[ 'mobile_portrait' === $size ? 'xs' : $place ][ ':hover' === $state ? 'hover' : $state ][ $m[1] ] = $value;
			}
		}
		$rules = [];
		foreach ( [ 'base' => 'base', 'md' => 'md', 'sm' => 'sm', 'xs' => 'sm' ] as $group => $place ) {
			foreach ( $groups[ $group ] ?? [] as $state => $set ) {
				$state = (string) $state;
				$made  = $this->declarations( $set, 'base' === $group && '' === $state ? [] : $groups['base'][''] ?? [], $groups['base'][''] ?? [] );
				if ( $made ) {
					$rules[ $place ][ $state ] = $made + ( $rules[ $place ][ $state ] ?? [] );
				}
			}
		}
		return $rules;
	}

	/**
	 * @param array<string, mixed> $set
	 * @param array<string, mixed> $base What applies to the element already, empty for the base itself.
	 * @param array<string, mixed> $all  Settings of the base.
	 * @return array<string, string>
	 */
	private function declarations( array $set, array $base, array $all ): array {
		$out = [];
		foreach ( self::LENGTHS as $key => $property ) {
			$out[ $property ] = $this->length( $set[ $key ] ?? null ) ?? $out[ $property ] ?? null;
		}
		foreach ( self::WORDS as $key => $property ) {
			$value = $set[ $key ] ?? null;
			if ( ! is_scalar( $value ) || is_bool( $value ) || '' === trim( (string) $value ) ) {
				continue;
			}
			$value = strtolower( trim( $this->kit->value( (string) $value ) ) );
			$out[ $property ] = in_array( $property, [ 'justify-content', 'align-items', 'align-self' ], true ) ? [ 'start' => 'flex-start', 'end' => 'flex-end' ][ $value ] ?? $value : $value;
		}
		// Bricks Builder leaves out what CSS does by itself. A container of this builder is a column.
		if ( in_array( $out['display'] ?? '', [ 'flex', 'inline-flex' ], true ) && ! isset( $out['flex-direction'] ) && ! isset( $all['_direction'] ) && ! isset( $all['_flexDirection'] ) ) {
			$out['flex-direction'] = 'row';
		}
		foreach ( [ '_margin' => 'margin', '_padding' => 'padding' ] as $key => $property ) {
			foreach ( $this->sides( $set[ $key ] ?? null ) as $side => $value ) {
				$out[ "$property-$side" ] = $value;
			}
		}
		foreach ( [ '_gap', '_gridGap' ] as $key ) {
			if ( is_scalar( $set[ $key ] ?? null ) && preg_match_all( '/[a-z-]*\((?:[^()]|\([^()]*\))*\)|[^\s()]+/', trim( (string) $set[ $key ] ), $m ) ) {
				$out['row-gap']    = $this->length( $m[0][0] );
				$out['column-gap'] = $this->length( $m[0][1] ?? $m[0][0] );
			}
		}
		foreach ( [ '_gridItemColumnSpan' => 'grid-column', '_gridItemRowSpan' => 'grid-row' ] as $key => $property ) {
			$value = $set[ $key ] ?? null;
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				$out[ $property ] = is_numeric( $value ) ? "span $value" : (string) $value;
			}
		}
		if ( is_scalar( $set['_aspectRatio'] ?? null ) ) {
			$out['aspect-ratio'] = (string) preg_replace( '/\s*[\/:]\s*/', '/', trim( (string) $set['_aspectRatio'] ) );
		}
		foreach ( [ '_color' => 'color', '_bgColor' => 'background-color', '_borderColor' => 'border-color' ] as $key => $property ) {
			$out[ $property ] = $this->kit->color( $set[ $key ] ?? null );
		}
		$old = is_array( $base['_typography'] ?? null ) ? $base['_typography'] : [];
		$out = $this->typography( $set['_typography'] ?? null, $old ) + array_filter( $out, 'is_string' );
		$out = $this->border( $set['_border'] ?? null, (bool) $base ) + $out;
		$out = $this->background( $set, $base ) + $out;
		$out['box-shadow'] = $this->shadow( $set['_boxShadow'] ?? null );
		$out['transform']  = $this->transform( $set['_transform'] ?? null );
		$out['filter']     = $this->filter( $set['_cssFilters'] ?? null );
		return array_filter( $out, fn( $value ) => is_string( $value ) && '' !== $value );
	}

	/** A length. Numbers alone are pixels. */
	public function length( mixed $value ): ?string {
		$value = is_scalar( $value ) && ! is_bool( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			return null;
		}
		if ( is_numeric( $value ) ) {
			return 0.0 === (float) $value ? '0' : Settings::number( (float) $value ) . 'px';
		}
		$value = trim( $this->kit->value( $value ) );
		return (string) preg_replace( [ '/^-?0(?:px|rem|em|%)$/', '/\s*,\s*/', '/(?<=[\s(,+-])0(?:px|rem|em|%)(?=[\s),])/' ], [ '0', ', ', '0' ], $value );
	}

	/** @return array<string, string> */
	private function sides( mixed $value ): array {
		$out = [];
		foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
			$length = is_array( $value ) ? $this->length( $value[ $side ] ?? null ) : null;
			if ( null !== $length ) {
				$out[ $side ] = $length;
			}
		}
		return $out;
	}

	/**
	 * @param array<mixed> $base
	 * @return array<string, string>
	 */
	private function typography( mixed $type, array $base ): array {
		if ( ! is_array( $type ) ) {
			return [];
		}
		$text   = fn( string $key ) => is_scalar( $type[ $key ] ?? null ) ? strtolower( trim( $this->kit->value( (string) $type[ $key ] ) ) ) : '';
		$out    = [];
		$family = is_string( $type['font-family'] ?? null ) ? trim( $type['font-family'] ) : '';
		$family = $this->kit->fonts[ (string) preg_replace( '/^custom_font_/', '', $family ) ] ?? $family;
		if ( 'inherit' === $family || str_starts_with( $family, 'var(' ) ) {
			$out['font-family'] = $this->kit->value( $family );
		} elseif ( '' !== $family ) {
			$list  = array_values( array_filter( array_map( fn( $name ) => trim( $name, " \"'" ), explode( ',', $family ) ) ) );
			$first = trim( (string) preg_replace( '/[^a-zA-Z0-9 _-]/', '', $list[0] ?? '' ) );
			$rest  = array_slice( $list, 1 );
			$back  = $text( 'fallback' );
			if ( ! $rest ) {
				$rest = [ '' !== $back ? trim( explode( ',', $back )[0], " \"'" ) : ( preg_match( '/slab|serif|playfair|merriweather|lora|garamond|georgia|times/i', $first ) && ! preg_match( '/sans/i', $first ) ? 'serif' : 'sans-serif' ) ];
			}
			$plain = in_array( $first, [ 'serif', 'sans-serif', 'monospace', 'system-ui', 'cursive' ], true );
			if ( ! $plain ) {
				$this->kit->families[ $first ] = true;
			}
			$out['font-family'] = implode( ', ', array_unique( [ $plain ? $first : "\"$first\"", ...array_map( fn( $name ) => preg_match( '/^[a-zA-Z][a-zA-Z-]*$/D', $name ) ? $name : '"' . preg_replace( '/[^a-zA-Z0-9 _-]/', '', $name ) . '"', $rest ) ] ) );
		}
		$out['font-size']       = $this->length( $type['font-size'] ?? null );
		$weight                 = $text( 'font-weight' );
		$out['font-weight']     = [ 'normal' => '400', 'bold' => '700' ][ $weight ] ?? ( preg_match( '/^(\d00)(italic)?$/', $weight, $m ) ? $m[1] : $weight );
		$out['font-style']      = 'oblique' === $text( 'font-style' ) || str_ends_with( $weight, 'italic' ) ? 'italic' : $text( 'font-style' );
		$out['letter-spacing']  = $this->length( $type['letter-spacing'] ?? null );
		$out['text-transform']  = $text( 'text-transform' );
		$out['text-decoration'] = $text( 'text-decoration' );
		$out['text-align']      = [ 'left' => 'start', 'right' => 'end' ][ $text( 'text-align' ) ] ?? $text( 'text-align' );
		$out['color']           = $this->kit->color( $type['color'] ?? null );
		$out['line-height']     = $this->line_height( $text( 'line-height' ), $this->length( $type['font-size'] ?? $base['font-size'] ?? null ) );
		$out['white-space']     = $text( 'white-space' );
		$shadow                 = is_array( $type['text-shadow'] ?? null ) ? $type['text-shadow'] : [];
		if ( $shadow ) {
			$out['text-shadow'] = $this->layer( ( is_array( $shadow['values'] ?? null ) ? $shadow['values'] : [] ) + $shadow, [ [ 'offsetX', 'h' ], [ 'offsetY', 'v' ], [ 'blur' ] ] );
		}
		return array_filter( $out, fn( $value ) => is_string( $value ) && '' !== $value );
	}

	/** Only the ratio to the size of the text follows when that changes. */
	private function line_height( string $value, ?string $font ): string {
		if ( ! preg_match( '/^([\d.]+)(px|em|%)$/', $value, $m ) ) {
			return $value;
		}
		if ( 'px' === $m[2] ) {
			return $font && preg_match( '/^([\d.]+)px$/', $font, $f ) && (float) $f[1] > 0 ? Settings::number( round( (float) $m[1] / (float) $f[1], 3 ) ) : $value;
		}
		return Settings::number( (float) $m[1] / ( '%' === $m[2] ? 100 : 1 ) );
	}

	/** @return array<string, string> */
	private function border( mixed $border, bool $over ): array {
		if ( ! is_array( $border ) ) {
			return [];
		}
		$out   = [];
		$style = is_string( $border['style'] ?? null ) ? $border['style'] : '';
		if ( '' !== $style ) {
			$out['border-style'] = $style;
		}
		$widths = $this->sides( is_scalar( $border['width'] ?? null ) ? array_fill_keys( [ 'top', 'right', 'bottom', 'left' ], $border['width'] ) : $border['width'] ?? null );
		if ( $widths && ! $over || '' !== $style && 'none' !== $style && ! $over ) {
			$widths += [ 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0' ];
		}
		foreach ( $widths as $side => $width ) {
			$out[ "border-$side-width" ] = $width;
		}
		$color = $this->kit->color( $border['color'] ?? null );
		if ( null !== $color ) {
			$out['border-color'] = $color;
		}
		$radius = $border['radius'] ?? null;
		$radius = is_scalar( $radius ) ? array_fill_keys( [ 'top', 'right', 'bottom', 'left' ], $radius ) : $radius;
		$round  = $this->sides( $radius );
		if ( $round ) {
			$round += [ 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0' ];
			$all    = [ $round['top'], $round['right'], $round['bottom'], $round['left'] ];
			$out['border-radius'] = 1 === count( array_unique( $all ) ) ? $all[0] : implode( ' ', $all );
		}
		return $out;
	}

	/**
	 * Picture and gradient are layers of one property, so each one repeats the other.
	 *
	 * @param array<string, mixed> $set
	 * @param array<string, mixed> $base
	 * @return array<string, string>
	 */
	private function background( array $set, array $base ): array {
		$out  = [];
		$back = is_array( $set['_background'] ?? null ) ? $set['_background'] : [];
		$fill = is_array( $set['_gradient'] ?? null ) ? $set['_gradient'] : [];
		$out['background-color'] = $this->kit->color( $back['color'] ?? null ) ?? '';
		$image = $this->url( $back );
		if ( $image || $fill ) {
			$old   = is_array( $base['_background'] ?? null ) ? $base['_background'] : [];
			$image = $image ?: $this->url( $old );
			$fill  = $fill ?: ( is_array( $base['_gradient'] ?? null ) ? $base['_gradient'] : [] );
			$color = $this->gradient( $fill );
			if ( 'text' === ( $fill['applyTo'] ?? '' ) && '' !== $color ) {
				$out += [ 'background-image' => $color, '-webkit-background-clip' => 'text', 'background-clip' => 'text', '-webkit-text-fill-color' => 'transparent' ];
			} else {
				$out['background-image'] = implode( ', ', array_filter( [ $color, $image ] ) );
			}
		}
		$word = fn( string $key ) => is_scalar( $back[ $key ] ?? null ) ? strtolower( trim( (string) $back[ $key ] ) ) : '';
		$size = $word( 'size' );
		$out['background-size'] = 'custom' === $size ? $this->kit->value( $word( 'custom' ) ?: $word( 'sizecustom' ) ) : $size;
		$out['background-position'] = 'custom' === $word( 'position' ) ? trim( ( $this->length( $back['positionX'] ?? null ) ?? '50%' ) . ' ' . ( $this->length( $back['positionY'] ?? null ) ?? '50%' ) ) : Converter::position( $word( 'position' ) );
		$out['background-repeat']     = $word( 'repeat' );
		$out['background-attachment'] = $word( 'attachment' );
		if ( $image && ! $base ) {
			// What Bricks Builder does with a picture when nothing else is set.
			$out['background-size']     = $out['background-size'] ?: 'cover';
			$out['background-position'] = $out['background-position'] ?: 'center';
			$out['background-repeat']   = $out['background-repeat'] ?: 'no-repeat';
		}
		$out['background-blend-mode'] = $word( 'blendMode' );
		return array_filter( $out );
	}

	/** @param array<mixed> $back */
	private function url( array $back ): string {
		$image = is_array( $back['image'] ?? null ) ? $back['image'] : [];
		$url   = is_string( $image['url'] ?? null ) ? $image['url'] : ( is_string( $image['full'] ?? null ) ? $image['full'] : '' );
		return '' !== $url && ! str_contains( $url, '{' ) ? 'url("' . str_replace( [ ' ', '"', '(', ')' ], [ '%20', '%22', '%28', '%29' ], $url ) . '")' : '';
	}

	/** @param array<mixed> $fill */
	private function gradient( array $fill ): string {
		$stops = [];
		foreach ( Settings::items( $fill, 'stops' ) ?: Settings::items( $fill, 'colors' ) as $stop ) {
			$color = $this->kit->color( $stop['color'] ?? null );
			$place = $stop['position'] ?? $stop['stop'] ?? '';
			$place = is_scalar( $place ) ? trim( (string) $place ) : '';
			if ( null !== $color ) {
				$stops[] = trim( "$color " . ( is_numeric( $place ) ? "$place%" : $place ) );
			}
		}
		if ( ! $stops ) {
			return '';
		}
		if ( 1 === count( $stops ) ) {
			$stops[] = $stops[0];
		}
		$angle = is_scalar( $fill['angle'] ?? null ) && is_numeric( rtrim( (string) $fill['angle'], 'deg' ) ) ? ( (int) round( (float) $fill['angle'] ) % 360 + 360 ) % 360 : 180;
		return match ( $fill['type'] ?? $fill['gradientType'] ?? 'linear' ) {
			'radial' => 'radial-gradient(circle',
			'conic'  => "conic-gradient(from {$angle}deg",
			default  => "linear-gradient({$angle}deg",
		} . ', ' . implode( ', ', $stops ) . ')';
	}

	private function shadow( mixed $value ): string {
		if ( ! is_array( $value ) ) {
			return '';
		}
		$values = is_array( $value['values'] ?? null ) ? $value['values'] : $value;
		$list   = array_is_list( $values ) ? array_filter( $values, 'is_array' ) : [ $values + $value ];
		return implode( ', ', array_map( fn( $layer ) => ( empty( $layer['inset'] ) ? '' : 'inset ' ) . $this->layer( $layer, [ [ 'offsetX', 'h' ], [ 'offsetY', 'v' ], [ 'blur' ], [ 'spread' ] ] ), $list ) );
	}

	/**
	 * @param array<mixed>       $layer
	 * @param list<list<string>> $names
	 */
	private function layer( array $layer, array $names ): string {
		$sizes = array_map( fn( $keys ) => $this->length( $layer[ $keys[0] ] ?? $layer[ $keys[1] ?? '' ] ?? null ) ?? '0', $names );
		return implode( ' ', $sizes ) . ' ' . ( $this->kit->color( $layer['color'] ?? null ) ?? '#00000080' );
	}

	private function transform( mixed $value ): string {
		$out = [];
		foreach ( is_array( $value ) ? $value : [] as $name => $amount ) {
			if ( ! is_scalar( $amount ) || '' === (string) $amount || ! preg_match( '/^(perspective|(translate|scale|rotate|skew)[XYZ]?)$/', (string) $name ) ) {
				continue;
			}
			$unit  = str_starts_with( (string) $name, 'scale' ) ? '' : ( preg_match( '/^(rotate|skew)/', (string) $name ) ? 'deg' : 'px' );
			$out[] = "$name(" . ( is_numeric( $amount ) ? $amount . $unit : $this->kit->value( (string) $amount ) ) . ')';
		}
		return implode( ' ', $out );
	}

	private function filter( mixed $value ): string {
		$out = [];
		foreach ( is_array( $value ) ? $value : [] as $name => $amount ) {
			if ( is_scalar( $amount ) && '' !== (string) $amount && in_array( $name, [ 'blur', 'brightness', 'contrast', 'grayscale', 'hue-rotate', 'invert', 'opacity', 'saturate', 'sepia' ], true ) ) {
				$out[] = "$name(" . $amount . ( is_numeric( $amount ) ? [ 'blur' => 'px', 'hue-rotate' => 'deg' ][ $name ] ?? '%' : '' ) . ')';
			}
		}
		return implode( ' ', $out );
	}
}
