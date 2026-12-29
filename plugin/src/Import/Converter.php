<?php

namespace Goo1\Builder\Import;

use Goo1\Builder\Elements;

/**
 * What the converters of all builders have in common. They know nothing about WordPress: whatever
 * must be looked up there comes from the functions in $site. What cannot be taken over is noted.
 *
 * @phpstan-type Site array{image: \Closure(int, string, string): array<string, string>, icon: \Closure(string, string): string, similar: \Closure(string): string, svg: \Closure(int, string): string, part: \Closure(int): int, menu: \Closure(string): string, link: \Closure(array<string, mixed>): string}
 * @phpstan-type Result array{root: list<array<string, mixed>>, notes: list<array{code: string, detail: string, count: int}>}
 */
abstract class Converter {

	/** @var array<string, int> What was lost or needs a look: "code|detail" and how often. */
	private array $notes = [];

	protected string $css = '';

	/** Label of the element being converted, for the notes. */
	protected string $label = '';

	/** @param Site $site */
	public function __construct( protected Elements $elements, protected array $site ) {}

	protected function reset(): void {
		$this->notes = [];
		$this->css   = '';
	}

	/**
	 * @param list<Node> $nodes
	 * @return Result
	 */
	protected function result( array $nodes ): array {
		if ( '' !== $this->css ) {
			$style       = new Node( 'html', [ 'html' => "<style>\n" . str_ireplace( '</style', '', $this->css ) . '</style>' ] );
			$style->name = 'CSS';
			$nodes[]     = $style;
		}
		$root  = array_map( fn( $node ) => $this->checked( $node )->to_array(), $nodes );
		$notes = [];
		foreach ( $this->notes as $key => $count ) {
			[ $code, $detail ] = explode( '|', $key, 2 );
			$notes[] = compact( 'code', 'detail', 'count' );
		}
		return [ 'root' => $root, 'notes' => $notes ];
	}

	/** The outline of an icon, or of one that looks much like it. */
	protected function glyph( string $library, string $value ): string {
		$path = ( $this->site['icon'] )( $library, $value );
		if ( '' === $path ) {
			$path = 'svg' === $library ? '' : ( $this->site['similar'] )( $value );
			$this->note( '' === $path ? 'icon' : 'similar', $value );
		}
		return $path;
	}

	protected function note( string $code, string $detail = '' ): void {
		$key = "$code|" . ( '' !== $detail ? $detail : $this->label );
		$this->notes[ $key ] = ( $this->notes[ $key ] ?? 0 ) + 1;
	}

	/** Notes the styles the format does not know, before they are dropped when saving. */
	protected function checked( Node $node ): Node {
		$parts = $this->elements->find( $node->type )['styles'] ?? [];
		foreach ( $node->styles as $key => $set ) {
			$part = str_contains( $key, '/' ) ? strstr( $key, '/', true ) : '';
			foreach ( $set as $property => $value ) {
				if ( ! in_array( $property, $parts[ $part ] ?? [], true ) ) {
					unset( $node->styles[ $key ][ $property ] );
				} elseif ( ! $this->elements->valid_style( $property, $value ) ) {
					unset( $node->styles[ $key ][ $property ] );
					$this->note( 'value', mb_substr( "$property: $value", 0, 120 ) );
				}
			}
		}
		$node->styles = array_filter( $node->styles );
		foreach ( $node->children ?? [] as $child ) {
			$this->checked( $child );
		}
		return $node;
	}

	protected static function level( string $value, string $default ): string {
		$value = strtolower( $value );
		return in_array( $value, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ], true ) ? $value : ( 'span' === $value ? 'div' : $default );
	}

	/** @return array{margin-top: string, margin-bottom: string} Themes give headings space of their own. */
	protected static function flat(): array {
		return [ 'margin-top' => '0', 'margin-bottom' => '0' ];
	}

	/** @return array<string, string> */
	protected function picture( mixed $image, string $size = '' ): array {
		$url = is_array( $image ) && is_string( $image['url'] ?? null ) ? $image['url'] : '';
		if ( '' === $url || str_contains( $url, '{{' ) ) {
			return [ 'url' => $url, 'alt' => '' ];
		}
		return ( $this->site['image'] )( (int) ( is_scalar( $image['id'] ?? 0 ) ? $image['id'] ?? 0 : 0 ), $url, '' === $size ? 'large' : $size ) + [ 'alt' => '' ];
	}

	/** Lays an element behind the content of its container. */
	protected static function layer( Node $node ): Node {
		return $node->base( [ 'position' => 'absolute', 'top' => '0', 'left' => '0', 'width' => '100%', 'height' => '100%', 'z-index' => '-1' ] );
	}

	public static function position( string $value ): string {
		$words = array_values( array_diff( explode( ' ', $value ), [ 'center', '' ] ) );
		if ( ! $words ) {
			return '' === $value ? '' : 'center';
		}
		return 2 === count( $words ) && in_array( $words[0], [ 'top', 'bottom' ], true ) ? "$words[1] $words[0]" : implode( ' ', $words );
	}
}
