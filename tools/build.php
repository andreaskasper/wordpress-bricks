<?php
/**
 * Builds the release: both ZIPs and their signed manifests.
 *
 *   GWB_SIGNING_KEY=<base64 secret key> php tools/build.php <out dir> [release base URL]
 *
 * Plugin and theme always carry the same version, so one GitHub release holds both.
 */
declare( strict_types=1 );

require __DIR__ . '/../plugin/src/Updater/Manifest.php';

use Goo1\Builder\Updater\Manifest;

function fail( string $message ): never {
	fwrite( STDERR, "$message\n" );
	exit( 1 );
}

function header_of( string $file, string $name ): string {
	preg_match( '/^[ \t*]*' . preg_quote( $name, '/' ) . ':\s*(.+?)\s*$/mi', (string) file_get_contents( $file ), $m );
	return $m[1] ?? fail( "$file has no \"$name\" header" );
}

$root = dirname( __DIR__ );
$out  = $argv[1] ?? fail( 'usage: build.php <out dir> [release base URL]' );
$base = $argv[2] ?? 'https://github.com/andreaskasper/wordpress-bricks/releases/';
$key  = base64_decode( (string) getenv( 'GWB_SIGNING_KEY' ), true );
if ( false === $key || SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== strlen( $key ) ) {
	fail( 'GWB_SIGNING_KEY is missing or not a base64 Ed25519 secret key (see tools/keygen.php)' );
}

$packages = [
	'goo1-builder' => [ "$root/plugin", 'goo1-builder.php' ],
	'goo1-base'    => [ "$root/theme", 'style.css' ],
];
$version  = header_of( "$root/plugin/goo1-builder.php", 'Version' );
if ( header_of( "$root/theme/style.css", 'Version' ) !== $version ) {
	fail( 'Plugin and theme need the same version' );
}
$readme = (string) file_get_contents( "$root/plugin/readme.txt" );
if ( ! preg_match( '/^= ' . preg_quote( $version, '/' ) . ' =\R(.*?)(?=^= |\z)/ms', $readme, $m ) ) {
	fail( "plugin/readme.txt has no changelog entry for $version" );
}
$changelog = trim( $m[1] );

is_file( "$root/plugin/build/editor.js" ) && is_file( "$root/plugin/build/icons.json" ) || fail( 'The editor is not built. Run npm ci && npm run build first.' );
is_dir( $out ) || mkdir( $out, 0777, true ) || fail( "Cannot create $out" );
foreach ( $packages as $slug => [ $dir, $main ] ) {
	$zip_file = "$out/$slug.zip";
	is_file( $zip_file ) && unlink( $zip_file );
	$zip = new ZipArchive();
	true === $zip->open( $zip_file, ZipArchive::CREATE ) || fail( "Cannot write $zip_file" );
	$files = [];
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$files[] = substr( $file->getPathname(), strlen( $dir ) + 1 );
	}
	sort( $files );
	foreach ( $files as $file ) {
		if ( ! str_starts_with( basename( $file ), '.' ) ) {
			$zip->addFile( "$dir/$file", "$slug/$file" );
		}
	}
	$zip->addFile( "$root/LICENSE", "$slug/LICENSE" );
	$zip->close() || fail( "Cannot finish $zip_file" );

	$sha256   = hash_file( 'sha256', $zip_file ) ?: fail( "Cannot read $zip_file" );
	$manifest = [
		'slug'         => $slug,
		'version'      => $version,
		'package'      => "{$base}download/v$version/$slug.zip",
		'sha256'       => $sha256,
		'requires'     => header_of( "$dir/$main", 'Requires at least' ),
		'requires_php' => header_of( "$dir/$main", 'Requires PHP' ),
		'tested'       => header_of( "$root/plugin/readme.txt", 'Tested up to' ),
		'changelog'    => $changelog,
		'signature'    => base64_encode( sodium_crypto_sign_detached( Manifest::message( $slug, $version, $sha256 ), $key ) ),
	];
	file_put_contents( "$out/$slug.json", json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ) . "\n" );
}
// The same file under the name of the product. Sites with a version before 0.1.0-alpha.8 still update from the other one.
copy( "$out/goo1-builder.zip", "$out/goo1-bricks.zip" ) || fail( 'Cannot copy the plugin' );
file_put_contents( "$out/notes.md", "$changelog\n\n**Install: goo1-bricks.zip** (plugin) and goo1-base.zip (theme). goo1-builder.zip is the same plugin, needed for updates of older versions.\n" );
echo "$version\n";
