<?php

use Goo1\Builder\Updater\Manifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ManifestTest extends TestCase {

	private const BASE = 'https://example.org/releases/download/';

	private static string $secret;
	private static string $public;

	public static function setUpBeforeClass(): void {
		$pair         = sodium_crypto_sign_keypair();
		self::$secret = sodium_crypto_sign_secretkey( $pair );
		self::$public = base64_encode( sodium_crypto_sign_publickey( $pair ) );
	}

	/** @return array<string,mixed> */
	private static function data( string $version = '1.2.3', string $slug = 'goo1-builder' ): array {
		$sha = str_repeat( 'a', 64 );
		return [
			'slug' => $slug, 'version' => $version, 'package' => self::BASE . "v$version/$slug.zip", 'sha256' => $sha,
			'requires' => '7.1', 'requires_php' => '8.1', 'tested' => '7.2', 'changelog' => 'x',
			'signature' => base64_encode( sodium_crypto_sign_detached( Manifest::message( $slug, $version, $sha ), self::$secret ) ),
		];
	}

	/** @param array<string,mixed> $data */
	private static function parse( array $data, ?array $keys = null ): ?Manifest {
		return Manifest::parse( (string) json_encode( $data ), 'goo1-builder', $keys ?? [ self::$public ], self::BASE );
	}

	#[DataProvider( 'versions' )]
	public function test_accepts_signed_manifest( string $version ): void {
		$this->assertSame( $version, self::parse( self::data( $version ) )?->version );
	}

	public static function versions(): array {
		return [ [ '1.2.3' ], [ '0.1.0-alpha.1' ], [ '1.0.0-rc.12' ] ];
	}

	public function test_accepts_second_key_for_rotation(): void {
		$other = base64_encode( sodium_crypto_sign_publickey( sodium_crypto_sign_keypair() ) );
		$this->assertNotNull( self::parse( self::data(), [ $other, self::$public ] ) );
		$this->assertNull( self::parse( self::data(), [ $other ] ) );
		$this->assertNull( self::parse( self::data(), [] ) );
		$this->assertNull( self::parse( self::data(), [ '', 'not base64!' ] ) );
	}

	#[DataProvider( 'changes' )]
	public function test_rejects_changed_field( string $field, mixed $value ): void {
		$this->assertNull( self::parse( [ $field => $value ] + self::data() ) );
	}

	public static function changes(): array {
		return [
			'version'        => [ 'version', '9.9.9' ],
			'checksum'       => [ 'sha256', str_repeat( 'b', 64 ) ],
			'other host'     => [ 'package', 'https://evil.example/goo1-builder.zip' ],
			'no signature'   => [ 'signature', '' ],
			'junk signature' => [ 'signature', base64_encode( str_repeat( 'x', 64 ) ) ],
			'array value'    => [ 'version', [ '1.2.3' ] ],
			'missing value'  => [ 'tested', null ],
		];
	}

	public function test_rejects_manifest_of_another_package(): void {
		$this->assertNull( self::parse( self::data( '1.2.3', 'goo1-base' ) ) );
	}

	public function test_rejects_malformed_version_even_if_signed(): void {
		$this->assertNull( self::parse( self::data( '1.2' ) ) );
		$this->assertNull( self::parse( self::data( "1.2.3\n" ) ) );
	}

	public function test_rejects_broken_json(): void {
		$this->assertNull( Manifest::parse( '<html>', 'goo1-builder', [ self::$public ], self::BASE ) );
	}
}
