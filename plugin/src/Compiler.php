<?php

namespace Goo1\Builder;

/**
 * Turns a cleaned element tree into HTML and CSS.
 *
 * Twin of editor/src/compiler.ts. Both must return the same bytes; tests/golden compares them.
 *
 * @phpstan-import-type Definition from Elements
 */
final class Compiler {

	/** How an element comes in: where it starts from. It ends the way it is. */
	private const ENTRANCES = [
		'gwb-fade-in'    => '',
		'gwb-from-below' => ';translate:0 32px',
		'gwb-from-above' => ';translate:0 -32px',
		'gwb-from-left'  => ';translate:-32px 0',
		'gwb-from-right' => ';translate:32px 0',
		'gwb-zoom-in'    => ';scale:.9',
	];

	public function __construct( private Elements $elements ) {}

	/** @param array<int, array<string, mixed>> $nodes */
	public function html( array $nodes ): string {
		$html = '';
		foreach ( $nodes as $node ) {
			if ( 'part' === $node['type'] ) {
				// Printed on every request, so a change of the section shows on all pages.
				$ref   = (int) ( $node['props']['ref'] ?? 0 );
				$html .= $ref > 0 ? "<!-- wp:gwb/part {\"id\":$ref} /-->" : '';
				continue;
			}
			$def = $this->elements->find( $node['type'] );
			// The plugin of an unknown element may be switched off. Its content still counts.
			$html .= $def ? $this->view( $def['view'], $def['props'], $node['props'], $node, $def, true ) : $this->html( $node['children'] ?? [] );
		}
		return $html;
	}

	/** @param array<int, array<string, mixed>> $nodes */
	public function css( array $nodes ): string {
		$rules = array_fill_keys( array_keys( Elements::BREAKPOINTS ), '' );
		$types = [];
		$this->collect( $nodes, $rules, $types );
		$css = '';
		foreach ( $types as $type => $def ) {
			foreach ( $def['base'] as $part => $declarations ) {
				$list = [];
				foreach ( $declarations as $property => $value ) {
					$list[] = "$property:$value";
				}
				$css .= self::selector( self::type_class( $type ), $part, '', $def ) . '{' . implode( ';', $list ) . '}';
			}
			$css .= $def['css'];
		}
		foreach ( Elements::BREAKPOINTS as $breakpoint => $media ) {
			if ( '' !== $rules[ $breakpoint ] ) {
				$css .= $media ? "@media $media{" . $rules[ $breakpoint ] . '}' : $rules[ $breakpoint ];
			}
		}
		$frames = '';
		foreach ( self::ENTRANCES as $name => $from ) {
			if ( str_contains( $css, "animation-name:$name;" ) ) {
				$frames .= "@keyframes $name{from{opacity:0$from}}";
			}
		}
		// Without the keyframes nothing moves and everything is visible, for example in print.
		return $css . ( '' !== $frames ? "@media screen and (prefers-reduced-motion:no-preference){body{overflow-x:clip}$frames}" : '' );
	}

	/**
	 * Styles of the website's own classes. They win against the basics of an element
	 * and lose against its own styles, which come later with the same weight.
	 *
	 * @param list<array{name: string, styles: array<string, array<string, string>>}> $classes
	 */
	public function classes_css( array $classes ): string {
		$css = '';
		foreach ( Elements::BREAKPOINTS as $breakpoint => $media ) {
			$rules = '';
			foreach ( $classes as $class ) {
				foreach ( Elements::STATES as $state ) {
					$set = $class['styles'][ self::style_key( '', $breakpoint, $state ) ] ?? [];
					if ( $set ) {
						$rules .= ':root ' . self::selector( $class['name'], '', $state ) . '{' . self::declarations( $this->elements->properties(), $set ) . '}';
					}
				}
			}
			$css .= '' !== $rules && $media ? "@media $media{" . $rules . '}' : $rules;
		}
		return $css;
	}

