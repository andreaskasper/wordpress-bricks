<?php
/**
 * Plugin Name:       Bricks
 * Plugin URI:        https://github.com/andreaskasper/wordpress-bricks
 * Description:       Visual website builder that compiles pages to plain HTML and CSS when you save.
 * Version:           0.1.0-alpha.11
 * Requires at least: 7.1
 * Requires PHP:      8.1
 * Author:            Andreas Kasper
 * Author URI:        https://goo1.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       goo1-builder
 * Domain Path:       /languages
 * Update URI:        https://github.com/andreaskasper/wordpress-bricks/goo1-builder
 */

namespace Goo1\Builder;

defined( 'ABSPATH' ) || exit;

const PLUGIN_FILE = __FILE__;

spl_autoload_register( static function ( string $class ): void {
	if ( str_starts_with( $class, __NAMESPACE__ . '\\' ) ) {
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class, strlen( __NAMESPACE__ ) + 1 ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
} );

Plugin::boot();
