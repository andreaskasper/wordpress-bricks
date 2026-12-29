<?php

namespace Goo1\Builder\Import;

use Goo1\Builder\Access;
use Goo1\Builder\Design;
use Goo1\Builder\Editor;
use Goo1\Builder\Elements;
use Goo1\Builder\Pages;
use Goo1\Builder\Parts;
use Goo1\Builder\Start;
use const Goo1\Builder\PLUGIN_FILE;

/**
 * Takes over pages made with Elementor. An import is a copy, the page itself stays as it is until
 * somebody switches it over. Then it keeps its address, and one click brings the old version back.
 */
final class Importer {

	private const PAGE = 'gwb-import';

	/** On a copy: the number of the post it was made from. */
	private const SOURCE = '_gwb_source';

	/** On a copy: what could not be taken over. */
	private const NOTES = '_gwb_notes';

	/** On a page that was switched over: what is needed to go back. */
	private const BACKUP = '_gwb_elementor';

	/** The design was imported once. Later pages do not change it again. */
	private const DESIGN = 'gwb_import_design';

	private ?Kit $kit = null;

	/** @var list<int> popups a page opens */
	private array $popups = [];

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ], 11 );
		add_action( 'rest_api_init', [ $this, 'routes' ] );
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/** Whether there is anything to import on this website. */
	public static function available(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $wpdb->postmeta WHERE meta_key IN ('_elementor_edit_mode', %s) LIMIT 1", self::BACKUP ) );
	}

	private static function allowed(): bool {
		return current_user_can( 'manage_options' ) && Access::full();
	}

	public function menu(): void {
		if ( ! self::allowed() || ! self::available() ) {
			return;
		}
		$page = add_submenu_page( Start::MENU, __( 'Import from Elementor', 'goo1-builder' ), __( 'Import from Elementor', 'goo1-builder' ), 'manage_options', self::PAGE, [ $this, 'page' ], 10 );
		add_action( "admin_print_scripts-$page", function (): void {
			$file = 'assets/import.js';
			wp_enqueue_script( 'gwb-import', plugins_url( $file, PLUGIN_FILE ), [ 'wp-api-fetch' ], (string) filemtime( dirname( PLUGIN_FILE ) . "/$file" ), true );
			wp_add_inline_script( 'gwb-import', 'window.gwbImport=' . wp_json_encode( [
				'again'  => __( 'Import this page again? Your changes to the copy are lost.', 'goo1-builder' ),
				/* translators: 1: number of pages done, 2: number of all pages */
				'state'  => __( '%1$s of %2$s imported', 'goo1-builder' ),
				'failed' => __( 'This did not work:', 'goo1-builder' ),
				'design' => __( 'Take over the colors and fonts again? Changes to the imported ones are lost, your own stay.', 'goo1-builder' ),
			], JSON_HEX_TAG ), 'before' );
		} );
	}

	public function routes(): void {
		foreach ( [ 'import' => $this->import( ... ), 'use' => $this->use( ... ), 'back' => $this->back( ... ) ] as $name => $action ) {
			register_rest_route( 'gwb/v1', '/import/(?P<id>\d+)/' . $name, [
				'methods'             => 'POST',
				'permission_callback' => fn( \WP_REST_Request $request ) => self::allowed() && current_user_can( 'edit_post', (int) $request['id'] ),
				'args'                => [ 'id' => [ 'type' => 'integer' ] ],
				'callback'            => function ( \WP_REST_Request $request ) use ( $action ) {
					$done = $action( (int) $request['id'] );
					return is_wp_error( $done ) ? $done : [ 'row' => $this->row( get_post( (int) $request['id'] ) ) ];
				},
			] );
		}
		register_rest_route( 'gwb/v1', '/import/design', [
			'methods'             => 'POST',
			'permission_callback' => self::allowed( ... ),
			'callback'            => function () {
				$done = $this->design( true );
				return is_wp_error( $done ) ? $done : [ 'done' => true ];
			},
		] );
	}

	/* ---------- importing ---------- */

	private function kit(): Kit {
		if ( ! $this->kit ) {
			$settings  = get_post_meta( (int) get_option( 'elementor_active_kit' ), '_elementor_page_settings', true );
			$this->kit = new Kit( is_array( $settings ) ? $settings : [], 'yes' !== get_option( 'elementor_disable_color_schemes' ), 'yes' !== get_option( 'elementor_disable_typography_schemes' ) );
		}
		return $this->kit;
	}

	private function design( bool $again = false ): bool|\WP_Error {
		if ( ! $again && get_option( self::DESIGN ) ) {
			return true;
		}
		$fresh = ! get_option( self::DESIGN ) && false === get_option( Design::OPTION );
		$saved = Design::save( $this->kit()->design( Design::get(), $fresh ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		update_option( self::DESIGN, '1', false );
		return true;
	}

	/** The copy of a page or template, 0 if there is none. */
	private static function copy_of( int $id ): int {
		$found = get_posts( [ 'post_type' => 'elementor_library' === get_post_type( $id ) ? Parts::TYPE : (string) get_post_type( $id ), 'post_status' => [ 'draft', 'publish', 'private', 'pending', 'future' ], 'meta_key' => self::SOURCE, 'meta_value' => (string) $id, 'numberposts' => 1, 'fields' => 'ids' ] );
		return (int) ( $found[0] ?? 0 );
	}

	private static function create_copy( \WP_Post $post ): int|\WP_Error {
		$template = 'elementor_library' === $post->post_type;
		return wp_insert_post( wp_slash( [
			'post_type'    => $template ? Parts::TYPE : $post->post_type,
			// Pages show published sections only. Nobody but editors can open one directly.
			'post_status'  => $template ? 'publish' : 'draft',
			'post_title'   => $post->post_title,
			'post_excerpt' => $post->post_excerpt,
			'post_parent'  => $template ? 0 : $post->post_parent,
			'meta_input'   => array_filter( [ self::SOURCE => (string) $post->ID, '_thumbnail_id' => $template ? '' : get_post_meta( $post->ID, '_thumbnail_id', true ), '_wp_page_template' => self::template( $post->ID ) ] ),
		] ), true );
	}

	/** Elementor has its own templates for a page without header and footer. */
	private static function template( int $id ): string {
		$template = (string) get_post_meta( $id, '_wp_page_template', true );
		return [ 'elementor_canvas' => 'gwb-blank', 'elementor_header_footer' => 'default', 'elementor_theme' => 'default' ][ $template ] ?? $template;
	}

	private function import( int $id ): int|\WP_Error {
		$post = get_post( $id );
		$data = get_post_meta( $id, '_elementor_data', true );
		$data = is_string( $data ) ? json_decode( $data, true ) : $data;
		if ( ! $post || ! is_array( $data ) || get_post_meta( $id, self::BACKUP, true ) ) {
			return new \WP_Error( 'gwb_import', __( 'There is nothing to import here.', 'goo1-builder' ), [ 'status' => 400 ] );
		}
		$design = $this->design();
		$copy   = is_wp_error( $design ) ? $design : ( self::copy_of( $id ) ?: self::create_copy( $post ) );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		$settings = get_post_meta( $id, '_elementor_page_settings', true );
		$type     = (string) get_post_meta( $id, '_elementor_template_type', true );
		$popups   = $this->popups;
		$this->popups = [];
		$result   = ( new Elementor( Elements::get(), $this->kit(), $this->site() ) )->convert( $data, is_array( $settings ) ? $settings : [], 'popup' === $type ? 'popup' : 'page', "popup-$id" );
		foreach ( array_unique( $this->popups ) as $popup ) {
			$result['root'][] = [ 'type' => 'part', 'props' => [ 'ref' => (string) $popup ], 'styles' => [] ];
		}
		$this->popups = $popups;
		$saved        = ( new Pages() )->save( $copy, $result['root'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		foreach ( $this->missing_fonts( $result['root'] ) as $font ) {
			$result['notes'][] = [ 'code' => 'font', 'detail' => $font, 'count' => 1 ];
		}
		update_post_meta( $copy, self::NOTES, wp_slash( $result['notes'] ) );
		return $copy;
	}

	/**
	 * @param array<mixed> $root
	 * @return list<string>
	 */
	private function missing_fonts( array $root ): array {
		$json    = (string) wp_json_encode( $root );
		$classes = array_filter( $this->kit()->fonts, fn( $font ) => str_contains( $json, "\"{$font['class']}\"" ) );
		preg_match_all( '/"font-family":"\\\\"([^"\\\\]+)\\\\"/', $json . wp_json_encode( array_column( $classes, 'styles' ) ), $m );
		return array_values( array_diff( array_unique( $m[1] ), Design::families(), [ 'Arial', 'Helvetica', 'Tahoma', 'Verdana', 'Times New Roman', 'Trebuchet MS', 'Georgia', 'Courier New' ] ) );
	}

	/** @return array{image: \Closure(int, string, string): array<string, string>, icon: \Closure(string, string): string, part: \Closure(int): int, menu: \Closure(string): string, link: \Closure(array<string, mixed>): string} */
	private function site(): array {
		$icons = new Icons( WP_PLUGIN_DIR . '/elementor/assets/lib/font-awesome/json' );
		return [
			'image' => self::image( ... ),
			'icon'  => $icons->get( ... ),
			'part'  => $this->part( ... ),
			'menu'  => function ( string $menu ): string {
				$found = wp_get_nav_menu_object( is_numeric( $menu ) ? (int) $menu : $menu );
				return $found ? (string) $found->term_id : '';
			},
			'link'  => $this->link( ... ),
		];
	}

	/** @return array<string, string> */
	private static function image( int $id, string $url, string $size ): array {
		$source = $id ? wp_get_attachment_image_src( $id, 'custom' === $size ? 'full' : $size ) : false;
		if ( ! $source ) {
			return [ 'url' => $url ];
		}
		$set = (string) wp_get_attachment_image_srcset( $id, 'custom' === $size ? 'full' : $size );
		return array_filter( [
			'id'     => (string) $id,
			'url'    => (string) $source[0],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'width'  => $source[1] ? (string) $source[1] : '',
			'height' => $source[2] ? (string) $source[2] : '',
			'srcset' => $set,
			'sizes'  => $set ? "(max-width: {$source[1]}px) 100vw, {$source[1]}px" : '',
		] );
	}

	/** Imports a template another page contains. The copy exists before its content, so circles end. */
	private function part( int $id ): int {
		$post = get_post( $id );
		if ( ! $post || 'elementor_library' !== $post->post_type ) {
			return 0;
		}
		$copy = self::copy_of( $id ) ?: $this->import( $id );
		return is_wp_error( $copy ) ? 0 : $copy;
	}

	/** @param array<string, mixed> $options */
	private function link( array $options ): string {
		if ( 'popup' === $options['name'] ) {
			$id   = is_numeric( $options['popup'] ?? null ) ? (int) $options['popup'] : 0;
			$copy = $id && 'close' !== ( $options['action'] ?? 'open' ) ? $this->part( $id ) : 0;
			if ( $copy ) {
				$this->popups[] = $copy;
			}
			return $copy ? "#popup-$id" : '';
		}
		$id = is_numeric( $options['post_id'] ?? null ) ? (int) $options['post_id'] : 0;
		if ( 'internal-url' !== $options['name'] || ! $id && empty( $options['taxonomy_id'] ) ) {
			return '';
		}
		$url = $id ? get_permalink( $id ) : get_term_link( (int) $options['taxonomy_id'] );
		return is_string( $url ) ? $url : '';
	}

	/* ---------- switching over and back ---------- */

	private function use( int $id ): bool|\WP_Error {
		$post = get_post( $id );
		$copy = self::copy_of( $id );
		if ( $id < 1 || ! $post || ! $copy || 'elementor_library' === $post->post_type || get_post_meta( $id, self::BACKUP, true ) ) {
			return new \WP_Error( 'gwb_import', __( 'Import this page first.', 'goo1-builder' ), [ 'status' => 400 ] );
		}
		$pages = new Pages();
		$old   = [ 'content' => $post->post_content, 'mode' => get_post_meta( $id, '_elementor_edit_mode', true ), 'template' => get_post_meta( $id, '_wp_page_template', true ) ];
		if ( ! update_post_meta( $id, self::BACKUP, wp_slash( $old ) ) ) {
			return new \WP_Error( 'gwb_import', __( 'The old version could not be kept, so nothing was changed.', 'goo1-builder' ), [ 'status' => 500 ] );
		}
		$saved = $pages->save( $id, $pages->root( $copy ) );
		if ( is_wp_error( $saved ) ) {
			delete_post_meta( $id, self::BACKUP );
			return $saved;
		}
		delete_post_meta( $id, '_elementor_edit_mode' );
		update_post_meta( $id, '_wp_page_template', self::template( $id ) ?: 'default' );
		update_post_meta( $id, self::NOTES, wp_slash( get_post_meta( $copy, self::NOTES, true ) ) );
		wp_trash_post( $copy );
		return true;
	}

	private function back( int $id ): bool|\WP_Error {
		$post = get_post( $id );
		$old  = get_post_meta( $id, self::BACKUP, true );
		if ( $id < 1 || ! $post || ! is_array( $old ) ) {
			return new \WP_Error( 'gwb_import', __( 'There is no older version of this page.', 'goo1-builder' ), [ 'status' => 400 ] );
		}
		// What was changed since then stays available as a copy.
		$pages = new Pages();
		$copy  = self::copy_of( $id ) ?: self::create_copy( $post );
		$saved = is_wp_error( $copy ) ? $copy : $pages->save( $copy, $pages->root( $id ) );
		if ( is_wp_error( $copy ) || is_wp_error( $saved ) ) {
			return is_wp_error( $copy ) ? $copy : $saved;
		}
		update_post_meta( $copy, self::NOTES, wp_slash( get_post_meta( $id, self::NOTES, true ) ) );
		$done = Pages::unfiltered( fn() => wp_update_post( wp_slash( [ 'ID' => $id, 'post_content' => $old['content'], 'page_template' => '' ] ), true ) );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		update_post_meta( $id, '_elementor_edit_mode', $old['mode'] );
		$old['template'] ? update_post_meta( $id, '_wp_page_template', $old['template'] ) : delete_post_meta( $id, '_wp_page_template' );
		delete_post_meta( $id, self::BACKUP );
		delete_post_meta( $id, self::NOTES );
		return true;
	}

	/* ---------- the page in the admin area ---------- */

	/** @return list<\WP_Post> */
	private static function sources(): array {
		$types = (array) apply_filters( 'gwb_post_types', [ 'page', 'post' ] );
		$found = get_posts( [
			'post_type'   => [ ...$types, 'elementor_library' ],
			'post_status' => [ 'publish', 'draft', 'private', 'pending', 'future' ],
			'numberposts' => 1000,
			'orderby'     => [ 'type' => 'DESC', 'title' => 'ASC' ],
			'meta_query'  => [ 'relation' => 'OR', [ 'key' => '_elementor_edit_mode', 'value' => 'builder' ], [ 'key' => self::BACKUP, 'compare' => 'EXISTS' ] ],
		] );
		return array_values( array_filter( $found, fn( $post ) => $post instanceof \WP_Post && 'kit' !== get_post_meta( $post->ID, '_elementor_template_type', true ) && ! in_array( get_post_meta( $post->ID, '_elementor_data', true ), [ '', '[]' ], true ) ) );
	}

	public function page(): void {
		$posts = self::sources();
		?>
		<div class="wrap" id="gwb-import">
			<h1><?php esc_html_e( 'Import from Elementor', 'goo1-builder' ); ?></h1>
			<p style="max-width:60em"><?php esc_html_e( 'The import makes a copy of each page. Compare it with the original and change what is needed. Your website changes only when you choose "Use this version". The page then keeps its address, and you can go back to the version of Elementor at any time.', 'goo1-builder' ); ?></p>
			<p style="max-width:60em"><?php esc_html_e( 'Colors and fonts of the website are taken over with the first page. Leave Elementor switched on until all pages have been switched over.', 'goo1-builder' ); ?></p>
			<p>
				<button type="button" class="button button-primary" data-all><?php esc_html_e( 'Import selected', 'goo1-builder' ); ?></button>
				<?php if ( get_option( self::DESIGN ) ) : ?>
					<button type="button" class="button" data-design><?php esc_html_e( 'Take over colors and fonts again', 'goo1-builder' ); ?></button>
				<?php endif; ?>
				<span role="status"></span>
			</p>
			<table class="wp-list-table widefat striped">
				<thead><tr>
					<td class="check-column"><input type="checkbox" aria-label="<?php esc_attr_e( 'Select all', 'goo1-builder' ); ?>"></td>
					<th scope="col"><?php esc_html_e( 'Title', 'goo1-builder' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Type', 'goo1-builder' ); ?></th>
					<th scope="col"><?php esc_html_e( 'State', 'goo1-builder' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Next step', 'goo1-builder' ); ?></th>
				</tr></thead>
				<tbody>
				<?php
				foreach ( $posts as $post ) {
					echo $this->row( $post ); // phpcs:ignore -- escaped in row()
				}
				?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private function row( ?\WP_Post $post ): string {
		if ( ! $post ) {
			return '';
		}
		$id       = $post->ID;
		$copy     = self::copy_of( $id );
		$used     = (bool) get_post_meta( $id, self::BACKUP, true );
		$template = 'elementor_library' === $post->post_type;
		$button   = fn( string $action, string $label, string $class = '' ) => sprintf( '<button type="button" class="button %s" data-do="%s">%s</button> ', esc_attr( $class ), esc_attr( $action ), esc_html( $label ) );
		$link     = fn( string $url, string $label ) => sprintf( '<a class="button" href="%s" target="_blank">%s</a> ', esc_url( $url ), esc_html( $label ) );
		if ( $used ) {
			$state = __( 'In use', 'goo1-builder' );
			$next  = $link( Editor::url( $id ), __( 'Edit with Bricks', 'goo1-builder' ) ) . $button( 'back', __( 'Back to Elementor', 'goo1-builder' ) );
		} elseif ( $copy ) {
			$state = $template ? __( 'Imported as section', 'goo1-builder' ) : __( 'Imported as copy', 'goo1-builder' );
			$next  = $link( $template ? (string) get_permalink( $copy ) : (string) get_preview_post_link( $copy ), __( 'View copy', 'goo1-builder' ) )
				. $link( Editor::url( $copy ), __( 'Edit copy', 'goo1-builder' ) )
				. ( $template ? '' : $button( 'use', __( 'Use this version', 'goo1-builder' ), 'button-primary' ) )
				. $button( 'import', __( 'Import again', 'goo1-builder' ) );
		} else {
			$state = __( 'Elementor', 'goo1-builder' );
			$next  = $button( 'import', __( 'Import', 'goo1-builder' ) );
		}
		$notes = $copy || $used ? get_post_meta( $used ? $id : $copy, self::NOTES, true ) : [];
		$list  = '';
		foreach ( is_array( $notes ) ? $notes : [] as $note ) {
			$list .= '<li>' . esc_html( self::explain( $note['code'], $note['detail'] ) . ( $note['count'] > 1 ? " ({$note['count']}×)" : '' ) ) . '</li>';
		}
		if ( '' !== $list ) {
			/* translators: %s: number of remarks */
			$state = esc_html( $state ) . '<details><summary>' . esc_html( sprintf( _n( '%s remark', '%s remarks', count( $notes ), 'goo1-builder' ), number_format_i18n( count( $notes ) ) ) ) . "</summary><ul style=\"list-style:disc;padding-left:1.5em\">$list</ul></details>";
		} else {
			$state = esc_html( $state );
		}
		$type = $template ? ucfirst( (string) get_post_meta( $id, '_elementor_template_type', true ) ) : ( get_post_type_object( $post->post_type )->labels->singular_name ?? $post->post_type );
		return sprintf(
			'<tr data-id="%d"%s><th class="check-column"><input type="checkbox" aria-label="%s"%s></th><td><strong><a href="%s" target="_blank">%s</a></strong></td><td>%s</td><td>%s</td><td>%s</td></tr>',
			$id,
			$copy ? ' data-copy' : '',
			esc_attr( get_the_title( $post ) ),
			$used ? ' disabled' : '',
			esc_url( (string) get_permalink( $id ) ),
			esc_html( get_the_title( $post ) ?: __( '(no title)', 'goo1-builder' ) ),
			esc_html( $type ),
			$state,
			$next
		);
	}

	private static function explain( string $code, string $detail ): string {
		$text = match ( $code ) {
			/* translators: %s: name of a widget */
			'widget'     => __( 'The widget "%s" has no counterpart. An empty container marks its place.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'atomic'     => __( 'From the new Elementor element "%s" only the content was taken over, not its design.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'animation'  => __( 'Animations and motion effects are left out: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'condition'  => __( 'Important: "%s" was shown only to certain visitors. Everyone sees the copy. Protect or remove it before you use this version.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'css'        => __( 'Own CSS was taken over, please check it: %s. Names of Elementor inside it have no effect.', 'goo1-builder' ),
			/* translators: %s: name of a font */
			'font'       => __( 'The font "%s" is not installed. Add it under Appearance → Fonts, then it comes from your own server.', 'goo1-builder' ),
			/* translators: %s: name of an icon */
			'icon'       => __( 'An icon could not be taken over: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'video'      => __( 'A background video from YouTube or Vimeo was replaced by its picture: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'slideshow'  => __( 'Of a background slideshow only the first picture is shown: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'background' => __( 'Position or size of a background picture was simplified: %s.', 'goo1-builder' ),
			/* translators: %s: type of a form field */
			'field'      => __( 'The form field of the type "%s" does not exist here.', 'goo1-builder' ),
			/* translators: %s: name of a service */
			'action'     => __( 'The form sends an email. This other action is missing: %s.', 'goo1-builder' ),
			/* translators: %s: name of a dynamic tag */
			'dynamic'    => __( 'The dynamic value "%s" is not known. The fixed text of Elementor is shown instead.', 'goo1-builder' ),
			/* translators: %s: name of a custom field */
			'meta'       => __( 'The custom field "%s" must be allowed under Settings → Bricks.', 'goo1-builder' ),
			/* translators: %s: number of a template */
			'template'   => __( 'The template %s was not found.', 'goo1-builder' ),
			/* translators: %s: name of a menu */
			'menu'       => __( 'The menu "%s" was not found.', 'goo1-builder' ),
			/* translators: %s: name of a screen size */
			'breakpoint' => __( 'Settings for the extra screen size "%s" are left out.', 'goo1-builder' ),
			/* translators: %s: name and value of a setting */
			'value'      => __( 'This value cannot be used: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'link'       => __( 'A container that is a link as a whole lost its link: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'style'      => __( 'The design was simplified: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'sticky'     => __( 'An element that sticks to the bottom no longer does: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'lightbox'   => __( 'Pictures no longer open enlarged on the page: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'caption'    => __( 'Captions from the media library are left out: %s.', 'goo1-builder' ),
			/* translators: %s: name of an element */
			'autoplay'   => __( 'A video no longer starts by itself: %s.', 'goo1-builder' ),
			/* translators: %s: name of a widget */
			'nested'     => __( 'The contents of "%s" are shown one below the other.', 'goo1-builder' ),
			'tabs'       => __( 'Tabs became an accordion.', 'goo1-builder' ),
			'social'     => __( 'Social icons in the colors of the networks became dark ones.', 'goo1-builder' ),
			'map'        => __( 'The map loads from Google as before. Visitors should agree to that first.', 'goo1-builder' ),
			'posts'      => __( 'A list of posts was set up anew. Please check its selection and design.', 'goo1-builder' ),
			'popup'      => __( 'A popup opens through its link. Set other triggers in the editor.', 'goo1-builder' ),
			default      => $code . ' %s',
		};
		return str_replace( '%s', $detail, $text );
	}
}
