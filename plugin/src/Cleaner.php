<?php

namespace Goo1\Builder;

/**
 * Checks a tree from outside against the element descriptions. Whatever passes is safe to compile.
 */
final class Cleaner {

	private const MAX_DEPTH = 40;
	private const MAX_NODES = 5000;
	private const URL       = '~^(?:https?://|mailto:|tel:|sms:|(?![a-zA-Z][a-zA-Z0-9+.-]*:))[^\x00-\x20"<>\\\\\x7f]*$~D';

	/** The outline of an icon, drawn in a box of 16 by 16. */
	private const ICON   = '/^[MmZzLlHhVvCcSsQqTtAa0-9 ,.-]{1,8000}$/D';
	private const SRCSET = '~^(?:https?://|/)[^\x00-\x20"<>\\\\\x7f,]+ [0-9]{1,5}w(?:, (?:https?://|/)[^\x00-\x20"<>\\\\\x7f,]+ [0-9]{1,5}w){0,19}$~D';

	/** One or more email addresses. */
	private const MAIL = '/^(?:[^\s@<>",;]+@[^\s@<>",;]+\.[^\s@<>",;]+(?:, ?(?=\S)|$)){1,10}$/D';

	/** @var array<string, bool> */
	private array $ids = [];
	private int $count = 0;

	/** @param \Closure(string, string): string $filter Filters the HTML kinds: fn( $kind, $html ). */
	public function __construct( private Elements $elements, private \Closure $filter ) {}

	/**
	 * @param array<mixed> $nodes
	 * @return list<array<string, mixed>>
	 */
	public function clean( array $nodes ): array {
		$this->ids   = [];
		$this->count = 0;
		return $this->nodes( $nodes, 0 );
	}

