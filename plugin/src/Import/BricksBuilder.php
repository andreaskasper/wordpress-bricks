<?php

namespace Goo1\Builder\Import;

use Goo1\Builder\Compiler;
use Goo1\Builder\Elements;

/**
 * Turns the data of Bricks Builder into a tree of this builder.
 *
 * @phpstan-import-type Site from Converter
 * @phpstan-import-type Result from Converter
 * @phpstan-import-type Rules from BricksStyles
 */
final class BricksBuilder extends Converter {

	private const LAYOUT = [ 'section', 'container', 'block', 'div' ];

	/** Dynamic values with a counterpart. */
	private const DYNAMIC = [
		'post_title' => 'post.title', 'post_excerpt' => 'post.excerpt', 'post_date' => 'post.date', 'post_modified' => 'post.modified', 'post_url' => 'post.url', 'post_link' => 'post.url', 'featured_image' => 'post.image', 'post_comments_count' => 'post.comments',
		'author_name' => 'post.author', 'author_archive_url' => 'post.authorurl', 'post_terms_category' => 'post.categories', 'post_terms_post_tag' => 'post.tags', 'post_terms_product_cat' => 'post.categories', 'post_terms_product_tag' => 'post.tags',
		'archive_title' => 'archive.title', 'archive_description' => 'archive.description', 'term_name' => 'archive.title', 'term_description' => 'archive.description',
		'site_title' => 'site.name', 'site_tagline' => 'site.tagline', 'site_url' => 'site.url', 'current_date:Y' => 'site.year', 'woo_product_title' => 'post.title', 'woo_product_images' => 'post.image',
	];

	/** @var array<string, array<mixed>> the elements by their number */
	private array $all = [];

	/** @var array<string, true> elements that links or CSS point to */
	private array $wanted = [];

	/** @var list<Node> popups made from parts of the page */
	private array $popups = [];

	private int $depth = 0;

	/** @param Site $site */
	public function __construct( Elements $elements, private BricksKit $kit, array $site ) {
		parent::__construct( $elements, $site );
	}

	/**
	 * @param array<mixed> $data     The elements as Bricks Builder stores them, a flat list.
	 * @param array<mixed> $settings Settings of the page or template.
	 * @param string       $anchor   Name under which links open a popup.
	 * @return Result
	 */
	public function convert( array $data, array $settings = [], string $type = 'page', string $anchor = '' ): array {
		$this->reset();
		$this->popups = [];
		$this->depth  = 0;
		$json         = (string) json_encode( [ $data, $settings ] );
		preg_match_all( '/#brxe-([a-z0-9]{4,12})\b/', $json, $m );
		$this->wanted = array_fill_keys( $m[1], true );
		$nodes        = $this->elements_of( $this->tree( $data ), null );
		foreach ( $nodes as $node ) {
			array_unshift( $node->classes, 'b-body' );
		}
		if ( 'popup' === $type ) {
			$popup         = new Node( 'popup' );
			$popup->anchor = $anchor;
			$popup->base( [ 'width' => '640px', 'max-width' => '100%' ] );
			$this->paint( $popup, $settings, [ 'popupContentWidth' => '_width', 'popupContentMaxWidth' => '_widthMax', 'popupContentPadding' => '_padding', 'popupContentBackground' => '_background', 'popupContentBorder' => '_border', 'popupContentBoxShadow' => '_boxShadow' ] );
			$popup->add( ...$nodes );
			$this->note( 'popup' );
			$nodes = [ $popup ];
		} elseif ( 'header' === $type && ! empty( $settings['headerSticky'] ) && $nodes ) {
			$nodes[0]->base( [ 'position' => 'sticky', 'top' => '0', 'z-index' => $nodes[0]->get( 'z-index' ) ?: '9' ] );
		}
		if ( is_string( $settings['customCss'] ?? null ) && '' !== trim( $settings['customCss'] ) ) {
			$this->css .= trim( $this->kit->value( $settings['customCss'] ) ) . "\n";
			$this->note( 'css', 'CSS' );
		}
		foreach ( [ 'customScriptsHeader', 'customScriptsBodyHeader', 'customScriptsBodyFooter' ] as $key ) {
			if ( ! empty( $settings[ $key ] ) ) {
				$this->note( 'script', $key );
			}
		}
		return $this->result( [ ...$nodes, ...$this->popups ] );
	}

	/* ---------- the list of elements ---------- */

	/**
	 * Puts children into their parents.
	 *
	 * @param array<mixed> $list
	 * @return list<array<mixed>>
	 */
	private function tree( array $list ): array {
		$all = [];
		foreach ( $list as $element ) {
			if ( is_array( $element ) && is_scalar( $element['id'] ?? null ) ) {
				$all[ (string) $element['id'] ] = $element;
			}
		}
		$inside = [];
		foreach ( $all as $id => $element ) {
			$parent = is_scalar( $element['parent'] ?? null ) ? (string) $element['parent'] : '0';
			$inside[ isset( $all[ $parent ] ) ? $parent : 'root' ][] = (string) $id;
		}
		$build = function ( string $id, int $depth ) use ( &$build, $all, $inside ): array {
			$children = $inside[ $id ] ?? [];
			$order    = array_flip( array_map( 'strval', array_filter( is_array( $all[ $id ]['children'] ?? null ) ? $all[ $id ]['children'] : [], 'is_scalar' ) ) );
			usort( $children, fn( $a, $b ) => ( $order[ $a ] ?? 999 ) <=> ( $order[ $b ] ?? 999 ) );
			return [ 'children' => $depth < 60 ? array_map( fn( $child ) => $build( $child, $depth + 1 ), $children ) : [] ] + $all[ $id ];
		};
		$this->all += $all;
		return array_map( fn( $id ) => $build( $id, 0 ), $inside['root'] ?? [] );
	}

	/**
	 * A component in the place where it is used, with the values set there.
	 *
	 * @param array<mixed> $element
	 * @return array<mixed>|null
	 */
	private function component( array $element ): ?array {
		$component = $this->kit->components[ (string) $element['cid'] ] ?? null;
		if ( ! $component || $this->depth > 8 ) {
			return null;
		}
		$list   = Settings::items( $component, 'elements' );
		$values = is_array( $element['properties'] ?? null ) ? $element['properties'] : [];
		foreach ( Settings::items( $component, 'properties' ) as $property ) {
			$value = $values[ is_string( $property['id'] ?? null ) ? $property['id'] : '' ] ?? $property['default'] ?? null;
			foreach ( is_array( $property['connections'] ?? null ) && null !== $value ? $property['connections'] : [] as $id => $keys ) {
				foreach ( $list as $i => $item ) {
					if ( (string) ( $item['id'] ?? '' ) === (string) $id ) {
						foreach ( array_filter( (array) $keys, 'is_string' ) as $key ) {
							$list[ $i ]['settings'][ $key ] = $value;
						}
					}
				}
			}
		}
		$tree = $this->tree( $list );
		if ( ! $tree ) {
			return null;
		}
		$own              = is_array( $element['settings'] ?? null ) ? $element['settings'] : [];
		$root             = $tree[0];
		$root['settings'] = $own + ( is_array( $root['settings'] ?? null ) ? $root['settings'] : [] );
		return $root;
	}

	/**
	 * @param array<mixed> $list
	 * @return list<Node>
	 */
	private function elements_of( array $list, ?Node $parent ): array {
		$out = [];
		foreach ( $list as $element ) {
			$node = is_array( $element ) ? $this->element( $element, $parent ) : null;
			if ( $node ) {
				$out[] = $node;
			}
		}
		return $out;
	}

	/** @param array<mixed> $element */
	private function element( array $element, ?Node $parent ): ?Node {
		if ( is_scalar( $element['cid'] ?? null ) && $element['cid'] ) {
			$inner = $this->component( $element );
			if ( ! $inner ) {
				$this->note( 'template', (string) $element['cid'] );
				return null;
			}
			++$this->depth;
			$node = $this->element( $inner, $parent );
			--$this->depth;
			return $node;
		}
		$s = is_array( $element['settings'] ?? null ) ? $element['settings'] : [];
		if ( ! empty( $s['_hideElementFrontend'] ) ) {
			return null;
		}
		$name   = is_string( $element['name'] ?? null ) ? $element['name'] : '';
		$title  = is_string( $element['label'] ?? null ) ? trim( $element['label'] ) : '';
		$before = $this->label;
		$this->label = '' !== $title ? "$title ($name)" : $name;
		$s        = $this->dynamic( $s );
		$children = is_array( $element['children'] ?? null ) ? $element['children'] : [];
		$loop     = ! empty( $s['hasLoop'] ) && is_array( $s['query'] ?? null );
		$node     = in_array( $name, self::LAYOUT, true ) ? $this->box( $name, $s, $children ) : $this->content( $name, $s, $children, $element );
		$node->name = '' !== $title ? $title : $node->name;
		$this->common( $node, $s, is_scalar( $element['id'] ?? null ) ? (string) $element['id'] : '', $element );
		if ( $loop ) {
			$node = $this->loop( $node, $s['query'] );
		}
		$this->label = $before;
		return $node;
	}

	/* ---------- settings every element has ---------- */

