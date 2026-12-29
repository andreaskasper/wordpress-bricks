<?php

namespace Goo1\Builder\Import;

use Goo1\Builder\Elements;

/**
 * Turns the data of Elementor into a tree of this builder. Knows nothing about WordPress: whatever
 * must be looked up there comes from the functions in $site. What cannot be taken over is noted.
 *
 * @phpstan-type Site array{image: \Closure(int, string, string): array<string, string>, icon: \Closure(string, string): string, part: \Closure(int): int, menu: \Closure(string): string, link: \Closure(array<string, mixed>): string}
 */
final class Elementor {

	private const GAPS    = [ 'no' => 0, 'narrow' => 5, 'default' => 10, 'extended' => 15, 'wide' => 20, 'wider' => 30 ];
	private const DISPLAY = [ 'container' => 'flex', 'grid' => 'grid', 'posts' => 'grid', 'form' => 'grid', 'button' => 'inline-block', 'icon' => 'inline-flex', 'iconlist' => 'flex', 'iconbox' => 'flex', 'imagebox' => 'flex', 'social' => 'flex', 'search' => 'flex', 'pages' => 'flex' ];

	/** Dynamic values with a counterpart. */
	private const DYNAMIC = [
		'post-title' => 'post.title', 'page-title' => 'post.title', 'post-excerpt' => 'post.excerpt', 'post-date' => 'post.date', 'post-url' => 'post.url',
		'post-featured-image' => 'post.image', 'author-name' => 'post.author', 'author-url' => 'post.authorurl', 'comments-number' => 'post.comments',
		'archive-title' => 'archive.title', 'archive-description' => 'archive.description', 'site-title' => 'site.name', 'site-tagline' => 'site.tagline',
		'site-url' => 'site.url', 'site-logo' => 'site.logo',
	];

	/** @var array<string, int> What was lost or needs a look: "code|detail" and how often. */
	private array $notes = [];

	private string $css = '';

	/** Label of the element being converted, for the notes. */
	private string $label = '';

	/** @param Site $site */
	public function __construct( private Elements $elements, private Kit $kit, private array $site ) {}

	/**
	 * @param array<mixed> $data     The elements as Elementor stores them.
	 * @param array<mixed> $settings Settings of the page.
	 * @param string       $anchor   Name under which links open a popup.
	 * @return array{root: list<array<string, mixed>>, notes: list<array{code: string, detail: string, count: int}>}
	 */
	public function convert( array $data, array $settings = [], string $type = 'page', string $anchor = '' ): array {
		$this->notes = [];
		$this->css   = '';
		$page        = new Settings( $settings, $this->kit );
		$nodes       = $this->elements_of( $data, null );
		if ( 'popup' === $type ) {
			$popup         = new Node( 'popup' );
			$popup->anchor = $anchor;
			$popup->base( [ 'width' => $page->length( 'width' ) ?? '640px', 'max-width' => '100%' ] );
			$this->sides( $popup, $page, 'padding', 'padding' );
			if ( ! $page->has( 'padding' ) ) {
				$popup->base( [ 'padding-top' => '0', 'padding-right' => '0', 'padding-bottom' => '0', 'padding-left' => '0' ] );
			}
			$this->background( $popup, $page, 'background_' );
			$popup->add( ...$nodes );
			$this->note( 'popup' );
			$nodes = [ $popup ];
		} elseif ( $page->has( 'background_background' ) || $page->has( 'padding' ) ) {
			$body = new Node( 'container' );
			$this->sides( $body, $page, 'padding', 'padding' );
			$this->background( $body, $page, 'background_' );
			$nodes = $body->styles ? [ $body->add( ...$nodes ) ] : $nodes;
		}
		$this->custom_css( $page->text( 'custom_css' ), 'body' );
		if ( '' !== $this->css ) {
			$style       = new Node( 'html', [ 'html' => "<style>\n" . str_ireplace( '</style', '', $this->css ) . '</style>' ] );
			$style->name = 'CSS';
			$nodes[]     = $style;
		}
		$root  = array_map( fn( $node ) => $this->checked( $node )->to_array(), $nodes );
		$notes = [];
		foreach ( $this->notes as $key => $count ) {
			[ $code, $detail ] = explode( '|', $key, 2 );
			$notes[] = compact( 'code', 'detail', 'count' );
		}
		return [ 'root' => $root, 'notes' => $notes ];
	}

	private function note( string $code, string $detail = '' ): void {
		$key = "$code|" . ( '' !== $detail ? $detail : $this->label );
		$this->notes[ $key ] = ( $this->notes[ $key ] ?? 0 ) + 1;
	}

	/** Notes the styles the format does not know, before they are dropped when saving. */
	private function checked( Node $node ): Node {
		$parts = $this->elements->find( $node->type )['styles'] ?? [];
		foreach ( $node->styles as $key => $set ) {
			$part = str_contains( $key, '/' ) ? strstr( $key, '/', true ) : '';
			foreach ( $set as $property => $value ) {
				if ( ! in_array( $property, $parts[ $part ] ?? [], true ) ) {
					unset( $node->styles[ $key ][ $property ] );
				} elseif ( ! $this->elements->valid_style( $property, $value ) ) {
					unset( $node->styles[ $key ][ $property ] );
					$this->note( 'value', mb_substr( "$property: $value", 0, 120 ) );
				}
			}
		}
		$node->styles = array_filter( $node->styles );
		foreach ( $node->children ?? [] as $child ) {
			$this->checked( $child );
		}
		return $node;
	}

	/**
	 * @param array<mixed> $list
	 * @return list<Node>
	 */
	private function elements_of( array $list, ?Node $parent ): array {
		$out = [];
		foreach ( $list as $element ) {
			if ( is_array( $element ) ) {
				array_push( $out, ...$this->element( $element, $parent ) );
			}
		}
		return $out;
	}

	/**
	 * @param array<mixed> $element
	 * @return list<Node>
	 */
	private function element( array $element, ?Node $parent ): array {
		$settings = new Settings( is_array( $element['settings'] ?? null ) ? $element['settings'] : [], $this->kit );
		$children = is_array( $element['elements'] ?? null ) ? $element['elements'] : [];
		$kind     = is_string( $element['elType'] ?? null ) ? $element['elType'] : '';
		$type     = is_string( $element['widgetType'] ?? null ) ? $element['widgetType'] : '';
		$before   = $this->label;
		$this->label = '' !== $type ? $type : $kind;
		if ( str_starts_with( $kind, 'e-' ) || str_starts_with( $type, 'e-' ) ) {
			$node = $this->atomic( '' !== $type ? $type : $kind, $settings, $children );
		} else {
			$this->dynamic( $settings );
			$node = match ( $kind ) {
				'container' => $this->container( $settings, $children, $parent ),
				'section'   => $this->section( $settings, $children, $parent, ! empty( $element['isInner'] ) ),
				'column'    => $this->column( $settings, $children, 100 ),
				default     => $this->widget( $type, $settings, $children, $parent, $element ),
			};
		}
		$this->common( $node, $settings, 'widget' === $kind ? '_' : '', (string) ( is_scalar( $element['id'] ?? null ) ? $element['id'] : '' ) );
		$this->label = $before;
		return [ $node ];
	}

	/* ---------- settings every element has ---------- */

	private function common( Node $node, Settings $s, string $p, string $id ): void {
		$anchor = $s->text( '_element_id' );
		if ( '' !== $anchor ) {
			$node->anchor = $anchor;
		}
		if ( '' !== $s->text( '_title' ) ) {
			$node->name = $s->text( '_title' );
		}
		foreach ( preg_split( '/\s+/', $s->text( "{$p}css_classes" ), -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $class ) {
			$node->classes[] = $class;
		}
		if ( '' !== trim( $s->text( 'custom_css' ) ) && preg_match( '/^[a-z0-9]+$/i', $id ) ) {
			$node->classes[] = "e-$id";
			$this->custom_css( $s->text( 'custom_css' ), ".e-$id.e-$id" );
		}
		foreach ( [ "{$p}animation", 'hover_animation' ] as $key ) {
			if ( $s->has( $key ) && 'none' !== $s->text( $key ) ) {
				$this->note( 'animation' );
			}
		}
		foreach ( $s->values as $key => $value ) {
			if ( ! is_string( $key ) || in_array( $value, [ '', null, [], 'no' ], true ) ) {
				continue;
			}
			if ( preg_match( '/(motion_fx_\w+Effect|motion_fx_motion_fx\w*|_transform_\w+_popover)$/i', $key ) && ! is_array( $value ) ) {
				$this->note( 'animation' );
				break;
			}
		}
		foreach ( $s->values as $key => $value ) {
			// Dropping such a rule silently would show content that was not meant for everyone.
			if ( is_string( $key ) && ! in_array( $value, [ '', null, [], 'no', '[]' ], true ) && preg_match( '/display_conditions|restrict|content_protection$|visibility_(enabled?|conditions?)|condition(s)?_enabled?/i', $key ) ) {
				$this->note( 'condition' );
				break;
			}
		}
		foreach ( array_keys( $s->values ) as $key ) {
			if ( is_string( $key ) && preg_match( '/^(.+)_(laptop|widescreen|tablet_extra|mobile_extra)$/', $key, $m ) && $s->values[ $key ] && ! is_bool( $s->values[ $key ] ) && ( ! is_array( $s->values[ $key ] ) || '' !== ( $s->values[ $key ]['size'] ?? '' ) ) ) {
				$this->note( 'breakpoint', $m[2] );
				break;
			}
		}
		$this->hidden( $node, $s );
	}

	private function custom_css( string $css, string $selector ): void {
		if ( '' === trim( $css ) ) {
			return;
		}
		$this->css .= trim( (string) preg_replace( '/\bselector\b/', $selector, $this->tokens( $css ) ) ) . "\n";
		$this->note( 'css' );
	}

	/** Names of global colors in CSS. */
	private function tokens( string $css ): string {
		return (string) preg_replace_callback( '/var\(\s*--e-global-color-([a-zA-Z0-9_-]+)\s*(,[^)]*)?\)/', fn( $m ) => 'var(--gwb-color-' . Kit::token( $m[1] ) . ')', $css );
	}

	private function hidden( Node $node, Settings $s ): void {
		$hide = [];
		foreach ( [ 'base' => 'desktop', 'md' => 'tablet', 'sm' => 'mobile' ] as $breakpoint => $device ) {
			$hide[ $breakpoint ] = $s->has( "hide_$device" );
		}
		$shown = $node->get( 'display' ) ?: self::DISPLAY[ $node->type ] ?? 'block';
		$now   = false;
		foreach ( $hide as $breakpoint => $hidden ) {
			if ( $hidden !== $now ) {
				$node->css( 'display', $hidden ? 'none' : $shown, $breakpoint );
				$now = $hidden;
			}
		}
	}

	private function sides( Node $node, Settings $s, string $key, string $property, string $part = '' ): void {
		foreach ( Settings::SUFFIX as $breakpoint => $_ ) {
			foreach ( $s->sides( $key, $breakpoint ) as $side => $value ) {
				$node->css( "$property-$side", $value, $breakpoint, $part );
			}
		}
	}

	private function lengths( Node $node, Settings $s, string $key, string $property, string $part = '' ): void {
		foreach ( Settings::SUFFIX as $breakpoint => $_ ) {
			$node->css( $property, $s->length( $key, $breakpoint ), $breakpoint, $part );
		}
	}

	private function color( Node $node, Settings $s, string $key, string $property, string $default = '', string $part = '', string $state = '' ): void {
		$node->css( $property, $s->color( $key, $default ), 'base', $part, $state );
	}

	/** Type settings, own ones or those of the kit. A part cannot have a class, so it gets a copy. */
	private function type( Node $node, Settings $s, string $prefix, string $default = '', string $part = '' ): void {
		$link = $s->link( "{$prefix}_typography" );
		$own  = $s->typography( $prefix );
		$id   = $link ? $link : ( null === $link && ! $own && $this->kit->type_defaults ? $default : '' );
		$font = $this->kit->fonts[ $id ] ?? null;
		if ( $font && '' === $part ) {
			$node->classes[] = $font['class'];
			return;
		}
		foreach ( $font ? $font['styles'] : $own as $breakpoint => $set ) {
			foreach ( $set as $property => $value ) {
				$node->css( $property, $value, $breakpoint, $part );
			}
		}
	}

	/** Where widgets do not use the colors and fonts of the kit, those for headings and texts apply. */
	private function theme( Node $node, string $name ): void {
		if ( ! $this->kit->defaults ) {
			$this->color( $node, $this->kit->settings, "{$name}_color", 'color' );
		}
		if ( ! $this->kit->type_defaults && ! $node->classes && '' === $node->get( 'font-size' ) && '' === $node->get( 'font-family' ) ) {
			$this->type( $node, $this->kit->settings, "{$name}_typography" );
		}
	}

	/** Whether the text has a line height, its own or the one of its class. */
	private function has_line_height( Node $node ): bool {
		foreach ( $this->kit->fonts as $font ) {
			if ( in_array( $font['class'], $node->classes, true ) && isset( $font['styles']['base']['line-height'] ) ) {
				return true;
			}
		}
		return '' !== $node->get( 'line-height' );
	}

	private function text_align( Node $node, Settings $s, string $key, string $part = '', string $default = '' ): void {
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$value = $s->text( $key . $suffix, 'base' === $breakpoint ? $default : '' );
			$node->css( 'text-align', [ 'left' => 'start', 'right' => 'end' ][ $value ] ?? $value, $breakpoint, $part );
		}
	}

