<?php

namespace Goo1\Builder\Updater;

/**
 * Describes one released package. The signature covers slug, version and checksum,
 * so neither the manifest nor the ZIP can be swapped without the signing key.
 */
final class Manifest {

	private function __construct(
		public readonly string $slug,
		public readonly string $version,
		public readonly string $package,
		public readonly string $sha256,
		public readonly string $requires,
		public readonly string $requires_php,
		public readonly string $tested,
		public readonly string $changelog,
	) {}

	/**
	 * Returns null unless everything is well formed and signed by one of the keys.
	 *
	 * @param string[] $keys Base64 public keys.
	 */
	public static function parse( string $json, string $slug, array $keys, string $package_prefix ): ?self {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		foreach ( [ 'slug', 'version', 'package', 'sha256', 'requires', 'requires_php', 'tested', 'signature' ] as $key ) {
			if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) ) {
				return null;
			}
		}
		if ( $slug !== $data['slug']
			|| ! preg_match( '/^\d+\.\d+\.\d+(-(alpha|beta|rc)\.\d+)?$/D', $data['version'] )
			|| ! preg_match( '/^[0-9a-f]{64}$/D', $data['sha256'] )
			|| ! str_starts_with( $data['package'], $package_prefix )
			|| ! self::signed( self::message( $data['slug'], $data['version'], $data['sha256'] ), $data['signature'], $keys )
		) {
			return null;
		}
		$changelog = is_string( $data['changelog'] ?? null ) ? $data['changelog'] : '';
		return new self( $data['slug'], $data['version'], $data['package'], $data['sha256'], $data['requires'], $data['requires_php'], $data['tested'], $changelog );
	}

	public static function message( string $slug, string $version, string $sha256 ): string {
		return "goo1-release-v1\n$slug\n$version\n$sha256";
	}

	/** @param string[] $keys */
	private static function signed( string $message, string $signature, array $keys ): bool {
		$raw = base64_decode( $signature, true );
		if ( false === $raw || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $raw ) ) {
			return false;
		}
		foreach ( $keys as $key ) {
			$key = base64_decode( $key, true );
			if ( false !== $key && SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === strlen( $key ) && sodium_crypto_sign_verify_detached( $raw, $message, $key ) ) {
				return true;
			}
		}
		return false;
	}
}
