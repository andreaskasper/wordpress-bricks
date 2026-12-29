<?php
/**
 * Checks built packages with the same code and keys the plugin uses on a site.
 *
 *   php tools/verify.php <dir> [release base URL]
 */
declare( strict_types=1 );

require __DIR__ . '/../plugin/src/Updater/Manifest.php';
require __DIR__ . '/../plugin/src/Updater/Updater.php';

use Goo1\Builder\Updater\Manifest;
use Goo1\Builder\Updater\Updater;

$dir  = $argv[1] ?? '';
$base = $argv[2] ?? 'https://github.com/andreaskasper/wordpress-bricks/releases/';
foreach ( [ 'goo1-builder', 'goo1-base' ] as $slug ) {
	$manifest = Manifest::parse( (string) file_get_contents( "$dir/$slug.json" ), $slug, Updater::KEYS, $base . 'download/' );
	if ( ! $manifest || ! hash_equals( $manifest->sha256, (string) hash_file( 'sha256', "$dir/$slug.zip" ) ) ) {
		fwrite( STDERR, "$slug: signature or checksum is wrong. Does the signing key belong to Updater::KEYS?\n" );
		exit( 1 );
	}
	if ( 'goo1-builder' === $slug && ! hash_equals( $manifest->sha256, (string) hash_file( 'sha256', "$dir/goo1-bricks.zip" ) ) ) {
		fwrite( STDERR, "goo1-bricks.zip is not the signed plugin.\n" );
		exit( 1 );
	}
	echo "$slug $manifest->version ok\n";
}
