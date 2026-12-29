<?php

namespace Goo1\Builder;

/** Compiled stylesheets in uploads/gwb. The name contains a hash of the content, so caches can keep them forever. */
final class Files {

	/** Cached pages may still link an old stylesheet, so it stays this long. */
	private const KEEP = 30 * DAY_IN_SECONDS;

	public static function hash( string $content ): string {
		return substr( hash( 'sha256', $content ), 0, 12 );
	}

	public static function path( string $file ): string {
		return wp_upload_dir( null, false )['basedir'] . "/gwb/$file.css";
	}

	public static function write( string $file, string $css, bool $renew = false ): bool {
		$path = self::path( $file );
		if ( ! $renew && is_file( $path ) ) {
			return touch( $path );
		}
		// Nobody may see a half written file.
		$part = $path . '.' . bin2hex( random_bytes( 4 ) );
		return wp_mkdir_p( dirname( $path ) ) && false !== file_put_contents( $part, $css ) && rename( $part, $path );
	}

	/** @param non-empty-string $handle */
	public static function enqueue( string $handle, string $file ): void {
		wp_enqueue_style( $handle, wp_upload_dir()['baseurl'] . "/gwb/$file.css", [], null );
		// WordPress prints small stylesheets into the page and saves the request.
		wp_style_add_data( $handle, 'path', self::path( $file ) );
	}

	/** @return list<string> */
	public static function all( string $prefix ): array {
		return glob( self::path( "$prefix-*" ) ) ?: [];
	}

	public static function clean_up( string $prefix, string $current, string $previous ): void {
		// Its time starts when it is replaced, not when it was written.
		if ( '' !== $previous && $previous !== $current && is_file( self::path( $previous ) ) ) {
			touch( self::path( $previous ) );
			clearstatcache(); // PHP remembers the old time otherwise.
		}
		foreach ( self::all( $prefix ) as $path ) {
			if ( basename( $path, '.css' ) !== $current && filemtime( $path ) < time() - self::KEEP ) {
				wp_delete_file( $path );
			}
		}
	}
}
