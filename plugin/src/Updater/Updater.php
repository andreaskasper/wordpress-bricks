<?php

namespace Goo1\Builder\Updater;

use Goo1\Builder\Settings;
use const Goo1\Builder\PLUGIN_FILE;

/**
 * Updates plugin and theme from GitHub releases through WordPress' own update system
 * ("Update URI" header), so they appear on the normal update screen and work with
 * automatic updates and WP-CLI. Requests happen only during WordPress' update check.
 */
final class Updater {

	private const REPO   = 'https://github.com/andreaskasper/wordpress-bricks';
	private const PLUGIN = 'goo1-builder';
	private const THEME  = 'goo1-base';

	/** The plugin under the name people download. The updater of versions before 0.1.0-alpha.8 only knows the other one. */
	private const DOWNLOAD = 'goo1-bricks';

	/**
	 * Base64 Ed25519 public keys. To rotate: add the new key, release, switch the
	 * signing secret, drop the old key in a later release.
	 */
	public const KEYS = [ 'Y+Lv5k4fAn3DU/e3hSdTpR9FBP6aykoUARCw26mJ9RM=' ];

	public function register(): void {
		add_filter( 'update_plugins_github.com', [ $this, 'plugin' ], 10, 3 );
		add_filter( 'update_themes_github.com', [ $this, 'theme' ], 10, 3 );
		add_filter( 'plugins_api', [ $this, 'details' ], 10, 3 );
		add_filter( 'upgrader_pre_download', [ $this, 'download' ], 10, 2 );
	}

	/** Address of the theme that belongs to this version of the plugin. It is checked like an update. */
	public static function theme_package(): string {
		return ( new self() )->base() . 'download/v' . get_file_data( PLUGIN_FILE, [ 'Version' ] )[0] . '/' . self::THEME . '.zip';
	}

	/** Makes WordPress check again on the next admin request. */
	public static function forget(): void {
		delete_site_transient( 'update_plugins' );
		delete_site_transient( 'update_themes' );
	}

	/**
	 * @param array<string,mixed>|false $update
	 * @param array<string,string>      $headers
	 * @return array<string,mixed>|false
	 */
	public function plugin( $update, array $headers, string $file ) {
		if ( plugin_basename( PLUGIN_FILE ) !== $file ) {
			return $update;
		}
		return $this->offer( self::PLUGIN, $headers['UpdateURI'] ) ?? $update;
	}

	/**
	 * @param array<string,mixed>|false $update
	 * @param array<string,string>      $headers
	 * @return array<string,mixed>|false
	 */
	public function theme( $update, array $headers, string $stylesheet ) {
		if ( self::THEME !== $stylesheet || self::REPO . '/' . self::THEME !== $headers['UpdateURI'] ) {
			return $update;
		}
		return $this->offer( self::THEME, $headers['UpdateURI'] ) ?? $update;
	}

	/**
	 * Fills the "View details" window.
	 *
	 * @param mixed  $result
	 * @param object $args
	 * @return mixed
	 */
	public function details( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || self::PLUGIN !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$manifest = $this->fetch( self::PLUGIN );
		if ( ! $manifest ) {
			return new \WP_Error( 'gwb_update', __( 'The update information could not be loaded.', 'goo1-builder' ) );
		}
		return (object) [
			'name'          => 'Bricks',
			'slug'          => self::PLUGIN,
			'version'       => $manifest->version,
			'author'        => '<a href="https://goo1.de">Andreas Kasper</a>',
			'homepage'      => self::REPO,
			'requires'      => $manifest->requires,
			'requires_php'  => $manifest->requires_php,
			'tested'        => $manifest->tested,
			'download_link' => $manifest->package,
			'sections'      => [ 'changelog' => wpautop( esc_html( $manifest->changelog ) ) ],
		];
	}

	/**
	 * Downloads our packages itself and hands WordPress the file only if it is the signed one.
	 *
	 * @param mixed $reply
	 * @param mixed $package
	 * @return mixed
	 */
	public function download( $reply, $package ) {
		if ( false !== $reply || ! is_string( $package ) || ! str_starts_with( $package, $this->base() . 'download/' ) ) {
			return $reply;
		}
		$name = basename( $package, '.zip' );
		$slug = self::DOWNLOAD === $name ? self::PLUGIN : $name;
		// Every release carries its own manifest, so this also works for a version the channel does not offer.
		$manifest = in_array( $slug, [ self::PLUGIN, self::THEME ], true ) ? $this->load( $slug, dirname( $package ) . "/$slug.json" ) : null;
		if ( ! $manifest || $this->base() . "download/v$manifest->version/$name.zip" !== $package ) {
			return new \WP_Error( 'gwb_update', __( 'The signature of this version could not be loaded, so it was not installed.', 'goo1-builder' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( ! hash_equals( $manifest->sha256, (string) hash_file( 'sha256', $file ) ) ) {
			wp_delete_file( $file );
			return new \WP_Error( 'gwb_update', __( 'The downloaded file does not match its signature and was not installed.', 'goo1-builder' ) );
		}
		return $file;
	}

	/** @return array<string,mixed>|null */
	private function offer( string $slug, string $id ): ?array {
		$manifest = $this->fetch( $slug );
		if ( ! $manifest ) {
			return null;
		}
		// WordPress compares the version with the installed one and checks the requirements.
		return [
			'id'           => $id,
			'slug'         => $slug,
			'theme'        => $slug,
			'version'      => $manifest->version,
			'url'          => self::REPO . '/releases',
			'package'      => $manifest->package,
			'requires'     => $manifest->requires,
			'requires_php' => $manifest->requires_php,
			'tested'       => $manifest->tested,
		];
	}

	private function fetch( string $slug ): ?Manifest {
		$beta = 'beta' === get_option( Settings::CHANNEL, 'stable' );
		return $this->load( $slug, $this->base() . ( $beta ? 'download/channel-beta/' : 'latest/download/' ) . "$slug.json" );
	}

	private function load( string $slug, string $url ): ?Manifest {
		$response = wp_remote_get( $url, [ 'timeout' => 10 ] );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		return Manifest::parse( wp_remote_retrieve_body( $response ), $slug, $this->keys(), $this->base() . 'download/' );
	}

	private function base(): string {
		return defined( 'GWB_UPDATE_BASE' ) ? (string) constant( 'GWB_UPDATE_BASE' ) : self::REPO . '/releases/';
	}

	/**
	 * The constants exist for tests and forks. Whoever can edit wp-config.php controls the site anyway.
	 *
	 * @return string[]
	 */
	private function keys(): array {
		return defined( 'GWB_UPDATE_KEYS' ) ? explode( ',', (string) constant( 'GWB_UPDATE_KEYS' ) ) : self::KEYS;
	}
}
