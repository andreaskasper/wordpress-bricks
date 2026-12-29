<?php

namespace Goo1\Builder;

/**
 * The known elements and style properties. Loaded for saving and editing, never for visitors.
 *
 * @phpstan-type Definition array{type: string, label: string, group: string, props: array<string, array<string, mixed>>, view: list<array<string, mixed>>, base: array<string, array<string, string>>, styles: array<string, list<string>>, start: array<string, array<string, string>>, fill: list<array<string, mixed>>, css: string, select: array<string, string>, script: string, anchor: string}
 */
final class Elements {

	public const BREAKPOINTS = [ 'base' => '', 'md' => '(max-width:1024px)', 'sm' => '(max-width:767px)' ];
	public const STATES      = [ '', 'hover' ];
	public const VOID        = [ 'img', 'input', 'br', 'hr', 'source' ];

	/** Fields of the kinds that hold more than one value. */
	public const OBJECTS = [
		'link'  => [ 'url' => [ 'kind' => 'url' ], 'target' => [ 'kind' => 'enum', 'values' => [ '_blank' ] ], 'rel' => [ 'kind' => 'text' ] ],
		'image' => [ 'id' => [ 'kind' => 'number' ], 'url' => [ 'kind' => 'url' ], 'alt' => [ 'kind' => 'text' ], 'width' => [ 'kind' => 'number' ], 'height' => [ 'kind' => 'number' ], 'srcset' => [ 'kind' => 'srcset' ], 'sizes' => [ 'kind' => 'text' ] ],
	];
	/** What the lines of a text are called inside "lines". */
	public const LINE   = [ 'line' => [ 'kind' => 'text' ] ];
	private const KINDS = [ 'key', 'mail', 'lines', 'text', 'inline', 'rich', 'html', 'enum', 'bool', 'number', 'url', 'link', 'image', 'icon', 'list', 'ref' ];

	/** Elements that only make sense in a shop. */
	public const SHOP = [ 'products', 'price', 'addtocart', 'gallery', 'details', 'rating', 'summary', 'sale', 'cart', 'sorting', 'filter', 'breadcrumb', 'shop' ];

	/** @var array<string, Definition> */
	private array $all = [];

	/** @var array<string, string|list<string>> pattern or allowed values */
	private array $rules = [];

	/** @var array<string, string> name of the pattern, so the editor can pick a fitting field */
	private array $kinds = [];

	/** @var array<string, list<string>> */
	private array $groups;

	public function __construct( private string $dir ) {
		$styles   = self::read( "$dir/styles.json" );
		$patterns = [];
		foreach ( $styles['patterns'] as $name => $pattern ) {
			$patterns[ "<$name>" ] = '(?:' . strtr( $pattern, $patterns ) . ')';
		}
		foreach ( $styles['props'] as $name => $rule ) {
			$this->kinds[ $name ] = is_array( $rule ) ? 'choice' : $rule;
			$this->rules[ $name ] = is_array( $rule ) ? array_values( $rule ) : $patterns[ "<$rule>" ];
		}
		$this->groups = $styles['groups'];
		foreach ( [ 'container', 'grid', 'heading', 'text', 'image', 'button', 'divider', 'spacer', 'video', 'icon', 'iconlist', 'iconbox', 'imagebox', 'social', 'shortcode', 'html', 'part', 'menu', 'posts', 'pages', 'content', 'comments', 'search', 'form', 'accordion', 'carousel', 'slideshow', 'popup' ] as $type ) {
			$this->add( "$dir/$type.json" );
		}
	}

	/** Elements of the plugin plus those other plugins and themes add on the gwb_elements action. */
	public static function get(): self {
		static $elements = null;
		if ( ! $elements ) {
			$elements = new self( dirname( __DIR__ ) . '/elements' );
			if ( Shop::active() ) {
				$elements->add_shop();
			}
			do_action( 'gwb_elements', $elements );
		}
		return $elements;
	}

	public function add_shop(): void {
		foreach ( self::SHOP as $type ) {
			$this->add( "$this->dir/$type.json" );
		}
	}

