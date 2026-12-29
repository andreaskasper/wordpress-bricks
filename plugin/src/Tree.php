<?php

namespace Goo1\Builder;

/**
 * Changes single elements of a page, for programs that do not send the whole page back.
 *
 * @phpstan-type Node array<string, mixed>
 */
final class Tree {

	/** @var array<string, bool> */
	private array $ids = [];

	/** @var list<string> Elements that were set or added. */
	public array $touched = [];

	/** @param list<Node> $root */
	public function __construct( public array $root, private Elements $elements ) {
		self::walk( $root, function ( array $node ): void {
			$this->ids[ '#' . $node['id'] ] = true;
		} );
	}

	/**
	 * @param array<mixed> $change {op: set|insert|move|copy|remove, ...}
	 * @throws \DomainException When the change does not fit the page.
	 */
	public function apply( array $change ): void {
		$op = $change['op'] ?? '';
		if ( 'insert' === $op ) {
			$nodes = $change['nodes'] ?? [ $change['node'] ?? null ];
			$this->put( $this->fresh( is_array( $nodes ) ? $nodes : [ null ] ), $change );
			return;
		}
		$id   = is_string( $change['id'] ?? null ) ? $change['id'] : '';
		$node = self::find( $this->root, $id ) ?? throw new \DomainException( "There is no element \"$id\" on this page." );
		switch ( $op ) {
			case 'set':
				$node = $this->set( $node, $change );
				self::edit( $this->root, $id, fn() => [ $node ] );
				$this->touched[] = $id;
				break;
			case 'remove':
				self::edit( $this->root, $id, fn() => [] );
				break;
			case 'move':
				foreach ( [ 'parent', 'before', 'after' ] as $key ) {
					if ( is_string( $change[ $key ] ?? null ) && self::find( [ $node ], $change[ $key ] ) ) {
						throw new \DomainException( "Element \"$id\" cannot be moved into or next to itself." );
					}
				}
				self::edit( $this->root, $id, fn() => [] );
				$this->put( [ $node ], $change );
				break;
			case 'copy':
				$copy = $this->fresh( [ self::without_ids( $node ) ] );
				$this->put( $copy, array_intersect_key( $change, [ 'parent' => 1, 'before' => 1, 'after' => 1, 'index' => 1 ] ) ?: [ 'after' => $id ] );
				break;
			default:
				throw new \DomainException( 'Unknown "op". Use set, insert, move, copy or remove.' );
		}
	}

	/**
	 * @param array<int, Node> $nodes
	 * @return Node|null
	 */
	public static function find( array $nodes, string $id ): ?array {
		foreach ( $nodes as $node ) {
			$found = $node['id'] === $id ? $node : self::find( $node['children'] ?? [], $id );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * The page in short: what is where, without styles.
	 *
	 * @param array<int, Node> $nodes
	 * @return list<array<string, mixed>>
	 */
	public static function outline( array $nodes ): array {
		return array_map( function ( array $node ): array {
			$text = '';
			foreach ( [ 'text', 'title', 'label', 'html', 'ref', 'image', 'link' ] as $name ) {
				$value = $node['props'][ $name ] ?? '';
				$value = is_array( $value ) ? $value['url'] ?? '' : $value;
				$value = is_string( $value ) ? trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( $value ) ) ) : '';
				if ( '' !== $value ) {
					$text = mb_strlen( $value ) > 100 ? mb_substr( $value, 0, 99 ) . '…' : $value;
					break;
				}
			}
			return array_filter( [
				'id'       => $node['id'],
				'type'     => $node['type'],
				'name'     => $node['name'] ?? '',
				'anchor'   => $node['anchor'] ?? '',
				'classes'  => $node['classes'] ?? [],
				'text'     => $text,
				'children' => self::outline( $node['children'] ?? [] ),
			] );
		}, array_values( $nodes ) );
	}