	/** Places an element that is not as wide as its surroundings. */
	private function align( Node $node, Settings $s, string $key, ?Node $parent, string $default = '' ): void {
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$value = $s->text( $key . $suffix, 'base' === $breakpoint ? $default : '' );
			if ( 'justify' === $value ) {
				$node->css( 'width', '100%', $breakpoint )->css( 'text-align', 'center', $breakpoint );
			} elseif ( '' !== $value && ! self::is_row( $parent ) ) {
				$node->css( 'align-self', [ 'left' => 'flex-start', 'start' => 'flex-start', 'center' => 'center', 'right' => 'flex-end', 'end' => 'flex-end' ][ $value ] ?? '', $breakpoint );
			}
		}
		if ( self::is_row( $parent ) && '' === $node->get( 'align-self' ) ) {
			$node->css( 'align-self', 'auto' );
		}
	}

	private static function is_row( ?Node $parent ): bool {
		return $parent && ( 'grid' === $parent->type || str_starts_with( $parent->get( 'flex-direction' ), 'row' ) );
	}

	private function border( Node $node, Settings $s, string $prefix, string $radius, string $part = '', string $state = '' ): void {
		$style = $s->text( "{$prefix}_border" );
		if ( '' !== $style && ! in_array( $style, [ 'none', 'default' ], true ) ) {
			$node->css( 'border-style', in_array( $style, [ 'solid', 'dashed', 'dotted', 'double' ], true ) ? $style : 'solid', 'base', $part, $state );
			$widths = $s->sides( "{$prefix}_width" ) ?: array_fill_keys( [ 'top', 'right', 'bottom', 'left' ], '1px' );
			foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
				$node->css( "border-$side-width", $widths[ $side ] ?? '0', 'base', $part, $state );
			}
			foreach ( [ 'md', 'sm' ] as $breakpoint ) {
				foreach ( $s->sides( "{$prefix}_width", $breakpoint ) as $side => $width ) {
					$node->css( "border-$side-width", $width, $breakpoint, $part, $state );
				}
			}
			$this->color( $node, $s, "{$prefix}_color", 'border-color', '', $part, $state );
		} elseif ( 'none' === $style ) {
			$node->css( 'border-style', 'none', 'base', $part, $state );
		}
		foreach ( Settings::SUFFIX as $breakpoint => $_ ) {
			$node->css( 'border-radius', $s->radius( $radius, $breakpoint ), $breakpoint, $part, $state );
		}
	}

	private function background( Node $node, Settings $s, string $p, string $state = '', string $default = '' ): void {
		$kind = $s->text( "{$p}background" );
		// A color stays in effect even where only the global one was chosen.
		$this->color( $node, $s, "{$p}color", 'background-color', $default, '', $state );
		$overlay = '' === $state ? $this->overlay( $node, $s, $p ) : '';
		$before  = '';
		foreach ( '' === $state ? Settings::SUFFIX : [ 'base' => '' ] as $breakpoint => $suffix ) {
			$own   = '';
			$image = $s->values[ "{$p}image$suffix" ] ?? null;
			if ( 'gradient' === $kind ) {
				$own = '' === $suffix || isset( $s->values[ "{$p}gradient_angle$suffix" ] ) ? $this->gradient( $s, $p, 1.0, $suffix ) : '';
			} elseif ( in_array( $kind, [ 'classic', 'video', 'slideshow' ], true ) || $s->has( "{$p}image" ) ) {
				$url = is_array( $image ) && is_string( $image['url'] ?? null ) ? $image['url'] : '';
				if ( 'slideshow' === $kind && '' === $suffix ) {
					$url = (string) ( Settings::items( $s->values, "{$p}slideshow_gallery" )[0]['url'] ?? '' );
					$this->note( 'slideshow' );
				}
				$own = '' !== $url ? 'url("' . str_replace( [ ' ', '"', '(', ')' ], [ '%20', '%22', '%28', '%29' ], $url ) . '")' : '';
			}
			if ( 'base' === $breakpoint || '' !== $own ) {
				$before = '' !== $own ? $own : $before;
				$node->css( 'background-image', implode( ', ', array_filter( [ $overlay, $before ] ) ), $breakpoint, '', $state );
			}
			if ( 'gradient' === $kind || '' === $before ) {
				continue;
			}
			$size = $s->text( "{$p}size$suffix" );
			$node->css( 'background-size', in_array( $size, [ 'cover', 'contain', 'auto' ], true ) ? $size : '', $breakpoint );
			if ( 'initial' === $size && $s->has( "{$p}bg_width" ) ) {
				$this->note( 'background' );
			}
			$position = $s->text( "{$p}position$suffix" );
			if ( 'initial' === $position ) {
				$this->note( 'background' );
				$position = 'center center';
			}
			$node->css( 'background-position', self::position( $position ), $breakpoint );
			$repeat = $s->text( "{$p}repeat$suffix" );
			$node->css( 'background-repeat', in_array( $repeat, [ 'no-repeat', 'repeat', 'repeat-x', 'repeat-y' ], true ) ? $repeat : '', $breakpoint );
			$node->css( 'background-attachment', 'fixed' === $s->text( "{$p}attachment" ) && 'base' === $breakpoint ? 'fixed' : '', $breakpoint );
		}
		if ( 'video' === $kind && '' === $state ) {
			$this->video_background( $node, $s, $p );
		}
	}

	private static function position( string $value ): string {
		$words = array_values( array_diff( explode( ' ', $value ), [ 'center', '' ] ) );
		if ( ! $words ) {
			return '' === $value ? '' : 'center';
		}
		return 2 === count( $words ) && in_array( $words[0], [ 'top', 'bottom' ], true ) ? "$words[1] $words[0]" : implode( ' ', $words );
	}

	private function gradient( Settings $s, string $p, float $opacity = 1.0, string $suffix = '' ): string {
		$stops = [];
		foreach ( [ 'color' => 0, 'color_b' => 100 ] as $key => $place ) {
			$color   = 1.0 === $opacity ? $s->color( $p . $key ) : $s->color( $p . $key, '', $opacity );
			$stop    = $s->values[ "$p{$key}_stop$suffix" ] ?? $s->values[ "$p{$key}_stop" ] ?? null;
			$stops[] = ( $color ?? ( 'color_b' === $key ? '#f2295b' : 'transparent' ) ) . ' ' . ( is_array( $stop ) && is_numeric( $stop['size'] ?? null ) ? max( 0, min( 100, (int) round( (float) $stop['size'] ) ) ) : $place ) . '%';
		}
		$angle = $s->values[ "{$p}gradient_angle$suffix" ] ?? null;
		$angle = is_array( $angle ) && is_numeric( $angle['size'] ?? null ) ? ( ( (int) round( (float) $angle['size'] ) % 360 ) + 360 ) % 360 : 180;
		return ( 'radial' === $s->text( "{$p}gradient_type" ) ? 'radial-gradient(circle' : "linear-gradient({$angle}deg" ) . ', ' . implode( ', ', $stops ) . ')';
	}

	/** A colored layer above the background. A picture as overlay becomes an element behind the content. */
	private function overlay( Node $node, Settings $s, string $p ): string {
		$o    = "{$p}overlay_";
		$kind = $s->text( "{$o}background" );
		if ( '' === $kind || 'background_' !== $p ) {
			return '';
		}
		$opacity = $s->values[ "{$o}opacity" ] ?? null;
		$opacity = is_array( $opacity ) && is_numeric( $opacity['size'] ?? null ) ? (float) $opacity['size'] : 0.5;
		$image   = $s->values[ "{$o}image" ]['url'] ?? '';
		if ( 'classic' === $kind && $image || 'video' === $s->text( "{$p}background" ) ) {
			$layer = self::layer( new Node( 'container' ) );
			$this->background( $layer, $s, $o );
			$node->add( $layer->css( 'opacity', Settings::number( $opacity ) ) );
			$node->base( [ 'position' => 'relative', 'z-index' => '0' ] );
			return '';
		}
		if ( 'gradient' === $kind ) {
			return $this->gradient( $s, $o, $opacity );
		}
		$color = $s->color( "{$o}color", '', $opacity );
		return $color && 'transparent' !== $color ? "linear-gradient(0deg, $color, $color)" : '';
	}

	/** Lays an element behind the content of its container. */
	private static function layer( Node $node ): Node {
		return $node->base( [ 'position' => 'absolute', 'top' => '0', 'left' => '0', 'width' => '100%', 'height' => '100%', 'z-index' => '-1' ] );
	}

	private function video_background( Node $node, Settings $s, string $p ): void {
		$url = $s->text( "{$p}video_link" );
		if ( preg_match( '/\.(mp4|webm|ogv|m4v|mov)(\?|$)/i', $url ) ) {
			$video = self::layer( new Node( 'video', [ 'file' => $url, 'loop' => '1' ] ) )->base( [ 'object-fit' => 'cover', 'max-width' => 'none' ] );
			// Later layers lie above, so the video goes first.
			$node->children = [ $video, ...( $node->children ?? [] ) ];
			$node->base( [ 'position' => 'relative', 'z-index' => '0' ] );
		} elseif ( '' !== $url ) {
			$this->note( 'video' );
		}
		$fallback = $s->values[ "{$p}video_fallback" ]['url'] ?? '';
		if ( is_string( $fallback ) && '' !== $fallback ) {
			$node->base( [ 'background-image' => 'url("' . str_replace( [ ' ', '"', '(', ')' ], [ '%20', '%22', '%28', '%29' ], $fallback ) . '")', 'background-size' => 'cover', 'background-position' => 'center' ] );
		}
	}

	/** Spacing, background, border and shadow. Widgets have an underscore before the names, containers not. */
	private function box( Node $node, Settings $s, string $p ): void {
		$this->sides( $node, $s, "{$p}margin", 'margin' );
		$this->sides( $node, $s, "{$p}padding", 'padding' );
		$this->background( $node, $s, "{$p}background_" );
		if ( $s->has( "{$p}background_hover_background" ) ) {
			$this->background( $node, $s, "{$p}background_hover_", 'hover' );
		}
		$this->border( $node, $s, "{$p}border", "{$p}border_radius" );
		$this->border( $node, $s, "{$p}border_hover", "{$p}border_radius_hover", '', 'hover' );
		$node->css( 'box-shadow', $s->shadow( "{$p}box_shadow_box_shadow" ) );
		$node->css( 'box-shadow', $s->shadow( "{$p}box_shadow_hover_box_shadow" ), 'base', '', 'hover' );
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$node->css( 'z-index', $s->text( "{$p}z_index$suffix" ), $breakpoint );
			$self = $s->text( "_flex_align_self$suffix" );
			$node->css( 'align-self', [ 'start' => 'flex-start', 'end' => 'flex-end' ][ $self ] ?? $self, $breakpoint );
			$order = $s->text( "_flex_order$suffix" );
			$node->css( 'order', [ 'start' => '-99', 'end' => '99', 'custom' => $s->text( "_flex_order_custom$suffix" ) ][ $order ] ?? '', $breakpoint );
			[ $grow, $shrink ] = [ 'none' => [ '0', '0' ], 'grow' => [ '1', '0' ], 'shrink' => [ '0', '1' ], 'custom' => [ $s->text( "_flex_grow$suffix", '0' ), $s->text( "_flex_shrink$suffix", '1' ) ] ][ $s->text( "_flex_size$suffix" ) ] ?? [ '', '' ];
			$node->css( 'flex-grow', $grow, $breakpoint )->css( 'flex-shrink', $shrink, $breakpoint );
		}
		$position = $s->text( "{$p}position" );
		if ( in_array( $position, [ 'absolute', 'fixed' ], true ) ) {
			$node->css( 'position', $position );
			foreach ( Settings::SUFFIX as $breakpoint => $_ ) {
				$end = 'end' === $s->text( '_offset_orientation_h' );
				$node->css( $end ? 'right' : 'left', $s->length( $end ? '_offset_x_end' : '_offset_x', $breakpoint ) ?? ( 'base' === $breakpoint ? '0' : null ), $breakpoint );
				$end = 'end' === $s->text( '_offset_orientation_v' );
				$node->css( $end ? 'bottom' : 'top', $s->length( $end ? '_offset_y_end' : '_offset_y', $breakpoint ) ?? ( 'base' === $breakpoint ? '0' : null ), $breakpoint );
			}
		}
		if ( 'top' === $s->text( 'sticky' ) ) {
			$node->base( [ 'position' => 'sticky', 'top' => Settings::number( (float) $s->text( 'sticky_offset', '0' ) ) . ( $s->text( 'sticky_offset' ) ? 'px' : '' ), 'z-index' => $node->get( 'z-index' ) ?: '9' ] );
			$on = $s->values['sticky_on'] ?? null;
			if ( is_array( $on ) ) {
				foreach ( [ 'md' => 'tablet', 'sm' => 'mobile' ] as $breakpoint => $device ) {
					$node->css( 'position', in_array( $device, $on, true ) ? ( 'sm' === $breakpoint ? 'sticky' : '' ) : 'relative', $breakpoint );
				}
			}
		} elseif ( $s->has( 'sticky' ) ) {
			$this->note( 'sticky' );
		}
	}

	/** Box and width of a widget. */
	private function outside( Node $node, Settings $s, ?Node $parent ): Node {
		$this->box( $node, $s, '_' );
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$width = $s->text( "_element_width$suffix" );
			$node->css( 'width', match ( $width ) {
				'inherit' => '100%',
				'initial' => $s->length( '_element_custom_width', $breakpoint ),
				'auto'    => 'auto',
				default   => 'base' !== $breakpoint ? $s->length( '_element_custom_width', $breakpoint ) : null,
			}, $breakpoint );
			if ( 'auto' === $width && ! self::is_row( $parent ) && '' === $node->get( 'align-self', $breakpoint ) ) {
				$node->css( 'align-self', 'flex-start', $breakpoint );
			}
		}
		// Where the parent does not stretch its children, Elementor still gives widgets the full width.
		if ( $parent && ! self::is_row( $parent ) && ! in_array( $parent->get( 'align-items' ), [ '', 'stretch' ], true ) && '' === $node->get( 'width' ) && '' === $node->get( 'align-self' ) ) {
			$node->css( 'width', '100%' );
		}
		$width = '';
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$width = $node->get( 'width', $breakpoint ) ?: $width;
			// Margins of a widget count towards its full width.
			$margins = [ $node->get( 'margin-left', $breakpoint ), $node->get( 'margin-right', $breakpoint ) ];
			if ( '100%' === $width && ! self::is_row( $parent ) && (float) $margins[0] + (float) $margins[1] > 0 ) {
				$node->css( 'width', 'auto', $breakpoint )->css( 'align-self', 'stretch', $breakpoint );
			}
		}
		if ( preg_match( '/^(\d+)(?:\.\d+)?%$/D', $node->get( 'width' ), $wide ) && $wide[1] > 100 && '' === $node->get( 'width', 'sm' ) ) {
			$node->css( 'width', '100%', 'sm' );
		}
		return $node;
	}

	/* ---------- containers ---------- */

	/** @param array<mixed> $children */
	private function container( Settings $s, array $children, ?Node $parent ): Node {
		$grid  = 'grid' === $s->text( 'container_type' );
		$outer = new Node( $grid ? 'grid' : 'container' );
		$tag   = $s->text( 'html_tag' );
		if ( 'a' === $tag ) {
			$this->note( 'link' );
		} elseif ( in_array( $tag, $grid ? [ 'section' ] : [ 'section', 'header', 'footer', 'main', 'article', 'aside', 'nav' ], true ) ) {
			$outer->props['tag'] = $tag;
		}
		$outer->base( array_fill_keys( [ 'padding-top', 'padding-right', 'padding-bottom', 'padding-left' ], '10px' ) );
		if ( $parent && ( self::is_row( $parent ) && 'grid' !== $parent->type || ! in_array( $parent->get( 'align-items' ), [ '', 'stretch' ], true ) ) ) {
			$outer->base( [ 'width' => '100%' ] );
		}
		$full = 'full' === $s->text( 'content_width', 'boxed' );
		if ( $full ) {
			$this->lengths( $outer, $s, 'width', 'width' );
			$narrow = [ $outer->get( 'width' ), $outer->get( 'width', 'md' ) ];
			if ( array_diff( $narrow, [ '', '100%' ] ) && '' === $outer->get( 'width', 'sm' ) ) {
				$outer->css( 'width', '100%', 'sm' );
			}
		}
		$this->lengths( $outer, $s, 'min_height', 'min-height' );
		$node = $outer;
		if ( ! $full && ( ! $parent || $s->has( 'boxed_width' ) ) ) {
			$node = $this->boxed( $outer, $s, 'boxed_width', $grid, '' );
		}
		if ( $grid ) {
			$this->grid( $node, $s );
		} else {
			$this->flex( $node, $s );
		}
		$this->box( $outer, $s, '' );
		if ( 'auto' !== $s->text( 'overflow' ) ) {
			$outer->css( 'overflow', $s->text( 'overflow' ) );
		} else {
			$outer->css( 'overflow', 'auto' );
		}
		if ( $node !== $outer && ! $this->painted( $outer ) ) {
			$node = $this->merged( $outer, $node );
			$outer = $node;
		}
		$node->add( ...$this->elements_of( $children, $node ) );
		return $outer;
	}

	/** Content no wider than the page inside an element that fills the window. */
	private function boxed( Node $outer, Settings $s, string $key, bool $grid, string $inner_type ): Node {
		$inner = new Node( '' !== $inner_type ? $inner_type : ( $grid ? 'grid' : 'container' ) );
		$inner->base( [ 'width' => '100%', 'max-width' => $s->length( $key ) ?? $this->kit->width() ] );
		foreach ( [ 'md', 'sm' ] as $breakpoint ) {
			$inner->css( 'max-width', $s->length( $key, $breakpoint ), $breakpoint );
		}
		if ( $grid ) {
			$outer->type = 'container';
		}
		$outer->base( [ 'align-items' => 'center' ] );
		if ( $outer->get( 'min-height' ) ) {
			$inner->base( [ 'flex-grow' => '1' ] );
		}
		$outer->add( $inner );
		return $inner;
	}

	/** Whether the full width is visible, so that two elements are needed. */
	private function painted( Node $node ): bool {
		foreach ( $node->styles as $set ) {
			foreach ( $set as $property => $value ) {
				if ( preg_match( '/^(background-|border-|box-shadow|overflow|position|min-height|margin-(left|right)|width)/', $property ) && ! ( 'width' === $property && '100%' === $value ) ) {
					return true;
				}
			}
		}
		return count( $node->children ?? [] ) > 1;
	}

	/** One element instead of two: the inner one takes over the spacing and grows by it. */
	private function merged( Node $outer, Node $inner ): Node {
		$padding = [ $outer->get( 'padding-left' ), $outer->get( 'padding-right' ) ];
		$width   = $inner->get( 'max-width' );
		if ( str_ends_with( $width, 'px' ) ) {
			$width = Settings::number( (float) $width + array_sum( array_map( fn( $side ) => str_ends_with( $side, 'px' ) ? (float) $side : 0, $padding ) ) ) . 'px';
		}
		$inner->base( [ 'max-width' => $width, 'margin-left' => 'auto', 'margin-right' => 'auto' ] );
		foreach ( $outer->styles as $key => $set ) {
			unset( $set['align-items'] );
			$inner->styles[ $key ] = ( $inner->styles[ $key ] ?? [] ) + $set;
		}
		$inner->props += $outer->props;
		return $inner;
	}

	private function flex( Node $node, Settings $s ): void {
		$row = str_starts_with( $s->text( 'flex_direction', 'column' ), 'row' );
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$node->css( 'flex-direction', $s->text( "flex_direction$suffix" ), $breakpoint );
			foreach ( [ 'flex_justify_content' => 'justify-content', 'flex_align_items' => 'align-items' ] as $key => $property ) {
				$value = $s->text( $key . $suffix );
				$node->css( $property, [ 'start' => 'flex-start', 'end' => 'flex-end' ][ $value ] ?? $value, $breakpoint );
			}
			$node->css( 'flex-wrap', $s->text( "flex_wrap$suffix" ), $breakpoint );
			$this->gap( $node, $s->values[ "flex_gap$suffix" ] ?? null, $breakpoint );
		}
		if ( $row && ! $s->has( 'flex_wrap_mobile' ) ) {
			$node->css( 'flex-wrap', 'wrap', 'sm' );
		}
	}

	private function gap( Node $node, mixed $value, string $breakpoint ): void {
		$value = new Settings( [ 'row' => null, 'column' => null ] + ( is_array( $value ) ? $value : [] ), $this->kit );
		$unit  = $value->text( 'unit', 'px' );
		foreach ( [ 'row', 'column' ] as $axis ) {
			$size = $value->text( $axis, $value->text( 'size' ) );
			$node->css( "$axis-gap", is_numeric( $size ) ? Settings::number( (float) $size ) . $unit : ( 'base' === $breakpoint ? $this->kit->gap()[ $axis ] : null ), $breakpoint );
		}
	}

	private function grid( Node $node, Settings $s ): void {
		$start = [ 'base' => 'repeat(3, minmax(0, 1fr))', 'md' => null, 'sm' => 'minmax(0, 1fr)' ];
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$columns = $s->values[ "grid_columns_grid$suffix" ] ?? null;
			$size    = is_array( $columns ) ? trim( (string) ( is_scalar( $columns['size'] ?? '' ) ? $columns['size'] ?? '' : '' ) ) : '';
			$tracks  = preg_match( '/^[0-9]{1,2}$/', $size ) ? ( '1' === $size ? 'minmax(0, 1fr)' : "repeat($size, minmax(0, 1fr))" ) : $size;
			$node->css( 'grid-template-columns', '' !== $tracks ? $tracks : $start[ $breakpoint ], $breakpoint );
			$this->gap( $node, $s->values[ "grid_gaps$suffix" ] ?? null, $breakpoint );
			$value = $s->text( "grid_align_items$suffix" );
			$node->css( 'align-items', [ 'start' => 'flex-start', 'end' => 'flex-end' ][ $value ] ?? $value, $breakpoint );
		}
	}

	/** @param array<mixed> $children */
	private function section( Settings $s, array $children, ?Node $parent, bool $inner ): Node {
		$columns = array_values( array_filter( $children, 'is_array' ) );
		$outer   = new Node( 'container' );
		if ( in_array( $s->text( 'html_tag', 'section' ), [ 'section', 'header', 'footer', 'main', 'article', 'aside', 'nav' ], true ) && ! $inner ) {
			$outer->props['tag'] = $s->text( 'html_tag', 'section' );
		}
		$heights = [ 'full' => '100vh', 'min-height' => $s->length( 'custom_height' ) ?? '400px' ];
		$height  = $heights[ $s->text( 'height' ) ] ?? null;
		$middle  = [ 'top' => 'flex-start', 'middle' => 'center', 'bottom' => 'flex-end' ][ $s->text( 'column_position', $height ? 'middle' : '' ) ] ?? '';
		$outer->css( 'min-height', $height );
		if ( 'min-height' === $s->text( 'height' ) ) {
			foreach ( [ 'md', 'sm' ] as $breakpoint ) {
				$outer->css( 'min-height', $s->length( 'custom_height', $breakpoint ), $breakpoint );
			}
		}
		$this->box( $outer, $s, '' );
		foreach ( [ 'color_text' => 'color' ] as $key => $property ) {
			$this->color( $outer, $s, $key, $property );
		}
		$this->text_align( $outer, $s, 'text_align' );
		$gutter = self::GAPS[ $s->text( 'gap', 'default' ) ] ?? ( 'custom' === $s->text( 'gap' ) ? (int) $s->length( 'gap_columns_custom' ) : 10 );
		$boxed  = 'full_width' !== $s->text( 'layout', 'boxed' ) && ! $inner;
		$align  = [ 'top' => 'flex-start', 'middle' => 'center', 'bottom' => 'flex-end', 'space-between' => 'space-between', 'space-around' => 'space-around', 'space-evenly' => 'space-evenly' ][ $s->text( 'content_position' ) ] ?? '';

		if ( 1 === count( $columns ) ) {
			$column = $this->element( $columns[0], $outer )[0] ?? null;
			if ( $column ) {
				$this->gutter( $column, new Settings( (array) ( $columns[0]['settings'] ?? [] ), $this->kit ), $gutter );
				if ( '100%' === $column->get( 'width' ) ) {
					unset( $column->styles['base']['width'], $column->styles['sm']['width'] );
				}
				$column->css( 'justify-content', $column->get( 'justify-content' ) ?: $align );
				if ( $boxed ) {
					$column->base( [ 'width' => $column->get( 'width' ) ?: '100%', 'max-width' => $s->length( 'content_width' ) ?? $this->kit->width() ] );
					$outer->base( [ 'align-items' => 'center' ] );
				}
				if ( $height ) {
					'' === $middle || 'stretch' === $s->text( 'column_position' ) ? $column->base( [ 'flex-grow' => '1' ] ) : $outer->base( [ 'justify-content' => $middle ] );
				}
				if ( ! $this->painted( $outer ) && ! $outer->children ) {
					if ( $boxed && ! $this->painted( $column ) && '' === $column->get( 'margin-top' ) && '' === $column->get( 'margin-bottom' ) && '' === $outer->get( 'padding-left' ) && '' === $outer->get( 'padding-right' ) && ! isset( $outer->styles['md']['padding-left'] ) && ! isset( $outer->styles['sm']['padding-left'] ) && ! isset( $outer->styles['md']['padding-top'] ) && ! isset( $outer->styles['sm']['padding-top'] ) ) {
						// A plain section with one plain column is a single element.
						foreach ( [ 'top', 'bottom' ] as $side ) {
							$sum = (float) $outer->get( "padding-$side" ) + (float) $column->get( "padding-$side" );
							if ( ! preg_match( '/[^px0-9.]/', $outer->get( "padding-$side" ) . $column->get( "padding-$side" ) ) ) {
								$column->css( "padding-$side", $sum ? Settings::number( $sum ) . 'px' : '0' );
								unset( $outer->styles['base'][ "padding-$side" ] );
							}
						}
						if ( '' === $outer->get( 'padding-top' ) && '' === $outer->get( 'padding-bottom' ) ) {
							unset( $outer->styles['base']['align-items'] );
							$column->base( [ 'margin-left' => 'auto', 'margin-right' => 'auto' ] );
							foreach ( $outer->styles as $key => $set ) {
								$column->styles[ $key ] = ( $column->styles[ $key ] ?? [] ) + $set;
							}
							$column->props += $outer->props;
							return $column;
						}
					}
				}
				$outer->add( $column );
			}
			return $outer;
		}

		$row = $boxed || $outer->children ? new Node( 'container' ) : $outer;
		if ( $row !== $outer ) {
			$row->base( [ 'width' => '100%' ] );
			if ( $boxed ) {
				$row->base( [ 'max-width' => $s->length( 'content_width' ) ?? $this->kit->width() ] );
			}
			$outer->base( [ 'align-items' => 'center' ] )->add( $row );
			if ( $height ) {
				'' === $middle ? $row->base( [ 'flex-grow' => '1' ] ) : $outer->base( [ 'justify-content' => $middle ] );
			}
		}
		$row->base( [ 'flex-direction' => 'row', 'row-gap' => '0', 'column-gap' => '0', 'align-items' => $row === $outer && $height && $middle ? $middle : '' ] );
		$wrap = [ 'sm' => true ];
		foreach ( $columns as $column ) {
			$settings   = new Settings( (array) ( $column['settings'] ?? [] ), $this->kit );
			$wrap['md'] = ( $wrap['md'] ?? false ) || $settings->has( '_inline_size_tablet' );
			foreach ( $this->element( $column, $row ) as $node ) {
				$this->gutter( $node, $settings, $gutter );
				$node->css( 'justify-content', $node->get( 'justify-content' ) ?: $align );
				$row->add( $node );
			}
		}
		foreach ( array_filter( $wrap ) as $breakpoint => $_ ) {
			$row->css( 'flex-wrap', 'wrap', $breakpoint );
		}
		foreach ( [ 'md' => 'tablet', 'sm' => 'mobile' ] as $breakpoint => $device ) {
			if ( $s->has( "reverse_order_$device" ) ) {
				$row->css( 'flex-direction', 'row-reverse', $breakpoint )->css( 'flex-wrap', 'wrap', $breakpoint );
				if ( 'sm' === $breakpoint ) {
					$row->css( 'flex-direction', 'column-reverse', 'sm' );
				}
			}
		}
		return $outer;
	}

	private function gutter( Node $column, Settings $s, int $gutter ): void {
		foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
			if ( '' === $column->get( "padding-$side" ) ) {
				$column->css( "padding-$side", $gutter ? "{$gutter}px" : '0' );
			}
		}
	}

	/** @param array<mixed> $children */
	private function column( Settings $s, array $children, int $size ): Node {
		$node = new Node( 'container' );
		$own  = $s->values['_inline_size'] ?? null;
		$node->css( 'width', Settings::number( is_numeric( $own ) ? (float) $own : ( is_numeric( $s->values['_column_size'] ?? null ) ? (float) $s->values['_column_size'] : $size ) ) . '%' );
		$tablet = $s->text( '_inline_size_tablet' );
		$phone  = $s->text( '_inline_size_mobile' );
		$node->css( 'width', is_numeric( $tablet ) ? Settings::number( (float) $tablet ) . '%' : '', 'md' );
		$node->css( 'width', is_numeric( $phone ) ? Settings::number( (float) $phone ) . '%' : '100%', 'sm' );
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$node->css( 'justify-content', [ 'top' => 'flex-start', 'center' => 'center', 'bottom' => 'flex-end', 'space-between' => 'space-between', 'space-around' => 'space-around', 'space-evenly' => 'space-evenly' ][ $s->text( "content_position$suffix" ) ] ?? '', $breakpoint );
		}
		$space = $s->text( 'space_between_widgets' );
		$node->css( 'row-gap', is_numeric( $space ) ? Settings::number( (float) $space ) . ( (float) $space ? 'px' : '' ) : $this->kit->gap()['row'] );
		$this->box( $node, $s, '' );
		$this->color( $node, $s, 'color_text', 'color' );
		$this->text_align( $node, $s, 'text_align' );
		return $node->add( ...$this->elements_of( $children, $node ) );
	}

	/* ---------- widgets ---------- */

	/**
	 * @param array<mixed> $children
	 * @param array<mixed> $element
	 */
	private function widget( string $type, Settings $s, array $children, ?Node $parent, array $element ): Node {
		$node = match ( $type ) {
			'heading', 'theme-post-title', 'theme-page-title', 'theme-archive-title', 'theme-site-title', 'woocommerce-product-title' => $this->heading( $type, $s ),
			'text-editor', 'theme-post-excerpt', 'theme-archive-description' => $this->text( $type, $s ),
			'image', 'theme-site-logo', 'theme-post-featured-image' => $this->image( $type, $s, $parent ),
			'button'                              => $this->button( $s, $parent ),
			'icon-list'                           => $this->icon_list( $s, $parent ),
			'icon-box', 'image-box'               => $this->box_widget( $type, $s ),
			'icon'                                => $this->icon( $s, $parent ),
			'social-icons'                        => $this->social( $s, $parent ),
			'divider'                             => $this->divider( $s, $parent ),
			'spacer'                              => $this->spacer( $s ),
			'menu-anchor'                         => $this->anchor( $s ),
			'video'                               => $this->video( $s ),
			'html'                                => new Node( 'html', [ 'html' => $this->tokens( $s->text( 'html' ) ) ] ),
			'shortcode'                           => new Node( 'shortcode', [ 'text' => $s->text( 'shortcode' ) ] ),
			'google_maps'                         => $this->map( $s ),
			'form'                                => $this->form( $s ),
			'search-form', 'search'               => $this->search( $s ),
			'accordion', 'toggle', 'tabs'         => $this->accordion( $type, $s ),
			'nested-accordion', 'nested-tabs'     => $this->nested( $type, $s, $children ),
			'image-gallery', 'gallery', 'image-carousel', 'media-carousel' => $this->gallery( $type, $s ),
			'slides', 'testimonial-carousel', 'reviews' => $this->slides( $type, $s ),
			'nested-carousel'                     => ( $this->carousel( $s ) )->add( ...$this->elements_of( $children, null ) ),
			'testimonial'                         => $this->testimonial( $s ),
			'call-to-action', 'flip-box'          => $this->call( $type, $s ),
			'price-table'                         => $this->price( $s ),
			'counter'                             => $this->counter( $s ),
			'animated-headline'                   => $this->headline( $s ),
			'blockquote', 'alert'                 => $this->quote( $type, $s ),
			'nav-menu', 'mega-menu', 'wp-widget-nav_menu', 'navigation-menu' => $this->menu( $type, $s, $parent ),
			'posts', 'archive-posts', 'loop-grid', 'loop-carousel', 'portfolio', 'recent-posts' => $this->posts( $type, $s ),
			'theme-post-content'                  => new Node( 'content' ),
			'post-comments'                       => new Node( 'comments' ),
			'post-info'                           => $this->post_info( $s ),
			'template', 'global'                  => $this->part( $s, $element ),
			default                               => $this->shop( $type, $s ),
		};
		if ( ! $node ) {
			$node       = new Node( 'container' );
			$node->name = "Elementor: $type";
			$this->note( 'widget', $type );
			$node->add( ...$this->elements_of( $children, $node ) );
		}
		return $this->outside( $node, $s, $parent );
	}

	private static function level( string $value, string $default ): string {
		$value = strtolower( $value );
		return in_array( $value, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ], true ) ? $value : ( 'span' === $value ? 'div' : $default );
	}

	/** @return array{margin-top: string, margin-bottom: string} Themes give headings space of their own. */
	private static function flat(): array {
		return [ 'margin-top' => '0', 'margin-bottom' => '0' ];
	}

	private function heading( string $type, Settings $s ): Node {
		$field = [ 'theme-post-title' => 'post.title', 'theme-page-title' => 'post.title', 'woocommerce-product-title' => 'post.title', 'theme-archive-title' => 'archive.title', 'theme-site-title' => 'site.name' ][ $type ] ?? '';
		$node  = new Node( 'heading', [
			'text'  => '' !== $field ? '{{' . $field . '}}' : $this->tokens( $s->text( 'title' ) ),
			'level' => self::level( $s->text( 'header_size' ), 'heading' === $type || 'theme-site-title' === $type ? 'h2' : 'h1' ),
		] );
		$link = $s->target();
		if ( 'theme-site-title' === $type && '' === $link['url'] ) {
			$link = [ 'url' => '{{site.url}}' ];
		}
		if ( '' !== $link['url'] ) {
			$node->props['link'] = $link;
		}
		$node->base( self::flat() );
		$this->type( $node, $s, 'typography', 'primary' );
		$this->theme( $node, $node->props['level'] );
		if ( ! $this->has_line_height( $node ) ) {
			$node->css( 'line-height', '1' );
		}
		$this->color( $node, $s, 'title_color', 'color', 'primary' );
		$this->color( $node, $s, 'title_hover_color', 'color', '', '', 'hover' );
		$this->text_align( $node, $s, 'align' );
		$node->css( 'text-shadow', $s->shadow( 'text_shadow_text_shadow', true ) );
		return $node;
	}

	private function rich( string $html ): string {
		$html = $this->tokens( $html );
		$html = (string) preg_replace( '/--e-global-typography-[a-z0-9_-]+\s*:[^;"\']*;?/i', '', $html );
		// Emoji arrive as pictures from a foreign server when a text was pasted.
		$html = (string) preg_replace( '~<img[^>]*src="https?://s\.w\.org/images/core/emoji/[^>]*alt="([^"]*)"[^>]*>~i', '$1', $html );
		$html = (string) preg_replace( '~<img[^>]*alt="([^"]*)"[^>]*src="https?://s\.w\.org/images/core/emoji/[^>]*>~i', '$1', $html );
		$html = trim( $html );
		return '' === $html || preg_match( '~<(p|div|h[1-6]|ul|ol|table|blockquote|figure|section|pre|hr)[\s>/]~i', $html ) ? $html : "<p>$html</p>";
	}

	private function text( string $type, Settings $s ): Node {
		$field = [ 'theme-post-excerpt' => 'post.excerpt', 'theme-archive-description' => 'archive.description' ][ $type ] ?? '';
		$node  = new Node( 'text', [ 'text' => '' !== $field ? '<p>{{' . $field . '}}</p>' : $this->rich( $s->text( 'editor' ) ) ] );
		if ( preg_match( '~<(a|h[1-6])[\s>]~i', $node->props['text'] ) ) {
			$node->classes[] = 'e-html';
		}
		$this->type( $node, $s, 'typography', 'text' );
		$this->theme( $node, 'body' );
		$this->color( $node, $s, 'text_color', 'color', 'text' );
		$this->text_align( $node, $s, 'align' );
		$node->css( 'text-shadow', $s->shadow( 'text_shadow_text_shadow', true ) );
		if ( 'yes' === $s->text( 'drop_cap' ) || $s->has( 'text_columns' ) ) {
			$this->note( 'style' );
		}
		return $node;
	}

	/** @return array<string, string> */
	private function picture( mixed $image, string $size = '' ): array {
		$url = is_array( $image ) && is_string( $image['url'] ?? null ) ? $image['url'] : '';
		if ( '' === $url || str_contains( $url, '{{' ) ) {
			return [ 'url' => $url, 'alt' => '' ];
		}
		return ( $this->site['image'] )( (int) ( is_scalar( $image['id'] ?? 0 ) ? $image['id'] ?? 0 : 0 ), $url, '' === $size ? 'large' : $size ) + [ 'alt' => '' ];
	}

	private function image( string $type, Settings $s, ?Node $parent ): Node {
		$field = [ 'theme-site-logo' => 'site.logo', 'theme-post-featured-image' => 'post.image' ][ $type ] ?? '';
		$node  = new Node( 'image', [ 'image' => '' !== $field ? [ 'url' => '{{' . $field . '}}', 'alt' => '' ] : $this->picture( $s->values['image'] ?? null, $s->text( 'image_size' ) ) ] );
		$link  = $s->target();
		$to    = $s->text( 'link_to' );
		if ( 'theme-site-logo' === $type && 'none' !== $to && '' === $link['url'] ) {
			$link = [ 'url' => '{{site.url}}' ];
			$to   = 'custom';
		}
		if ( 'custom' === $to && '' !== $link['url'] ) {
			$node->props['link'] = $link;
		} elseif ( 'file' === $to ) {
			$node->props['link'] = [ 'url' => (string) ( $s->values['image']['url'] ?? '' ) ];
			$this->note( 'lightbox' );
		}
		$caption = 'custom' === $s->text( 'caption_source' ) ? $s->text( 'caption' ) : '';
		if ( 'attachment' === $s->text( 'caption_source' ) ) {
			$this->note( 'caption' );
		}
		$box = '' !== $caption ? new Node( 'container' ) : $parent;
		$this->align( $node, $s, 'align', $box, 'center' );
		foreach ( [ 'width' => 'width', 'space' => 'max-width', 'height' => 'height' ] as $key => $property ) {
			$this->lengths( $node, $s, $key, $property );
		}
		$node->css( 'object-fit', $s->text( 'object-fit' ) );
		$node->css( 'opacity', $s->length( 'opacity' ) ? rtrim( (string) $s->length( 'opacity' ), 'px%' ) : null );
		$this->border( $node, $s, 'image_border', 'image_border_radius' );
		$node->css( 'box-shadow', $s->shadow( 'image_box_shadow_box_shadow' ) );
		if ( '' === $caption ) {
			return $node;
		}
		$text = new Node( 'text', [ 'text' => $this->rich( $caption ) ] );
		$this->type( $text, $s, 'caption_typography', 'text' );
		$this->color( $text, $s, 'text_color', 'color', 'text' );
		$this->text_align( $text, $s, 'caption_align', '', 'center' );
		return $box->add( $node, $text );
	}

	private function button( Settings $s, ?Node $parent, string $p = '' ): Node {
		$node = new Node( 'button', [ 'text' => $s->text( "{$p}text", $s->text( "{$p}button_text" ) ), 'link' => $s->target() ] );
		[ $y, $x, $font, $radius ] = [ 'xs' => [ 10, 20, 13, 2 ], 'md' => [ 15, 30, 16, 4 ], 'lg' => [ 20, 40, 18, 5 ], 'xl' => [ 25, 50, 20, 6 ] ][ $s->text( 'size' ) ] ?? [ 12, 24, 15, 3 ];
		$node->base( [ 'padding-top' => "{$y}px", 'padding-right' => "{$x}px", 'padding-bottom' => "{$y}px", 'padding-left' => "{$x}px", 'border-radius' => "{$radius}px", 'text-align' => 'center' ] );
		$this->type( $node, $s, 'typography', 'accent' );
		$this->button_style( $node, $s, $font );
		$this->align( $node, $s, 'align', $parent, '' );
		if ( ! empty( $s->values['selected_icon']['value'] ) || $s->has( 'icon' ) ) {
			$this->note( 'icon' );
		}
		return $node;
	}

	private function button_style( Node $node, Settings $s, int $size, string $part = '' ): void {
		$linked = array_filter( $this->kit->fonts, fn( $font ) => in_array( $font['class'], $node->classes, true ) && isset( $font['styles']['base']['font-size'] ) );
		if ( '' === $node->get( 'font-size', 'base', $part ) && ! $linked ) {
			$node->css( 'font-size', "{$size}px", 'base', $part );
		}
		if ( '' === $node->get( 'line-height', 'base', $part ) && ( '' !== $part || ! $this->has_line_height( $node ) ) ) {
			$node->css( 'line-height', '1', 'base', $part );
		}
		if ( 'gradient' === $s->text( 'background_background' ) && '' === $part ) {
			$node->css( 'background-image', $this->gradient( $s, 'background_' ) );
		} else {
			$this->color( $node, $s, 'background_color', 'background-color', 'accent', $part );
		}
		$this->color( $node, $s, 'button_text_color', 'color', '#ffffff', $part );
		$this->color( $node, $s, 'hover_color', 'color', '', $part, 'hover' );
		$this->color( $node, $s, 'button_background_hover_color', 'background-color', '', $part, 'hover' );
		$this->color( $node, $s, 'button_hover_border_color', 'border-color', '', $part, 'hover' );
		$this->sides( $node, $s, 'text_padding', 'padding', $part );
		$this->border( $node, $s, 'border', 'border_radius', $part );
		$node->css( 'box-shadow', $s->shadow( 'button_box_shadow_box_shadow' ), 'base', $part );
	}

	private function outline( Settings $s, string $key = 'selected_icon', string $old = 'icon' ): string {
		$icon    = $s->values[ $key ] ?? null;
		$value   = is_array( $icon ) ? ( $icon['value'] ?? '' ) : '';
		$library = is_array( $icon ) && is_string( $icon['library'] ?? null ) ? $icon['library'] : '';
		if ( ! $icon && '' !== $s->text( $old ) ) {
			// Elementor before 2.6 stored Font Awesome 4 names.
			$value   = (string) preg_replace( '/^fa /', 'fas ', $s->text( $old ) );
			$library = 'fa-solid';
		}
		if ( is_array( $value ) ) {
			$value   = (string) ( $value['url'] ?? '' );
			$library = 'svg';
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		$path = ( $this->site['icon'] )( $library, $value );
		if ( '' === $path ) {
			$this->note( 'icon', $value );
		}
		return $path;
	}

	private function icon_list( Settings $s, ?Node $parent ): Node {
		$node  = new Node( 'iconlist' );
		$items = [];
		$bare  = true;
		foreach ( $s->list( 'icon_list' ) as $item ) {
			$this->dynamic( $item );
			$icon    = $this->outline( $item );
			$bare    = $bare && '' === $icon;
			$items[] = [ 'text' => $item->text( 'text' ) ] + ( '' !== $icon ? [ 'icon' => $icon ] : [] ) + ( '' !== $item->target()['url'] ? [ 'link' => $item->target() ] : [] );
		}
		$node->props['items'] = $items;
		if ( $bare ) {
			$node->base( [ 'width' => '0', 'height' => '0' ], 'icon' )->base( [ 'column-gap' => '0' ], 'item' );
		}
		$inline = 'inline' === $s->text( 'view' );
		if ( $inline ) {
			$node->base( [ 'flex-direction' => 'row', 'flex-wrap' => 'wrap' ] );
		}
		$node->base( [ 'row-gap' => '0' ] );
		$this->lengths( $node, $s, 'space_between', $inline ? 'column-gap' : 'row-gap' );
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$value = [ 'left' => 'flex-start', 'start' => 'flex-start', 'center' => 'center', 'right' => 'flex-end', 'end' => 'flex-end' ][ $s->text( "icon_align$suffix" ) ] ?? '';
			$node->css( $inline ? 'justify-content' : 'align-items', $value, $breakpoint );
		}
		$this->type( $node, $s, 'icon_typography', 'text' );
		$this->color( $node, $s, 'text_color', 'color', 'secondary' );
		$this->color( $node, $s, 'text_color_hover', 'color', '', 'item', 'hover' );
		if ( ! $bare ) {
			$this->color( $node, $s, 'icon_color', 'color', 'primary', 'icon' );
			$node->css( 'width', '14px', 'base', 'icon' );
			$this->lengths( $node, $s, 'icon_size', 'width', 'icon' );
			$node->css( 'column-gap', '5px', 'base', 'item' );
			$this->lengths( $node, $s, 'text_indent', 'column-gap', 'item' );
		}
		return $node;
	}

	/** Icon box and image box. With the picture beside the text it is built from single elements. */
	private function box_widget( string $type, Settings $s ): Node {
		$icon     = 'icon-box' === $type;
		$title    = $s->text( 'title_text' );
		$text     = $s->text( 'description_text' );
		$level    = self::level( $s->text( 'title_size' ), 'h3' );
		$link     = $s->target();
		$position = [ 'start' => 'left', 'end' => 'right', 'block-start' => 'top' ][ $s->text( 'position' ) ] ?? $s->text( 'position' );
		$space    = $icon ? 'icon_space' : 'image_space';
		if ( ! in_array( $position, [ 'left', 'right' ], true ) && '' !== $title && '' !== $text && ! ( $icon && 'default' !== $s->text( 'view', 'default' ) ) ) {
			$node = new Node( $icon ? 'iconbox' : 'imagebox', [ 'title' => $title, 'text' => $this->rich( $text ), 'level' => $level, 'link' => $link ] );
			$part = $icon ? 'icon' : 'image';
			if ( $icon ) {
				$path = $this->outline( $s );
				$node->props += '' !== $path ? [ 'icon' => $path ] : [];
				$node->base( [ 'width' => '50px', 'height' => '50px' ], 'icon' );
				$this->color( $node, $s, 'primary_color', 'color', 'primary', 'icon' );
				$this->lengths( $node, $s, 'icon_size', 'width', 'icon' );
				$this->lengths( $node, $s, 'icon_size', 'height', 'icon' );
			} else {
				$node->props['image'] = $this->picture( $s->values['image'] ?? null, $s->text( 'thumbnail_size', 'full' ) );
				$node->css( 'width', '30%', 'base', 'image' );
				$this->lengths( $node, $s, 'image_size', 'width', 'image' );
				foreach ( Settings::SUFFIX as $breakpoint => $_ ) {
					$node->css( 'border-radius', $s->radius( 'image_border_radius', $breakpoint ), $breakpoint, 'image' );
				}
			}
			$node->base( [ 'row-gap' => '0' ] );
			$node->css( 'margin-bottom', '15px', 'base', 'title' );
			$this->text_align( $node, $s, 'text_align', '', 'center' );
			foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
				$align = $s->text( "text_align$suffix", 'base' === $breakpoint ? 'center' : '' );
				$node->css( 'align-self', [ 'left' => 'flex-start', 'start' => 'flex-start', 'justify' => 'flex-start', 'center' => 'center', 'right' => 'flex-end', 'end' => 'flex-end' ][ $align ] ?? '', $breakpoint, $part );
				$node->css( 'row-gap', $s->length( $space, $breakpoint ) ?? ( 'base' === $breakpoint ? '15px' : null ), $breakpoint );
			}
			$this->box_texts( $node, $node, $s, 'title', 'text' );
			// The gap also lies between title and text here, in Elementor only below the picture.
			$node->css( 'margin-bottom', '0', 'base', 'title' );
			return $node;
		}
		$node  = new Node( 'container' );
		$side  = in_array( $position, [ 'left', 'right' ], true );
		$align = $side ? 'left' : $s->text( 'text_align', 'center' );
		$node->base( [ 'flex-direction' => $side ? ( 'left' === $position ? 'row' : 'row-reverse' ) : 'column', 'row-gap' => '15px', 'column-gap' => '15px' ] );
		$this->lengths( $node, $s, $space, 'column-gap' );
		$this->lengths( $node, $s, $space, 'row-gap' );
		if ( $side ) {
			$node->css( 'flex-direction', 'column', 'sm' );
			$vertical = [ 'middle' => 'center', 'bottom' => 'flex-end' ][ $s->text( 'content_vertical_alignment' ) ] ?? '';
			$node->css( 'align-items', $vertical );
		}
		if ( $icon ) {
			$picture = $this->icon( new Settings( array_filter( [ 'size' => $s->values['icon_size'] ?? null, 'align' => $align ] ) + $s->values, $this->kit ), $node );
		} else {
			$picture = new Node( 'image', [ 'image' => $this->picture( $s->values['image'] ?? null, $s->text( 'thumbnail_size', 'full' ) ) ] );
			$picture->css( 'width', '30%' );
			$this->lengths( $picture, $s, 'image_size', 'width' );
			foreach ( Settings::SUFFIX as $breakpoint => $_ ) {
				$picture->css( 'border-radius', $s->radius( 'image_border_radius', $breakpoint ), $breakpoint );
			}
			$this->align( $picture, new Settings( [ 'align' => $align ], $this->kit ), 'align', $node );
			if ( '' !== $link['url'] ) {
				$picture->props['link'] = $link;
			}
		}
		if ( $side ) {
			$picture->base( [ 'flex-shrink' => '0' ] );
		}
		$texts = ( new Node( 'container' ) )->base( [ 'flex-grow' => '1', 'row-gap' => '0' ] );
		$head  = new Node( 'heading', [ 'text' => $title, 'level' => $level ] + ( '' !== $link['url'] ? [ 'link' => $link ] : [] ) );
		$body  = new Node( 'text', [ 'text' => $this->rich( $text ) ] );
		$head->base( self::flat() );
		$this->box_texts( $head, $body, $s, '', '' );
		$this->text_align( $texts, $s, 'text_align', '', $side ? '' : 'center' );
		return $node->add( $picture, $texts->add( ...( '' !== $title ? [ $head ] : [] ), ...( '' !== $text ? [ $body ] : [] ) ) );
	}

	private function box_texts( Node $title, Node $text, Settings $s, string $title_part, string $text_part ): void {
		$this->color( $title, $s, 'title_color', 'color', 'primary', $title_part );
		$this->type( $title, $s, 'title_typography', 'primary', $title_part );
		$this->lengths( $title, $s, 'title_bottom_space', 'margin-bottom', $title_part );
		$this->color( $text, $s, 'description_color', 'color', 'text', $text_part );
		$this->type( $text, $s, 'description_typography', 'text', $text_part );
	}

	private function icon( Settings $s, ?Node $parent ): Node {
		$path = $this->outline( $s );
		$node = new Node( 'icon', '' !== $path ? [ 'icon' => $path ] : [] );
		if ( '' !== $s->target()['url'] ) {
			$node->props['link'] = $s->target();
		}
		$node->css( 'font-size', '50px' );
		$this->lengths( $node, $s, 'size', 'font-size' );
		$view = $s->text( 'view', 'default' );
		if ( 'stacked' === $view ) {
			$this->color( $node, $s, 'primary_color', 'background-color', 'primary' );
			$this->color( $node, $s, 'secondary_color', 'color', '#ffffff' );
			$this->color( $node, $s, 'hover_primary_color', 'background-color', '', '', 'hover' );
			$this->color( $node, $s, 'hover_secondary_color', 'color', '', '', 'hover' );
		} else {
			$this->color( $node, $s, 'primary_color', 'color', 'primary' );
			$this->color( $node, $s, 'hover_primary_color', 'color', '', '', 'hover' );
		}
		if ( 'framed' === $view ) {
			$node->base( [ 'border-style' => 'solid' ] );
			$widths = $s->sides( 'border_width' );
			foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
				$node->css( "border-$side-width", $widths[ $side ] ?? '3px' );
			}
			$this->color( $node, $s, 'secondary_color', 'background-color' );
		}
		if ( 'default' !== $view ) {
			foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
				$node->css( "padding-$side", $s->length( 'icon_padding' ) ?? '0.5em' );
			}
			$node->css( 'border-radius', $s->radius( 'border_radius' ) ?? ( 'square' === $s->text( 'shape', 'circle' ) ? null : ( 'rounded' === $s->text( 'shape' ) ? '5px' : '50%' ) ) );
		}
		$this->align( $node, $s, 'align', $parent, 'center' );
		return $node;
	}

	private function social( Settings $s, ?Node $parent ): Node {
		$node  = new Node( 'social' );
		$items = [];
		foreach ( $s->list( 'social_icon_list' ) as $item ) {
			$this->dynamic( $item );
			$value   = $item->values['social_icon']['value'] ?? $item->text( 'social' );
			$name    = is_string( $value ) ? (string) preg_replace( '/^.*fa-/', '', $value ) : '';
			$icon    = $this->outline( $item, 'social_icon', 'social' );
			$items[] = array_filter( [ 'label' => ucfirst( str_replace( [ '-alt', '-square', '-in', '-f', '-' ], [ '', '', '', '', ' ' ], $name ) ), 'icon' => $icon ] ) + [ 'link' => $item->target() ];
		}
		$node->props['items'] = $items;
		$node->css( 'font-size', '25px' );
		$this->lengths( $node, $s, 'icon_size', 'font-size' );
		$custom = 'custom' === $s->text( 'icon_color' );
		if ( ! $custom ) {
			$this->note( 'social' );
		}
		$node->css( 'background-color', $custom ? $s->color( 'icon_primary_color' ) ?? '#69727d' : '#333333', 'base', 'item' );
		$node->css( 'color', ( $custom ? $s->color( 'icon_secondary_color' ) : null ) ?? '#ffffff', 'base', 'item' );
		$this->color( $node, $s, 'hover_primary_color', 'background-color', '', 'item', 'hover' );
		$this->color( $node, $s, 'hover_secondary_color', 'color', '', 'item', 'hover' );
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$padding = $s->length( 'icon_padding', $breakpoint ) ?? ( 'base' === $breakpoint ? '0.5em' : null );
			foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
				$node->css( "padding-$side", $padding, $breakpoint, 'item' );
			}
			$gap = $s->length( 'icon_spacing', $breakpoint ) ?? ( 'base' === $breakpoint ? '5px' : null );
			$node->css( 'column-gap', $gap, $breakpoint )->css( 'row-gap', $gap, $breakpoint );
			$node->css( 'justify-content', [ 'left' => 'flex-start', 'start' => 'flex-start', 'center' => 'center', 'right' => 'flex-end', 'end' => 'flex-end' ][ $s->text( "align$suffix", 'base' === $breakpoint ? 'center' : '' ) ] ?? '', $breakpoint );
		}
		$this->border( $node, $s, 'image_border', 'border_radius', 'item' );
		if ( ! $s->has( 'border_radius' ) ) {
			$node->css( 'border-radius', [ 'circle' => '50%', 'square' => null ][ $s->text( 'shape', 'rounded' ) ] ?? ( 'square' === $s->text( 'shape' ) ? null : '10%' ), 'base', 'item' );
		}
		return $node;
	}

	private function divider( Settings $s, ?Node $parent ): Node {
		$node = new Node( 'divider' );
		if ( in_array( $s->text( 'look' ), [ 'line_text', 'line_icon' ], true ) ) {
			$this->note( 'style', $s->text( 'text' ) );
		}
		$style = $s->text( 'style', 'solid' );
		$node->base( [ 'border-style' => in_array( $style, [ 'solid', 'dashed', 'dotted', 'double' ], true ) ? $style : 'solid', 'border-top-width' => $s->length( 'weight' ) ?? '1px' ] );
		$this->color( $node, $s, 'color', 'border-color', 'secondary' );
		$this->lengths( $node, $s, 'width', 'width' );
		$this->align( $node, $s, 'align', $parent );
		foreach ( Settings::SUFFIX as $breakpoint => $_ ) {
			$gap = $s->length( 'gap', $breakpoint ) ?? ( 'base' === $breakpoint ? '15px' : null );
			$node->css( 'margin-top', $gap, $breakpoint )->css( 'margin-bottom', $gap, $breakpoint );
		}
		return $node;
	}

	private function spacer( Settings $s ): Node {
		$node = ( new Node( 'spacer' ) )->css( 'height', '50px' );
		$this->lengths( $node, $s, 'space', 'height' );
		return $node;
	}

	private function anchor( Settings $s ): Node {
		$node         = ( new Node( 'spacer' ) )->css( 'height', '0' );
		$node->anchor = $s->text( 'anchor' );
		return $node;
	}

	private function video( Settings $s ): Node {
		$kind = $s->text( 'video_type', 'youtube' );
		$url  = $s->text( "{$kind}_url" );
		$node = new Node( 'video' );
		if ( 'hosted' === $kind ) {
			$file = $s->values[ 'yes' === $s->text( 'insert_url' ) ? 'external_url' : 'hosted_url' ]['url'] ?? '';
			$node->props['file'] = is_string( $file ) ? $file : '';
		} elseif ( in_array( $kind, [ 'youtube', 'vimeo' ], true ) ) {
			$node->props['url'] = '' !== $url ? $url : $s->text( 'link' );
		} else {
			$this->note( 'widget', "video ($kind)" );
		}
		if ( 'yes' === $s->text( 'show_image_overlay' ) || $s->has( 'poster' ) ) {
			$node->props['image'] = $this->picture( $s->values['image_overlay'] ?? $s->values['poster'] ?? null );
		}
		if ( 'yes' === $s->text( 'autoplay' ) ) {
			if ( 'hosted' === $kind && 'yes' === $s->text( 'mute' ) ) {
				$node->props['loop'] = '1';
			} else {
				$this->note( 'autoplay' );
			}
		}
		$node->css( 'aspect-ratio', [ '43' => '4/3', '32' => '3/2', '219' => '21/9', '11' => '1/1', '916' => '9/16' ][ $s->text( 'aspect_ratio' ) ] ?? '16/9' );
		return $node;
	}

	private function map( Settings $s ): Node {
		$zoom = $s->values['zoom']['size'] ?? 10;
		$zoom = is_numeric( $zoom ) ? (int) $zoom : 10;
		$url  = 'https://maps.google.com/maps?q=' . rawurlencode( $s->text( 'address' ) ) . "&amp;t=m&amp;z=$zoom&amp;output=embed&amp;iwloc=near";
		$this->note( 'map' );
		$node = new Node( 'html', [ 'html' => "<iframe loading=\"lazy\" src=\"$url\" title=\"" . str_replace( [ '&', '"', '<', '>' ], [ '&amp;', '&quot;', '&lt;', '&gt;' ], $s->text( 'address' ) ) . '" style="display:block;width:100%;height:' . ( preg_match( '/^[0-9.]+(px|vh)$/', (string) $s->length( 'height' ) ) ? $s->length( 'height' ) : '300px' ) . ';border:0"></iframe>' ] );
		return $node;
	}

	private function form( Settings $s ): Node {
		$types  = [ 'text' => 'text', 'email' => 'email', 'textarea' => 'long-text', 'tel' => 'phone', 'number' => 'number', 'date' => 'date', 'url' => 'address', 'select' => 'dropdown', 'radio' => 'single-choice', 'checkbox' => 'multiple-choice', 'acceptance' => 'consent' ];
		$fields = [];
		foreach ( $s->list( 'form_fields' ) as $field ) {
			$this->dynamic( $field );
			$type = $field->text( 'field_type', 'text' );
			if ( in_array( $type, [ 'recaptcha', 'recaptcha_v3', 'honeypot' ], true ) ) {
				continue;
			}
			if ( ! isset( $types[ $type ] ) ) {
				$this->note( 'field', $type );
				if ( 'time' !== $type ) {
					continue;
				}
			}
			$options = array_map( fn( $line ) => trim( explode( '|', $line )[0] ), preg_split( '/\R/', $field->text( 'field_options' ) ) ?: [] );
			$width   = $field->text( 'width', '100' );
			$label   = 'acceptance' === $type && '' !== $field->text( 'acceptance_text' ) ? $field->text( 'acceptance_text' ) : $field->text( 'field_label' );
			$fields[] = array_filter( [
				'label'       => '' !== $label ? strip_tags( $label ) : $field->text( 'placeholder' ),
				'type'        => $types[ $type ] ?? 'text',
				'options'     => implode( "\n", array_filter( $options, fn( $line ) => '' !== $line ) ),
				'placeholder' => $field->text( 'placeholder' ),
				'required'    => in_array( $field->text( 'required' ), [ 'true', 'yes' ], true ) ? '1' : '',
				'width'       => is_numeric( $width ) && (int) $width <= 60 ? 'half' : 'full',
			], fn( $value ) => '' !== $value );
		}
		$this->dynamic( $s );
		$node = new Node( 'form', [ 'fields' => $fields, 'button' => $s->text( 'button_text', 'Send' ) ] );
		foreach ( [ 'to' => 'email_to', 'subject' => 'email_subject', 'thanks' => 'success_message' ] as $prop => $key ) {
			if ( '' !== $s->text( $key ) ) {
				$node->props[ $prop ] = $s->text( $key );
			}
		}
		$actions = is_array( $s->values['submit_actions'] ?? null ) ? $s->values['submit_actions'] : [ 'email' ];
		if ( in_array( 'redirect', $actions, true ) && '' !== $s->text( 'redirect_to' ) ) {
			$node->props['next'] = $s->text( 'redirect_to' );
		}
		foreach ( array_diff( $actions, [ 'email', 'redirect' ] ) as $action ) {
			$this->note( 'action', is_string( $action ) ? $action : '' );
		}
		$node->base( [ 'row-gap' => $s->length( 'row_gap' ) ?? '10px', 'column-gap' => $s->length( 'column_gap' ) ?? '10px' ] );
		$this->color( $node, $s, 'label_color', 'color', 'text', 'label' );
		$this->type( $node, $s, 'label_typography', 'text', 'label' );
		$this->color( $node, $s, 'field_text_color', 'color', 'text', 'input' );
		$this->type( $node, $s, 'field_typography', 'text', 'input' );
		$this->color( $node, $s, 'field_background_color', 'background-color', '#ffffff', 'input' );
		$this->color( $node, $s, 'field_border_color', 'border-color', '#69727d', 'input' );
		foreach ( $s->sides( 'field_border_width' ) as $side => $width ) {
			$node->css( "border-$side-width", $width, 'base', 'input' );
		}
		$node->css( 'border-radius', $s->radius( 'field_border_radius' ) ?? '3px', 'base', 'input' );
		$this->type( $node, $s, 'button_typography', 'accent', 'button' );
		$button = new Settings( array_filter( [ 'button_text_color' => $s->text( 'button_text_color' ), 'background_color' => $s->text( 'button_background_color' ), 'hover_color' => $s->text( 'button_hover_color' ), 'button_background_hover_color' => $s->text( 'button_background_hover_color' ), 'text_padding' => $s->values['button_text_padding'] ?? null, 'border_radius' => $s->values['button_border_radius'] ?? null, 'border_border' => $s->text( 'button_border_border' ), 'border_width' => $s->values['button_border_width'] ?? null, 'border_color' => $s->text( 'button_border_color' ) ] ) + [ '__globals__' => array_filter( [ 'button_text_color' => $s->values['__globals__']['button_text_color'] ?? null, 'background_color' => $s->values['__globals__']['button_background_color'] ?? null, 'hover_color' => $s->values['__globals__']['button_hover_color'] ?? null, 'button_background_hover_color' => $s->values['__globals__']['button_background_hover_color'] ?? null ], 'is_string' ) ], $this->kit );
		$node->base( [ 'padding-top' => '12px', 'padding-right' => '24px', 'padding-bottom' => '12px', 'padding-left' => '24px', 'border-radius' => '3px' ], 'button' );
		$this->button_style( $node, $button, 15, 'button' );
		$node->css( 'justify-self', [ 'start' => 'start', 'center' => 'center', 'end' => 'end', 'stretch' => 'stretch' ][ $s->text( 'button_align', 'stretch' ) ] ?? 'stretch', 'base', 'button' );
		return $node;
	}

	private function search( Settings $s ): Node {
		$node = new Node( 'search', array_filter( [ 'placeholder' => $s->text( 'placeholder', $s->text( 'search_input_placeholder_text' ) ), 'button' => $s->text( 'button_text', $s->text( 'submit_button_text' ) ) ] ) );
		$this->color( $node, $s, 'input_text_color', 'color', 'text', 'field' );
		$this->color( $node, $s, 'input_background_color', 'background-color', '', 'field' );
		$this->type( $node, $s, 'input_typography', 'text', 'field' );
		$this->color( $node, $s, 'button_background_color', 'background-color', 'secondary', 'button' );
		$this->color( $node, $s, 'button_text_color', 'color', '#ffffff', 'button' );
		return $node;
	}

	private function accordion( string $type, Settings $s ): Node {
		$items = [];
		foreach ( $s->list( 'tabs' ) as $i => $tab ) {
			$this->dynamic( $tab );
			$items[] = [ 'title' => $tab->text( 'tab_title' ), 'text' => $this->rich( $tab->text( 'tab_content' ) ), 'open' => 0 === $i && 'toggle' !== $type ? '1' : '' ];
		}
		if ( 'tabs' === $type ) {
			$this->note( 'tabs' );
		}
		$node = new Node( 'accordion', [ 'items' => $items, 'single' => 'toggle' === $type ? '' : '1' ] );
		$this->color( $node, $s, 'title_color', 'color', 'primary', 'title' );
		$this->color( $node, $s, 'title_background', 'background-color', '', 'title' );
		$this->type( $node, $s, 'title_typography', 'primary', 'title' );
		$this->sides( $node, $s, 'title_padding', 'padding', 'title' );
		$this->color( $node, $s, 'content_color', 'color', 'text', 'text' );
		$this->color( $node, $s, 'content_background_color', 'background-color', '', 'text' );
		$this->type( $node, $s, 'content_typography', 'text', 'text' );
		$this->sides( $node, $s, 'content_padding', 'padding', 'text' );
		return $node;
	}

	/**
	 * Newer accordions and tabs hold elements, an accordion here only text. So headings and contents follow each other.
	 *
	 * @param array<mixed> $children
	 */
	private function nested( string $type, Settings $s, array $children ): Node {
		$node   = ( new Node( 'container' ) )->base( [ 'row-gap' => '20px', 'column-gap' => '20px' ] );
		$titles = $s->list( 'nested-tabs' === $type ? 'tabs' : 'items' );
		foreach ( array_values( $children ) as $i => $child ) {
			$heading = new Node( 'heading', [ 'text' => isset( $titles[ $i ] ) ? $titles[ $i ]->text( 'nested-tabs' === $type ? 'tab_title' : 'item_title' ) : '', 'level' => 'h3' ] );
			$node->add( $heading->base( self::flat() ), ...$this->elements_of( [ $child ], $node ) );
		}
		$this->note( 'nested', $type );
		return $node;
	}

	private function carousel( Settings $s ): Node {
		$node  = new Node( 'carousel' );
		$count = $s->text( 'slides_to_show', $s->text( 'slides_per_view', '1' ) );
		$node->css( '--gwb-slides', $count );
		$node->css( '--gwb-slides', $s->text( 'slides_to_show_tablet', $s->text( 'slides_per_view_tablet', (int) $count > 2 ? '2' : '' ) ), 'md' );
		$node->css( '--gwb-slides', $s->text( 'slides_to_show_mobile', $s->text( 'slides_per_view_mobile', (int) $count > 1 ? '1' : '' ) ), 'sm' );
		$node->css( '--gwb-gap', $s->length( 'image_spacing_custom' ) ?? $s->length( 'space_between' ) ?? '20px' );
		if ( 'yes' === $s->text( 'autoplay', 'yes' ) ) {
			$node->props['auto'] = Settings::number( max( 1, round( (float) $s->text( 'autoplay_speed', '5000' ) / 1000 ) ) );
		}
		return $node;
	}

	private function gallery( string $type, Settings $s ): Node {
		$lists  = [ 'image-gallery' => 'wp_gallery', 'gallery' => 'gallery', 'image-carousel' => 'carousel', 'media-carousel' => 'slides' ];
		$images = Settings::items( $s->values, $lists[ $type ] );
		if ( 'gallery' === $type && ! $images ) {
			foreach ( $s->list( 'galleries' ) as $group ) {
				$images = [ ...$images, ...Settings::items( $group->values, 'multiple_gallery' ) ];
			}
		}
		$slider = str_ends_with( $type, 'carousel' );
		if ( $slider ) {
			$node = $this->carousel( $s );
		} else {
			$node  = new Node( 'grid' );
			$start = 'gallery' === $type ? [ 'base' => '4', 'md' => '2', 'sm' => '1' ] : [ 'base' => '4', 'md' => '', 'sm' => '2' ];
			foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
				$count = $s->text( ( 'gallery' === $type ? 'columns' : 'gallery_columns' ) . $suffix, $start[ $breakpoint ] );
				$node->css( 'grid-template-columns', is_numeric( $count ) ? "repeat($count, minmax(0, 1fr))" : '', $breakpoint );
				$gap = $s->length( 'gallery' === $type ? 'gap' : 'image_spacing_custom', $breakpoint ) ?? ( 'base' === $breakpoint ? '10px' : null );
				$node->css( 'row-gap', $gap, $breakpoint )->css( 'column-gap', $gap, $breakpoint );
			}
			if ( 'none' !== $s->text( 'gallery' === $type ? 'link_to' : 'gallery_link', 'file' ) ) {
				$this->note( 'lightbox' );
			}
		}
		foreach ( $images as $item ) {
			$image = new Node( 'image', [ 'image' => $this->picture( 'media-carousel' === $type ? $item['image'] ?? null : $item, $s->text( 'thumbnail_size', $slider ? 'large' : 'medium_large' ) ) ] );
			$image->base( [ 'width' => '100%' ] );
			if ( ! $slider ) {
				$ratio = $s->text( 'aspect_ratio', '3:2' );
				$image->base( [ 'aspect-ratio' => 'gallery' === $type && preg_match( '/^\d+:\d+$/', $ratio ) ? str_replace( ':', '/', $ratio ) : '1/1', 'object-fit' => 'cover' ] );
			}
			$image->css( 'border-radius', $s->radius( 'image_border_radius' ) );
			$node->add( $image );
		}
		return $node;
	}

	private function slides( string $type, Settings $s ): Node {
		$node = $this->carousel( new Settings( $s->values + [ 'space_between' => [ 'size' => 0, 'unit' => 'px' ] ], $this->kit ) );
		foreach ( $s->list( 'slides' ) as $slide ) {
			$this->dynamic( $slide );
			if ( 'slides' !== $type ) {
				$node->add( $this->testimonial( new Settings( [ 'testimonial_content' => $slide->text( 'content' ), 'testimonial_name' => $slide->text( 'name' ), 'testimonial_job' => $slide->text( 'title' ), 'testimonial_image' => $slide->values['image'] ?? null ], $this->kit ) ) );
				continue;
			}
			$box = ( new Node( 'container' ) )->base( [ 'min-height' => $s->length( 'slides_height' ) ?? '400px', 'justify-content' => 'center', 'align-items' => 'center', 'row-gap' => '20px', 'text-align' => 'center', 'padding-top' => '50px', 'padding-right' => '50px', 'padding-bottom' => '50px', 'padding-left' => '50px' ] );
			$box->css( 'min-height', $s->length( 'slides_height', 'md' ), 'md' )->css( 'min-height', $s->length( 'slides_height', 'sm' ), 'sm' );
			$this->background( $box, new Settings( [ 'background_background' => 'classic', 'background_position' => 'center center', 'background_repeat' => 'no-repeat' ] + $slide->values + [ 'background_size' => 'cover', 'background_color' => '#833ca3' ], $this->kit ), 'background_' );
			$heading = ( new Node( 'heading', [ 'text' => $slide->text( 'heading' ), 'level' => 'h2' ] ) )->base( self::flat() );
			$this->color( $heading, $s, 'heading_color', 'color', '#ffffff' );
			$this->type( $heading, $s, 'heading_typography', 'primary' );
			$text = new Node( 'text', [ 'text' => $this->rich( $slide->text( 'description' ) ) ] );
			$this->color( $text, $s, 'description_color', 'color', '#ffffff' );
			$this->type( $text, $s, 'description_typography', 'secondary' );
			$box->add( ...( '' !== $slide->text( 'heading' ) ? [ $heading ] : [] ), ...( '' !== $slide->text( 'description' ) ? [ $text ] : [] ) );
			if ( '' !== $slide->text( 'button_text' ) ) {
				$button = $this->button( new Settings( [ 'text' => $slide->text( 'button_text' ), 'link' => $slide->values['link'] ?? null, 'align' => 'center' ], $this->kit ), $box );
				$box->add( $button );
			}
			$node->add( $box );
		}
		return $node;
	}

	private function testimonial( Settings $s ): Node {
		$node = ( new Node( 'container' ) )->base( [ 'row-gap' => '20px', 'align-items' => 'center', 'text-align' => 'center' ] );
		$text = new Node( 'text', [ 'text' => $this->rich( $s->text( 'testimonial_content' ) ) ] );
		$this->color( $text, $s, 'content_content_color', 'color', 'text' );
		$this->type( $text, $s, 'content_typography', 'text' );
		$node->add( $text );
		if ( ! empty( $s->values['testimonial_image']['url'] ) ) {
			$node->add( ( new Node( 'image', [ 'image' => $this->picture( $s->values['testimonial_image'], 'thumbnail' ) ] ) )->base( [ 'width' => $s->length( 'image_size' ) ?? '60px', 'aspect-ratio' => '1/1', 'object-fit' => 'cover', 'border-radius' => '50%' ] ) );
		}
		$name = array_filter( [ '' !== $s->text( 'testimonial_name' ) ? '<strong>' . $s->text( 'testimonial_name' ) . '</strong>' : '', $s->text( 'testimonial_job' ) ] );
		if ( $name ) {
			$who = new Node( 'text', [ 'text' => '<p>' . implode( '<br>', $name ) . '</p>' ] );
			$this->color( $who, $s, 'name_text_color', 'color', 'primary' );
			$node->add( $who );
		}
		return $node;
	}

	private function call( string $type, Settings $s ): Node {
		$flip = 'flip-box' === $type;
		if ( $flip ) {
			$this->note( 'animation' );
		}
		$node  = ( new Node( 'container' ) )->base( [ 'row-gap' => '20px', 'align-items' => 'center', 'justify-content' => 'center', 'text-align' => 'center', 'padding-top' => '35px', 'padding-right' => '35px', 'padding-bottom' => '35px', 'padding-left' => '35px' ] );
		$image = $s->values[ $flip ? 'background_a_image' : 'bg_image' ]['url'] ?? '';
		if ( is_string( $image ) && '' !== $image ) {
			$node->base( [ 'background-image' => 'url("' . str_replace( [ ' ', '"', '(', ')' ], [ '%20', '%22', '%28', '%29' ], $image ) . '")', 'background-size' => 'cover', 'background-position' => 'center', 'min-height' => $s->length( 'height' ) ?? $s->length( 'min-height' ) ?? '200px' ] );
		}
		$this->color( $node, $s, $flip ? 'background_a_color' : 'content_bg_color', 'background-color' );
		foreach ( $flip ? [ [ 'title_text_a', 'description_text_a' ], [ 'title_text_b', 'description_text_b' ] ] : [ [ 'title', 'description' ] ] as [ $title, $text ] ) {
			if ( '' !== $s->text( $title ) ) {
				$heading = ( new Node( 'heading', [ 'text' => $s->text( $title ), 'level' => self::level( $s->text( 'title_tag' ), 'h2' ) ] ) )->base( self::flat() );
				$this->color( $heading, $s, $flip ? 'title_color_a' : 'title_color', 'color', 'primary' );
				$this->type( $heading, $s, $flip ? 'title_typography_a' : 'title_typography', 'primary' );
				$node->add( $heading );
			}
			if ( '' !== $s->text( $text ) ) {
				$body = new Node( 'text', [ 'text' => $this->rich( $s->text( $text ) ) ] );
				$this->color( $body, $s, $flip ? 'description_color_a' : 'description_color', 'color', 'text' );
				$this->type( $body, $s, $flip ? 'description_typography_a' : 'description_typography', 'text' );
				$node->add( $body );
			}
		}
		$label = $s->text( $flip ? 'button_text' : 'button' );
		if ( '' !== $label ) {
			$node->add( $this->button( new Settings( [ 'text' => $label, 'link' => $s->values['link'] ?? null, 'align' => 'center' ], $this->kit ), $node ) );
		}
		return $node;
	}

	private function price( Settings $s ): Node {
		$node = ( new Node( 'container' ) )->base( [ 'row-gap' => '20px', 'align-items' => 'center', 'text-align' => 'center' ] );
		$head = ( new Node( 'heading', [ 'text' => $s->text( 'heading' ), 'level' => self::level( $s->text( 'heading_tag' ), 'h3' ) ] ) )->base( self::flat() );
		$this->type( $head, $s, 'heading_typography', 'primary' );
		$sign  = [ 'dollar' => '$', 'euro' => '€', 'pound' => '£', 'franc' => 'CHF', 'yen' => '¥', 'custom' => $s->text( 'currency_symbol_custom' ) ][ $s->text( 'currency_symbol', 'dollar' ) ] ?? '';
		$price = ( new Node( 'heading', [ 'text' => trim( ( 'after' === $s->text( 'currency_position' ) ? $s->text( 'price' ) . " $sign" : $sign . $s->text( 'price' ) ) . ' ' . ( '' !== $s->text( 'period' ) ? '<small>' . $s->text( 'period' ) . '</small>' : '' ) ), 'level' => 'p' ] ) )->base( self::flat() + [ 'font-size' => '40px', 'font-weight' => '700' ] );
		$node->add( $head );
		if ( '' !== $s->text( 'sub_heading' ) ) {
			$node->add( new Node( 'text', [ 'text' => $this->rich( $s->text( 'sub_heading' ) ) ] ) );
		}
		$node->add( $price );
		$items = array_map( fn( $item ) => array_filter( [ 'text' => $item->text( 'item_text' ), 'icon' => $this->outline( $item, 'selected_item_icon', 'item_icon' ) ] ), $s->list( 'features_list' ) );
		if ( $items ) {
			$node->add( new Node( 'iconlist', [ 'items' => $items ] ) );
		}
		if ( '' !== $s->text( 'button_text' ) ) {
			$node->add( $this->button( new Settings( [ 'text' => $s->text( 'button_text' ), 'link' => $s->values['link'] ?? null, 'align' => 'center' ], $this->kit ), $node ) );
		}
		if ( '' !== $s->text( 'footer_additional_info' ) ) {
			$node->add( new Node( 'text', [ 'text' => $this->rich( $s->text( 'footer_additional_info' ) ) ] ) );
		}
		$this->note( 'style' );
		return $node;
	}

	private function counter( Settings $s ): Node {
		$node   = ( new Node( 'container' ) )->base( [ 'row-gap' => '0', 'text-align' => 'center' ] );
		$number = ( new Node( 'heading', [ 'text' => $s->text( 'prefix' ) . $s->text( 'ending_number', '100' ) . $s->text( 'suffix' ), 'level' => 'p' ] ) )->base( self::flat() + [ 'font-size' => '69px', 'line-height' => '1' ] );
		$this->type( $number, $s, 'typography_number', 'primary' );
		$this->color( $number, $s, 'number_color', 'color', 'primary' );
		$title = new Node( 'text', [ 'text' => $this->rich( $s->text( 'title' ) ) ] );
		$this->type( $title, $s, 'typography_title', 'secondary' );
		$this->color( $title, $s, 'title_color', 'color', 'secondary' );
		$this->note( 'animation' );
		return $node->add( $number, ...( '' !== $s->text( 'title' ) ? [ $title ] : [] ) );
	}

	private function headline( Settings $s ): Node {
		$middle = 'rotate' === $s->text( 'headline_style' ) ? strtok( $s->text( 'rotating_text' ), "\n" ) : $s->text( 'highlighted_text' );
		$node   = ( new Node( 'heading', [ 'text' => trim( $s->text( 'before_text' ) . ' ' . $middle . ' ' . $s->text( 'after_text' ) ), 'level' => self::level( $s->text( 'tag' ), 'h3' ) ] ) )->base( self::flat() );
		$this->type( $node, $s, 'title_typography', 'primary' );
		$this->color( $node, $s, 'title_color', 'color', 'secondary' );
		$this->text_align( $node, $s, 'alignment', '', 'center' );
		$this->note( 'animation' );
		return $node;
	}

	private function quote( string $type, Settings $s ): Node {
		$html = 'alert' === $type
			? '<p><strong>' . $s->text( 'alert_title' ) . '</strong><br>' . $s->text( 'alert_description' ) . '</p>'
			: '<blockquote><p>' . $s->text( 'blockquote_content' ) . '</p>' . ( '' !== $s->text( 'author_name' ) ? '<cite>' . $s->text( 'author_name' ) . '</cite>' : '' ) . '</blockquote>';
		$node = new Node( 'text', [ 'text' => $this->rich( $html ) ] );
		$this->color( $node, $s, 'content_text_color', 'color', 'text' );
		$this->type( $node, $s, 'content_typography', 'text' );
		$this->note( 'style' );
		return $node;
	}

	private function menu( string $type, Settings $s, ?Node $parent ): Node {
		$wp   = is_array( $s->values['wp'] ?? null ) ? $s->values['wp'] : [];
		$slug = 'wp-widget-nav_menu' === $type ? (string) ( $wp['nav_menu'] ?? '' ) : $s->text( 'menu' );
		$menu = '' !== $slug ? ( $this->site['menu'] )( $slug ) : '';
		if ( '' === $menu ) {
			$this->note( 'menu', $slug );
		}
		$node = new Node( 'menu', [ 'menu' => $menu, 'open' => 'dropdown' === $s->text( 'layout' ) ? 'always' : ( [ 'mobile' => 'phone', 'none' => 'never' ][ $s->text( 'dropdown', 'tablet' ) ] ?? 'tablet' ) ] );
		$this->type( $node, $s, 'menu_typography', 'primary' );
		$this->color( $node, $s, 'color_menu_item', 'color', 'text', 'link' );
		$this->color( $node, $s, 'color_menu_item_hover', 'color', 'accent', 'link', 'hover' );
		$this->color( $node, $s, 'toggle_color', 'color', '', 'toggle' );
		$this->color( $node, $s, 'toggle_background_color', 'background-color', '', 'toggle' );
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$node->css( 'justify-content', [ 'left' => 'flex-start', 'start' => 'flex-start', 'center' => 'center', 'right' => 'flex-end', 'end' => 'flex-end', 'justify' => 'space-between' ][ $s->text( "align_items$suffix" ) ] ?? '', $breakpoint, 'list' );
			$space = $s->length( 'padding_horizontal_menu_item', $breakpoint ) ?? ( 'base' === $breakpoint ? '20px' : null );
			$node->css( 'column-gap', $space && preg_match( '/^([0-9.]+)(px|em|rem)$/', $space, $m ) ? Settings::number( 2 * (float) $m[1] ) . $m[2] : null, $breakpoint, 'list' );
		}
		return $node;
	}

	private function posts( string $type, Settings $s ): Node {
		$archive = 'archive-posts' === $type || 'current_query' === $s->text( 'posts_post_type', $s->text( 'post_query_post_type' ) );
		$node    = new Node( 'posts', [ 'source' => $archive ? 'current' : 'latest' ] );
		$post    = $s->text( 'posts_post_type', $s->text( 'post_query_post_type', 'post' ) );
		if ( ! $archive && ! in_array( $post, [ 'by_id', 'related' ], true ) ) {
			$node->props['type'] = $post;
		}
		$count = $s->text( 'posts_per_page', $s->text( 'classic_posts_per_page', $s->text( 'cards_posts_per_page', '6' ) ) );
		if ( is_numeric( $count ) ) {
			$node->props['count'] = $count;
		}
		$skin  = $s->text( '_skin', 'classic' );
		$start = [ 'base' => '3', 'md' => '2', 'sm' => '1' ];
		foreach ( Settings::SUFFIX as $breakpoint => $suffix ) {
			$columns = $s->text( "columns$suffix", $s->text( "{$skin}_columns$suffix", $start[ $breakpoint ] ) );
			$node->css( 'grid-template-columns', '1' === $columns ? 'minmax(0, 1fr)' : "repeat($columns, minmax(0, 1fr))", $breakpoint );
		}
		$node->css( 'row-gap', $s->length( "{$skin}_row_gap" ) ?? $s->length( 'row_gap' ) ?? '35px' )->css( 'column-gap', $s->length( "{$skin}_column_gap" ) ?? $s->length( 'column_gap' ) ?? '30px' );
		$template = str_starts_with( $type, 'loop' ) && is_numeric( $s->values['template_id'] ?? null ) ? ( $this->site['part'] )( (int) $s->values['template_id'] ) : 0;
		if ( $template ) {
			$node->add( new Node( 'part', [ 'ref' => (string) $template ] ) );
		} else {
			$title = ( new Node( 'heading', [ 'text' => '{{post.title}}', 'level' => 'h3', 'link' => [ 'url' => '{{post.url}}' ] ] ) )->base( self::flat() );
			$this->type( $title, $s, "{$skin}_title_typography", 'primary' );
			$this->color( $title, $s, "{$skin}_title_color", 'color', 'secondary' );
			$text = new Node( 'text', [ 'text' => '<p>{{post.excerpt}}</p>' ] );
			$this->type( $text, $s, "{$skin}_excerpt_typography", 'text' );
			$this->color( $text, $s, "{$skin}_excerpt_color", 'color', 'text' );
			$node->add( ( new Node( 'container', [ 'tag' => 'article' ] ) )->base( [ 'row-gap' => '10px' ] )->add(
				( new Node( 'image', [ 'image' => [ 'url' => '{{post.image}}', 'alt' => '' ], 'link' => [ 'url' => '{{post.url}}' ] ] ) )->base( [ 'aspect-ratio' => '3/2', 'object-fit' => 'cover', 'width' => '100%' ] ),
				$title,
				$text
			) );
		}
		$this->note( 'posts' );
		if ( '' !== $s->text( 'pagination_type' ) && $archive ) {
			return ( new Node( 'container' ) )->base( [ 'row-gap' => '30px' ] )->add( $node, new Node( 'pages' ) );
		}
		return $node;
	}

	/** Widgets of a shop. Without WooCommerce there is nothing to turn them into. */
	private function shop( string $type, Settings $s ): ?Node {
		if ( ! $this->elements->find( 'price' ) ) {
			return null;
		}
		$type = str_replace( [ 'woocommerce-product-', 'woocommerce-' ], '', $type );
		$new  = [
			'price' => 'price', 'add-to-cart' => 'addtocart', 'wc-add-to-cart' => 'addtocart', 'images' => 'gallery', 'data-tabs' => 'details', 'rating' => 'rating', 'short-description' => 'summary',
			'breadcrumb' => 'breadcrumb', 'menu-cart' => 'cart', 'cart' => 'shop', 'checkout-page' => 'shop', 'my-account' => 'shop',
			'products' => 'products', 'wc-archive-products' => 'products', 'related' => 'products', 'upsell' => 'products',
		][ $type ] ?? '';
		if ( '' === $new ) {
			return null;
		}
		$node = new Node( $new );
		if ( 'products' === $new ) {
			$from  = $s->text( 'query_post_type', 'product' );
			$query = [ 'wc-archive-products' => 'current', 'related' => 'related', 'upsell' => 'upsells' ][ $type ]
				?? [ 'current_query' => 'current', 'sale' => 'sale', 'featured' => 'featured', 'related_products' => 'related', 'upsells' => 'upsells', 'cross_sells' => 'crosssells' ][ $from ] ?? 'latest';
			$columns = $s->text( 'columns', '4' );
			$columns = is_numeric( $columns ) ? max( 1, min( 12, (int) $columns ) ) : 4;
			$rows    = $s->text( 'rows', 'products' === $type ? '4' : '1' );
			$node->props = [ 'source' => $query, 'count' => (string) min( 100, $columns * ( is_numeric( $rows ) ? max( 1, (int) $rows ) : 1 ) ) ];
			foreach ( [ 'base' => (string) $columns, 'md' => $s->text( 'columns_tablet', '3' ), 'sm' => $s->text( 'columns_mobile', '2' ) ] as $breakpoint => $number ) {
				$node->css( 'grid-template-columns', '1' === $number ? 'minmax(0, 1fr)' : "repeat($number, minmax(0, 1fr))", $breakpoint );
			}
			$node->css( 'row-gap', $s->length( 'row_gap' ) ?? '40px' )->css( 'column-gap', $s->length( 'column_gap' ) ?? '20px' );
			$title = ( new Node( 'heading', [ 'text' => '{{post.title}}', 'level' => 'h3', 'link' => [ 'url' => '{{post.url}}' ] ] ) )->base( self::flat() );
			$this->type( $title, $s, 'title_typography', 'primary' );
			$this->color( $title, $s, 'title_color', 'color', 'primary' );
			$price = new Node( 'price' );
			$this->type( $price, $s, 'price_typography', 'primary' );
			$this->color( $price, $s, 'price_color', 'color', 'primary' );
			$node->add( ( new Node( 'container', [ 'tag' => 'article' ] ) )->base( [ 'row-gap' => '10px', 'height' => '100%' ] )->add(
				( new Node( 'image', [ 'image' => [ 'url' => '{{post.image}}', 'alt' => '' ], 'link' => [ 'url' => '{{post.url}}' ] ] ) )->base( [ 'aspect-ratio' => '1/1', 'object-fit' => 'cover', 'width' => '100%' ] ),
				$title,
				$price,
				( new Node( 'addtocart' ) )->base( [ 'margin-top' => 'auto' ] )
			) );
			$this->note( 'posts' );
			return 'current' === $query && 'yes' === $s->text( 'paginate', 'wc-archive-products' === $type ? 'yes' : '' ) ? ( new Node( 'container' ) )->base( [ 'row-gap' => '30px' ] )->add( new Node( 'sorting' ), $node, new Node( 'pages' ) ) : $node;
		}
		if ( 'shop' === $new ) {
			$node->props['page'] = [ 'checkout-page' => 'checkout', 'my-account' => 'account' ][ $type ] ?? 'cart';
		}
		if ( 'price' === $new || 'summary' === $new ) {
			$this->type( $node, $s, 'typography', 'price' === $new ? 'primary' : 'text' );
			$this->color( $node, $s, 'price' === $new ? 'price_color' : 'text_color', 'color', 'price' === $new ? 'primary' : 'text' );
			$this->text_align( $node, $s, 'text_align' );
		}
		return $node;
	}

	private function post_info( Settings $s ): Node {
		$fields = [ 'date' => 'post.date', 'author' => 'post.author', 'comments' => 'post.comments', 'terms' => 'post.categories' ];
		$parts  = [];
		foreach ( $s->list( 'icon_list' ) as $item ) {
			$type    = $item->text( 'type', 'date' );
			$parts[] = $item->text( 'text_prefix' ) . ( isset( $fields[ $type ] ) ? '{{' . $fields[ $type ] . '}}' : $item->text( 'custom_text' ) );
		}
		$node = new Node( 'text', [ 'text' => '<p>' . implode( ' · ', array_filter( $parts ) ?: [ '{{post.date}}' ] ) . '</p>' ] );
		$this->type( $node, $s, 'icon_typography', 'text' );
		$this->color( $node, $s, 'text_color', 'color', 'secondary' );
		return $node;
	}

	/** @param array<mixed> $element */
	private function part( Settings $s, array $element ): Node {
		$id  = $element['templateID'] ?? $s->values['template_id'] ?? 0;
		$ref = is_numeric( $id ) && $id ? ( $this->site['part'] )( (int) $id ) : 0;
		if ( ! $ref ) {
			$this->note( 'template', is_scalar( $id ) ? (string) $id : '' );
			$node       = new Node( 'container' );
			$node->name = 'Elementor: template ' . ( is_scalar( $id ) ? $id : '' );
			return $node;
		}
		return new Node( 'part', [ 'ref' => (string) $ref ] );
	}

	/* ---------- dynamic values ---------- */

	/** Puts names like {{post.title}} where Elementor stored a dynamic tag. */
	private function dynamic( Settings $s ): void {
		foreach ( is_array( $s->values['__dynamic__'] ?? null ) ? $s->values['__dynamic__'] : [] as $key => $tag ) {
			if ( ! is_string( $tag ) || ! preg_match( '/name="([^"]+)"/', $tag, $name ) ) {
				continue;
			}
			$options = preg_match( '/settings="([^"]*)"/', $tag, $m ) ? json_decode( urldecode( $m[1] ), true ) : [];
			$options = is_array( $options ) ? $options : [];
			$value   = $this->tag( $name[1], $options );
			if ( null === $value ) {
				$this->note( 'dynamic', $name[1] );
				continue;
			}
			$old = $s->values[ $key ] ?? null;
			if ( is_array( $old ) && array_key_exists( 'url', $old ) || in_array( $key, [ 'link', 'image' ], true ) || str_ends_with( (string) $key, '_image' ) ) {
				$s->values[ $key ] = [ 'url' => $value, 'id' => 0 ] + ( is_array( $old ) ? $old : [] );
				continue;
			}
			foreach ( [ 'before', 'after' ] as $side ) {
				$extra = is_string( $options[ $side ] ?? null ) ? $options[ $side ] : '';
				$value = 'before' === $side ? $extra . $value : $value . $extra;
			}
			$s->values[ $key ] = $value;
		}
	}

	/** @param array<mixed> $options */
	private function tag( string $name, array $options ): ?string {
		if ( isset( self::DYNAMIC[ $name ] ) ) {
			return '{{' . self::DYNAMIC[ $name ] . '}}';
		}
		if ( 'post-custom-field' === $name || 'acf-text' === $name || 'acf-url' === $name || 'acf-image' === $name ) {
			$key = $options['custom_key'] ?? '';
			$key = is_string( $key ) && '' !== $key ? $key : ( is_string( $options['key'] ?? null ) ? $options['key'] : '' );
			$key = (string) preg_replace( '/^field_[a-z0-9]+:/', '', $key );
			if ( ! preg_match( '/^[a-zA-Z0-9_-]+$/', $key ) ) {
				return null;
			}
			$this->note( 'meta', $key );
			return "{{post.meta.$key}}";
		}
		if ( 'current-date-time' === $name && 'Y' === ( $options['custom_format'] ?? $options['date_format'] ?? '' ) ) {
			return '{{site.year}}';
		}
		if ( 'shortcode' === $name && is_string( $options['shortcode'] ?? null ) ) {
			return $options['shortcode'];
		}
		if ( in_array( $name, [ 'internal-url', 'popup', 'contact-url' ], true ) ) {
			$url = ( $this->site['link'] )( [ 'name' => $name ] + $options );
			return '' !== $url ? $url : null;
		}
		return null;
	}

	/* ---------- the new elements of Elementor 4 ---------- */

	/**
	 * Only the content. Their styles are stored in a different way.
	 *
	 * @param array<mixed> $children
	 */
	private function atomic( string $type, Settings $s, array $children ): Node {
		$read = function ( string $key ) use ( $s ): string {
			$value = self::plain( $s->values[ $key ] ?? null );
			return is_scalar( $value ) ? (string) $value : '';
		};
		$this->note( 'atomic', $type );
		$image = self::plain( $s->values['image'] ?? null );
		$src   = is_array( $image ) && is_array( $image['src'] ?? null ) ? $image['src'] : [];
		$link  = self::plain( $s->values['link'] ?? null );
		$to    = is_array( $link ) && is_string( $link['destination'] ?? null ) ? [ 'url' => $link['destination'] ] : [ 'url' => '' ];
		$node  = match ( $type ) {
			'e-heading'   => ( new Node( 'heading', [ 'text' => $read( 'title' ), 'level' => self::level( $read( 'tag' ), 'h2' ), 'link' => $to ] ) )->base( self::flat() ),
			'e-paragraph' => new Node( 'text', [ 'text' => $this->rich( $read( 'paragraph' ) ) ] ),
			'e-button'    => new Node( 'button', [ 'text' => $read( 'text' ), 'link' => $to ] ),
			'e-image'     => new Node( 'image', [ 'image' => $this->picture( $src ) ] ),
			'e-divider'   => new Node( 'divider' ),
			'e-youtube'   => new Node( 'video', [ 'url' => $read( 'source' ) ] ),
			'e-flexbox'   => ( new Node( 'container' ) )->base( [ 'flex-direction' => 'row' ] ),
			default       => new Node( 'container' ),
		};
		if ( null !== $node->children ) {
			$node->add( ...$this->elements_of( $children, $node ) );
		}
		return $node;
	}

	/** Every value is wrapped with its type there. */
	private static function plain( mixed $value ): mixed {
		if ( is_array( $value ) && array_key_exists( '$$type', $value ) ) {
			return self::plain( $value['value'] ?? null );
		}
		if ( is_array( $value ) && isset( $value['content'] ) && array_key_exists( 'children', $value ) ) {
			return self::plain( $value['content'] );
		}
		return is_array( $value ) ? array_map( self::plain( ... ), $value ) : $value;
	}
}