	/**
	 * @param array<mixed> $nodes
	 * @return list<array<string, mixed>>
	 */
	private function nodes( array $nodes, int $depth ): array {
		$out = [];
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || ! is_string( $node['type'] ?? null ) || ! preg_match( '~^[a-z0-9]+(/[a-z0-9-]+)?$~D', $node['type'] ) ) {
				continue;
			}
			if ( $depth > self::MAX_DEPTH || ++$this->count > self::MAX_NODES ) {
				throw new \LengthException( 'The page has too many or too deeply nested elements.' );
			}
			$def   = $this->elements->find( $node['type'] );
			$props = is_array( $node['props'] ?? null ) ? $node['props'] : [];
			$style = is_array( $node['styles'] ?? null ) ? $node['styles'] : [];
			$clean = [
				'id'     => $this->id( $node['id'] ?? null ),
				'type'   => $node['type'],
				// An element whose plugin is switched off keeps its values, but they are never printed.
				'props'  => $def ? $this->props( $def['props'], $props ) : $this->unknown( $props ),
				'styles' => $def ? self::styles( $this->elements, $def['styles'], $style ) : $this->unknown( $style ),
			];
			if ( is_string( $node['name'] ?? null ) && '' !== $node['name'] ) {
				$clean['name'] = mb_substr( self::text( $node['name'] ), 0, 100 );
			}
			if ( is_string( $node['anchor'] ?? null ) && preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,99}$/D', $node['anchor'] ) ) {
				$clean['anchor'] = $node['anchor'];
			}
			$classes = array_filter( is_array( $node['classes'] ?? null ) ? $node['classes'] : [], fn( $name ) => is_string( $name ) && preg_match( '/^-?[_a-zA-Z][_a-zA-Z0-9-]{0,99}$/D', $name ) );
			if ( $classes ) {
				$clean['classes'] = array_values( array_unique( $classes ) );
			}
			if ( is_array( $node['children'] ?? null ) ) {
				$clean['children'] = $this->nodes( $node['children'], $depth + 1 );
			}
			$out[] = $clean;
		}
		return $out;
	}

	/** Keeps a valid id. Copies of an element would share one, so the second gets its own. */
	private function id( mixed $id ): string {
		$id = is_string( $id ) && preg_match( '/^[a-z0-9]{6}$/D', $id ) ? $id : bin2hex( random_bytes( 3 ) );
		while ( isset( $this->ids[ "#$id" ] ) ) {
			$id = bin2hex( random_bytes( 3 ) );
		}
		$this->ids[ "#$id" ] = true;
		return $id;
	}

	/**
	 * @param array<string, array<string, mixed>> $rules
	 * @param array<mixed>                        $values
	 * @return array<string, mixed>
	 */
	private function props( array $rules, array $values ): array {
		$out = [];
		foreach ( $rules as $name => $rule ) {
			$value = $values[ $name ] ?? null;
			if ( 'list' === $rule['kind'] ) {
				if ( is_array( $value ) ) {
					$out[ $name ] = array_values( array_map( fn( $item ) => $this->props( $rule['props'], $item ), array_filter( $value, 'is_array' ) ) );
					foreach ( $rule['props'] as $key => $field ) {
						$out[ $name ] = 'key' === $field['kind'] ? self::keys( $out[ $name ], $key ) : $out[ $name ];
					}
				}
			} elseif ( isset( Elements::OBJECTS[ $rule['kind'] ] ) ) {
				$fields = is_array( $value ) ? $this->props( Elements::OBJECTS[ $rule['kind'] ], $value ) : [];
				if ( $fields ) {
					$out[ $name ] = $fields;
				}
			} elseif ( is_string( $value ) ) {
				$value = match ( $rule['kind'] ) {
					'enum'   => in_array( $value, $rule['values'], true ) ? $value : null,
					'bool'   => '1' === $value ? '1' : '',
					'number' => preg_match( '/^-?[0-9]{1,9}(\.[0-9]{1,4})?$/D', $value ) ? $value : null,
					'url'    => preg_match( self::URL, $value ) ? $value : null,
					'icon'   => preg_match( self::ICON, $value ) ? $value : null,
					'srcset' => preg_match( self::SRCSET, $value ) ? $value : null,
					'ref'    => preg_match( '/^[a-zA-Z0-9_]{1,64}(?:-[a-zA-Z0-9_]+)*$/D', $value ) ? $value : null,
					'key'    => preg_match( '/^[a-z][a-z0-9]{0,15}$/D', $value ) ? $value : null,
					'mail'   => '' === $value || preg_match( self::MAIL, $value ) ? $value : null,
					'text', 'lines' => self::text( $value ),
					default  => self::without_blocks( ( $this->filter )( $rule['kind'], self::text( $value ) ) ),
				};
				if ( null !== $value ) {
					$out[ $name ] = $value;
				}
			}
		}
		return $out;
	}

	/**
	 * Every item of a list keeps its own key, so answers to a form still fit after the fields were sorted.
	 *
	 * @param list<array<string, mixed>> $items
	 * @return list<array<string, mixed>>
	 */
	private static function keys( array $items, string $name ): array {
		$used = array_column( $items, $name );
		$last = max( [ 0, ...array_map( fn( $key ) => preg_match( '/^f([0-9]{1,6})$/D', $key, $m ) ? (int) $m[1] : 0, $used ) ] );
		$seen = [];
		foreach ( $items as &$item ) {
			if ( ! isset( $item[ $name ] ) || isset( $seen[ $item[ $name ] ] ) ) {
				$item[ $name ] = 'f' . ++$last;
			}
			$seen[ $item[ $name ] ] = true;
		}
		return $items;
	}

	/**
	 * @param array<string, list<string>> $parts
	 * @param array<mixed>                $values
	 * @return array<string, array<string, string>>
	 */
	public static function styles( Elements $elements, array $parts, array $values ): array {
		$out = [];
		foreach ( $parts as $part => $properties ) {
			foreach ( Elements::BREAKPOINTS as $breakpoint => $_ ) {
				foreach ( Elements::STATES as $state ) {
					$key = Compiler::style_key( $part, $breakpoint, $state );
					foreach ( $properties as $property ) {
						$value = $values[ $key ][ $property ] ?? null;
						if ( is_string( $value ) && $elements->valid_style( $property, $value ) ) {
							$out[ $key ][ $property ] = $value;
						}
					}
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<mixed> $values
	 * @return array<mixed>
	 */
	private function unknown( array $values ): array {
		array_walk_recursive( $values, function ( &$value ) {
			$value = is_string( $value ) ? ( $this->filter )( 'rich', self::text( $value ) ) : $value;
		} );
		return $values;
	}

	/** Valid UTF-8 without control characters. */
	private static function text( string $value ): string {
		return (string) preg_replace( '/[\x00-\x08\x0b-\x1f\x7f]/', '', mb_scrub( $value, 'UTF-8' ) );
	}

	/** A block comment inside the content could end the block the page is stored in. */
	private static function without_blocks( string $html ): string {
		do {
			$html = (string) preg_replace( '~<!--\s*/?wp:.*?(-->|$)~s', '', $html, -1, $count );
		} while ( $count );
		return $html;
	}
}