	/**
	 * Adds an element. A mistake in its description is reported and the element left out.
	 *
	 * @param string|array<string, mixed> $element Path of a JSON file, or its content.
	 */
	public function register( string|array $element ): void {
		try {
			$type = is_array( $element ) ? ( $element['type'] ?? '' ) : self::read( $element )['type'] ?? '';
			if ( ! is_string( $type ) || ! str_contains( $type, '/' ) ) {
				throw new \InvalidArgumentException( 'the type needs a prefix, for example "acme/card"' );
			}
			$this->add( $element );
		} catch ( \Throwable $e ) {
			$name = is_string( $element ) ? $element : ( is_string( $element['type'] ?? null ) ? $element['type'] : '?' );
			_doing_it_wrong( __METHOD__, esc_html( "$name: " . $e->getMessage() ), '0.1.0' );
		}
	}

	/** @param string|array<string, mixed> $element */
	public function add( string|array $element ): void {
		$def = is_string( $element ) ? self::read( $element ) : $element;
		if ( ! is_string( $def['type'] ?? null ) || ! preg_match( '~^[a-z0-9]+(/[a-z0-9-]+)?$~D', $def['type'] ) ) {
			throw new \InvalidArgumentException( 'invalid type' );
		}
		if ( isset( $this->all[ $def['type'] ] ) ) {
			throw new \InvalidArgumentException( 'the type exists already' );
		}
		$def += [ 'label' => $def['type'], 'group' => '', 'props' => [], 'base' => [], 'styles' => [], 'start' => [], 'fill' => [], 'css' => '', 'select' => [], 'script' => '', 'anchor' => '' ];
		if ( ! is_string( $def['label'] ) || ! is_string( $def['group'] ) ) {
			throw new \InvalidArgumentException( 'label and group must be texts' );
		}
		if ( ! is_string( $def['script'] ) || ! preg_match( '/^[a-zA-Z0-9_.-]*$/D', $def['script'] ) ) {
			throw new \InvalidArgumentException( 'script must be the handle of a registered script' );
		}
		if ( ! is_string( $def['anchor'] ) || ! preg_match( '/^([a-z]{1,20})?$/D', $def['anchor'] ) ) {
			throw new \InvalidArgumentException( 'anchor must be a short lowercase word' );
		}
		if ( ! is_string( $def['css'] ) || str_contains( $def['css'], '<' ) ) {
			throw new \InvalidArgumentException( 'css must be a text without tags' );
		}
		self::check_props( $def['props'] );
		if ( ! is_array( $def['view'] ?? null ) || 1 !== count( $def['view'] ) ) {
			throw new \InvalidArgumentException( 'the view needs exactly one outer tag' );
		}
		$parts = [ '' ];
		self::check_view( $def['view'], $def['props'], $parts, true );
		foreach ( [ 'base', 'styles' ] as $key ) {
			$unknown = array_diff( array_keys( $def[ $key ] ), $parts );
			if ( $unknown ) {
				throw new \InvalidArgumentException( "$key names a part the view does not have: " . implode( ', ', $unknown ) );
			}
		}
		foreach ( $def['select'] as $part => $selector ) {
			// Ends up in the stylesheet, so nothing that could leave the selector.
			if ( ! in_array( $part, $parts, true ) || ! is_string( $selector ) || ! preg_match( '/^[a-zA-Z0-9 .,:#>_-]+$/D', $selector ) ) {
				throw new \InvalidArgumentException( "select has an invalid entry for $part" );
			}
		}
		foreach ( $def['styles'] as $part => $names ) {
			$def['styles'][ $part ] = $this->expand( $names );
		}
		foreach ( $def['start'] as $key => $values ) {
			if ( ! preg_match( '~^(?:([a-z][a-z0-9]*)/)?(?:base|md|sm)(?::hover)?$~D', $key, $match ) ) {
				throw new \InvalidArgumentException( "start has an invalid key $key" );
			}
			foreach ( $values as $property => $value ) {
				if ( ! in_array( $property, $def['styles'][ $match[1] ?? '' ] ?? [], true ) || ! $this->valid_style( $property, $value ) ) {
					throw new \InvalidArgumentException( "start has an invalid value for $property" );
				}
			}
		}
		/** @var Definition $def */
		$this->all[ $def['type'] ] = $def;
	}

	/** @return Definition|null */
	public function find( string $type ): ?array {
		return $this->all[ $type ] ?? null;
	}

