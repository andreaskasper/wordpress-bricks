<?php

namespace Goo1\Builder\Import;

use Goo1\Builder\Elements;

/**
 * Everything pages of Bricks Builder share: colors, variables, classes, the theme style, components.
 * It becomes the design of this builder. Translates single values for the pages, too.
 *
 * @phpstan-import-type Rules from BricksStyles
 */
final class BricksKit {

	/** What Bricks Builder uses where the theme style says nothing. */
	private const COLORS   = [ 'primary' => '#ffd64f', 'secondary' => '#fc5778', 'light' => '#f5f6f7', 'dark' => '#212121', 'muted' => '#9e9e9e', 'info' => '#00b0f4', 'success' => '#11b76b', 'warning' => '#ffa100', 'danger' => '#fa4362' ];
	private const HEADINGS = [ 'h1' => '2.4em', 'h2' => '2.1em', 'h3' => '1.8em', 'h4' => '1.6em', 'h5' => '1.3em', 'h6' => '1.1em' ];

	/** Buttons in these colors get a class, the others carry their colors themselves. */
	public const BUTTONS = [ 'primary', 'secondary', 'light', 'dark' ];

	/** Bricks Builder makes 1rem 10 pixels, WordPress and this builder leave it at 16. */
	private float $rem = 0.625;

	/** @var array<string, array{id: string, name: string, value: string}> by number and by name of the variable */
	public array $colors = [];

	/** @var array<string, string> name of a variable => how it is written here */
	private array $names = [];

	/** @var list<array{id: string, name: string, value: string}> */
	private array $sizes = [];

	/** @var array<string, string> variables only CSS can hold */
	private array $variables = [];

	/** @var array<string, string> number of a class => its name here */
	public array $classes = [];

	/** @var array<string, string> name of a screen size => its name here, empty: there is none */
	public array $breakpoints = [];

	/** @var array<string, array<mixed>> */
	public array $components = [];

	/** @var array<string, true> names of the fonts used */
	public array $families = [];

	/** @var array<string, array<mixed>> sections of the theme style */
	private array $theme = [];

	/** @var list<array{name: string, styles: array<string, array<string, string>>}> */
	private array $made = [];

	private string $css = '';

	/**
	 * @param array<string, mixed>      $data  Options of Bricks Builder.
	 * @param array<int|string, string> $fonts Number of an uploaded font and its name.
	 * @param list<string>             $taken Classes with the same name that must not be touched.
	 */
	public function __construct( public readonly Elements $elements, array $data = [], public readonly array $fonts = [], array $taken = [] ) {
		foreach ( Settings::items( [ 'l' => $data['breakpoints'] ?? null ], 'l' ) as $breakpoint ) {
			$width = is_numeric( $breakpoint['width'] ?? null ) ? (int) $breakpoint['width'] : 0;
			if ( is_string( $breakpoint['key'] ?? null ) && empty( $breakpoint['base'] ) && $width ) {
				$this->breakpoints[ $breakpoint['key'] ] = $width > 1100 ? '' : ( $width >= 768 ? 'md' : 'sm' );
			}
		}
		$this->breakpoints += [ 'tablet_portrait' => 'md', 'mobile_landscape' => 'sm', 'mobile_portrait' => 'sm', 'desktop' => 'base' ];
		foreach ( Settings::items( [ 'l' => $data['components'] ?? null ], 'l' ) as $component ) {
			if ( is_string( $component['id'] ?? null ) ) {
				$this->components[ $component['id'] ] = $component;
			}
		}
		$this->theme = self::theme( $data['themes'] ?? null );
		$html        = $this->theme['typography']['typographyHtml'] ?? null;
		if ( is_scalar( $html ) && preg_match( '/^([\d.]+)(%|px|rem|)$/', trim( (string) $html ), $m ) && (float) $m[1] > 0 ) {
			$this->rem = (float) $m[1] / [ '%' => 100, 'px' => 16, 'rem' => 1, '' => 16 ][ $m[2] ];
		}
		$this->read_variables( Settings::items( [ 'l' => $data['variables'] ?? null ], 'l' ) );
		$this->read_colors( Settings::items( [ 'l' => $data['palette'] ?? null ], 'l' ) );
		$this->basics();
		$this->read_classes( Settings::items( [ 'l' => $data['classes'] ?? null ], 'l' ), $taken );
	}

