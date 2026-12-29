<?php

namespace Goo1\Builder;

/** Who gets the whole editor. Everyone else changes texts, links and images only. */
final class Access {

	public const ROLES = 'gwb_full_roles';

	public static function full(): bool {
		$roles = array_intersect( wp_get_current_user()->roles, (array) get_option( self::ROLES, [] ) );
		/** Whether the current user may change layout and design, not only texts and images. */
		return (bool) apply_filters( 'gwb_full_editor', $roles || current_user_can( 'edit_theme_options' ) );
	}

	/**
	 * Takes over only texts, links and images. Structure and design stay as stored,
	 * whatever the browser sent.
	 *
	 * @param array<int, array<string, mixed>> $stored
	 * @param array<int, array<string, mixed>> $given
	 * @return list<array<string, mixed>>
	 */
	public static function merge( array $stored, array $given, Elements $elements ): array {
		$props = [];
		$walk  = function ( array $nodes ) use ( &$walk, &$props ): void {
			foreach ( $nodes as $node ) {
				$props[ '#' . $node['id'] ] = [ $node['type'], $node['props'] ];
				$walk( $node['children'] ?? [] );
			}
		};
		$walk( $given );
		return self::apply( $stored, $props, $elements );
	}

	/**
	 * @param array<int, array<string, mixed>>             $nodes
	 * @param array<string, array{string, array<string, mixed>}> $given
	 * @return list<array<string, mixed>>
	 */
	private static function apply( array $nodes, array $given, Elements $elements ): array {
		foreach ( $nodes as &$node ) {
			[ $type, $props ] = $given[ '#' . $node['id'] ] ?? [ '', [] ];
			foreach ( $type === $node['type'] ? $elements->find( $type )['props'] ?? [] : [] as $name => $rule ) {
				if ( in_array( $rule['kind'], [ 'text', 'lines', 'inline', 'rich', 'link', 'url', 'image', 'icon', 'list' ], true ) ) {
					unset( $node['props'][ $name ] );
					if ( isset( $props[ $name ] ) ) {
						$node['props'][ $name ] = $props[ $name ];
					}
				}
			}
			if ( isset( $node['children'] ) ) {
				$node['children'] = self::apply( $node['children'], $given, $elements );
			}
		}
		return array_values( $nodes );
	}
}