	/**
	 * Everything the editor needs.
	 *
	 * @return array<string, mixed>
	 */
	public function export(): array {
		return [
			'elements' => array_values( array_map( fn( $def ) => [ 'props' => (object) $def['props'], 'base' => (object) $def['base'], 'styles' => (object) $def['styles'], 'start' => (object) $def['start'], 'select' => (object) $def['select'] ] + $def, $this->all ) ),
			'rules'    => $this->rules,
			'kinds'    => $this->kinds,
			'groups'   => $this->groups,
		];
	}

	/** @return list<string> Names of the blocks the elements use. */
	public function blocks(): array {
		$names = [];
		$views = array_column( $this->all, 'view' );
		array_walk_recursive( $views, function ( $value, $key ) use ( &$names ): void {
			if ( 'block' === $key ) {
				$names[] = $value;
			}
		} );
		return array_values( array_unique( $names ) );
	}

	/** @return list<string> Every style property, in the order it is printed. */
	public function properties(): array {
		return array_keys( $this->rules );
	}

	/** @return list<string> What a class can set. An entrance belongs to one element, because it needs a script on the page. */
	public function class_properties(): array {
		return array_values( array_diff( $this->properties(), $this->groups['entrance'] ) );
	}

	public function valid_style( string $property, string $value ): bool {
		$rule = $this->rules[ $property ] ?? [];
		return is_array( $rule ) ? in_array( $value, $rule, true ) : strlen( $value ) <= 4000 && 1 === preg_match( "~^$rule\$~D", $value );
	}

	/**
	 * Resolves groups and brings the properties into one fixed order.
	 *
	 * @param list<string> $names
	 * @return list<string>
	 */
	private function expand( array $names ): array {
		$set = [];
		// Whatever can be placed can also come in with an animation.
		foreach ( in_array( '@place', $names, true ) ? [ ...$names, '@entrance' ] : $names as $name ) {
			foreach ( str_starts_with( $name, '@' ) ? ( $this->groups[ substr( $name, 1 ) ] ?? [ $name ] ) : [ $name ] as $property ) {
				if ( ! isset( $this->rules[ $property ] ) ) {
					throw new \InvalidArgumentException( "unknown style $property" );
				}
				$set[ $property ] = true;
			}
		}
		return array_values( array_filter( array_keys( $this->rules ), fn( $property ) => isset( $set[ $property ] ) ) );
	}

	/** @param array<string, mixed> $props */
	private static function check_props( array $props, bool $nested = false ): void {
		foreach ( $props as $name => $rule ) {
			$kind = is_array( $rule ) ? ( $rule['kind'] ?? '' ) : '';
			if ( ! preg_match( '/^[a-z][a-zA-Z0-9]*$/D', (string) $name ) || ! in_array( $kind, self::KINDS, true ) || ( $nested && 'list' === $kind ) ) {
				throw new \InvalidArgumentException( "property $name has an invalid name or kind" );
			}
			if ( 'enum' === $kind && ( empty( $rule['values'] ) || ! in_array( $rule['default'] ?? null, $rule['values'], true ) ) ) {
				throw new \InvalidArgumentException( "property $name needs values and a default among them" );
			}
			if ( 'list' === $kind ) {
				self::check_props( $rule['props'] ?? [], true );
			}
		}
	}

