<?php

namespace Goo1\Builder\Import;

/** Outlines of the icons Elementor brings along, drawn anew in a box of 16 by 16. */
final class Icons {

	/** How many numbers a command takes, and which of them are not coordinates. */
	private const SIZES = [ 'm' => 2, 'l' => 2, 'h' => 1, 'v' => 1, 'c' => 6, 's' => 4, 'q' => 4, 't' => 2, 'a' => 7, 'z' => 0 ];

	/** Names of other collections and what the icon is called here. */
	private const NAMES = [
		'check' => 'check-lg', 'checkmark' => 'check-lg', 'done-all' => 'check-all', 'check-box' => 'check-square', 'checkmark-circle' => 'check-circle-fill', 'check-circle' => 'check-circle-fill',
		'times' => 'x-lg', 'xmark' => 'x-lg', 'close' => 'x-lg', 'times-circle' => 'x-circle-fill', 'close-circle' => 'x-circle-fill',
		'star' => 'star-fill', 'star-half-alt' => 'star-half', 'heart' => 'heart-fill', 'home' => 'house-fill', 'house' => 'house-fill',
		'envelope' => 'envelope-fill', 'mail' => 'envelope-fill', 'email' => 'envelope', 'phone' => 'telephone-fill', 'phone-alt' => 'telephone-fill', 'call' => 'telephone-fill', 'mobile' => 'phone', 'mobile-alt' => 'phone', 'phone-portrait' => 'phone',
		'map-marker' => 'geo-alt-fill', 'map-marker-alt' => 'geo-alt-fill', 'location-dot' => 'geo-alt-fill', 'location-pin' => 'geo-alt-fill', 'pin' => 'geo-alt-fill', 'location' => 'geo-alt-fill',
		'time' => 'clock', 'calendar-alt' => 'calendar', 'calendar-days' => 'calendar', 'user' => 'person-fill', 'person' => 'person-fill', 'users' => 'people-fill', 'people' => 'people-fill', 'user-group' => 'people-fill',
		'magnifying-glass' => 'search', 'bars' => 'list', 'menu' => 'list', 'shopping-cart' => 'cart-fill', 'cart-shopping' => 'cart-fill', 'shopping-bag' => 'bag-fill', 'bag-shopping' => 'bag-fill',
		'facebook-f' => 'facebook', 'facebook-square' => 'facebook', 'x-twitter' => 'twitter-x', 'twitter-alt' => 'twitter', 'linkedin-in' => 'linkedin', 'pinterest-p' => 'pinterest', 'telegram-plane' => 'telegram', 'youtube-play' => 'youtube', 'vimeo-v' => 'vimeo',
		'long-arrow-alt-right' => 'arrow-right', 'arrow-right-long' => 'arrow-right', 'arrow-forward' => 'chevron-right', 'arrow-round-forward' => 'arrow-right', 'angle-right' => 'chevron-right', 'caret-right' => 'caret-right-fill',
		'long-arrow-alt-left' => 'arrow-left', 'arrow-left-long' => 'arrow-left', 'arrow-back' => 'chevron-left', 'arrow-round-back' => 'arrow-left', 'angle-left' => 'chevron-left', 'caret-left' => 'caret-left-fill',
		'angle-up' => 'chevron-up', 'angle-down' => 'chevron-down', 'caret-up' => 'caret-up-fill', 'caret-down' => 'caret-down-fill', 'add' => 'plus-lg', 'plus' => 'plus-lg', 'minus' => 'dash-lg', 'remove' => 'dash-lg',
		'play' => 'play-fill', 'pause' => 'pause-fill', 'cog' => 'gear-fill', 'settings' => 'gear-fill', 'gear' => 'gear-fill', 'info' => 'info-lg', 'circle-info' => 'info-circle-fill', 'information-circle' => 'info-circle-fill', 'question' => 'question-lg', 'exclamation' => 'exclamation-lg', 'warning' => 'exclamation-triangle-fill',
		'link' => 'link-45deg', 'external-link-alt' => 'box-arrow-up-right', 'arrow-up-right-from-square' => 'box-arrow-up-right', 'open' => 'box-arrow-up-right', 'lock' => 'lock-fill', 'shield-alt' => 'shield-fill', 'shield-halved' => 'shield-fill', 'globe' => 'globe', 'world' => 'globe',
		'quote-left' => 'quote', 'quote-right' => 'quote', 'comment' => 'chat-fill', 'comments' => 'chat-dots-fill', 'chatbubbles' => 'chat-dots-fill', 'thumbs-up' => 'hand-thumbs-up-fill', 'smile' => 'emoji-smile', 'bolt' => 'lightning-fill', 'flash' => 'lightning-fill', 'pen' => 'pencil', 'edit' => 'pencil-square', 'print' => 'printer',
		'coffee' => 'cup-hot-fill', 'mug-hot' => 'cup-hot-fill', 'cafe' => 'cup-hot-fill', 'leaf' => 'leaf-fill', 'euro-sign' => 'currency-euro', 'dollar-sign' => 'currency-dollar', 'chart-line' => 'graph-up', 'chart-bar' => 'bar-chart-fill', 'stats-chart' => 'bar-chart-fill', 'file-alt' => 'file-earmark-text', 'file' => 'file-earmark', 'file-pdf' => 'file-earmark-pdf', 'document' => 'file-earmark',
		'paper-plane' => 'send-fill', 'car' => 'car-front-fill', 'graduation-cap' => 'mortarboard-fill', 'school' => 'mortarboard-fill', 'image' => 'image', 'images' => 'images', 'utensils' => 'fork-knife', 'restaurant' => 'fork-knife', 'dot-circle' => 'record-circle', 'square' => 'square-fill', 'paint-brush' => 'brush-fill', 'heartbeat' => 'heart-pulse-fill', 'desktop' => 'display', 'sort-down' => 'caret-down-fill',
	];