	/**
	 * @param array<mixed> $s
	 * @param array<mixed> $element
	 */
	private function common( Node $node, array $s, string $id, array $element ): void {
		$class = "b-$id";
		if ( is_string( $s['_cssId'] ?? null ) && '' !== $s['_cssId'] ) {
			$node->anchor = $s['_cssId'];
		} elseif ( isset( $this->wanted[ $id ] ) ) {
			$node->anchor = "brxe-$id";
		}
		foreach ( array_filter( (array) ( $s['_cssGlobalClasses'] ?? [] ), 'is_string' ) as $known ) {
			if ( isset( $this->kit->classes[ $known ] ) ) {
				$node->classes[] = $this->kit->classes[ $known ];
			}
		}
		foreach ( preg_split( '/\s+/', is_string( $s['_cssClasses'] ?? null ) ? $s['_cssClasses'] : '', -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $own ) {
			$node->classes[] = $own;
		}
		$own = $this->kit->own_css( $s, $class ) . $this->kit->selectors( $element['selectors'] ?? null, ":root .$class" );
		if ( '' !== $own ) {
			$this->css .= $own;
			$this->note( 'css' );
		}
		$this->apply( $node, $this->kit->read( $s ), $class );
		if ( str_contains( $this->css, ".$class" ) ) {
			$node->classes[] = $class;
		}
		$node->classes = array_values( array_unique( $node->classes ) );
		$this->video_background( $node, $s );
		foreach ( Settings::items( $s, '_interactions' ) as $action ) {
			if ( 'popup' === ( $action['target'] ?? '' ) ) {
				continue;
			}
			$name = $action['animationType'] ?? '';
			if ( 'enterView' !== ( $action['trigger'] ?? '' ) || 'startAnimation' !== ( $action['action'] ?? '' ) || ! in_array( $action['target'] ?? '', [ '', 'self' ], true ) || ! is_string( $name ) || ! $node->enter( $name, self::time( $action['animationDuration'] ?? '', '1s' ), self::time( $action['animationDelay'] ?? '' ) ) ) {
				$this->note( 'animation' );
			}
		}
		$name = $s['_animation'] ?? '';
		if ( is_string( $name ) && '' !== $name && ! $node->enter( $name, self::time( $s['_animationDuration'] ?? '', '1s' ), self::time( $s['_animationDelay'] ?? '' ) ) ) {
			$this->note( 'animation' );
		}
		if ( ! empty( $s['_motionElementParallax'] ) || ! empty( $s['_motionBackgroundParallax'] ) ) {
			$this->note( 'animation' );
		}
		if ( ! empty( $s['_conditions'] ) ) {
			// Dropping such a rule silently would show content that was not meant for everyone.
			$this->note( 'condition' );
		}
		if ( ! empty( $s['_attributes'] ) ) {
			$this->note( 'attributes' );
		}
		if ( ! empty( $s['_shapeDividers'] ) ) {
			$this->note( 'style' );
		}
		foreach ( array_keys( $s ) as $key ) {
			if ( preg_match( '/^_\w+:(\w+)/', (string) $key, $m ) && '' === ( $this->kit->breakpoints[ $m[1] ] ?? null ) ) {
				$this->note( 'breakpoint', $m[1] );
				break;
			}
		}
	}

	/**
	 * Styles the editor knows go to the element, everything else becomes CSS of the page.
	 *
	 * @param Rules $rules
	 */
	private function apply( Node $node, array $rules, string $class, string $part = '' ): void {
		$known = $this->elements->find( $node->type )['styles'][ $part ] ?? [];
		$rest  = [];
		foreach ( $rules as $breakpoint => $states ) {
			foreach ( $states as $state => $set ) {
				foreach ( $set as $property => $value ) {
					if ( in_array( $state, [ '', 'hover' ], true ) && in_array( $property, $known, true ) && $this->elements->valid_style( $property, $value ) ) {
						$node->css( $property, $value, $breakpoint, $part, $state );
					} else {
						$rest[ $breakpoint ][ $state ][ $property ] = $value;
					}
				}
			}
		}
		if ( $rest && '' !== $class ) {
			$css = BricksKit::plain( $rest, ".$class.$class" . ( '' !== $part ? " .gp-$part" : '' ) );
			if ( '' !== $css ) {
				$this->css .= $css;
				$this->note( 'extra' );
			}
		} elseif ( $rest ) {
			foreach ( array_merge( ...array_map( fn( $states ) => array_merge( ...array_values( $states ) ), array_values( $rest ) ) ) as $property => $value ) {
				if ( in_array( $property, $known, true ) ) {
					$this->note( 'value', mb_substr( "$property: $value", 0, 120 ) );
				}
			}
		}
	}

	/**
	 * Settings with names of their own, for the element itself or one of its parts.
	 *
	 * @param array<mixed>          $s
	 * @param array<string, string> $names
	 */
	private function paint( Node $node, array $s, array $names, string $part = '' ): Node {
		$this->apply( $node, $this->kit->read( BricksStyles::renamed( $s, $names ) ), '', $part );
		return $node;
	}

	/** A time as CSS. Older pages name one with a word. */
	private static function time( mixed $value, string $default = '' ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = [ 'very-slow' => '3s', 'slower' => '3s', 'slow' => '2s', 'fast' => '0.8s', 'faster' => '0.5s', 'very-fast' => '0.5s' ][ $value ] ?? $value;
		return is_numeric( $value ) ? "{$value}s" : ( preg_match( '/^[0-9.]+m?s$/', $value ) ? $value : $default );
	}

	/** @param array<mixed> $s */
	private function video_background( Node $node, array $s ): void {
		$url = $s['_background']['videoUrl'] ?? '';
		if ( ! is_string( $url ) || '' === $url || null === $node->children ) {
			return;
		}
		if ( ! preg_match( '/\.(mp4|webm|ogv|m4v|mov)(\?|$)/i', $url ) ) {
			$this->note( 'video' );
			return;
		}
		$video          = self::layer( new Node( 'video', [ 'file' => $url, 'loop' => '1' ] ) )->base( [ 'object-fit' => 'cover', 'max-width' => 'none' ] );
		$node->children = [ $video, ...$node->children ];
		$node->base( [ 'position' => 'relative', 'z-index' => $node->get( 'z-index' ) ?: '0' ] );
	}

	/* ---------- texts and links ---------- */

	/** @param array<mixed> $s */
	private static function text( array $s, string $key, string $default = '' ): string {
		$value = $s[ $key ] ?? null;
		return is_scalar( $value ) && ! is_bool( $value ) && '' !== (string) $value ? (string) $value : $default;
	}

	/**
	 * Replaces dynamic values everywhere in the settings.
	 *
	 * @param array<mixed> $values
	 * @return array<mixed>
	 */
	private function dynamic( array $values ): array {
		foreach ( $values as $key => $value ) {
			if ( in_array( $key, [ '_cssCustom', '_conditions', 'query', 'code', 'cssCode', 'javascriptCode', '_interactions' ], true ) || is_string( $key ) && str_starts_with( $key, '_cssCustom' ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$tag = $value['useDynamicData'] ?? null;
				$tag = is_array( $tag ) ? $tag['name'] ?? null : $tag;
				if ( is_string( $tag ) && '' !== $tag ) {
					$value = [ 'url' => $this->tags( $tag ) ] + $value;
				}
				$values[ $key ] = $this->dynamic( $value );
			} elseif ( is_string( $value ) && str_contains( $value, '{' ) ) {
				$values[ $key ] = $this->tags( $value );
			}
		}
		return $values;
	}

	private function tags( string $text ): string {
		return (string) preg_replace_callback( '/\{([a-z][a-z0-9_-]*)((?::[^{}\s]*)?)[^{}\n]*\}/i', function ( array $m ): string {
			[ $all, $name, $rest ] = $m;
			$known = self::DYNAMIC[ $name . $rest ] ?? ( 'current_date' === $name ? null : self::DYNAMIC[ $name ] ?? null );
			if ( null !== $known ) {
				return '{{' . $known . '}}';
			}
			if ( preg_match( '/^(?:cf|acf|mb|jet|jetengine|pods|cmb2|toolset)_(\w[\w-]*)$/', $name, $field ) ) {
				$this->note( 'meta', $field[1] );
				return "{{post.meta.$field[1]}}";
			}
			if ( preg_match( '/^(echo|do_action|post_|author_|wp_|site_|woo_|term_|archive_|query_|url_|current_|search_|read_more|popup_)/', $name ) ) {
				$this->note( 'dynamic', $all );
				return '';
			}
			return $all;
		}, $text );
	}

	/** @return array{url: string, target?: string, rel?: string} */
	private function target( mixed $link ): array {
		$link = is_string( $link ) ? [ 'url' => $link ] : $link;
		if ( ! is_array( $link ) ) {
			return [ 'url' => '' ];
		}
		$url = is_string( $link['url'] ?? null ) ? trim( $link['url'] ) : '';
		if ( in_array( $link['type'] ?? '', [ 'internal', 'taxonomy' ], true ) ) {
			$id  = $link['postId'] ?? $link['term'] ?? 0;
			$url = ( $this->site['link'] )( [ 'name' => 'internal-url' ] + ( isset( $link['postId'] ) ? [ 'post_id' => $id ] : [ 'taxonomy_id' => is_string( $id ) && str_contains( $id, '::' ) ? explode( '::', $id )[1] : $id ] ) ) ?: $url;
		}
		if ( '' === $url ) {
			return [ 'url' => '' ];
		}
		$new = ! empty( $link['newTab'] );
		$rel = trim( ( $new ? 'noopener ' : '' ) . ( is_string( $link['rel'] ?? null ) ? $link['rel'] : ( ! empty( $link['nofollow'] ) ? 'nofollow' : '' ) ) );
		return [ 'url' => $url ] + ( $new ? [ 'target' => '_blank' ] : [] ) + ( '' !== $rel ? [ 'rel' => implode( ' ', array_unique( explode( ' ', $rel ) ) ) ] : [] );
	}

	/**
	 * The link of an element, or the popup a click on it opens.
	 *
	 * @param array<mixed> $s
	 * @return array{url: string, target?: string, rel?: string}
	 */
	private function link_of( array $s, string $key = 'link' ): array {
		$link = $this->target( $s[ $key ] ?? null );
		foreach ( Settings::items( $s, '_interactions' ) as $action ) {
			if ( 'popup' === ( $action['target'] ?? '' ) && 'click' === ( $action['trigger'] ?? 'click' ) && 'show' === ( $action['action'] ?? 'show' ) ) {
				$url = ( $this->site['link'] )( [ 'name' => 'popup', 'popup' => $action['templateId'] ?? 0 ] );
				if ( '' !== $url ) {
					return [ 'url' => $url ];
				}
				$this->note( 'template', is_scalar( $action['templateId'] ?? null ) ? (string) $action['templateId'] : '' );
			}
		}
		return $link;
	}

	private function rich( string $html ): string {
		$html = trim( $this->kit->value( $html ) );
		return '' === $html || preg_match( '~<(p|div|h[1-6]|ul|ol|table|blockquote|figure|section|pre|hr)[\s>/]~i', $html ) ? $html : '<p>' . nl2br( $html, false ) . '</p>';
	}

	private function outline( mixed $icon ): string {
		if ( ! is_array( $icon ) ) {
			return '';
		}
		$svg = is_array( $icon['svg'] ?? null ) ? $icon['svg'] : [];
		if ( is_string( $svg['url'] ?? null ) && '' !== $svg['url'] ) {
			$path = ( $this->site['svg'] )( is_numeric( $svg['id'] ?? null ) ? (int) $svg['id'] : 0, $svg['url'] );
			if ( '' === $path ) {
				$this->note( 'icon', basename( $svg['url'] ) );
			}
			return $path;
		}
		$value = is_string( $icon['icon'] ?? null ) ? $icon['icon'] : '';
		return '' === $value ? '' : $this->glyph( [ 'fontawesomeBrands' => 'fa-brands', 'fontawesomeRegular' => 'fa-regular' ][ $icon['library'] ?? '' ] ?? '', $value );
	}

	/** @return array<string, string> */
	private function image( mixed $image ): array {
		return $this->picture( $image, is_array( $image ) && is_string( $image['size'] ?? null ) ? $image['size'] : '' );
	}

	private function title( string $text, string $level = 'h3' ): Node {
		$node = new Node( 'heading', [ 'text' => $text, 'level' => $level ] );
		$node->classes[] = in_array( $level, [ 'p', 'div' ], true ) ? 'b-body' : "b-$level";
		return $node;
	}

	private function paragraph( string $html ): Node {
		$node = new Node( 'text', [ 'text' => $this->rich( $html ) ] );
		$node->classes[] = 'b-html';
		return $node;
	}

	/** @param array<string, string> $set */
	private static function group( array $set, ?Node ...$children ): Node {
		return ( new Node( 'container' ) )->base( $set )->add( ...array_values( array_filter( $children ) ) );
	}

	/* ---------- containers ---------- */

	/**
	 * @param array<mixed> $s
	 * @param array<mixed> $children
	 */
	private function box( string $name, array $s, array $children ): Node {
		$node = new Node( 'grid' === self::text( $s, '_display' ) ? 'grid' : 'container' );
		$tag  = self::text( $s, 'tag', 'section' === $name ? 'section' : 'div' );
		$tag  = 'custom' === $tag ? self::text( $s, 'customTag', 'div' ) : $tag;
		if ( in_array( $tag, 'grid' === $node->type ? [ 'section' ] : [ 'section', 'header', 'footer', 'main', 'article', 'aside', 'nav' ], true ) ) {
			$node->props['tag'] = $tag;
		} elseif ( 'a' === $tag ) {
			$this->note( 'link' );
		}
		$node->classes[] = "b-$name";
		return $this->fill( $node, $children );
	}

	/** @param array<mixed> $children */
	private function fill( Node $node, array $children ): Node {
		$made = $this->elements_of( $children, $node );
		return $this->absorb( $node->add( ...$made ) );
	}

	/** Bricks Builder repeats an element inside a container. Here the container itself is the list. */
	private function absorb( Node $node ): Node {
		$only = $node->children[0] ?? null;
		if ( 1 !== count( $node->children ?? [] ) || ! $only || ! in_array( $only->type, [ 'posts', 'products' ], true ) || $only->styles || $only->classes || ! in_array( $node->type, [ 'container', 'grid' ], true ) ) {
			return $node;
		}
		$tag            = $node->props['tag'] ?? '';
		$node->base( [ 'display' => 'grid' === $node->type ? 'grid' : ( $node->classes[0] === 'b-div' ? '' : 'flex' ) ] );
		$node->type     = $only->type;
		$node->props    = $only->props;
		$node->children = $only->children;
		if ( '' !== $tag && 'section' !== $tag ) {
			$this->note( 'style' );
		}
		return $node;
	}

	/** @param array<mixed> $query */
	private function loop( Node $node, array $query ): Node {
		$kind = is_string( $query['objectType'] ?? null ) ? $query['objectType'] : 'post';
		if ( 'post' !== $kind ) {
			$this->note( 'loop', $kind );
			return $node;
		}
		return $this->query( $query )->add( $node );
	}

	/** @param array<mixed> $query */
	private function query( array $query ): Node {
		$types = array_values( array_filter( (array) ( $query['post_type'] ?? [] ), 'is_string' ) );
		$type  = $types[0] ?? 'post';
		$shop  = 'product' === $type && $this->elements->find( 'products' );
		$node  = new Node( $shop ? 'products' : 'posts' );
		$node->children = [];
		$current        = ! empty( $query['is_archive_main_query'] ) || ! empty( $query['is_main_query'] );
		$node->props    = [ 'source' => $current ? 'current' : 'latest' ];
		if ( ! $current && ! $shop ) {
			$node->props['type'] = $type;
		}
		$count = $query['posts_per_page'] ?? '';
		if ( is_numeric( $count ) && ! $current ) {
			$node->props['count'] = (string) ( (int) $count < 1 ? 100 : min( 100, (int) $count ) );
		}
		if ( is_numeric( $query['offset'] ?? null ) ) {
			$node->props['offset'] = (string) (int) $query['offset'];
		}
		$by    = (string) ( is_array( $query['orderby'] ?? null ) ? reset( $query['orderby'] ) : $query['orderby'] ?? 'date' );
		$order = strtolower( is_string( $query['order'] ?? null ) ? $query['order'] : 'desc' );
		$order = [ 'title' => 'title', 'menu_order' => 'manual', 'rand' => 'random' ][ $by ] ?? ( 'asc' === $order && ! $shop ? 'oldest' : 'newest' );
		if ( 'newest' !== $order ) {
			$node->props['order'] = $order;
		}
		$this->note( 'posts' );
		return $node;
	}

	/* ---------- content ---------- */

	/**
	 * @param array<mixed> $s
	 * @param array<mixed> $children
	 * @param array<mixed> $element
	 */
	private function content( string $name, array $s, array $children, array $element ): Node {
		$node = match ( $name ) {
			'heading', 'post-title', 'product-title' => $this->heading( $name, $s ),
			'text', 'text-basic', 'text-link', 'post-excerpt' => $this->words( $name, $s ),
			'button'                              => $this->button( $s ),
			'icon', 'svg'                         => $this->icon( $name, $s ),
			'image', 'logo'                       => $this->image_element( $name, $s ),
			'video'                               => $this->video( $s ),
			'divider'                             => $this->divider( $s ),
			'icon-box'                            => $this->icon_box( $s ),
			'list'                                => $this->list( $s ),
			'social-icons', 'post-sharing'        => $this->social( $name, $s ),
			'accordion', 'tabs'                   => $this->accordion( $name, $s ),
			'accordion-nested', 'tabs-nested'     => $this->nested( $name, $s, $children ),
			'slider-nested'                       => $this->carousel( $s )->add( ...$this->elements_of( $children, null ) ),
			'slider', 'carousel', 'image-gallery' => $this->gallery( $name, $s ),
			'testimonials', 'team-members'        => $this->people( $name, $s ),
			'pricing-tables'                      => $this->prices( $s ),
			'alert'                               => self::group( [ 'padding-top' => '15px', 'padding-right' => '15px', 'padding-bottom' => '15px', 'padding-left' => '15px', 'width' => '100%' ], $this->paragraph( self::text( $s, 'content' ) ) ),
			'counter'                             => $this->title( self::text( $s, 'prefix' ) . self::text( $s, 'countTo' ) . self::text( $s, 'suffix' ), 'div' ),
			'animated-typing'                     => $this->typing( $s ),
			'html'                                => new Node( 'html', [ 'html' => $this->kit->value( self::text( $s, 'html' ) ) ] ),
			'code'                                => $this->code( $s ),
			'shortcode'                           => new Node( 'shortcode', [ 'text' => self::text( $s, 'shortcode' ) ] ),
			'map'                                 => $this->map( $s ),
			'form'                                => $this->form( $s ),
			'search'                              => $this->search( $s ),
			'nav-menu'                            => $this->menu( $s ),
			'nav-nested'                          => $this->fill( ( new Node( 'container', [ 'tag' => 'nav' ] ) )->base( [ 'flex-direction' => 'row', 'flex-wrap' => 'wrap', 'align-items' => 'center' ] ), $this->without_toggles( $children ) ),
			'dropdown'                            => $this->dropdown( $s, $children ),
			'offcanvas'                           => $this->offcanvas( $children, $element ),
			'toggle'                              => $this->toggle( $s ),
			'template'                            => $this->part( $s ),
			'posts', 'related-posts'              => $this->posts( $name, $s ),
			'post-content'                        => new Node( 'content' ),
			'post-comments'                       => new Node( 'comments' ),
			'post-meta'                           => $this->meta( $s ),
			'post-author'                         => self::group( [ 'row-gap' => '10px' ], $this->title( '{{post.author}}' ) ),
			'post-taxonomy'                       => $this->paragraph( 'post_tag' === self::text( $s, 'taxonomy' ) ? '{{post.tags}}' : '{{post.categories}}' ),
			'pagination'                          => new Node( 'pages' ),
			default                               => $this->shop( $name, $s ),
		};
		if ( ! $node ) {
			$node = new Node( 'container' );
			$node->name = "Bricks Builder: $name";
			$this->note( 'widget', $name );
			$this->fill( $node, $children );
		}
		if ( 'container' === $node->type && ! $node->classes ) {
			$node->base( [ 'max-width' => '100%' ] );
		}
		return $node;
	}

	/** @param array<mixed> $s */
	private function heading( string $name, array $s ): Node {
		$start = 'heading' === $name ? 'h3' : 'h1';
		$level = self::text( $s, 'tag', $start );
		$level = self::level( 'custom' === $level ? self::text( $s, 'customTag', $start ) : $level, $start );
		$text  = 'heading' === $name ? self::text( $s, 'text' ) : self::text( $s, 'prefix' ) . '{{post.title}}' . self::text( $s, 'suffix' );
		$node  = $this->title( $this->kit->value( $text ), $level );
		$link  = ! empty( $s['linkToPost'] ) ? [ 'url' => '{{post.url}}' ] : $this->link_of( $s );
		if ( '' !== $link['url'] ) {
			$node->props['link'] = $link;
		}
		$this->button_color( $node, $s, false );
		if ( ! empty( $s['separator'] ) && 'none' !== $s['separator'] ) {
			$this->note( 'style' );
		}
		return $node;
	}

	/** @param array<mixed> $s */
	private function words( string $name, array $s ): Node {
		if ( 'post-excerpt' === $name ) {
			return $this->paragraph( '{{post.excerpt}}' );
		}
		$link = $this->link_of( $s );
		$text = self::text( $s, 'text' );
		if ( 'text' === $name ) {
			$node = $this->paragraph( $text );
			return $this->paint( $node, $s, [] );
		}
		$tag = self::text( $s, 'tag', 'div' );
		if ( 'text-link' === $name && ! empty( $s['icon'] ) ) {
			$icon = $this->outline( $s['icon'] );
			$node = new Node( 'iconlist', [ 'items' => [ [ 'text' => $text, 'link' => $link ] + ( '' !== $icon ? [ 'icon' => $icon ] : [] ) ] ] );
			$this->paint( $node, $s, [ 'iconColor' => '_color', 'iconSize' => '_width' ], 'icon' );
			return $this->paint( $node, $s, [ 'iconGap' => '_columnGap' ], 'item' );
		}
		// Short texts are a line without formatting, longer ones keep their HTML.
		if ( '' === $link['url'] && preg_match( '~<(p|div|ul|ol|li|h[1-6]|img|figure)[\s>]~i', $text ) ) {
			return $this->paragraph( $text );
		}
		$node = new Node( 'heading', [ 'text' => $this->kit->value( $text ), 'level' => self::level( $tag, 'div' ) ] );
		if ( '' !== $link['url'] ) {
			$node->props['link'] = $link;
		}
		return $node->base( self::flat() );
	}

	/**
	 * The color of a button or heading chosen from the theme style.
	 *
	 * @param array<mixed> $s
	 */
	private function button_color( Node $node, array $s, bool $button = true ): void {
		$color = self::text( $s, 'style' );
		if ( '' === $color ) {
			return;
		}
		$shade = $this->kit->color( $this->kit->shade( $color ) );
		if ( ! $button ) {
			$node->css( 'color', $shade );
		} elseif ( ! empty( $s['outline'] ) ) {
			$node->base( [ 'border-style' => 'solid', 'border-top-width' => '1px', 'border-right-width' => '1px', 'border-bottom-width' => '1px', 'border-left-width' => '1px' ] )->css( 'border-color', $shade )->css( 'color', $shade )->css( 'background-color', 'transparent' );
		} elseif ( in_array( $color, BricksKit::BUTTONS, true ) ) {
			$node->classes[] = "b-button-$color";
		} else {
			$this->apply( $node, $this->kit->read( $this->kit->button( $color ) ), '' );
		}
	}

	/** @param array<mixed> $s */
	private function button( array $s ): Node {
		$node            = new Node( 'button', [ 'text' => $this->kit->value( self::text( $s, 'text' ) ), 'link' => $this->link_of( $s ) ] );
		$node->classes[] = 'b-button';
		$this->button_color( $node, $s );
		$size = [ 'sm' => [ '0.4em', '14px' ], 'lg' => [ '0.6em', '18px' ], 'xl' => [ '0.8em', '20px' ] ][ self::text( $s, 'size' ) ] ?? null;
		if ( $size ) {
			$node->base( [ 'padding-top' => $size[0], 'padding-bottom' => $size[0], 'font-size' => $size[1] ] );
		}
		if ( ! empty( $s['circle'] ) ) {
			$node->base( [ 'border-radius' => '40px' ] );
		}
		if ( ! empty( $s['block'] ) ) {
			$node->base( [ 'display' => 'block', 'width' => '100%' ] );
		}
		if ( ! empty( $s['icon'] ) ) {
			$this->note( 'icon', self::text( is_array( $s['icon'] ) ? $s['icon'] : [], 'icon' ) );
		}
		return $node;
	}

	/** @param array<mixed> $s */
	private function icon( string $name, array $s ): Node {
		$link = $this->link_of( $s );
		if ( 'svg' === $name ) {
			$file = is_array( $s['file'] ?? null ) ? $s['file'] : [];
			$url  = is_string( $file['url'] ?? null ) ? $file['url'] : '';
			$path = '' !== $url ? ( $this->site['svg'] )( is_numeric( $file['id'] ?? null ) ? (int) $file['id'] : 0, $url ) : '';
			if ( '' === $path ) {
				if ( '' === $url ) {
					$this->note( 'icon', 'SVG' );
				}
				$node = new Node( 'image', [ 'image' => $this->picture( $file, 'full' ) ] );
			} else {
				$node = new Node( 'icon', [ 'icon' => $path ] );
				$this->paint( $node, $s, [ 'width' => '_fontSize', 'height' => '_fontSize', 'fill' => '_color' ] );
			}
			$this->paint( $node, 'image' === $node->type ? $s : [], [ 'width' => '_width', 'height' => '_height' ] );
		} else {
			$path = $this->outline( $s['icon'] ?? null );
			$node = new Node( 'icon', '' !== $path ? [ 'icon' => $path ] : [] );
			$node->base( [ 'font-size' => '60px' ] );
			$this->paint( $node, $s, [ 'iconColor' => '_color', 'iconSize' => '_fontSize' ] );
		}
		if ( '' !== $link['url'] ) {
			$node->props['link'] = $link;
		}
		return 'icon' === $node->type ? $node->base( [ 'align-self' => 'auto' ] ) : $node;
	}

	/** @param array<mixed> $s */
	private function image_element( string $name, array $s ): Node {
		$logo  = 'logo' === $name;
		$image = $this->image( $s[ $logo ? 'logo' : 'image' ] ?? null );
		if ( $logo && '' === ( $image['url'] ?? '' ) ) {
			return $this->title( self::text( $s, 'logoText', '{{site.name}}' ), 'div' );
		}
		if ( '' !== self::text( $s, 'altText' ) ) {
			$image['alt'] = self::text( $s, 'altText' );
		}
		$node = new Node( 'image', [ 'image' => $image ] );
		if ( $logo ) {
			$node->props['link'] = $this->target( $s['logoUrl'] ?? null );
			if ( '' === $node->props['link']['url'] ) {
				$node->props['link'] = [ 'url' => '{{site.url}}' ];
			}
			$this->paint( $node, $s, [ 'logoWidth' => '_width', 'logoHeight' => '_height' ] );
		} else {
			$to = self::text( $s, 'link' );
			if ( 'url' === $to ) {
				$node->props['link'] = $this->target( $s['url'] ?? null );
			} elseif ( in_array( $to, [ 'lightbox', 'media', 'attachment' ], true ) ) {
				$node->props['link'] = [ 'url' => is_string( $s['image']['full'] ?? null ) ? $s['image']['full'] : (string) ( $image['url'] ?? '' ) ];
				if ( 'lightbox' === $to ) {
					$this->note( 'lightbox' );
				}
			}
		}
		$caption = self::text( $s, 'captionCustom' );
		if ( '' === $caption || 'none' === self::text( $s, 'caption' ) ) {
			return $node;
		}
		return self::group( [ 'row-gap' => '10px' ], $node, $this->paragraph( $caption ) );
	}

	/** @param array<mixed> $s */
	private function video( array $s ): Node {
		$node = new Node( 'video' );
		$kind = self::text( $s, 'videoType', 'youtube' );
		$id   = self::text( $s, 'vimeo' === $kind ? 'vimeoId' : 'youTubeId' );
		if ( in_array( $kind, [ 'media', 'file', 'meta' ], true ) ) {
			$file = is_string( $s['media']['url'] ?? null ) && 'media' === $kind ? $s['media']['url'] : self::text( $s, 'fileUrl' );
			$node->props['file'] = $file;
			if ( ! empty( $s['fileAutoplay'] ) && ! empty( $s['fileMute'] ) ) {
				$node->props['loop'] = '1';
			} elseif ( ! empty( $s['fileAutoplay'] ) ) {
				$this->note( 'autoplay' );
			}
		} elseif ( '' !== $id ) {
			$node->props['url'] = preg_match( '~^https?://~', $id ) ? $id : ( 'vimeo' === $kind ? "https://vimeo.com/$id" : "https://www.youtube.com/watch?v=$id" );
			if ( ! empty( $s['youtubeAutoplay'] ) || ! empty( $s['vimeoAutoplay'] ) ) {
				$this->note( 'autoplay' );
			}
		}
		foreach ( [ 'previewImageCustom', 'videoPoster' ] as $key ) {
			if ( ! empty( $s[ $key ]['url'] ) ) {
				$node->props['image'] = $this->image( $s[ $key ] );
			}
		}
		return $node;
	}

	/** @param array<mixed> $s */
	private function divider( array $s ): Node {
		$node = ( new Node( 'divider' ) )->base( [ 'border-style' => 'solid', 'border-top-width' => '1px' ] );
		$this->paint( $node, array_filter( [ 'width' => $s['width'] ?? null ] ) + $s, [ 'width' => '_width', 'color' => '_borderColor' ] );
		$style = self::text( $s, 'style' );
		if ( in_array( $style, [ 'dashed', 'dotted', 'double' ], true ) ) {
			$node->base( [ 'border-style' => $style ] );
		}
		if ( 'vertical' === self::text( $s, 'direction' ) || ! empty( $s['icon'] ) ) {
			$this->note( 'style' );
		}
		return $node->css( 'border-top-width', ( new BricksStyles( $this->kit ) )->length( $s['height'] ?? null ) );
	}

	/** @param array<mixed> $s */
	private function icon_box( array $s ): Node {
		// The text of this element holds title and description in one.
		$html  = self::text( $s, 'content' );
		$title = '';
		$level = 'h4';
		if ( preg_match( '~^\s*<(h[2-6])[^>]*>(.*?)</\1>~is', $html, $m ) ) {
			[ $level, $title, $html ] = [ strtolower( $m[1] ), $m[2], substr( $html, strlen( $m[0] ) ) ];
		}
		$node = new Node( 'iconbox', [ 'title' => $this->kit->value( $title ), 'level' => $level, 'text' => $this->rich( $html ), 'link' => $this->target( $s['link'] ?? null ) ] );
		$path = $this->outline( $s['icon'] ?? null );
		if ( '' !== $path ) {
			$node->props['icon'] = $path;
		}
		$direction = self::text( $s, 'direction', 'column' );
		$node->base( [ 'flex-direction' => $direction ] );
		if ( str_starts_with( $direction, 'row' ) ) {
			$node->base( [ 'align-items' => 'flex-start' ] );
		}
		$this->paint( $node, $s, [ 'gap' => '_gap', 'textAlign' => '_textAlign', 'verticalAlign' => '_alignItems' ] );
		$this->paint( $node, $s, [ 'iconSize' => '_width', 'iconColor' => '_color' ], 'icon' );
		$this->paint( $node, $s, [ 'iconSize' => '_height' ], 'icon' );
		if ( ! empty( $s['iconBackgroundColor'] ) || ! empty( $s['iconBorder'] ) ) {
			$this->note( 'style' );
		}
		$this->paint( $node, $s, [ 'typographyHeading' => '_typography' ], 'title' );
		return $this->paint( $node, $s, [ 'typographyBody' => '_typography' ], 'text' );
	}

	/** @param array<mixed> $s */
	private function list( array $s ): Node {
		$common = ! empty( $s['icon'] ) ? $this->outline( $s['icon'] ) : '';
		$items  = [];
		$rich   = false;
		$bare   = true;
		foreach ( Settings::items( $s, 'items' ) as $item ) {
			$icon  = ! empty( $item['icon'] ) ? $this->outline( $item['icon'] ) : $common;
			$bare  = $bare && '' === $icon;
			$extra = array_filter( [ self::text( $item, 'meta' ), self::text( $item, 'description' ) ] );
			$rich  = $rich || $extra;
			$link  = $this->target( $item['link'] ?? null );
			$items[] = [ 'text' => $this->kit->value( implode( '<br>', [ self::text( $item, 'title' ), ...$extra ] ) ) ] + ( '' !== $icon ? [ 'icon' => $icon ] : [] ) + ( '' !== $link['url'] ? [ 'link' => $link ] : [] );
		}
		if ( $rich ) {
			$this->note( 'style' );
		}
		$node = new Node( 'iconlist', [ 'items' => $items ] );
		if ( $bare ) {
			$node->base( [ 'width' => '0', 'height' => '0' ], 'icon' )->base( [ 'column-gap' => '0' ], 'item' );
		}
		$this->paint( $node, $s, [ 'titleTypography' => '_typography' ] );
		$this->paint( $node, $s, [ 'iconColor' => '_color', 'iconSize' => '_width' ], 'icon' );
		return $node;
	}

	/** @param array<mixed> $s */
	private function social( string $name, array $s ): ?Node {
		if ( 'post-sharing' === $name ) {
			return null;
		}
		$items = [];
		foreach ( Settings::items( $s, 'icons' ) as $item ) {
			$icon    = $this->outline( $item['icon'] ?? null );
			$label   = self::text( $item, 'label', ucfirst( str_replace( '-', ' ', (string) preg_replace( '/^.*(fa|ti|ion-logo|ion-ios|ion-md)-/', '', self::text( is_array( $item['icon'] ?? null ) ? $item['icon'] : [], 'icon' ) ) ) ) );
			$items[] = array_filter( [ 'label' => $label, 'icon' => $icon ] ) + [ 'link' => $this->target( $item['link'] ?? null ) ];
			if ( ! empty( $item['background'] ) || ! empty( $item['color'] ) ) {
				$this->note( 'style' );
			}
		}
		$node = ( new Node( 'social', [ 'items' => $items ] ) )->base( [ 'font-size' => '18px' ] );
		$this->paint( $node, $s, [ 'direction' => '_direction', 'gap' => '_gap', 'iconSize' => '_fontSize', 'iconsTypography' => '_typography' ] );
		return $this->paint( $node, $s, [ 'iconColor' => '_color', 'iconBackgroundColor' => '_bgColor', 'iconPadding' => '_padding', 'iconBorder' => '_border' ], 'item' );
	}

	/**
	 * @param array<mixed>                                            $s
	 * @param list<array{title: string, text: string, open?: string}> $items
	 */
	private function accordion( string $name, array $s, ?array $items = null ): Node {
		$tabs = str_starts_with( $name, 'tabs' );
		if ( null === $items ) {
			$items = [];
			foreach ( Settings::items( $s, $tabs ? 'tabs' : 'accordions' ) as $i => $item ) {
				$items[] = [ 'title' => $this->kit->value( trim( self::text( $item, 'title' ) . ' ' . self::text( $item, 'subtitle' ) ) ), 'text' => $this->rich( self::text( $item, 'content' ) ), 'open' => 0 === $i && ( $tabs || ! empty( $s['expandFirstItem'] ) ) ? '1' : '' ];
			}
		}
		if ( $tabs ) {
			$this->note( 'tabs' );
		}
		$node = ( new Node( 'accordion', [ 'items' => $items, 'single' => empty( $s['independentToggle'] ) ? '1' : '' ] ) )->base( [ 'width' => '100%' ] );
		$this->paint( $node, $s, [ 'titleTypography' => '_typography', 'titlePadding' => '_padding', 'titleBackgroundColor' => '_bgColor', 'titleBorder' => '_border' ], 'title' );
		return $this->paint( $node, $s, [ 'contentTypography' => '_typography', 'contentPadding' => '_padding', 'contentBackgroundColor' => '_bgColor', 'contentBorder' => '_border' ], 'text' );
	}

	/**
	 * Accordions and tabs built from single elements. With nothing but texts inside they work as before.
	 *
	 * @param array<mixed> $s
	 * @param array<mixed> $children
	 */
	private function nested( string $name, array $s, array $children ): Node {
		$pairs = [];
		if ( 'tabs-nested' === $name ) {
			$titles = $children[0]['children'] ?? [];
			$panes  = $children[1]['children'] ?? [];
			foreach ( $panes as $i => $pane ) {
				$pairs[] = [ $titles[ $i ] ?? [], [ $pane ] ];
			}
		} else {
			foreach ( $children as $child ) {
				$inside  = is_array( $child['children'] ?? null ) ? $child['children'] : [];
				$pairs[] = [ $inside[0] ?? [], array_slice( $inside, 1 ) ];
			}
		}
		$items = [];
		foreach ( $pairs as $i => [ $title, $pane ] ) {
			$text    = self::only_text( $pane );
			$items[] = null === $text ? null : [ 'title' => strip_tags( $this->tags( implode( ' ', self::titles( $title ) ) ) ), 'text' => $this->rich( $this->tags( $text ) ), 'open' => 0 === $i && 'tabs-nested' === $name ? '1' : '' ];
		}
		if ( $items && ! in_array( null, $items, true ) ) {
			return $this->accordion( $name, $s, $items );
		}
		$node = self::group( [ 'row-gap' => '20px', 'width' => '100%' ] );
		foreach ( $pairs as [ $title, $pane ] ) {
			$node->add( $this->title( strip_tags( $this->tags( implode( ' ', self::titles( $title ) ) ) ) ), ...$this->elements_of( $pane, $node ) );
		}
		$this->note( 'nested', $name );
		return $node;
	}

	/**
	 * @param array<mixed> $element
	 * @return list<string>
	 */
	private static function titles( array $element ): array {
		$text = in_array( $element['name'] ?? '', [ 'heading', 'text', 'text-basic', 'text-link', 'button' ], true ) ? self::text( is_array( $element['settings'] ?? null ) ? $element['settings'] : [], 'text' ) : '';
		return [ ...( '' !== $text ? [ $text ] : [] ), ...array_merge( [], ...array_map( self::titles( ... ), array_filter( is_array( $element['children'] ?? null ) ? $element['children'] : [], 'is_array' ) ) ) ];
	}

	/** @param array<mixed> $elements */
	private static function only_text( array $elements ): ?string {
		$out = '';
		foreach ( $elements as $element ) {
			$name = $element['name'] ?? '';
			$s    = is_array( $element['settings'] ?? null ) ? $element['settings'] : [];
			if ( in_array( $name, [ 'text', 'text-basic' ], true ) && empty( $s['link'] ) ) {
				$text = self::text( $s, 'text' );
				$out .= str_contains( $text, '<p' ) ? $text : "<p>$text</p>";
			} elseif ( in_array( $name, self::LAYOUT, true ) && empty( $s['hasLoop'] ) && empty( $s['_conditions'] ) && empty( $s['_background'] ) ) {
				$inner = self::only_text( is_array( $element['children'] ?? null ) ? $element['children'] : [] );
				if ( null === $inner ) {
					return null;
				}
				$out .= $inner;
			} else {
				return null;
			}
		}
		return $out;
	}

	/** @param array<mixed> $s */
	private function carousel( array $s ): Node {
		$node = ( new Node( 'carousel' ) )->base( [ 'width' => '100%', '--gwb-slides' => '1' ] );
		foreach ( $s as $key => $value ) {
			if ( ! preg_match( '/^(perPage|slidesToShow)(?::(\w+))?$/D', (string) $key, $m ) || ! is_numeric( $value ) || $value <= 0 ) {
				continue;
			}
			$node->css( '--gwb-slides', Settings::number( (float) $value ), $this->kit->breakpoints[ $m[2] ?? 'desktop' ] ?: 'base' );
		}
		$gap = ( new BricksStyles( $this->kit ) )->length( $s['gap'] ?? $s['gutter'] ?? null );
		$node->css( '--gwb-gap', '0' === $gap ? '0px' : $gap );
		if ( ! empty( $s['autoplay'] ) ) {
			$node->props['auto'] = Settings::number( max( 1, round( (float) self::text( $s, 'interval', self::text( $s, 'autoplaySpeed', '3000' ) ) / 1000 ) ) );
		}
		return $node;
	}

	/** @param array<mixed> $s */
	private function gallery( string $name, array $s ): Node {
		if ( 'slider' === $name ) {
			$node = $this->carousel( $s );
			foreach ( Settings::items( $s, 'items' ) as $item ) {
				$slide = self::group( [ 'min-height' => '400px', 'align-items' => 'center', 'justify-content' => 'center', 'row-gap' => '20px', 'padding-top' => '40px', 'padding-right' => '40px', 'padding-bottom' => '40px', 'padding-left' => '40px', 'text-align' => 'center' ],
					'' !== self::text( $item, 'title' ) ? $this->paint( $this->title( self::text( $item, 'title' ) ), $s, [ 'titleTypography' => '_typography' ] ) : null,
					'' !== self::text( $item, 'content' ) ? $this->paint( $this->paragraph( self::text( $item, 'content' ) ), $s, [ 'contentTypography' => '_typography' ] ) : null,
					'' !== self::text( $item, 'buttonText' ) ? $this->button( [ 'text' => $item['buttonText'], 'link' => $item['buttonLink'] ?? null, 'style' => $item['buttonStyle'] ?? '' ] ) : null
				);
				$this->paint( $slide, $s, [ 'height' => '_heightMin' ] );
				$node->add( $this->paint( $slide, $item, [ 'background' => '_background' ] ) );
			}
			return $node;
		}
		if ( 'carousel' === $name && 'posts' === self::text( $s, 'type' ) ) {
			return $this->posts( $name, $s );
		}
		$list   = is_array( $s['items'] ?? null ) ? $s['items'] : [];
		$images = Settings::items( $list, 'images' ) ?: array_values( array_filter( $list, 'is_array' ) );
		$size   = self::text( $list, 'size', 'large' );
		if ( 'carousel' === $name ) {
			$node = $this->carousel( $s );
		} else {
			$node  = ( new Node( 'grid' ) )->base( [ 'width' => '100%' ] );
			$count = [ 'base' => '3' ];
			foreach ( $s as $key => $value ) {
				if ( preg_match( '/^columns(?::(\w+))?$/D', (string) $key, $m ) && is_numeric( $value ) ) {
					$count[ $this->kit->breakpoints[ $m[1] ?? 'desktop' ] ?: 'base' ] = (string) max( 1, min( 12, (int) $value ) );
				}
			}
			foreach ( $count as $breakpoint => $columns ) {
				$node->css( 'grid-template-columns', "repeat($columns, minmax(0, 1fr))", $breakpoint );
			}
			$this->paint( $node, $s, [ 'gutter' => '_gap' ] );
			if ( in_array( self::text( $s, 'link' ), [ 'lightbox', 'media' ], true ) ) {
				$this->note( 'lightbox' );
			}
		}
		foreach ( $images as $item ) {
			$image = ( new Node( 'image', [ 'image' => $this->picture( $item, $size ) ] ) )->base( [ 'width' => '100%', 'object-fit' => 'cover' ] );
			$ratio = [ 'ratio-square' => '1/1', 'ratio-16-9' => '16/9', 'ratio-4-3' => '4/3', 'ratio-3-2' => '3/2' ][ self::text( $s, 'imageRatio' ) ] ?? '';
			$node->add( $image->css( 'aspect-ratio', $ratio ) );
		}
		return $node;
	}

	/** @param array<mixed> $s */
	private function people( string $name, array $s ): Node {
		$team = 'team-members' === $name;
		if ( $team ) {
			$columns = self::text( $s, 'columns', '3' );
			$columns = is_numeric( $columns ) ? max( 1, min( 12, (int) $columns ) ) : 3;
			$node    = ( new Node( 'grid' ) )->base( [ 'width' => '100%', 'grid-template-columns' => "repeat($columns, minmax(0, 1fr))", 'row-gap' => '30px', 'column-gap' => '30px' ] )->css( 'grid-template-columns', 'minmax(0, 1fr)', 'sm' );
			$this->paint( $node, $s, [ 'gap' => '_gap', 'gutter' => '_gap' ] );
		} else {
			$node = $this->carousel( $s );
		}
		foreach ( Settings::items( $s, 'items' ) as $item ) {
			$url   = $item['image']['url'] ?? '';
			$image = is_string( $url ) && '' !== $url ? ( new Node( 'image', [ 'image' => $this->image( $item['image'] ) ] ) )->base( $team ? [ 'width' => '100%' ] : [ 'width' => '60px', 'height' => '60px', 'object-fit' => 'cover', 'border-radius' => '50%' ] ) : null;
			$text  = self::text( $item, $team ? 'description' : 'content' );
			$text  = '' !== $text ? $this->paint( $this->paragraph( $text ), $s, [ 'contentTypography' => '_typography', 'typographyDescription' => '_typography' ] ) : null;
			$name  = '' !== self::text( $item, $team ? 'title' : 'name' ) ? $this->paint( $this->title( self::text( $item, $team ? 'title' : 'name' ), 'h4' ), $s, [ 'nameTypography' => '_typography', 'typographyTitle' => '_typography' ] ) : null;
			$role  = '' !== self::text( $item, $team ? 'subtitle' : 'title' ) ? $this->paint( $this->paragraph( self::text( $item, $team ? 'subtitle' : 'title' ) ), $s, [ 'titleTypography' => '_typography', 'typographySubtitle' => '_typography' ] ) : null;
			$node->add( $team ? self::group( [ 'row-gap' => '10px' ], $image, $name, $role, $text ) : self::group( [ 'row-gap' => '10px' ], $text, $image, $name, $role ) );
		}
		$this->note( 'style' );
		return $node;
	}

	/** @param array<mixed> $s */
	private function prices( array $s ): Node {
		$tables = Settings::items( $s, 'pricingTables' );
		$node   = ( new Node( 'grid' ) )->base( [ 'width' => '100%', 'grid-template-columns' => 'repeat(' . max( 1, min( 6, count( $tables ) ) ) . ', minmax(0, 1fr))', 'row-gap' => '30px', 'column-gap' => '30px' ] )->css( 'grid-template-columns', 'minmax(0, 1fr)', 'sm' );
		foreach ( $tables as $table ) {
			$lines = preg_split( '/\R/', self::text( $table, 'features' ), -1, PREG_SPLIT_NO_EMPTY ) ?: [];
			$node->add( self::group( [ 'row-gap' => '20px', 'padding-top' => '30px', 'padding-right' => '30px', 'padding-bottom' => '30px', 'padding-left' => '30px', 'text-align' => 'center' ],
				$this->title( self::text( $table, 'title' ) ),
				'' !== self::text( $table, 'subtitle' ) ? $this->paragraph( self::text( $table, 'subtitle' ) ) : null,
				$this->title( self::text( $table, 'pricePrefix' ) . self::text( $table, 'price' ) . self::text( $table, 'priceSuffix' ), 'div' )->base( [ 'font-size' => '2.4em' ] ),
				'' !== self::text( $table, 'priceMeta' ) ? $this->paragraph( self::text( $table, 'priceMeta' ) ) : null,
				$lines ? $this->paragraph( '<ul><li>' . implode( '</li><li>', $lines ) . '</li></ul>' ) : null,
				'' !== self::text( $table, 'buttonText' ) ? $this->button( [ 'text' => $table['buttonText'], 'link' => $table['buttonLink'] ?? null, 'style' => $table['buttonStyle'] ?? 'primary' ] ) : null
			) );
		}
		$this->note( 'style' );
		return $node;
	}

	/** @param array<mixed> $s */
	private function typing( array $s ): Node {
		$this->note( 'animation' );
		return $this->title( trim( self::text( $s, 'prefix' ) . ' ' . self::text( Settings::items( $s, 'strings' )[0] ?? [], 'text' ) . ' ' . self::text( $s, 'suffix' ) ), self::level( self::text( $s, 'tag' ), 'h3' ) );
	}

	/** @param array<mixed> $s */
	private function code( array $s ): Node {
		$code = self::text( $s, 'code' );
		$css  = self::text( $s, 'cssCode' );
		$js   = self::text( $s, 'javascriptCode' );
		if ( str_contains( $code, '<?' ) ) {
			// Running foreign PHP is out of the question.
			$this->note( 'code' );
			$code = '';
		}
		if ( '' !== $code && empty( $s['executeCode'] ) ) {
			return $this->paragraph( '<pre><code>' . htmlspecialchars( $code, ENT_QUOTES ) . '</code></pre>' );
		}
		$css = '' !== $css ? '<style>' . str_ireplace( '</style', '', $this->kit->value( $css ) ) . '</style>' : '';
		if ( '' !== $js ) {
			$js = '<script>' . str_ireplace( '</script', '<\/script', $js ) . '</script>';
		}
		return new Node( 'html', [ 'html' => $this->kit->value( $code ) . $css . $js ] );
	}

	/** @param array<mixed> $s */
	private function map( array $s ): Node {
		$place = Settings::items( $s, 'addresses' )[0] ?? $s;
		$where = self::text( $place, 'address' );
		if ( '' === $where && '' !== self::text( $place, 'latitude' ) ) {
			$where = self::text( $place, 'latitude' ) . ',' . self::text( $place, 'longitude' );
		}
		$zoom   = is_numeric( $s['zoom'] ?? null ) ? (int) $s['zoom'] : 12;
		$height = ( new BricksStyles( $this->kit ) )->length( $s['height'] ?? null );
		$this->note( 'map' );
		return ( new Node( 'html', [ 'html' => '<iframe loading="lazy" src="https://maps.google.com/maps?q=' . rawurlencode( $where ) . "&amp;t=m&amp;z=$zoom&amp;output=embed&amp;iwloc=near\" title=\"" . htmlspecialchars( $where, ENT_QUOTES ) . '" style="display:block;width:100%;height:' . ( preg_match( '/^[0-9.]+(px|vh)$/D', (string) $height ) ? $height : '300px' ) . ';border:0"></iframe>' ] ) )->base( [ 'width' => '100%' ] );
	}

	/** @param array<mixed> $s */
	private function form( array $s ): Node {
		$types  = [ 'text' => 'text', 'email' => 'email', 'textarea' => 'long-text', 'tel' => 'phone', 'number' => 'number', 'datepicker' => 'date', 'url' => 'address', 'select' => 'dropdown', 'radio' => 'single-choice', 'checkbox' => 'multiple-choice' ];
		$fields = [];
		foreach ( Settings::items( $s, 'fields' ) as $field ) {
			$type = self::text( $field, 'type', 'text' );
			if ( ! isset( $types[ $type ] ) ) {
				$this->note( 'field', $type );
				continue;
			}
			$options  = array_filter( array_map( 'trim', preg_split( '/\R/', self::text( $field, 'options' ) ) ?: [] ), fn( $line ) => '' !== $line );
			$label    = strip_tags( self::text( $field, 'label', self::text( $field, 'placeholder' ) ) );
			$consent  = 'checkbox' === $type && 1 === count( $options ) && ! empty( $field['required'] );
			$fields[] = array_filter( [
				'label'       => $consent ? strip_tags( (string) reset( $options ) ) : $label,
				'type'        => $consent ? 'consent' : $types[ $type ],
				'options'     => $consent ? '' : implode( "\n", $options ),
				'placeholder' => self::text( $field, 'placeholder' ),
				'required'    => ! empty( $field['required'] ) ? '1' : '',
				'width'       => is_numeric( $field['width'] ?? null ) && (int) $field['width'] <= 60 ? 'half' : 'full',
			], fn( $value ) => '' !== $value );
		}
		$node = ( new Node( 'form', [ 'fields' => $fields, 'button' => self::text( $s, 'submitButtonText', 'Send' ) ] ) )->base( [ 'width' => '100%', 'row-gap' => '20px', 'column-gap' => '20px' ] );
		if ( 'custom' === self::text( $s, 'emailTo' ) && '' !== self::text( $s, 'emailToCustom' ) ) {
			$node->props['to'] = self::text( $s, 'emailToCustom' );
		}
		foreach ( [ 'subject' => 'emailSubject', 'thanks' => 'successMessage' ] as $prop => $key ) {
			if ( '' !== self::text( $s, $key ) ) {
				$node->props[ $prop ] = self::text( $s, $key );
			}
		}
		$actions = array_filter( (array) ( $s['actions'] ?? [ 'email' ] ), 'is_string' );
		if ( in_array( 'redirect', $actions, true ) && '' !== self::text( $s, 'redirect' ) ) {
			$node->props['next'] = self::text( $s, 'redirect' );
		}
		foreach ( array_diff( $actions, [ 'email', 'redirect' ] ) as $action ) {
			$this->note( 'action', $action );
		}
		$this->paint( $node, $s, [ 'labelTypography' => '_typography' ], 'label' );
		$this->paint( $node, $s, [ 'fieldTypography' => '_typography', 'fieldBackgroundColor' => '_bgColor', 'fieldBorder' => '_border', 'fieldPadding' => '_padding' ], 'input' );
		$this->apply( $node, $this->kit->button_look(), '', 'button' );
		$color = self::text( $s, 'submitButtonStyle' );
		$this->apply( $node, $this->kit->read( '' !== $color ? $this->kit->button( $color ) : [] ), '', 'button' );
		return $this->paint( $node, $s, [ 'submitButtonTypography' => '_typography', 'submitButtonBackgroundColor' => '_bgColor', 'submitButtonBorder' => '_border', 'submitButtonPadding' => '_padding' ], 'button' );
	}

	/** @param array<mixed> $s */
	private function search( array $s ): Node {
		$node = new Node( 'search', array_filter( [ 'placeholder' => self::text( $s, 'placeholder' ), 'button' => self::text( $s, 'buttonText' ) ] ) );
		return $this->paint( $node, $s, [ 'inputBackgroundColor' => '_bgColor', 'inputBorder' => '_border', 'inputTypography' => '_typography' ], 'field' );
	}

	/** @param array<mixed> $s */
	private function menu( array $s ): Node {
		$slug = self::text( $s, 'menu' );
		$menu = '' !== $slug ? ( $this->site['menu'] )( $slug ) : '';
		if ( '' === $menu ) {
			$this->note( 'menu', $slug );
		}
		$open = self::text( $s, 'mobileMenu', 'mobile_landscape' );
		$node = new Node( 'menu', [ 'menu' => $menu, 'open' => [ 'always' => 'always', 'never' => 'never' ][ $open ] ?? ( 'md' === ( $this->kit->breakpoints[ $open ] ?? '' ) ? 'tablet' : 'phone' ) ] );
		$this->paint( $node, $s, [ 'menuTypography' => '_typography' ] );
		$this->paint( $node, $s, [ 'menuGap' => '_gap', 'menuJustifyContent' => '_justifyContent', 'menuAlignment' => '_direction' ], 'list' );
		if ( '' === $node->get( 'column-gap', 'base', 'list' ) ) {
			$node->base( [ 'column-gap' => '30px' ], 'list' );
		}
		$hover = $this->kit->read( BricksStyles::renamed( $s, [ 'menuTypography' => '_typography' ] ) )['base']['hover']['color'] ?? null;
		$node->css( 'color', $hover, 'base', 'link', 'hover' );
		return $this->paint( $node, $s, [ 'mobileMenuToggleColor' => '_color' ], 'toggle' );
	}

	/**
	 * @param array<mixed> $children
	 * @return list<array<mixed>>
	 */
	private function without_toggles( array $children ): array {
		$out = [];
		foreach ( $children as $child ) {
			if ( ! is_array( $child ) || 'toggle' === ( $child['name'] ?? '' ) ) {
				continue;
			}
			$inside = is_array( $child['children'] ?? null ) ? $child['children'] : [];
			$out[]  = in_array( $child['name'] ?? '', self::LAYOUT, true ) ? [ 'children' => $this->without_toggles( $inside ) ] + $child : $child;
		}
		$this->note( 'navigation' );
		return $out;
	}

	/**
	 * @param array<mixed> $s
	 * @param array<mixed> $children
	 */
	private function dropdown( array $s, array $children ): Node {
		$title = new Node( 'heading', [ 'text' => self::text( $s, 'text' ), 'level' => 'div' ] );
		$link  = $this->target( $s['link'] ?? null );
		if ( '' !== $link['url'] ) {
			$title->props['link'] = $link;
		}
		$this->note( 'nested', 'dropdown' );
		$node = self::group( [ 'row-gap' => '10px' ], $title );
		return $this->fill( $node, $children );
	}

	/**
	 * A panel that slides in is a popup here.
	 *
	 * @param array<mixed> $children
	 * @param array<mixed> $element
	 */
	private function offcanvas( array $children, array $element ): Node {
		$popup         = ( new Node( 'popup' ) )->base( [ 'width' => '400px', 'max-width' => '100%' ] );
		$popup->anchor = 'panel-' . ( is_scalar( $element['id'] ?? null ) ? (string) $element['id'] : '' );
		$children      = array_values( array_filter( $children, fn( $child ) => is_array( $child ) && 'Backdrop' !== ( $child['label'] ?? '' ) ) );
		$popup->classes[] = 'b-body';
		$this->popups[]   = $popup->add( ...$this->elements_of( $children, $popup ) );
		$this->note( 'popup' );
		return ( new Node( 'spacer' ) )->base( [ 'height' => '0', 'display' => 'none' ] );
	}

	/** @param array<mixed> $s */
	private function toggle( array $s ): ?Node {
		$target = self::text( $s, 'toggleSelector' );
		$id     = preg_match( '/#brxe-(\w+)/', $target, $m ) ? $m[1] : '';
		foreach ( '' === $target ? $this->all : [] as $element ) {
			$id = '' === $id && 'offcanvas' === ( $element['name'] ?? '' ) ? (string) $element['id'] : $id;
		}
		if ( '' === $id || 'offcanvas' !== ( $this->all[ $id ]['name'] ?? '' ) ) {
			return null;
		}
		$node = new Node( 'icon', array_filter( [ 'icon' => ( $this->site['similar'] )( 'fas fa-bars' ), 'label' => self::text( $s, 'ariaLabel', 'Menu' ) ] ) + [ 'link' => [ 'url' => "#panel-$id" ] ] );
		return $this->paint( $node->base( [ 'font-size' => '30px', 'align-self' => 'auto' ] ), $s, [ 'barColor' => '_color', 'barScale' => '_ignore' ] );
	}

	/** @param array<mixed> $s */
	private function part( array $s ): Node {
		$id   = is_numeric( $s['template'] ?? null ) ? (int) $s['template'] : 0;
		$copy = $id ? ( $this->site['part'] )( $id ) : 0;
		if ( ! $copy ) {
			$this->note( 'template', (string) $id );
		}
		return new Node( 'part', $copy ? [ 'ref' => (string) $copy ] : [] );
	}

	/** @param array<mixed> $s */
	private function posts( string $name, array $s ): Node {
		$query = is_array( $s['query'] ?? null ) ? $s['query'] : [];
		$node  = $this->query( $query + ( is_numeric( $s['count'] ?? null ) ? [ 'posts_per_page' => $s['count'] ] : [] ) );
		if ( 'related-posts' === $name ) {
			$node->props = [ 'source' => 'related', 'count' => self::text( $s, 'count', '3' ) ];
		}
		$columns = self::text( $s, 'columns', '3' );
		$columns = is_numeric( $columns ) ? max( 1, min( 12, (int) $columns ) ) : 3;
		$node->base( [ 'width' => '100%', 'grid-template-columns' => "repeat($columns, minmax(0, 1fr))", 'row-gap' => '30px', 'column-gap' => '30px' ] );
		foreach ( $s as $key => $value ) {
			if ( preg_match( '/^columns:(\w+)$/D', (string) $key, $m ) && is_numeric( $value ) && ! empty( $this->kit->breakpoints[ $m[1] ] ) ) {
				$node->css( 'grid-template-columns', 'repeat(' . max( 1, min( 12, (int) $value ) ) . ', minmax(0, 1fr))', $this->kit->breakpoints[ $m[1] ] );
			}
		}
		if ( '' === $node->get( 'grid-template-columns', 'sm' ) ) {
			$node->css( 'grid-template-columns', 'minmax(0, 1fr)', 'sm' );
		}
		$this->paint( $node, $s, [ 'gutter' => '_gap', 'spacing' => '_gap' ] );
		$card = self::group( [ 'row-gap' => '10px' ], ( new Node( 'image', [ 'image' => [ 'url' => '{{post.image}}', 'alt' => '' ], 'link' => [ 'url' => '{{post.url}}' ] ] ) )->base( [ 'aspect-ratio' => '3/2', 'object-fit' => 'cover', 'width' => '100%' ] ) );
		$card->props['tag'] = 'article';
		foreach ( Settings::items( $s, 'fields' ) ?: Settings::items( $s, 'content' ) ?: [ [ 'dynamicData' => '{{post.title}}', 'tag' => 'h3' ], [ 'dynamicData' => '{{post.excerpt}}' ] ] as $field ) {
			$text = self::text( $field, 'dynamicData' );
			if ( '' === $text ) {
				continue;
			}
			$tag   = self::level( self::text( $field, 'tag' ), 'div' );
			$piece = 'h' === $tag[0] ? $this->title( $text, $tag ) : $this->paragraph( $text );
			if ( 'heading' === $piece->type && str_contains( $text, 'post.title' ) ) {
				$piece->props['link'] = [ 'url' => '{{post.url}}' ];
			}
			$this->apply( $piece, $this->kit->read( BricksStyles::renamed( $field, [ 'dynamicTypography' => '_typography', 'dynamicMargin' => '_margin' ] ) ), '' );
			$card->add( $piece );
		}
		$node->add( $card );
		return ! empty( $s['postsNavigation'] ) && 'current' === $node->props['source'] ? self::group( [ 'row-gap' => '30px', 'width' => '100%' ], $node, new Node( 'pages' ) ) : $node;
	}

	/** @param array<mixed> $s */
	private function meta( array $s ): Node {
		$texts = array_filter( array_map( fn( $item ) => self::text( $item, 'dynamicData' ), Settings::items( $s, 'meta' ) ) );
		return new Node( 'heading', [ 'text' => implode( ' ' . self::text( $s, 'separator', '·' ) . ' ', $texts ?: [ '{{post.author}}', '{{post.date}}' ] ), 'level' => 'div' ] );
	}

	/** @param array<mixed> $s */
	private function shop( string $name, array $s ): ?Node {
		$new = [
			'product-price' => 'price', 'product-add-to-cart' => 'addtocart', 'product-gallery' => 'gallery', 'product-tabs' => 'details', 'product-rating' => 'rating', 'product-short-description' => 'summary', 'woocommerce-breadcrumbs' => 'breadcrumb', 'breadcrumbs' => 'breadcrumb',
			'woocommerce-mini-cart' => 'cart', 'woocommerce-products' => 'products', 'product-related' => 'products', 'product-upsells' => 'products', 'woocommerce-cart-items' => 'shop', 'woocommerce-checkout-customer-details' => 'shop', 'woocommerce-account-page' => 'shop',
			'woocommerce-products-orderby' => 'sorting', 'woocommerce-products-total-results' => 'sorting', 'woocommerce-products-pagination' => 'pages',
		][ $name ] ?? '';
		if ( 'product-content' === $name ) {
			return new Node( 'content' );
		}
		if ( '' === $new || ! $this->elements->find( $new ) ) {
			return null;
		}
		$node = new Node( $new );
		if ( 'shop' === $new ) {
			$node->props['page'] = [ 'woocommerce-cart-items' => 'cart', 'woocommerce-checkout-customer-details' => 'checkout' ][ $name ] ?? 'account';
		}
		if ( 'products' !== $new ) {
			$this->paint( $node, $s, 'price' === $new ? [ 'salePriceTypography' => '_ignore', 'typography' => '_typography' ] : [] );
			return $node->base( [ 'width' => in_array( $new, [ 'price', 'rating', 'cart', 'sorting' ], true ) ? 'auto' : '100%' ] );
		}
		$node->children = [];
		$columns        = is_numeric( $s['columns'] ?? null ) ? max( 1, min( 12, (int) $s['columns'] ) ) : 4;
		$archive        = ! empty( $s['query']['is_archive_main_query'] ) || ! empty( $s['is_archive_main_query'] );
		$node->props    = [ 'source' => [ 'product-related' => 'related', 'product-upsells' => 'upsells' ][ $name ] ?? ( $archive ? 'current' : 'latest' ), 'count' => is_numeric( $s['posts_per_page'] ?? null ) ? (string) max( 1, min( 100, (int) $s['posts_per_page'] ) ) : (string) ( 2 * $columns ) ];
		$node->base( [ 'width' => '100%', 'grid-template-columns' => "repeat($columns, minmax(0, 1fr))", 'row-gap' => '30px', 'column-gap' => '30px' ] )->css( 'grid-template-columns', 'repeat(2, minmax(0, 1fr))', 'md' );
		$title                = $this->title( '{{post.title}}' );
		$title->props['link'] = [ 'url' => '{{post.url}}' ];
		$card                 = self::group( [ 'row-gap' => '10px', 'height' => '100%' ], ( new Node( 'image', [ 'image' => [ 'url' => '{{post.image}}', 'alt' => '' ], 'link' => [ 'url' => '{{post.url}}' ] ] ) )->base( [ 'aspect-ratio' => '1/1', 'object-fit' => 'cover', 'width' => '100%' ] ), $title, new Node( 'price' ), ( new Node( 'addtocart' ) )->base( [ 'margin-top' => 'auto' ] ) );
		$card->props['tag']   = 'article';
		$this->note( 'posts' );
		return $node->add( $card );
	}
}
