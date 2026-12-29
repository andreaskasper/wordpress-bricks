<?php

namespace Goo1\Builder\Tests;

use Goo1\Builder\Elements;
use Goo1\Builder\Tree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TreeTest extends TestCase {

	/** @param list<array<string, mixed>> $changes */
	private static function tree( array $changes ): Tree {
		$text = fn( string $id ) => [ 'id' => $id, 'type' => 'text', 'props' => [ 'html' => "<p>$id</p>" ], 'styles' => [ 'base' => [ 'color' => '#111111' ] ] ];
		$tree = new Tree( [
			[ 'id' => 'box001', 'type' => 'container', 'props' => [], 'styles' => [], 'anchor' => 'start', 'children' => [ $text( 'text01' ), $text( 'text02' ) ] ],
			$text( 'text03' ),
		], new Elements( __DIR__ . '/../../plugin/elements' ) );
		foreach ( $changes as $change ) {
			$tree->apply( $change );
		}
		return $tree;
	}

	/** @param array<int, array<string, mixed>> $nodes */
	private static function order( array $nodes ): string {
		return implode( ' ', array_map( fn( $node ) => $node['id'] . ( isset( $node['children'] ) ? '(' . self::order( $node['children'] ) . ')' : '' ), $nodes ) );
	}

	/** @return array<string, array{list<array<string, mixed>>, string}> */
	public static function changes(): array {
		$new = [ 'id' => 'new001', 'type' => 'heading' ];
		return [
			'at the end'       => [ [ [ 'op' => 'insert', 'node' => $new ] ], 'box001(text01 text02) text03 new001' ],
			'at the start'     => [ [ [ 'op' => 'insert', 'node' => $new, 'index' => 0 ] ], 'new001 box001(text01 text02) text03' ],
			'inside'           => [ [ [ 'op' => 'insert', 'node' => $new, 'parent' => 'box001', 'index' => 1 ] ], 'box001(text01 new001 text02) text03' ],
			'before, deep'     => [ [ [ 'op' => 'insert', 'node' => $new, 'before' => 'text02' ] ], 'box001(text01 new001 text02) text03' ],
			'after'            => [ [ [ 'op' => 'insert', 'node' => $new, 'after' => 'box001' ] ], 'box001(text01 text02) new001 text03' ],
			'several'          => [ [ [ 'op' => 'insert', 'nodes' => [ $new, [ 'id' => 'new002', 'type' => 'container', 'children' => [ [ 'id' => 'new003' ] + $new ] ] ] ] ], 'box001(text01 text02) text03 new001 new002(new003)' ],
			'move out'         => [ [ [ 'op' => 'move', 'id' => 'text01', 'after' => 'text03' ] ], 'box001(text02) text03 text01' ],
			'move in'          => [ [ [ 'op' => 'move', 'id' => 'text03', 'parent' => 'box001', 'index' => 0 ] ], 'box001(text03 text01 text02)' ],
			'remove'           => [ [ [ 'op' => 'remove', 'id' => 'text01' ], [ 'op' => 'remove', 'id' => 'text03' ] ], 'box001(text02)' ],
			'use a new one'    => [ [ [ 'op' => 'insert', 'node' => [ 'id' => 'new009', 'type' => 'container' ] ], [ 'op' => 'move', 'id' => 'text03', 'parent' => 'new009' ] ], 'box001(text01 text02) new009(text03)' ],
		];
	}

	/** @param list<array<string, mixed>> $changes */
	#[DataProvider( 'changes' )]
	public function test_order( array $changes, string $order ): void {
		self::assertSame( $order, self::order( self::tree( $changes )->root ) );
	}

	/** @return array<string, array{array<string, mixed>}> */
	public static function wrong(): array {
		return [
			'unknown element'    => [ [ 'op' => 'set', 'id' => 'nobody' ] ],
			'unknown place'      => [ [ 'op' => 'insert', 'node' => [ 'type' => 'text' ], 'after' => 'nobody' ] ],
			'unknown parent'     => [ [ 'op' => 'insert', 'node' => [ 'type' => 'text' ], 'parent' => 'nobody' ] ],
			'unknown type'       => [ [ 'op' => 'insert', 'node' => [ 'type' => 'wrong' ] ] ],
			'nothing to insert'  => [ [ 'op' => 'insert' ] ],
			'an id twice'        => [ [ 'op' => 'insert', 'node' => [ 'id' => 'text01', 'type' => 'text' ] ] ],
			'into a text'        => [ [ 'op' => 'move', 'id' => 'text01', 'parent' => 'text03' ] ],
			'children of a text' => [ [ 'op' => 'insert', 'node' => [ 'type' => 'text', 'children' => [ [ 'type' => 'text' ] ] ] ] ],
			'into itself'        => [ [ 'op' => 'move', 'id' => 'box001', 'after' => 'text01' ] ],
			'props as text'      => [ [ 'op' => 'set', 'id' => 'text01', 'props' => 'x' ] ],
			'unknown op'         => [ [ 'op' => 'burn', 'id' => 'text01' ] ],
		];
	}

	/** @param array<string, mixed> $change */
	#[DataProvider( 'wrong' )]
	public function test_wrong_changes( array $change ): void {
		$this->expectException( \DomainException::class );
		self::tree( [ $change ] );
	}

	public function test_set_changes_only_what_is_named(): void {
		$tree = self::tree( [ [ 'op' => 'set', 'id' => 'text01', 'styles' => [ 'base' => [ 'color' => null, 'opacity' => 0.5 ], 'sm' => [ 'color' => '#222222' ] ], 'name' => 'Intro' ] ] );
		$node = Tree::find( $tree->root, 'text01' );
		self::assertSame( [ 'html' => '<p>text01</p>' ], $node['props'] ?? null );
		self::assertSame( [ 'base' => [ 'opacity' => '0.5' ], 'sm' => [ 'color' => '#222222' ] ], $node['styles'] ?? null );
		self::assertSame( 'Intro', $node['name'] ?? null );
	}

	public function test_new_elements_look_like_in_the_editor(): void {
		$tree = self::tree( [ [ 'op' => 'insert', 'nodes' => [ [ 'type' => 'button' ], [ 'type' => 'button', 'styles' => [] ], [ 'type' => 'popup' ], [ 'type' => 'posts' ] ] ] ] );
		self::assertSame( '#1f2024', $tree->root[2]['styles']['base']['background-color'] );
		self::assertSame( [], $tree->root[3]['styles'] );
		self::assertSame( 'popup-' . $tree->root[4]['id'], $tree->root[4]['anchor'] );
		self::assertSame( 'container', $tree->root[5]['children'][0]['type'] );
	}

	public function test_a_copy_has_its_own_ids_and_no_address(): void {
		$tree = self::tree( [ [ 'op' => 'copy', 'id' => 'box001' ] ] );
		self::assertSame( $tree->root[0]['children'][0]['props'], $tree->root[1]['children'][0]['props'] );
		self::assertNotSame( 'text01', $tree->root[1]['children'][0]['id'] );
		self::assertArrayNotHasKey( 'anchor', $tree->root[1] );
	}

	public function test_outline_and_ignored_values(): void {
		$tree = self::tree( [ [ 'op' => 'set', 'id' => 'text01', 'props' => [ 'wrong' => 'x' ], 'styles' => [ 'base' => [ 'color' => 'red;}' ] ] ] ] );
		self::assertSame( [ 'id' => 'text03', 'type' => 'text', 'text' => 'text03' ], Tree::outline( $tree->root )[1] );
		self::assertSame( [ 'text01: props.wrong', 'text01: styles.base.color' ], $tree->ignored( self::tree( [] )->root ) );
	}
}
