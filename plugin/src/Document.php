<?php

namespace Goo1\Builder;

/** The stored form of a page: {"v": 1, "root": [nodes]}. */
final class Document {

	/** Raise this with every change of the format and add a step to upgrade(). */
	public const VERSION = 1;

	/** @param array<int, array<string, mixed>> $root */
	public static function encode( array $root ): string {
		return json_encode( [ 'v' => self::VERSION, 'root' => self::for_json( $root ) ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 * @throws \UnexpectedValueException When the content is damaged or from a newer plugin version.
	 */
	public static function decode( string $json ): array {
		$data = json_decode( $json, true, 256 );
		if ( ! is_array( $data ) || ! is_int( $data['v'] ?? null ) || ! is_array( $data['root'] ?? null ) ) {
			throw new \UnexpectedValueException( 'The stored page is damaged.' );
		}
		if ( $data['v'] > self::VERSION ) {
			throw new \UnexpectedValueException( 'The page was saved with a newer version of the plugin.' );
		}
		return $data['root'];
	}

	/**
	 * Empty PHP arrays would become JSON lists, and the editor would lose every value it sets on them.
	 *
	 * @param array<int, array<string, mixed>> $nodes
	 * @return list<array<string, mixed>>
	 */
	public static function for_json( array $nodes ): array {
		return array_values( array_map( function ( array $node ): array {
			foreach ( $node['props'] as $name => $value ) {
				// Lists stay lists, their items and all other groups are objects.
				if ( is_array( $value ) ) {
					$node['props'][ $name ] = $value && array_is_list( $value ) ? array_map( fn( $item ) => is_array( $item ) ? self::item( $item ) : $item, $value ) : $value;
				}
			}
			$node['props']  = (object) $node['props'];
			$node['styles'] = (object) array_map( fn( $set ) => (object) $set, $node['styles'] );
			if ( isset( $node['children'] ) ) {
				$node['children'] = self::for_json( $node['children'] );
			}
			return $node;
		}, $nodes ) );
	}

	/** @param array<string, mixed> $item */
	private static function item( array $item ): object {
		return (object) array_map( fn( $value ) => is_array( $value ) ? (object) $value : $value, $item );
	}
}
