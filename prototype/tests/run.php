<?php
require __DIR__ . '/../php/Compiler.php';
use Goo1\Builder\Proto\Compiler;
$out = [];
foreach ( json_decode( file_get_contents( $argv[1] ), true ) as $tree ) {
	$row = [];
	foreach ( [ 'layer', 'plain', 'double' ] as $s ) {
		$c = Compiler::load( __DIR__ . '/../elements', $s );
		$row['root'] = $c->clean( $tree, fn( $t ) => $t );
		$row[ $s ]   = [ 'html' => $c->html( $row['root'] ), 'css' => $c->css( $row['root'] ) ];
	}
	$out[] = $row;
}
echo json_encode( $out, JSON_THROW_ON_ERROR );