	/** @var array<string, array<mixed>> */
	private array $sets = [];

	/** @var array<string, string>|null */
	private ?array $own = null;

	/**
	 * @param string $dir  Folder with the outlines, one file for each style.
	 * @param string $file The icons of this builder.
	 */
	public function __construct( private string $dir, private string $file = '' ) {}

	/** An icon of this builder with the same meaning, whatever collection the name is from. */
	public function similar( string $value ): string {
		$words = preg_split( '/\s+/', strtolower( trim( $value ) ) ) ?: [];
		$name  = (string) preg_replace( '/^(fa|ti|ion-(ios|md|logo)|ion)-/', '', (string) end( $words ) );
		$name  = (string) preg_replace( '/-outline$/', '', $name );
		if ( null === $this->own ) {
			$own       = is_file( $this->file ) ? json_decode( (string) file_get_contents( $this->file ), true ) : null;
			$this->own = is_array( $own ) ? $own : [];
		}
		return $this->own[ self::NAMES[ $name ] ?? $name ] ?? '';
	}

	/** The outline of a simple drawing in one color. Everything else stays a picture. */
	public static function svg( string $code ): string {
		if ( str_contains( $code, 'evenodd' ) || preg_match( '/<(g|use|image|text|mask|clipPath|filter|linearGradient|radialGradient|circle|rect|ellipse|line|polygon|polyline|style)\b[^>]*[^\s>\/]/i', $code ) || preg_match( '/\s(transform|stroke)\s*=\s*"(?!none)/i', $code )
			|| ! preg_match( '/<svg\b[^>]*\sviewBox\s*=\s*"([^"]+)"/i', $code, $box ) || ! preg_match_all( '/<path\b[^>]*\sd\s*=\s*"([^"]+)"/i', $code, $paths ) ) {
			return '';
		}
		preg_match_all( '/\sfill\s*=\s*"([^"]+)"/i', $code, $fills );
		if ( count( array_unique( array_diff( $fills[1], [ 'none' ] ) ) ) > 1 ) {
			return '';
		}
		$box = array_map( 'floatval', preg_split( '/[\s,]+/', trim( $box[1] ) ) ?: [] );
		if ( 4 !== count( $box ) || $box[0] || $box[1] ) {
			return '';
		}
		$out  = array_map( fn( $d ) => self::fit( trim( $d ), $box[2], $box[3] ), $paths[1] );
		$path = implode( '', $out );
		return ! in_array( '', $out, true ) && strlen( $path ) <= 8000 ? $path : '';
	}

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
