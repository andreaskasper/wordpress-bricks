<?php

namespace Goo1\Builder;

/**
 * Lets Claude and other programs read and change pages, through the abilities of WordPress.
 * They use the same format, the same checks and the same permissions as the editor.
 */
final class Abilities {

	private const PREFIX = 'goo1-builder/';
	private const HINT   = 'Values that are not allowed are left out and listed in "ignored".';

	public function register(): void {
		// WordPress fires both only when somebody asks for abilities. Visitors never load this.
		add_action( 'wp_abilities_api_categories_init', function (): void {
			wp_register_ability_category( 'goo1-builder', [ 'label' => 'Bricks', 'description' => __( 'Read and change pages, sections and the design made with Bricks.', 'goo1-builder' ) ] );
		} );
		add_action( 'wp_abilities_api_init', [ $this, 'abilities' ] );
	}

	public function abilities(): void {
		$id      = [ 'type' => 'integer', 'description' => 'Id of the page, post or section.' ];
		$version = [ 'type' => 'string', 'description' => 'The version you read. If somebody has saved since then, nothing is changed and you get an error.' ];
		$nodes   = [ 'type' => 'array', 'items' => [ 'type' => 'object' ] ];
		$edit    = fn( $input ): bool => Pages::editable( (int) ( $input['id'] ?? 0 ) );
		$look    = fn(): bool => current_user_can( 'edit_pages' );

		$this->add( 'list-pages', __( 'List pages and sections', 'goo1-builder' ), 'Lists pages, posts and reusable sections with their id, address and whether they were made with Bricks. Sections show the place they are used for, such as header or footer.', [
			'search' => [ 'type' => 'string', 'description' => 'Words in the title or text.' ],
			'type'   => [ 'type' => 'string', 'enum' => [ 'page', 'post', 'section' ], 'default' => 'page' ],
			'page'   => [ 'type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => '50 entries per page.' ],
		], [], $look, $this->list( ... ) );

		$this->add( 'get-page', __( 'Read a page', 'goo1-builder' ), 'Reads one page made with Bricks and its version, which you need to change it. Without more, you get a short outline with the ids of all elements. Ask for one element, or for detail "full", to get all values.', [
			'id'      => $id,
			'element' => [ 'type' => 'string', 'description' => 'Id of one element. You get it with all values and everything inside it.' ],
			'detail'  => [ 'type' => 'string', 'enum' => [ 'outline', 'full' ], 'default' => 'outline' ],
		], [ 'id' ], $edit, $this->get( ... ) );

		$this->add( 'describe-elements', __( 'Describe the elements', 'goo1-builder' ), 'Explains what can be on a page. Without types you get the list of all elements and the format. With types you get their values, the style properties of each part and the allowed values. Read this before you add an element for the first time.', [
			'types' => [ 'type' => 'array', 'items' => [ 'type' => 'string' ], 'maxItems' => 10 ],
		], [], $look, $this->describe( ... ) );

		$this->add( 'change-page', __( 'Change a page', 'goo1-builder' ), 'Changes single elements of a page, all or none of the changes. Visitors of a published page see it at once; WordPress keeps the version before as a revision. ' . self::HINT, [
			'id'              => $id,
			'version'         => $version,
			'changes'         => [
				'type'        => 'array',
				'description' => 'Carried out one after another. '
					. '{"op":"set","id":"abc123","props":{...},"styles":{"base":{...}},"name":"","anchor":"","classes":[]} changes only what you name, null removes a value. '
					. '{"op":"insert","node":{"type":"heading","props":{...},"styles":{...},"children":[...]}} adds an element, or several with "nodes". Without "styles" it gets the look a new element has in the editor. '
					. '{"op":"move","id":"abc123"}, {"op":"copy","id":"abc123"} and {"op":"remove","id":"abc123"}. '
					. 'Say where with "before" or "after" and the id of an element, or with "parent" (an id, empty for the page itself) and "index" (from 0, the end if left out).',
				'items'       => [ 'type' => 'object', 'properties' => [ 'op' => [ 'type' => 'string', 'enum' => [ 'set', 'insert', 'move', 'copy', 'remove' ] ] ], 'required' => [ 'op' ] ],
				'maxItems'    => 500,
			],
			'title'           => [ 'type' => 'string' ],
			'publish'         => [ 'type' => 'boolean', 'default' => false, 'description' => 'Publishes a draft.' ],
			'replace_content' => [ 'type' => 'boolean', 'default' => false, 'description' => 'Needed once for a page that was written with WordPress itself: its content is replaced. Ask the person first.' ],
			'ignore_lock'     => [ 'type' => 'boolean', 'default' => false, 'description' => 'Changes the page although somebody has it open. They cannot save their own changes afterwards. Ask the person first.' ],
		], [ 'id', 'version' ], $edit, $this->change( ... ), false );

		$this->add( 'create-page', __( 'Create a page', 'goo1-builder' ), 'Creates a page, a post or a reusable section from elements. Pages and posts start as a draft. To use a section on a page, add {"type":"part","props":{"ref":"ID"}}. ' . self::HINT, [
			'title'   => [ 'type' => 'string', 'minLength' => 1 ],
			'type'    => [ 'type' => 'string', 'enum' => [ 'page', 'post', 'section' ], 'default' => 'page' ],
			'nodes'   => $nodes + [ 'description' => 'The elements, in the form of "node" in change-page.' ],
			'publish' => [ 'type' => 'boolean', 'default' => false ],
		], [ 'title', 'nodes' ], fn( $input ): bool => Access::full() && current_user_can( match ( $input['type'] ?? 'page' ) {
			'post'    => 'edit_posts',
			'section' => 'publish_pages',
			default   => 'edit_pages',
		} ), $this->create( ... ), false );

		$this->add( 'get-design', __( 'Read the design', 'goo1-builder' ), 'Reads the colors, fonts, sizes, classes and own CSS of the whole website. Pages use them as var(--gwb-color-ID), var(--gwb-font-ID) and var(--gwb-size-ID), and classes by their name.', [], [], $look, fn() => Design::load() );

		$this->add( 'change-design', __( 'Change the design', 'goo1-builder' ), 'Changes colors, fonts, sizes, classes or own CSS for the whole website at once. Everything you do not name stays. ' . self::HINT, [
			'version' => $version,
			'colors'  => $nodes + [ 'description' => '{"id","name","value"}: changes the color with this id or adds it. "value": null removes it.' ],
			'fonts'   => $nodes + [ 'description' => 'Like colors.' ],
			'sizes'   => $nodes + [ 'description' => 'Like colors.' ],
			'classes' => $nodes + [ 'description' => '{"name","styles":{"base":{...}}}: replaces the class with this name or adds it. "styles": null removes it.' ],
			'css'     => [ 'type' => 'string', 'description' => 'Replaces the whole own CSS.' ],
		], [ 'version' ], fn(): bool => Access::full(), $this->design( ... ), false );
	}

	/**
	 * @param array<string, array<string, mixed>> $input
	 * @param list<string>                        $required
	 */
	private function add( string $name, string $label, string $description, array $input, array $required, \Closure $allowed, \Closure $run, bool $readonly = true ): void {
		wp_register_ability( strtolower( self::PREFIX . $name ), [
			'label'               => $label,
			'description'         => $description,
			'category'            => 'goo1-builder',
			'input_schema'        => [ 'type' => 'object', 'additionalProperties' => false ] + ( $input ? [ 'properties' => $input ] : [] ) + ( $required ? [ 'required' => $required ] : [ 'default' => (object) [] ] ),
			'output_schema'       => [ 'type' => 'object' ],
			'permission_callback' => $allowed,
			'execute_callback'    => fn( $input = [] ) => $run( (array) $input ),
			'meta'                => [
				'show_in_rest' => true,
				'public'       => true,
				// What the MCP adapter of WordPress looks for.
				'mcp'          => [ 'public' => true ],
				'annotations'  => [ 'readonly' => $readonly, 'destructive' => ! $readonly && str_starts_with( $name, 'change' ), 'idempotent' => $readonly ],
			],
		] );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	private function list( array $input ): array {
		$type  = [ 'post' => 'post', 'section' => Parts::TYPE ][ $input['type'] ?? '' ] ?? 'page';
		$query = new \WP_Query( [
			'post_type'      => $type,
			'post_status'    => [ 'publish', 'draft', 'private', 'pending', 'future' ],
			's'              => (string) ( $input['search'] ?? '' ),
			'posts_per_page' => 50,
			'paged'          => max( 1, (int) ( $input['page'] ?? 1 ) ),
			'orderby'        => 'modified',
			'perm'           => 'editable',
		] );
		$places = array_flip( Site::assigned() );
		$out    = [];
		foreach ( $query->posts ?? [] as $post ) {
			if ( $post instanceof \WP_Post && current_user_can( 'edit_post', $post->ID ) ) {
				$out[] = array_filter( [
					'id'       => $post->ID,
					'title'    => $post->post_title,
					'status'   => $post->post_status,
					'modified' => get_post_modified_time( 'c', true, $post ),
					'url'      => 'section' === ( $input['type'] ?? '' ) ? '' : get_permalink( $post ),
					'place'    => $places[ $post->ID ] ?? '',
				] ) + [ 'bricks' => Pages::built( $post ), 'editable' => Pages::editable( $post->ID ) ];
			}
		}
		return [ 'pages' => $out, 'total' => $query->found_posts ];
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|\WP_Error
	 */
	private function get( array $input ): array|\WP_Error {
		$id   = (int) $input['id'];
		$page = ( new Pages() )->load( $id );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$root = ( new Pages() )->root( $id );
		$post = get_post( $id );
		$out  = [
			'id'      => $id,
			'title'   => $post->post_title ?? '',
			'status'  => $post->post_status ?? '',
			'version' => $page['version'],
			'editor'  => Editor::url( $id ),
		];
		if ( ! Pages::built( $post ) && '' !== trim( $post->post_content ?? '' ) ) {
			$out['note'] = 'This page was written with WordPress itself. The first change replaces its content.';
		}
		if ( '' !== ( $input['element'] ?? '' ) ) {
			$node = Tree::find( $root, (string) $input['element'] );
			return $node ? $out + [ 'nodes' => Document::for_json( [ $node ] ) ] : new \WP_Error( 'gwb_element', 'There is no element with this id on the page.', [ 'status' => 404 ] );
		}
		return $out + ( 'full' === ( $input['detail'] ?? '' ) ? [ 'nodes' => $page['root'] ] : [ 'outline' => Tree::outline( $root ) ] );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|\WP_Error
	 */
	private function describe( array $input ): array|\WP_Error {
		$elements = Elements::get();
		$all      = $elements->export();
		if ( empty( $input['types'] ) ) {
			return [
				'format'   => [
					'node'    => '{"type","props":{},"styles":{},"name","anchor","classes":[],"children":[]}',
					'props'   => 'All values are strings. "1" is yes, "" is no. Kinds: inline and rich are HTML, link is {"url","target","rel"}, image is {"id","url","alt","width","height"} (id from the media library), list is a list of objects, ref is the id or name of something in WordPress. A value left out is the default.',
					'styles'  => '{"base":{"color":"#1f2024"},"sm":{"font-size":"1rem"},"base:hover":{...},"PART/base":{...}}. "md" is up to 1024 px, "sm" up to 767 px wide. Longhand CSS properties, such as padding-top.',
					'classes' => 'Names from the design. Styles of the element win against them.',
					'dynamic' => 'Texts and addresses can contain {{post.title}}, {{post.url}}, {{post.image}}, {{site.name}} and others.',
				],
				'elements' => array_map( fn( array $def ) => [ 'type' => $def['type'], 'label' => $def['label'], 'holds_elements' => Tree::holds( $def['view'] ) ], $all['elements'] ),
			];
		}
		$out  = [];
		$used = [];
		foreach ( (array) $input['types'] as $type ) {
			$def = $elements->find( (string) $type );
			if ( ! $def ) {
				return new \WP_Error( 'gwb_type', "There is no element type \"$type\".", [ 'status' => 404 ] );
			}
			$out[] = [ 'type' => $type, 'label' => $def['label'], 'holds_elements' => Tree::holds( $def['view'] ), 'props' => (object) $def['props'], 'start' => (object) $def['start'], 'style_parts' => (object) $def['styles'] ];
			$used  = array_merge( $used, ...array_values( $def['styles'] ) );
		}
		$values = [];
		foreach ( array_unique( $used ) as $property ) {
			$values[ $property ] = 'choice' === $all['kinds'][ $property ] ? $all['rules'][ $property ] : $all['kinds'][ $property ];
		}
		return [ 'elements' => $out, 'style_values' => (object) $values ];
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|\WP_Error
	 */
	private function change( array $input ): array|\WP_Error {
		$id      = (int) $input['id'];
		$post    = get_post( $id );
		$changes = $input['changes'] ?? [];
		if ( ! Pages::built( $post ) && '' !== trim( $post->post_content ?? '' ) && empty( $input['replace_content'] ) ) {
			return new \WP_Error( 'gwb_replace', 'This page was written with WordPress itself, and its content would be replaced. Send "replace_content": true if the person wants that.', [ 'status' => 409 ] );
		}
		if ( ! Access::full() && array_diff( array_column( $changes, 'op' ), [ 'set' ] ) ) {
			return new \WP_Error( 'gwb_access', 'This user may change texts, links and images only, with "set".', [ 'status' => 403 ] );
		}
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$other = empty( $input['ignore_lock'] ) ? wp_check_post_lock( $id ) : false;
		if ( $other ) {
			return new \WP_Error( 'gwb_lock', sprintf( '%s has this page open in the editor right now.', get_userdata( $other )->display_name ?? 'Somebody' ), [ 'status' => 423 ] );
		}
		$pages = new Pages();
		$page  = $pages->load( $id );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( $page['version'] !== $input['version'] ) {
			return new \WP_Error( 'gwb_conflict', 'Somebody has changed this page since you read it. Read it again.', [ 'status' => 409, 'version' => $page['version'] ] );
		}
		$tree  = self::apply( $pages->root( $id ), $changes );
		$title = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		$saved = $pages->save( $id, $tree->root, $page['version'], array_filter( [ 'post_title' => $title, 'post_status' => empty( $input['publish'] ) ? '' : 'publish' ] ) );
		return is_wp_error( $saved ) ? $saved : self::result( $id, $tree, $saved );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|\WP_Error
	 */
	private function create( array $input ): array|\WP_Error {
		$tree  = self::apply( [], [ [ 'op' => 'insert', 'nodes' => $input['nodes'] ] ] );
		$title = sanitize_text_field( $input['title'] );
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		$type = $input['type'] ?? 'page';
		if ( 'section' === $type ) {
			$made = Parts::create( $title, $tree->root );
			return is_wp_error( $made ) ? $made : self::result( $made['id'], $tree, $made );
		}
		$id = wp_insert_post( wp_slash( [ 'post_type' => $type, 'post_status' => 'draft', 'post_title' => $title ] ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$saved = ( new Pages() )->save( $id, $tree->root, '', empty( $input['publish'] ) ? [] : [ 'post_status' => 'publish' ] );
		if ( is_wp_error( $saved ) ) {
			wp_delete_post( $id, true );
			return $saved;
		}
		return self::result( $id, $tree, $saved );
	}

	/**
	 * @param array<int, array<string, mixed>> $root
	 * @param array<mixed>                     $changes
	 */
	private static function apply( array $root, array $changes ): Tree|\WP_Error {
		$tree = new Tree( array_values( $root ), Elements::get() );
		foreach ( array_values( $changes ) as $i => $change ) {
			try {
				$tree->apply( (array) $change );
			} catch ( \DomainException $e ) {
				return new \WP_Error( 'gwb_change', "Change $i: " . $e->getMessage() . ' Nothing was saved.', [ 'status' => 400 ] );
			}
		}
		return $tree;
	}

	/**
	 * @param array<string, mixed> $saved
	 * @return array<string, mixed>
	 */
	private static function result( int $id, Tree $tree, array $saved ): array {
		$root = json_decode( (string) wp_json_encode( $saved['root'] ), true );
		$page = ( new Pages() )->load( $id );
		return [
			'id'      => $id,
			'version' => is_wp_error( $page ) ? '' : $page['version'],
			'status'  => get_post_status( $id ),
			'url'     => get_permalink( $id ),
			'editor'  => Editor::url( $id ),
			'ignored' => $tree->ignored( $root ),
			'outline' => Tree::outline( $root ),
		];
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|\WP_Error
	 */
	private function design( array $input ): array|\WP_Error {
		$design = Design::get();
		$wanted = [];
		foreach ( [ 'colors' => 'id', 'fonts' => 'id', 'sizes' => 'id', 'classes' => 'name' ] as $group => $key ) {
			$value = 'classes' === $group ? 'styles' : 'value';
			$items = array_column( $design[ $group ], null, $key );
			foreach ( $input[ $group ] ?? [] as $item ) {
				$name = is_string( $item[ $key ] ?? null ) ? $item[ $key ] : '';
				if ( array_key_exists( $value, $item ) && null === $item[ $value ] ) {
					unset( $items[ $name ] );
					continue;
				}
				$items[ $name ]              = $item + ( $items[ $name ] ?? [ 'name' => $name ] );
				$wanted[ "$group.$name" ] = [ $group, $key, $name, $items[ $name ][ $value ] ?? null ];
			}
			$design[ $group ] = array_values( $items );
		}
		if ( isset( $input['css'] ) ) {
			$design['css'] = $input['css'];
		}
		$saved = Design::save( $design, $input['version'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$ignored = [];
		$stored  = Design::get();
		foreach ( $wanted as $path => [ $group, $key, $name, $value ] ) {
			$got = array_column( $stored[ $group ], null, $key )[ $name ] ?? null;
			if ( ! $got ) {
				$ignored[] = $path;
			}
			foreach ( $got && 'classes' === $group && is_array( $value ) ? $value : [] as $set => $styles ) {
				foreach ( array_keys( array_diff_key( (array) $styles, $got['styles'][ $set ] ?? [] ) ) as $property ) {
					$ignored[] = "$path.$set.$property";
				}
			}
		}
		if ( isset( $input['css'] ) && $input['css'] !== $stored['css'] ) {
			$ignored[] = 'css';
		}
		return $saved + [ 'ignored' => $ignored ];
	}
}
