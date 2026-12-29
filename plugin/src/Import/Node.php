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
