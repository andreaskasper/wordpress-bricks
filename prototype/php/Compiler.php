<?php
namespace Goo1\Builder\Proto;

/** Turns the element tree into HTML and CSS. Twin of src/compiler.ts; both must match byte for byte. */
final class Compiler {
	public const BREAKPOINTS = [ 'base' => '', 'md' => '(max-width:1024px)', 'sm' => '(max-width:767px)' ];
	private const MAX_DEPTH = 30;

	/** @param array<string,array> $elements @param array<string,array> $styles */
	public function __construct( private array $elements, private array $styles, private string $strategy = 'double' ) {}

	public static function load( string $dir, string $strategy = 'double' ): self {
		$elements = [];
		foreach ( [ 'heading', 'container' ] as $name ) {
			$elements[ $name ] = json_decode( file_get_contents( "$dir/$name.json" ), true, 32, JSON_THROW_ON_ERROR );
		}
		return new self( $elements, json_decode( file_get_contents( "$dir/styles.json" ), true, 32, JSON_THROW_ON_ERROR ), $strategy );
	}

	/** Drops everything the element descriptions do not know. $inline filters rich text. */
	public function clean( array $nodes, callable $inline, int $depth = 0 ): array {
		$out = [];
		if ( $depth > self::MAX_DEPTH ) {
			return $out;
		}
		foreach ( $nodes as $node ) {
			$def = is_array( $node ) && is_string( $node['type'] ?? null ) ? ( $this->elements[ $node['type'] ] ?? null ) : null;
			if ( ! $def || ! is_string( $node['id'] ?? null ) || ! preg_match( '/^[a-z0-9]{6}$/D', $node['id'] ) ) {
				continue;
			}
			$clean = [ 'id' => $node['id'], 'type' => $def['type'], 'props' => [], 'styles' => [] ];
			foreach ( $def['props'] as $name => $rule ) {
				$value = $node['props'][ $name ] ?? null;
				if ( ! is_string( $value ) ) {
					continue;
				}
				if ( 'enum' === $rule['kind'] ) {
					if ( ! in_array( $value, $rule['values'], true ) ) {
						continue;
					}
				} elseif ( 'inline' === $rule['kind'] ) {
					$value = $inline( $value );
				}
				$clean['props'][ $name ] = $value;
			}
			foreach ( self::BREAKPOINTS as $bp => $_ ) {
				foreach ( $def['styles'] as $prop ) {
					$value = $node['styles'][ $bp ][ $prop ] ?? null;
					if ( is_string( $value ) && $this->valid( $prop, $value ) ) {
						$clean['styles'][ $bp ][ $prop ] = $value;
					}
				}
			}
			if ( 'children' === $def['view']['body'] ) {
				$clean['children'] = $this->clean( is_array( $node['children'] ?? null ) ? $node['children'] : [], $inline, $depth + 1 );
			}
			$out[] = $clean;
		}
		return $out;
	}

	/** Empty PHP arrays would become JSON lists, and the editor would lose every value it sets on them. */
	public static function for_json( array $nodes ): array {
		return array_map( function ( $node ) {
			$node['props']  = (object) $node['props'];
			$node['styles'] = (object) array_map( fn( $set ) => (object) $set, $node['styles'] );
			if ( isset( $node['children'] ) ) {
				$node['children'] = self::for_json( $node['children'] );
			}
			return $node;
		}, $nodes );
	}

	public function html( array $nodes ): string {
		$html = '';
		foreach ( $nodes as $node ) {
			$def   = $this->elements[ $node['type'] ];
			$tag   = $this->prop( $def, $node, $def['view']['tag']['prop'] );
			$attrs = $this->has_css( $node, $def ) ? ' class="g-' . $node['id'] . '"' : '';
			foreach ( $def['view']['attrs'] ?? [] as $name => $source ) {
				$value = $this->prop( $def, $node, $source['prop'] );
				if ( '' !== $value ) {
					$attrs .= " $name=\"" . self::escape( $value ) . '"';
				}
			}
			$body  = 'children' === $def['view']['body'] ? $this->html( $node['children'] ?? [] ) : $this->prop( $def, $node, $def['view']['body']['prop'] );
			$html .= "<$tag$attrs>$body</$tag>";
		}
		return $html;
	}

	public function css( array $nodes ): string {
		$rules = [ 'base' => '', 'md' => '', 'sm' => '' ];
		$this->collect( $nodes, $rules );
		$css = $rules['base'];
		foreach ( [ 'md', 'sm' ] as $bp ) {
			if ( '' !== $rules[ $bp ] ) {
				$css .= '@media ' . self::BREAKPOINTS[ $bp ] . '{' . $rules[ $bp ] . '}';
			}
		}
		return 'layer' === $this->strategy && '' !== $css ? "@layer gwb{{$css}}" : $css;
	}

	private function collect( array $nodes, array &$rules ): void {
		foreach ( $nodes as $node ) {
			$def = $this->elements[ $node['type'] ];
			foreach ( $rules as $bp => $_ ) {
				$decl = '';
				if ( 'base' === $bp ) {
					foreach ( $def['base'] ?? [] as $prop => $value ) {
						if ( ! isset( $node['styles']['base'][ $prop ] ) ) {
							$decl .= "$prop:$value;";
						}
					}
				}
				foreach ( $def['styles'] as $prop ) {
					if ( isset( $node['styles'][ $bp ][ $prop ] ) ) {
						$decl .= "$prop:{$node['styles'][ $bp ][ $prop ]};";
					}
				}
				if ( '' !== $decl ) {
					$rules[ $bp ] .= $this->selector( $node['id'] ) . '{' . substr( $decl, 0, -1 ) . '}';
				}
			}
			$this->collect( $node['children'] ?? [], $rules );
		}
	}

	private function selector( string $id ): string {
		return 'double' === $this->strategy ? ".g-$id.g-$id" : ".g-$id";
	}

	private function has_css( array $node, array $def ): bool {
		if ( ! empty( $def['base'] ) ) {
			return true;
		}
		foreach ( $node['styles'] as $set ) {
			if ( $set ) {
				return true;
			}
		}
		return false;
	}

	private function prop( array $def, array $node, string $name ): string {
		return $node['props'][ $name ] ?? $def['props'][ $name ]['default'];
	}

	private function valid( string $prop, string $value ): bool {
		$rule = $this->styles[ $prop ];
		return match ( $rule['kind'] ) {
			'enum'   => in_array( $value, $rule['values'], true ),
			'color'  => (bool) preg_match( '/^(#([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})|var\(--gwb-[a-z0-9-]+\))$/D', $value ),
			'number' => (bool) preg_match( '/^[0-9]{1,4}(\.[0-9]{1,4})?$/D', $value ),
			'length' => (bool) preg_match( '/^(0|auto|-?[0-9]{1,5}(\.[0-9]{1,4})?(px|rem|em|%|vw|vh|ch))$/D', $value ),
			default  => false,
		};
	}

	private static function escape( string $value ): string {
		return str_replace( [ '&', '"', '<', '>' ], [ '&amp;', '&quot;', '&lt;', '&gt;' ], $value );
	}
}