	/**
	 * Numbers of the sections used.
	 *
	 * @param array<int, array<string, mixed>> $nodes
	 * @return list<int>
	 */
	public static function parts( array $nodes ): array {
		$out = [];
		foreach ( $nodes as $node ) {
			$ref = 'part' === $node['type'] ? (int) ( $node['props']['ref'] ?? 0 ) : 0;
			$out = [ ...$out, ...( $ref > 0 ? [ $ref ] : [] ), ...self::parts( $node['children'] ?? [] ) ];
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Handles of the scripts the used elements need.
	 *
	 * @param array<int, array<string, mixed>> $nodes
	 * @return list<string>
	 */
	public function scripts( array $nodes ): array {
		$rules = array_fill_keys( array_keys( Elements::BREAKPOINTS ), '' );
		$types = [];
		$this->collect( $nodes, $rules, $types );
		$scripts = array_column( $types, 'script' );
		if ( str_contains( implode( '', $rules ), 'animation-name:gwb-' ) ) {
			$scripts[] = 'gwb-entrance';
		}
		return array_values( array_unique( array_filter( $scripts ) ) );
	}

	/**
	 * @param array<int, array<string, mixed>> $views
	 * @param array<string, mixed>             $props
	 * @param array<string, mixed>             $values
	 * @param array<string, mixed>             $node
	 * @param Definition                       $def
	 */
	private function view( array $views, array $props, array $values, array $node, array $def, bool $outer = false ): string {
		$html = '';
		foreach ( $views as $view ) {
			$test = isset( $view['if'] ) ? self::value( $props, $values, $view['if'] ) : '1';
			if ( isset( $view['is'] ) ? ! in_array( $test, $view['is'], true ) : '' === $test ) {
				$html .= $this->view( $view['else'] ?? [], $props, $values, $node, $def, $outer );
			} elseif ( isset( $view['tag'] ) ) {
				$tag     = is_array( $view['tag'] ) ? self::value( $props, $values, $view['tag']['prop'] ) : $view['tag'];
				$classes = $outer ? $this->classes( $node, $def ) : ( isset( $view['part'] ) ? "gp-{$view['part']}" : '' );
				$html   .= "<$tag" . ( '' !== $classes ? " class=\"$classes\"" : '' );
				if ( $outer && isset( $node['anchor'] ) ) {
					$html .= " id=\"{$node['anchor']}\"";
				}
				foreach ( $view['attrs'] ?? [] as $name => $source ) {
					$value = is_array( $source ) ? ( isset( $source['own'] ) ? $node['id'] : self::value( $props, $values, $source['prop'] ) ) : $source;
					if ( is_array( $source ) && isset( $source['map'] ) ) {
						$value = $source['map'][ $value ] ?? '';
					}
					if ( '' !== $value && is_array( $source ) ) {
						$value = ( $source['before'] ?? '' ) . $value . ( $source['after'] ?? '' );
					}
					if ( '' !== $value || ! empty( $source['keep'] ) ) {
						$html .= " $name=\"" . self::escape( $value ) . '"';
					}
				}
				$html .= '>';
				if ( ! in_array( $tag, Elements::VOID, true ) ) {
					$html .= $this->view( $view['body'] ?? [], $props, $values, $node, $def ) . "</$tag>";
				}
			} elseif ( isset( $view['each'] ) ) {
				foreach ( $values[ $view['each'] ] ?? $props[ $view['each'] ]['default'] ?? [] as $item ) {
					$html .= $this->view( $view['body'], $props[ $view['each'] ]['props'], $item, $node, $def );
				}
			} elseif ( isset( $view['lines'] ) ) {
				foreach ( explode( "\n", self::value( $props, $values, $view['lines'] ) ) as $line ) {
					if ( '' !== $line ) {
						$html .= $this->view( $view['body'], Elements::LINE + $props, [ 'line' => $line ] + $values, $node, $def );
					}
				}
			} elseif ( isset( $view['block'] ) ) {
				$list = isset( $view['own'] ) ? [ "\"{$view['own']}\":\"{$node['id']}\"" ] : [];
				foreach ( $view['attrs'] ?? [] as $name ) {
					$value = self::value( $props, $values, $name );
					if ( '' !== $value ) {
						$list[] = "\"$name\":\"$value\"";
					}
				}
				$open  = "<!-- wp:{$view['block']} " . ( $list ? '{' . implode( ',', $list ) . '} ' : '' );
				$html .= isset( $view['body'] ) ? "$open-->" . $this->view( $view['body'], $props, $values, $node, $def ) . "<!-- /wp:{$view['block']} -->" : "$open/-->";
			} elseif ( isset( $view['prop'] ) ) {
				$value = self::value( $props, $values, $view['prop'] );
				$html .= in_array( $props[ $view['prop'] ]['kind'] ?? '', [ 'inline', 'rich', 'html' ], true ) ? $value : str_replace( [ '&', '<', '>' ], [ '&amp;', '&lt;', '&gt;' ], $value );
			} elseif ( isset( $view['children'] ) ) {
				$html .= $this->html( $node['children'] ?? [] );
			} else {
				$html .= $view['raw'];
			}
		}
		return $html;
	}

	/**
	 * @param array<int, array<string, mixed>> $nodes
	 * @param array<string, string>            $rules
	 * @param array<string, Definition>        $types
	 */
	private function collect( array $nodes, array &$rules, array &$types ): void {
		foreach ( $nodes as $node ) {
			$def = $this->elements->find( $node['type'] );
			if ( $def ) {
				$types[ $def['type'] ] = $def;
				foreach ( $rules as $breakpoint => $_ ) {
					foreach ( $def['styles'] as $part => $properties ) {
						foreach ( Elements::STATES as $state ) {
							$set = $node['styles'][ self::style_key( $part, $breakpoint, $state ) ] ?? [];
							if ( $set ) {
								$rules[ $breakpoint ] .= ":root " . self::selector( "g-{$node['id']}", $part, $state, $def ) . '{' . self::declarations( $properties, $set ) . '}';
							}
						}
					}
				}
			}
			$this->collect( $node['children'] ?? [], $rules, $types );
		}
	}

	/**
	 * @param list<string>          $properties
	 * @param array<string, string> $set
	 */
	private static function declarations( array $properties, array $set ): string {
		$list = [];
		foreach ( $properties as $property ) {
			if ( ! isset( $set[ $property ] ) ) {
				continue;
			}
			if ( preg_match( '/^(margin|padding)-(top|right|bottom|left)$/D', $property, $m ) ) {
				[ $top, $right, $bottom, $left ] = array_map( fn( $side ) => $set[ "$m[1]-$side" ] ?? null, [ 'top', 'right', 'bottom', 'left' ] );
				if ( isset( $top, $right, $bottom, $left ) ) {
					if ( 'top' === $m[2] ) {
						$short  = $left !== $right ? "$top $right $bottom $left" : ( $top !== $bottom ? "$top $right $bottom" : ( $top !== $right ? "$top $right" : $top ) );
						$list[] = "$m[1]:$short";
					}
					continue;
				}
			}
			$list[] = "$property:$set[$property]";
			if ( 'animation-name' === $property && 'none' !== $set[ $property ] ) {
				$list[] = 'animation-timing-function:ease-out;animation-fill-mode:backwards' . ( isset( $set['animation-duration'] ) ? '' : ';animation-duration:.6s' );
			}
		}
		return implode( ';', $list );
	}

	/**
	 * Every selector counts its class twice, so it also wins against themes without layers.
	 *
	 * @param Definition|null $def
	 */
	private static function selector( string $name, string $part, string $state, ?array $def = null ): string {
		// Parts printed by another plugin have names of their own.
		$own = isset( $def['select'][ $part ] ) ? " :is({$def['select'][ $part ]})" : " .gp-$part";
		return ".$name.$name" . ( '' !== $part ? $own : '' ) . ( '' !== $state ? ":$state" : '' );
	}

	public static function style_key( string $part, string $breakpoint, string $state ): string {
		return ( '' !== $part ? "$part/" : '' ) . $breakpoint . ( '' !== $state ? ":$state" : '' );
	}

	/**
	 * @param array<string, mixed> $node
	 * @param Definition           $def
	 */
	private function classes( array $node, array $def ): string {
		$list = $node['classes'] ?? [];
		if ( $def['base'] || '' !== $def['css'] ) {
			array_unshift( $list, self::type_class( $node['type'] ) );
		}
		if ( $node['styles'] ) {
			array_unshift( $list, "g-{$node['id']}" );
		}
		return implode( ' ', $list );
	}

	private static function type_class( string $type ): string {
		return 'gwb-' . str_replace( '/', '-', $type );
	}

	/**
	 * @param array<string, mixed> $props
	 * @param array<string, mixed> $values
	 */
	private static function value( array $props, array $values, string $path ): string {
		[ $name, $field ] = explode( '.', $path ) + [ 1 => null ];
		$value            = $values[ $name ] ?? $props[ $name ]['default'] ?? '';
		if ( null !== $field ) {
			$value = is_array( $value ) ? ( $value[ $field ] ?? '' ) : '';
		}
		return is_array( $value ) ? ( $value ? '1' : '' ) : $value;
	}

	private static function escape( string $value ): string {
		return str_replace( [ '&', '"', '<', '>' ], [ '&amp;', '&quot;', '&lt;', '&gt;' ], $value );
	}
}
