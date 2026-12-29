<?php

namespace Goo1\Builder\Import;

/** Outlines of the icons Elementor brings along, drawn anew in a box of 16 by 16. */
final class Icons {

	/** How many numbers a command takes, and which of them are not coordinates. */
	private const SIZES = [ 'm' => 2, 'l' => 2, 'h' => 1, 'v' => 1, 'c' => 6, 's' => 4, 'q' => 4, 't' => 2, 'a' => 7, 'z' => 0 ];

	/** @var array<string, array<mixed>> */
	private array $sets = [];

	/** @param string $dir Folder with the outlines, one file for each style. */
	public function __construct( private string $dir ) {}

	public function get( string $library, string $value ): string {
		if ( ! preg_match( '/^fa(s|r|b)?\s+(?:.*\s)?fa-([a-z0-9-]+)/', $value, $m ) ) {
			return '';
		}
		$first = [ 'fa-brands' => 'brands', 'fa-regular' => 'regular' ][ $library ] ?? [ 'r' => 'regular', 'b' => 'brands' ][ $m[1] ] ?? 'solid';
		foreach ( array_unique( [ $first, 'solid', 'brands', 'regular' ] ) as $set ) {
			$icon = $this->set( $set )[ $m[2] ] ?? null;
			if ( is_array( $icon ) && is_numeric( $icon[0] ?? null ) && is_numeric( $icon[1] ?? null ) && is_string( $icon[4] ?? null ) ) {
				return self::fit( $icon[4], (float) $icon[0], (float) $icon[1] );
			}
		}
		return '';
	}

	/** @return array<mixed> */
	private function set( string $name ): array {
		if ( ! isset( $this->sets[ $name ] ) ) {
			$file = "$this->dir/$name.json";
			$data = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
			$this->sets[ $name ] = is_array( $data ) && is_array( $data['icons'] ?? null ) ? $data['icons'] : [];
		}
		return $this->sets[ $name ];
	}

	/** Scales a path and puts it in the middle. */
	public static function fit( string $path, float $width, float $height ): string {
		if ( $width <= 0 || $height <= 0 ) {
			return '';
		}
		$scale = 16 / max( $width, $height );
		$shift = [ ( 16 - $width * $scale ) / 2, ( 16 - $height * $scale ) / 2 ];
		$out   = '';
		$start = true;
		preg_match_all( '/([a-zA-Z])([^a-zA-Z]*)/', $path, $commands, PREG_SET_ORDER );
		foreach ( $commands as [ , $command, $rest ] ) {
			$kind = strtolower( $command );
			$size = self::SIZES[ $kind ] ?? null;
			if ( null === $size ) {
				return '';
			}
			$out .= $command;
			foreach ( self::numbers( $rest, 'a' === $kind ) as $i => $number ) {
				$at = $i % max( 1, $size );
				// The very first "m" is absolute, and so are capital letters.
				$absolute = $kind !== $command || ( $start && 'm' === $kind && $i < 2 );
				if ( 'a' === $kind && $at >= 2 && $at <= 4 ) {
					$value = $number;
				} else {
					$move  = match ( $kind ) {
						'h'     => $shift[0],
						'v'     => $shift[1],
						// The radius of an arc is a length and stays where it is.
						'a'     => [ 5 => $shift[0], 6 => $shift[1] ][ $at ] ?? 0,
						default => $shift[ $at % 2 ],
					};
					$value = $number * $scale + ( $absolute ? $move : 0 );
				}
				$text = rtrim( rtrim( number_format( $value, 3, '.', '' ), '0' ), '.' );
				$text = '-0' === $text || '' === $text ? '0' : $text;
				$out .= ( $i && '-' !== $text[0] ? ' ' : '' ) . $text;
			}
			$start = false;
		}
		return preg_match( '/^[MmZzLlHhVvCcSsQqTtAa0-9 ,.-]{1,8000}$/D', $out ) ? $out : '';
	}

	/**
	 * The two flags of an arc may be written without a space after them.
	 *
	 * @return list<float>
	 */
	private static function numbers( string $text, bool $arc ): array {
		$out = [];
		while ( preg_match( $arc && in_array( count( $out ) % 7, [ 3, 4 ], true ) ? '/^[\s,]*([01])/' : '/^[\s,]*([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)/', $text, $m ) ) {
			$out[] = (float) $m[1];
			$text  = substr( $text, strlen( $m[0] ) );
		}
		return $out;
	}
}