	/**
	 * Compares what was asked for with what is stored. Values that are not allowed are left out
	 * when saving, and whoever sent them has to know.
	 *
	 * @param list<Node> $stored
	 * @return list<string>
	 */
	public function ignored( array $stored ): array {
		$out = [];
		foreach ( array_unique( $this->touched ) as $id ) {
			$want = self::find( $this->root, $id );
			$got  = self::find( $stored, $id );
			if ( ! $want || ! $got ) {
				continue;
			}
			foreach ( self::missing( $want['props'], $got['props'] ) as $path ) {
				$out[] = "$id: props.$path";
			}
			foreach ( $want['styles'] as $set => $styles ) {
				foreach ( $styles as $property => $value ) {
					if ( ( $got['styles'][ $set ][ $property ] ?? null ) !== $value ) {
						$out[] = "$id: styles.$set.$property";
					}
				}
			}
			foreach ( [ 'anchor', 'classes' ] as $key ) {
				if ( ! empty( $want[ $key ] ) && $want[ $key ] !== ( $got[ $key ] ?? null ) ) {
					$out[] = "$id: $key";
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<mixed> $want
	 * @param array<mixed> $got
	 * @return list<string>
	 */
	private static function missing( array $want, array $got ): array {
		$out = [];
		foreach ( $want as $name => $value ) {
			if ( is_array( $value ) && is_array( $got[ $name ] ?? null ) ) {
				foreach ( self::missing( $value, $got[ $name ] ) as $path ) {
					$out[] = "$name.$path";
				}
			} elseif ( ! isset( $got[ $name ] ) && [] !== $value ) {
				$out[] = (string) $name;
			} elseif ( [] !== $value && $got[ $name ] !== $value ) {
				$out[] = "$name (stored differently)";
			}
		}
		return $out;
	}

	/**
	 * @param Node         $node
	 * @param array<mixed> $change
	 * @return Node
	 */
	private function set( array $node, array $change ): array {
		foreach ( self::map( $change, 'props' ) as $name => $value ) {
			if ( null === $value ) {
				unset( $node['props'][ $name ] );
			} else {
				$node['props'][ $name ] = self::strings( $value );
			}
		}
		foreach ( self::map( $change, 'styles' ) as $set => $styles ) {
			$old = $node['styles'][ $set ] ?? [];
			foreach ( is_array( $styles ) ? $styles : [] as $property => $value ) {
				$old[ $property ] = self::strings( $value );
			}
			$node['styles'][ $set ] = null === $styles ? [] : array_filter( $old, fn( $value ) => null !== $value );
		}
		foreach ( [ 'name', 'anchor', 'classes' ] as $key ) {
			if ( array_key_exists( $key, $change ) ) {
				$node[ $key ] = $change[ $key ];
			}
		}
		return array_filter( $node, fn( $value ) => null !== $value );
	}

	/**
	 * New elements get an id, and what the editor would give them.
	 *
	 * @param array<mixed> $nodes
	 * @return list<Node>
	 */
	private function fresh( array $nodes ): array {
		$out = [];
		foreach ( $nodes as $node ) {
			$type = is_array( $node ) && is_string( $node['type'] ?? null ) ? $node['type'] : '';
			$def  = $this->elements->find( $type ) ?? throw new \DomainException( "There is no element type \"$type\"." );
			$id   = $node['id'] ?? null;
			if ( null !== $id && ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9]{6}$/D', $id ) || isset( $this->ids[ "#$id" ] ) ) ) {
				throw new \DomainException( 'The id of a new element must be new and have six characters from a to z and 0 to 9. Leave it out to get one.' );
			}
			if ( null === $id ) {
				do {
					$id = bin2hex( random_bytes( 3 ) );
				} while ( isset( $this->ids[ "#$id" ] ) );
			}
			$this->ids[ "#$id" ] = true;
			$this->touched[]     = $id;
			$new = $this->set( [ 'id' => $id, 'type' => $type, 'props' => [], 'styles' => [] ], $node + [ 'styles' => $def['start'] ] + ( '' === $def['anchor'] ? [] : [ 'anchor' => "{$def['anchor']}-$id" ] ) );
			if ( self::holds( $def['view'] ) ) {
				$children        = $node['children'] ?? $def['fill'] ?? [];
				$new['children'] = $this->fresh( is_array( $children ) ? $children : [] );
			} elseif ( ! empty( $node['children'] ) ) {
				throw new \DomainException( "The element \"$type\" cannot hold other elements." );
			}
			$out[] = $new;
		}
		return $out;
	}

	/**
	 * @param list<Node>   $nodes
	 * @param array<mixed> $place {parent, before, after, index}
	 */
	private function put( array $nodes, array $place ): void {
		foreach ( [ 'before', 'after' ] as $side ) {
			$id = $place[ $side ] ?? '';
			if ( is_string( $id ) && '' !== $id ) {
				if ( ! self::edit( $this->root, $id, fn( array $node ) => 'before' === $side ? [ ...$nodes, $node ] : [ $node, ...$nodes ] ) ) {
					throw new \DomainException( "There is no element \"$id\" on this page." );
				}
				return;
			}
		}
		$parent = is_string( $place['parent'] ?? null ) ? $place['parent'] : '';
		$index  = is_numeric( $place['index'] ?? null ) ? max( 0, (int) $place['index'] ) : PHP_INT_MAX;
		if ( '' === $parent ) {
			array_splice( $this->root, min( $index, count( $this->root ) ), 0, $nodes );
			return;
		}
		$node = self::find( $this->root, $parent ) ?? throw new \DomainException( "There is no element \"$parent\" on this page." );
		$def  = $this->elements->find( $node['type'] );
		if ( ! $def || ! self::holds( $def['view'] ) ) {
			throw new \DomainException( "The element \"$parent\" ({$node['type']}) cannot hold other elements." );
		}
		self::edit( $this->root, $parent, function ( array $node ) use ( $nodes, $index ): array {
			$children = $node['children'] ?? [];
			array_splice( $children, min( $index, count( $children ) ), 0, $nodes );
			return [ [ 'children' => $children ] + $node ];
		} );
	}

	/**
	 * Replaces one element by any number of others.
	 *
	 * @param list<Node>                 $nodes
	 * @param \Closure(Node): list<Node> $change
	 */
	private static function edit( array &$nodes, string $id, \Closure $change ): bool {
		foreach ( $nodes as $i => $node ) {
			if ( $node['id'] === $id ) {
				array_splice( $nodes, $i, 1, $change( $node ) );
				return true;
			}
			if ( isset( $node['children'] ) && self::edit( $nodes[ $i ]['children'], $id, $change ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param list<Node>           $nodes
	 * @param \Closure(Node): void $visit
	 */
	private static function walk( array $nodes, \Closure $visit ): void {
		foreach ( $nodes as $node ) {
			$visit( $node );
			self::walk( $node['children'] ?? [], $visit );
		}
	}

	/**
	 * @param Node $node
	 * @return Node
	 */
	private static function without_ids( array $node ): array {
		// Two elements with the same address on one page would be wrong.
		unset( $node['id'], $node['anchor'] );
		if ( isset( $node['children'] ) ) {
			$node['children'] = array_map( self::without_ids( ... ), $node['children'] );
		}
		return $node;
	}

	/**
	 * Whether an element has a place for others.
	 *
	 * @param array<mixed> $views
	 */
	public static function holds( array $views ): bool {
		foreach ( $views as $view ) {
			if ( is_array( $view ) && ( ! empty( $view['children'] ) || self::holds( $view['body'] ?? [] ) || self::holds( $view['else'] ?? [] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<mixed> $given
	 * @return array<mixed>
	 */
	private static function map( array $given, string $key ): array {
		$map = $given[ $key ] ?? [];
		return is_array( $map ) ? $map : throw new \DomainException( "\"$key\" must be an object." );
	}

	/** The format knows only strings. Numbers and yes or no are close enough to be taken. */
	private static function strings( mixed $value ): mixed {
		return is_array( $value ) ? array_map( self::strings( ... ), $value ) : ( is_bool( $value ) ? ( $value ? '1' : '' ) : ( is_int( $value ) || is_float( $value ) ? (string) $value : $value ) );
	}
}
