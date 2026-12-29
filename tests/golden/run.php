<?php
// Cleans and compiles the trees in the given file without WordPress.
require __DIR__ . '/../../vendor/autoload.php';

use Goo1\Builder\{Cleaner, Compiler, Elements};

$elements = new Elements( __DIR__ . '/../../plugin/elements' );
$elements->add_shop();
$elements->add( __DIR__ . '/list.json' );
$compiler = new Compiler( $elements );
$cleaner  = new Cleaner( $elements, fn( $kind, $html ) => $html );
$out      = [ 'definitions' => $elements->export(), 'trees' => [] ];
$input    = json_decode( file_get_contents( $argv[1] ), true );
foreach ( $input['trees'] as $tree ) {
	$root           = $cleaner->clean( $tree );
	$out['parts'][] = Compiler::parts( $root );
	$out['trees'][] = [ 'root' => \Goo1\Builder\Document::for_json( $root ), 'html' => $compiler->html( $root ), 'css' => $compiler->css( $root ) ];
}
$out['classes'] = array_map( fn( $class ) => [ 'styles' => Cleaner::styles( $elements, [ '' => $elements->properties() ], $class['styles'] ) ] + $class, $input['classes'] );
$out['site']    = $compiler->classes_css( $out['classes'] );
echo json_encode( $out, JSON_THROW_ON_ERROR );