	/**
	 * Settings of the theme styles that apply to the whole website.
	 *
	 * @return array<string, array<mixed>>
	 */
	private static function theme( mixed $styles ): array {
		$out = [];
		foreach ( is_array( $styles ) ? $styles : [] as $style ) {
			$settings   = is_array( $style ) && is_array( $style['settings'] ?? null ) ? $style['settings'] : [];
			$conditions = $settings['conditions']['conditions'] ?? $settings['conditions'] ?? [];
			if ( ! in_array( 'any', array_column( is_array( $conditions ) ? array_filter( $conditions, 'is_array' ) : [], 'main' ), true ) ) {
				continue;
			}
			foreach ( $settings as $section => $values ) {
				if ( 'conditions' !== $section && is_array( $values ) ) {
					$out[ $section ] = $values + ( $out[ $section ] ?? [] );
				}
			}
		}
		return $out;
	}

	private static function slug( string $name ): string {
		$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ), '-' );
		return strlen( $slug ) > 28 || '' === $slug ? substr( $slug, 0, 21 ) . '-' . substr( md5( $name ), 0, 6 ) : $slug;
	}

	/** @param list<array<mixed>> $list */
	private function read_variables( array $list ): void {
		$values = [];
		foreach ( $list as $item ) {
			$name = is_string( $item['name'] ?? null ) ? ltrim( trim( $item['name'] ), '-' ) : '';
			if ( '' !== $name && is_scalar( $item['value'] ?? null ) && ! preg_match( '/[{}<>;]/', (string) $item['value'] ) ) {
				$values[ $name ] = trim( (string) $item['value'] );
			}
		}
		// Names first, because a variable may contain others.
		$kinds = [];
		foreach ( $values as $name => $value ) {
			$name  = (string) $name;
			$color = self::hex( $value );
			$id    = 'b-' . self::slug( $name );
			$kinds[ $name ] = null !== $color ? 'color' : ( $this->elements->valid_style( 'font-size', $this->rem( $value ) ) && ! str_contains( $value, 'var(' ) && count( $this->sizes ) < 60 ? 'size' : 'v' );
			$this->names[ $name ] = "var(--gwb-{$kinds[ $name ]}-$id)";
			if ( null !== $color ) {
				$this->colors[ "--$name" ] = [ 'id' => $id, 'name' => $name, 'value' => $color ];
			} elseif ( 'size' === $kinds[ $name ] ) {
				$this->sizes[] = [ 'id' => $id, 'name' => $name, 'value' => $this->rem( $value ) ];
			}
		}
		foreach ( $values as $name => $value ) {
			if ( 'v' === $kinds[ (string) $name ] ) {
				$this->variables[ '--gwb-v-b-' . self::slug( (string) $name ) ] = $this->value( $value );
			}
		}
	}

	/** @param list<array<mixed>> $palettes */
	private function read_colors( array $palettes ): void {
		$used = array_column( $this->colors, 'id' );
		foreach ( $palettes as $palette ) {
			foreach ( Settings::items( $palette, 'colors' ) as $color ) {
				$id    = is_string( $color['id'] ?? null ) ? $color['id'] : '';
				$raw   = is_string( $color['raw'] ?? null ) ? trim( $color['raw'] ) : '';
				$name  = preg_match( '/^var\(\s*--([\w-]+)\s*\)$/', $raw, $m ) ? $m[1] : '';
				$value = self::hex( $color['light'] ?? null ) ?? self::hex( $color['hex'] ?? null ) ?? self::hex( $color['rgb'] ?? null ) ?? self::hex( $color['hsl'] ?? null ) ?? self::hex( $raw );
				if ( '' !== $name && isset( $this->colors[ "--$name" ] ) ) {
					$this->colors[ $id ] = $this->colors[ "--$name" ];
				} elseif ( '' !== $id && null !== $value ) {
					$title = is_string( $color['name'] ?? null ) && '' !== trim( $color['name'] ) ? trim( $color['name'] ) : ( '' !== $name ? $name : $value );
					$token = 'b-' . self::slug( '' !== $name ? $name : $id );
					$token = in_array( $token, $used, true ) ? 'b-' . self::slug( $id ) : $token;
					$used[] = $token;
					$this->colors[ $id ] = [ 'id' => $token, 'name' => $title, 'value' => $value ];
					if ( '' !== $name ) {
						$this->colors[ "--$name" ] = $this->colors[ $id ];
						$this->names[ $name ]      = "var(--gwb-color-$token)";
					}
				}
			}
		}
	}

	/** The look every element has without settings of its own, as classes. Later ones win over earlier ones. */
	private function basics(): void {
		$this->css .= ".b-body :where(a:not([class])){color:inherit;text-decoration:none}\n.b-html>:first-child{margin-top:0}.b-html>:last-child{margin-bottom:0}\n";
		$text = $this->theme['typography'] ?? [];
		$this->basic( 'b-body', [ '_typography' => self::merge( [ 'font-size' => '15px', 'line-height' => '1.7', 'color' => [ 'hex' => '#363636' ] ], $text['typographyBody'] ?? null ) ], 'b-body', $text, [ 'typographyBody' => '_typography' ] );
		foreach ( self::HEADINGS as $tag => $size ) {
			$this->basic( "b-$tag", [ '_margin' => [ 'top' => '0', 'bottom' => '0' ], '_typography' => [ 'font-family' => 'inherit', 'font-size' => $size, 'line-height' => '1.4', 'color' => [ 'raw' => 'inherit' ] ] ], ".b-html $tag", $text, [ 'typographyHeadings' => '_typography', 'typographyHeading' . strtoupper( $tag ) => '_typography', "{$tag}Margin" => '_margin' ] );
		}
		$column = [ '_display' => 'flex', '_direction' => 'column' ];
		$sides  = [ '_margin' => [ 'left' => 'auto', 'right' => 'auto' ] ];
		foreach ( [
			'section'   => $column + $sides + [ '_width' => '100%', '_alignItems' => 'center' ],
			'container' => $column + $sides + [ '_width' => '1100px', '_widthMax' => '100%', '_alignItems' => 'flex-start' ],
			'block'     => $column + [ '_width' => '100%', '_widthMax' => '100%', '_alignItems' => 'flex-start' ],
			'div'       => [ '_display' => 'block', '_direction' => 'row', '_widthMax' => '100%' ],
		] as $name => $start ) {
			$own = $this->theme[ $name ] ?? [];
			$this->basic( "b-$name", $start, '', $own, array_combine( array_keys( $own ), array_map( fn( $key ) => "_$key", array_keys( $own ) ) ) );
		}
		$button = $this->theme['button'] ?? [];
		$this->basic( 'b-button', [ '_display' => 'inline-block', '_alignSelf' => 'auto', '_padding' => [ 'top' => '0.5em', 'right' => '1em', 'bottom' => '0.5em', 'left' => '1em' ], '_typography' => [ 'text-align' => 'center', 'text-decoration' => 'none' ] ], '', $button, [ 'typography' => '_typography', 'background' => '_bgColor', 'backgroundColor' => '_bgColor', 'border' => '_border', 'boxShadow' => '_boxShadow', 'padding' => '_padding' ] );
		foreach ( self::BUTTONS as $color ) {
			$this->basic( "b-button-$color", $this->button( $color ), '', [], [] );
		}
		$links = $this->theme['links'] ?? [];
		$css   = $this->read( BricksStyles::renamed( $links, [ 'typography' => '_typography', 'textDecoration' => '_textDecoration' ] ) );
		$this->css .= self::plain( $css, '.b-html a' );
	}

	/** @return array<string, mixed> Settings of a button in one of the colors of the theme style. */
	public function button( string $color ): array {
		$theme = $this->theme['button'] ?? [];
		$out   = [ '_bgColor' => $this->shade( $color ), '_typography' => [ 'color' => [ 'hex' => in_array( $color, [ 'primary', 'light', 'warning' ], true ) ? '#212121' : '#ffffff' ] ] ];
		$own   = BricksStyles::renamed( $theme, [ "{$color}Typography" => '_typography', "{$color}Background" => '_bgColor', "{$color}BackgroundColor" => '_bgColor', "{$color}Border" => '_border', "{$color}BoxShadow" => '_boxShadow' ] );
		$own['_typography'] = self::merge( $out['_typography'], $own['_typography'] ?? null );
		return $own + $out;
	}

	/** @return array<mixed> One of the colors of the theme style. */
	public function shade( string $color ): array {
		$own = $this->theme['colors'][ 'color' . ucfirst( $color ) ] ?? null;
		return is_array( $own ) && $own ? $own : [ 'hex' => self::COLORS[ $color ] ?? '#212121' ];
	}

	/**
	 * @param array<mixed> $base
	 * @return array<mixed>
	 */
	private static function merge( array $base, mixed $over ): array {
		return ( is_array( $over ) ? array_filter( $over, fn( $value ) => '' !== $value && null !== $value && [] !== $value ) : [] ) + $base;
	}

	/**
	 * @param array<string, mixed>  $start What applies without a theme style.
	 * @param string                $rich  Where the same is needed inside texts.
	 * @param array<mixed>          $theme One section of the theme style.
	 * @param array<string, string> $keys  Which of its settings are meant.
	 */
	private function basic( string $class, array $start, string $rich, array $theme, array $keys ): void {
		$rules = $this->read( $start );
		foreach ( $keys as $from => $to ) {
			foreach ( $this->read( BricksStyles::renamed( $theme, [ $from => $to ] ) ) as $breakpoint => $states ) {
				foreach ( $states as $state => $set ) {
					$rules[ $breakpoint ][ $state ] = $set + ( $rules[ $breakpoint ][ $state ] ?? [] );
				}
			}
		}
		$this->put( $class, $rules, true );
		if ( str_starts_with( $rich, '.' ) ) {
			$this->css .= self::plain( $rules, $rich );
		}
	}

	/** @return Rules The look of a button in the theme style, for one that cannot have a class. */
	public function button_look(): array {
		$rules = [];
		foreach ( array_column( $this->made, 'styles', 'name' )['b-button'] ?? [] as $key => $set ) {
			[ $breakpoint, $state ] = explode( ':', "$key:" );
			$rules[ $breakpoint ][ $state ] = array_diff_key( $set, [ 'display' => 1, 'align-self' => 1 ] );
		}
		return $rules;
	}

	/** @param Rules $rules */
	private function put( string $class, array $rules, bool $basic = false ): void {
		$styles = [];
		$rest   = [];
		foreach ( $rules as $breakpoint => $states ) {
			foreach ( $states as $state => $set ) {
				foreach ( $set as $property => $value ) {
					if ( in_array( $state, [ '', 'hover' ], true ) && $this->elements->valid_style( $property, $value ) ) {
						$styles[ $breakpoint . ( $state ? ":$state" : '' ) ][ $property ] = $value;
					} else {
						$rest[ $breakpoint ][ $state ][ $property ] = $value;
					}
				}
			}
		}
		$this->made[] = [ 'name' => $class, 'styles' => $styles ];
		$this->css   .= self::plain( $rest, ( $basic ? '' : ':root ' ) . ".$class" );
	}

	/** @param Rules $rules */
	public static function plain( array $rules, string $selector ): string {
		$css = '';
		foreach ( [ 'base' => '%s', 'md' => '@media (max-width:1024px){%s}', 'sm' => '@media (max-width:767px){%s}' ] as $breakpoint => $wrap ) {
			$block = '';
			foreach ( $rules[ $breakpoint ] ?? [] as $state => $set ) {
				$set = array_filter( $set, fn( $value ) => ! preg_match( '/[{}<>;]/', $value ) );
				if ( $set ) {
					$block .= $selector . ( '' === $state || str_starts_with( $state, ':' ) ? $state : ":$state" ) . '{' . implode( ';', array_map( fn( $name, $value ) => "$name:$value", array_keys( $set ), $set ) ) . '}';
				}
			}
			$css .= '' !== $block ? sprintf( $wrap, $block ) . "\n" : '';
		}
		return $css;
	}

	/**
	 * @param list<array<mixed>> $list
	 * @param list<string>       $taken
	 */
	private function read_classes( array $list, array $taken ): void {
		$taken = array_fill_keys( [ ...$taken, ...array_column( $this->made, 'name' ) ], true );
		foreach ( $list as $class ) {
			if ( ! is_string( $class['id'] ?? null ) || ! is_string( $class['name'] ?? null ) || '' === $class['name'] ) {
				continue;
			}
			$name = preg_match( '/^-?[_a-zA-Z][_a-zA-Z0-9-]{0,99}$/D', $class['name'] ) ? $class['name'] : 'b-' . self::slug( $class['name'] );
			$name = isset( $taken[ $name ] ) ? substr( "b-$name", 0, 92 ) : $name;
			$name = isset( $taken[ $name ] ) ? $name . '-' . substr( md5( $class['id'] ), 0, 6 ) : $name;
			$taken[ $name ]                = true;
			$this->classes[ $class['id'] ] = $name;
			$settings = is_array( $class['settings'] ?? null ) ? $class['settings'] : [];
			$this->put( $name, $this->read( $settings ) );
			$this->css .= $this->own_css( $settings, $name ) . $this->selectors( $class['selectors'] ?? null, ".$name" );
		}
	}

	/**
	 * CSS somebody wrote for an element or a class.
	 *
	 * @param array<mixed> $settings
	 */
	public function own_css( array $settings, string $class ): string {
		$css = '';
		foreach ( $settings as $key => $value ) {
			if ( preg_match( '/^_cssCustom(?::(\w+))?$/D', (string) $key, $m ) && is_string( $value ) && '' !== trim( $value ) ) {
				$code = trim( $this->value( str_replace( [ '%root%', '</' ], [ ".$class", '' ], $value ) ) );
				$size = $this->breakpoints[ $m[1] ?? 'desktop' ] ?? 'base';
				$css .= ( [ 'md' => '@media (max-width:1024px){', 'sm' => '@media (max-width:767px){' ][ $size ] ?? '' ) . $code . ( in_array( $size, [ 'md', 'sm' ], true ) ? '}' : '' ) . "\n";
			}
		}
		return $css;
	}

	/** Settings for something inside an element, such as "&:hover .icon". */
	public function selectors( mixed $list, string $root ): string {
		$css = '';
		foreach ( Settings::items( [ 'l' => $list ], 'l' ) as $item ) {
			$selector = is_string( $item['selector'] ?? null ) ? trim( $item['selector'] ) : '';
			if ( '' !== $selector && ! preg_match( '/[{}<;]/', $selector ) && is_array( $item['settings'] ?? null ) ) {
				$css .= self::plain( $this->read( $item['settings'] ), str_contains( $selector, '&' ) ? str_replace( '&', $root, $selector ) : $root . ( ':' === $selector[0] ? '' : ' ' ) . $selector );
			}
		}
		return $css;
	}

	/* ---------- single values ---------- */

	/**
	 * @param array<mixed> $settings
	 * @return Rules
	 */
	public function read( array $settings ): array {
		return ( new BricksStyles( $this ) )->read( $settings );
	}

	private function rem( string $value ): string {
		return (string) preg_replace_callback( '/(?<![\w.#-])(-?\d*\.?\d+)rem\b/', fn( $m ) => ( 0.0 === (float) $m[1] ? '0' : Settings::number( (float) $m[1] * $this->rem ) ) . 'rem', $value );
	}

	/** A value or a piece of CSS with the names and units of this builder. */
	public function value( string $css ): string {
		$css = (string) preg_replace_callback( '/var\(\s*--([\w-]+)\s*(?=[,)])/', fn( $m ) => isset( $this->names[ $m[1] ] ) ? substr( $this->names[ $m[1] ], 0, -1 ) : $m[0], $css );
		// What a known variable would fall back to is not needed any more.
		$css = (string) preg_replace( '/(var\(--gwb-[a-z0-9-]+),[^()]*\)/', '$1)', $css );
		return $this->rem( $css );
	}

	/** Like Settings::hex(), but knows hsl, too. */
	public static function hex( mixed $value ): ?string {
		if ( is_string( $value ) && preg_match( '/^hsla?\(\s*([\d.]+)(?:deg)?[\s,]+([\d.]+)%[\s,]+([\d.]+)%(?:[\s,\/]+([\d.]+)(%?))?\s*\)$/i', trim( $value ), $m ) ) {
			[ $h, $s, $l ] = [ fmod( (float) $m[1], 360 ), min( 100, (float) $m[2] ) / 100, min( 100, (float) $m[3] ) / 100 ];
			$part  = function ( int $n ) use ( $h, $s, $l ): int {
				$k = fmod( $n + $h / 30, 12 );
				return (int) round( 255 * ( $l - $s * min( $l, 1 - $l ) * max( -1, min( $k - 3, 9 - $k, 1 ) ) ) );
			};
			$alpha = isset( $m[4] ) ? (float) $m[4] / ( '%' === ( $m[5] ?? '' ) ? 100 : 1 ) : 1.0;
			return Settings::hex( sprintf( 'rgba(%d,%d,%d,%s)', $part( 0 ), $part( 8 ), $part( 4 ), Settings::number( $alpha ) ) );
		}
		return Settings::hex( $value );
	}

	/** A color as Bricks Builder stores it. What this builder has no form for is returned as CSS. */
	public function color( mixed $color ): ?string {
		$color = is_string( $color ) ? [ 'raw' => $color ] : $color;
		if ( ! is_array( $color ) ) {
			return null;
		}
		$known = is_string( $color['id'] ?? null ) ? $this->colors[ $color['id'] ] ?? null : null;
		if ( $known ) {
			return "var(--gwb-color-{$known['id']})";
		}
		$raw = is_string( $color['raw'] ?? null ) ? trim( $color['raw'] ) : '';
		if ( '' !== $raw ) {
			return self::hex( $raw ) ?? strtolower( $this->value( $raw ) );
		}
		foreach ( [ 'rgb', 'hsl', 'hex' ] as $form ) {
			$value = self::hex( $color[ $form ] ?? null );
			if ( null !== $value ) {
				return $value;
			}
		}
		return null;
	}

	/* ---------- the design ---------- */

	/** @return list<string> */
	public function class_names(): array {
		return array_column( $this->made, 'name' );
	}

	/**
	 * Names of fonts in these classes.
	 *
	 * @param list<string> $classes
	 */
	public function styles_of( array $classes ): string {
		return (string) json_encode( array_column( array_filter( $this->made, fn( $class ) => in_array( $class['name'], $classes, true ) ), 'styles' ) );
	}

	/**
	 * Adds everything to a design. What an earlier import added is replaced, everything else stays.
	 *
	 * @param array<string, mixed> $design
	 * @param bool                 $fresh  Whether nobody has changed the design yet. Then its basics are filled too.
	 * @param list<string>         $before Classes an earlier import added.
	 * @return array<string, mixed>
	 */
	public function design( array $design, bool $fresh, array $before = [] ): array {
		$own = fn( string $key ) => array_values( array_filter( $design[ $key ] ?? [], fn( $item ) => ! str_starts_with( $item['id'] ?? '', 'b-' ) ) );
		$out = [
			'colors'  => [ ...$own( 'colors' ), ...array_values( array_column( $this->colors, null, 'id' ) ) ],
			'sizes'   => [ ...$own( 'sizes' ), ...$this->sizes ],
			'classes' => [ ...array_values( array_filter( $design['classes'] ?? [], fn( $class ) => ! in_array( $class['name'] ?? '', $before, true ) ) ), ...$this->made ],
		] + $design;
		if ( $fresh ) {
			$body   = array_column( $this->made, 'styles', 'name' )['b-body']['base'] ?? [];
			$head   = $this->read( BricksStyles::renamed( $this->theme['typography'] ?? [], [ 'typographyHeadings' => '_typography' ] ) )['base'][''] ?? [];
			$page   = $this->theme['general']['siteBackground'] ?? null;
			$basics = array_filter( [
				'text'       => $body['color'] ?? null,
				'background' => $this->color( is_array( $page ) ? $page['color'] ?? null : null ),
				'link'       => isset( $this->theme['colors']['colorPrimary'] ) ? $this->color( $this->theme['colors']['colorPrimary'] ) : null,
				'body'       => $body['font-family'] ?? null,
				'heading'    => $head['font-family'] ?? $body['font-family'] ?? null,
			] );
			foreach ( [ 'colors' => 'color', 'fonts' => 'font-family' ] as $group => $property ) {
				foreach ( $out[ $group ] ?? [] as $i => $token ) {
					$value = $basics[ $token['id'] ] ?? '';
					if ( '' !== $value && $this->elements->valid_style( $property, $value ) ) {
						$out[ $group ][ $i ]['value'] = $value;
					}
				}
			}
		}
		$root       = array_map( fn( $name, $value ) => "$name:$value", array_keys( $this->variables ), $this->variables );
		$rules      = ( $root ? ':root{' . implode( ';', $root ) . "}\n" : '' ) . $this->css;
		$css        = (string) preg_replace( '~/\* Bricks Builder \*/.*?/\* End of Bricks Builder \*/\n?~s', '', $design['css'] ?? '' );
		$out['css'] = $css . ( '' === $rules ? '' : ( '' === $css || str_ends_with( $css, "\n" ) ? '' : "\n" ) . "/* Bricks Builder */\n$rules/* End of Bricks Builder */\n" );
		return $out;
	}
}
