<?php

namespace Goo1\Builder\Tests;

use Goo1\Builder\Cleaner;
use Goo1\Builder\Compiler;
use Goo1\Builder\Document;
use Goo1\Builder\Elements;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ElementsTest extends TestCase {

	private static function elements(): Elements {
		return new Elements( __DIR__ . '/../../plugin/elements' );
	}

	/** @param array<mixed> $tree */
	private static function clean( array $tree ): array {
		return ( new Cleaner( self::elements(), fn( $kind, $html ) => $html ) )->clean( $tree );
	}

	public static function mistakes(): array {
		$ok = [ 'type' => 'acme/card', 'props' => [ 'title' => [ 'kind' => 'text' ] ], 'view' => [ [ 'tag' => 'div', 'body' => [ [ 'prop' => 'title' ] ] ] ] ];
		return [
			'no view'                 => [ [ 'view' => null ] + $ok ],
			'two outer tags'          => [ [ 'view' => [ [ 'tag' => 'a' ], [ 'tag' => 'b' ] ] ] + $ok ],
			'text as outer entry'     => [ [ 'view' => [ [ 'prop' => 'title' ] ] ] + $ok ],
			'unknown property'        => [ [ 'view' => [ [ 'tag' => 'div', 'body' => [ [ 'prop' => 'nope' ] ] ] ] ] + $ok ],
			'free tag name'           => [ [ 'view' => [ [ 'tag' => [ 'prop' => 'title' ] ] ] ] + $ok ],
			'event handler'           => [ [ 'view' => [ [ 'tag' => 'div', 'attrs' => [ 'onclick' => [ 'prop' => 'title' ] ] ] ] ] + $ok ],
			'link that is no url'     => [ [ 'view' => [ [ 'tag' => 'a', 'attrs' => [ 'href' => [ 'prop' => 'title' ] ] ] ] ] + $ok ],
			'enum without default'    => [ [ 'props' => [ 'title' => [ 'kind' => 'enum', 'values' => [ 'a' ] ] ] ] + $ok ],
			'styles of unknown part'  => [ [ 'styles' => [ 'icon' => [ 'color' ] ] ] + $ok ],
			'unknown style'           => [ [ 'styles' => [ '' => [ 'behavior' ] ] ] + $ok ],
			'type taken'              => [ [ 'type' => 'heading' ] + $ok ],
			'bad type'                => [ [ 'type' => 'Acme Card' ] + $ok ],
		];
	}

	#[DataProvider( 'mistakes' )]
	public function test_mistakes_in_a_description_are_reported( array $def ): void {
		$this->expectException( \InvalidArgumentException::class );
		self::elements()->add( $def );
	}

	public function test_a_copied_element_gets_its_own_id(): void {
		$node = [ 'id' => 'abc123', 'type' => 'heading' ];
		$ids  = array_column( self::clean( [ $node, $node, [ 'type' => 'heading' ] ] ), 'id' );
		$this->assertSame( 'abc123', $ids[0] );
		$this->assertCount( 3, array_unique( $ids ) );
	}

	public function test_an_unknown_element_is_kept_but_not_printed(): void {
		$tree = self::clean( [ [ 'id' => 'abc123', 'type' => 'acme/card', 'props' => [ 'a' => 'secret' ], 'children' => [ [ 'type' => 'heading', 'props' => [ 'text' => 'Hi' ] ] ] ] ] );
		$this->assertSame( [ 'a' => 'secret' ], $tree[0]['props'] );
		$this->assertSame( '<h2>Hi</h2>', ( new Compiler( self::elements() ) )->html( $tree ) );
	}

	public function test_content_cannot_close_the_block_it_is_stored_in(): void {
		$tree = self::clean( [ [ 'type' => 'text', 'props' => [ 'text' => 'a<!-<!-- wp:x -->- /wp:gwb/page -->b<!-- wp:html {"x' ] ] ] );
		$this->assertSame( 'ab', $tree[0]['props']['text'] );
	}

	public function test_too_deep_trees_are_refused(): void {
		$tree = [];
		for ( $i = 0; $i < 50; $i++ ) {
			$tree = [ [ 'type' => 'container', 'children' => $tree ] ];
		}
		$this->expectException( \LengthException::class );
		self::clean( $tree );
	}

	public function test_empty_groups_stay_objects_in_json(): void {
		$json = Document::encode( self::clean( [ [ 'id' => 'abc123', 'type' => 'container', 'children' => [] ] ] ) );
		$this->assertSame( '{"v":1,"root":[{"id":"abc123","type":"container","props":{},"styles":{},"children":[]}]}', $json );
	}

	public function test_a_page_from_a_newer_version_is_not_opened(): void {
		$this->expectException( \UnexpectedValueException::class );
		Document::decode( '{"v":99,"root":[]}' );
	}

	public function test_a_long_value_does_not_exhaust_the_pattern_check(): void {
		$start = microtime( true );
		foreach ( [ 'background-image' => 'url("https://a.b/' . str_repeat( 'a', 3000 ), 'font-family' => str_repeat( 'a, ', 1300 ) . ';', 'grid-template-columns' => str_repeat( '1fr ', 900 ) . ';', 'box-shadow' => str_repeat( '0 0 0 0 #000,', 300 ) . ';' ] as $property => $value ) {
			$this->assertFalse( self::elements()->valid_style( $property, $value ) );
		}
		$this->assertLessThan( 0.5, microtime( true ) - $start );
	}
}
