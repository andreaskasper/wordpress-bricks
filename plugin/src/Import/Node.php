<?php

namespace Goo1\Builder\Import;

use Goo1\Builder\Compiler;

/** An element being put together. */
final class Node {

	/** @var array<string, mixed> */
	public array $props = [];

	/** @var array<string, array<string, string>> */
	public array $styles = [];

	/** @var list<string> */
	public array $classes = [];

	/** @var list<Node>|null */
	public ?array $children = null;

	public string $anchor = '';
	public string $name   = '';

	/** @param array<string, mixed> $props */
	public function __construct( public string $type, array $props = [] ) {
		$this->props = $props;
		if ( in_array( $type, [ 'container', 'grid', 'carousel', 'popup', 'posts' ], true ) ) {
			$this->children = [];
		}
	}

	public function css( string $property, ?string $value, string $breakpoint = 'base', string $part = '', string $state = '' ): self {
		if ( null !== $value && '' !== $value ) {
			$this->styles[ Compiler::style_key( $part, $breakpoint, $state ) ][ $property ] = $value;
		}
		return $this;
	}

	/** @param array<string, string> $set */
	public function base( array $set, string $part = '' ): self {
		foreach ( $set as $property => $value ) {
			$this->css( $property, $value, 'base', $part );
		}
		return $this;
	}

	/**
	 * Lets the element come in like an animation of the library Animate.css, which other builders use.
	 *
	 * @return bool False for animations that are no entrance.
	 */
	public function enter( string $animation, string $duration = '', string $delay = '', string $breakpoint = 'base' ): bool {
		if ( 'none' === $animation ) {
			$this->css( 'animation-name', 'none', $breakpoint );
			return true;
		}
		$name = match ( true ) {
			! preg_match( '/in/i', $animation )      => '',
			str_starts_with( $animation, 'zoom' )    => 'gwb-zoom-in',
			str_contains( $animation, 'Up' )         => 'gwb-from-below',
			str_contains( $animation, 'Down' )       => 'gwb-from-above',
			str_contains( $animation, 'Left' )       => 'gwb-from-left',
			str_contains( $animation, 'Right' )      => 'gwb-from-right',
			default                                  => 'gwb-fade-in',
		};
		if ( '' !== $name ) {
			$this->css( 'animation-name', $name, $breakpoint )->css( 'animation-duration', $duration, $breakpoint )->css( 'animation-delay', $delay, $breakpoint );
		}
		return '' !== $name;
	}

	public function get( string $property, string $breakpoint = 'base', string $part = '' ): string {
		return $this->styles[ Compiler::style_key( $part, $breakpoint, '' ) ][ $property ] ?? '';
	}

	public function add( Node ...$nodes ): self {
		$this->children = [ ...( $this->children ?? [] ), ...array_values( $nodes ) ];
		return $this;
	}

	/** @return array<string, mixed> */
	public function to_array(): array {
		return array_filter( [ 'classes' => $this->classes, 'anchor' => $this->anchor, 'name' => $this->name ] ) + [
			'type'   => $this->type,
			'props'  => $this->props,
			'styles' => $this->styles,
		] + ( null === $this->children ? [] : [ 'children' => array_map( fn( $node ) => $node->to_array(), $this->children ) ] );
	}
}