	/**
	 * @param array<int, mixed>    $views
	 * @param array<string, mixed> $props
	 * @param array<int, string>   $parts
	 */
	private static function check_view( array $views, array $props, array &$parts, bool $outer = false ): void {
		foreach ( $views as $view ) {
			if ( isset( $view['if'] ) ) {
				self::rule( $props, $view['if'] );
			}
			if ( isset( $view['is'] ) && ( ! isset( $view['if'] ) || ! is_array( $view['is'] ) ) ) {
				throw new \InvalidArgumentException( 'is needs a list of values, and an if' );
			}
			if ( isset( $view['tag'] ) ) {
				if ( is_array( $view['tag'] ) ? 'enum' !== self::rule( $props, $view['tag']['prop'] ?? '' )['kind'] : ! preg_match( '/^[a-z][a-z0-9-]*$/D', $view['tag'] ) ) {
					throw new \InvalidArgumentException( 'a tag must be a name or an enum property' );
				}
				foreach ( $view['attrs'] ?? [] as $name => $source ) {
					if ( ! preg_match( '/^(?!on|style$|srcdoc$|class$)[a-z][a-z0-9-]*$/D', $name ) ) {
						throw new \InvalidArgumentException( "attribute $name is not allowed" );
					}
					if ( is_array( $source ) ) {
						$rule = isset( $source['own'] ) ? [ 'kind' => 'key' ] : self::rule( $props, $source['prop'] ?? '' );
						if ( 'url' === $rule['kind'] && isset( $source['before'] ) ) {
							throw new \InvalidArgumentException( 'an address cannot have something before it' );
						}
						if ( in_array( $name, [ 'href', 'src', 'action', 'formaction', 'poster', 'data' ], true ) && 'url' !== $rule['kind'] ) {
							throw new \InvalidArgumentException( "attribute $name needs a property of kind url" );
						}
						if ( 'srcset' === $name && 'srcset' !== $rule['kind'] ) {
							throw new \InvalidArgumentException( 'attribute srcset needs the srcset of an image' );
						}
					}
				}
				if ( isset( $view['part'] ) ) {
					if ( $outer || ! is_string( $view['part'] ) || ! preg_match( '/^[a-z][a-z0-9]*$/D', $view['part'] ) ) {
						throw new \InvalidArgumentException( 'a part needs a lowercase name and cannot be the outer tag' );
					}
					$parts[] = $view['part'];
				}
				self::check_view( $view['body'] ?? [], $props, $parts );
			} elseif ( $outer ) {
				throw new \InvalidArgumentException( 'the view needs exactly one outer tag' );
			} elseif ( isset( $view['each'] ) ) {
				$rule = self::rule( $props, $view['each'] );
				if ( 'list' !== $rule['kind'] ) {
					throw new \InvalidArgumentException( 'each needs a property of kind list' );
				}
				self::check_view( $view['body'] ?? [], $rule['props'], $parts );
			} elseif ( isset( $view['lines'] ) ) {
				if ( 'lines' !== self::rule( $props, $view['lines'] )['kind'] ) {
					throw new \InvalidArgumentException( 'lines needs a property of kind lines' );
				}
				self::check_view( $view['body'] ?? [], self::LINE + $props, $parts );
			} elseif ( isset( $view['block'] ) ) {
				if ( isset( $view['own'] ) && ! preg_match( '/^[a-z]+$/D', $view['own'] ) ) {
					throw new \InvalidArgumentException( 'own must name an attribute of the block' );
				}
				if ( ! is_string( $view['block'] ) || ! preg_match( '~^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$~D', $view['block'] ) ) {
					throw new \InvalidArgumentException( 'a block needs its full name, for example "acme/events"' );
				}
				foreach ( $view['attrs'] ?? [] as $name ) {
					// Their values cannot end the block comment.
					if ( ! in_array( self::rule( $props, $name )['kind'], [ 'enum', 'bool', 'number', 'ref' ], true ) || preg_grep( '/[^a-zA-Z0-9_.-]|--/', $props[ $name ]['values'] ?? [] ) ) {
						throw new \InvalidArgumentException( "block attribute $name needs a property of kind enum, bool, number or ref" );
					}
				}
				foreach ( $view['parts'] ?? [] as $part ) {
					if ( ! is_string( $part ) || ! preg_match( '/^[a-z][a-z0-9]*$/D', $part ) ) {
						throw new \InvalidArgumentException( 'a part needs a lowercase name' );
					}
					$parts[] = $part;
				}
				self::check_view( $view['body'] ?? [], $props, $parts );
			} elseif ( isset( $view['prop'] ) ) {
				self::rule( $props, $view['prop'] );
			} elseif ( ! isset( $view['children'] ) && ! isset( $view['raw'] ) ) {
				throw new \InvalidArgumentException( 'unknown entry in the view' );
			}
			if ( isset( $view['else'] ) ) {
				self::check_view( $view['else'], $props, $parts, $outer );
			}
		}
	}

	/**
	 * @param array<string, mixed> $props
	 * @return array<string, mixed>
	 */
	private static function rule( array $props, string $path ): array {
		[ $name, $field ] = explode( '.', $path ) + [ 1 => null ];
		$rule             = $props[ $name ] ?? null;
		if ( $rule && null !== $field ) {
			$rule = self::OBJECTS[ $rule['kind'] ][ $field ] ?? null;
		}
		return $rule ?? throw new \InvalidArgumentException( "the view uses an unknown property $path" );
	}

	/** @return array<string, mixed> */
	private static function read( string $file ): array {
		return json_decode( (string) file_get_contents( $file ), true, 32, JSON_THROW_ON_ERROR );
	}
}
