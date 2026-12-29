<?php

namespace Goo1\Builder;

/** A form that gives a new website its colors, header, footer, templates and first pages in one go. */
final class Setup {

	private const PAGE   = 'gwb-setup';
	private const ACTION = 'gwb_setup';

	/** On a page: which of the first pages it is. */
	private const MADE = '_gwb_setup';

	private const THEME = 'goo1-base';

	/** Stacks of fonts every computer has. */
	private const FONTS = [ 'system-ui, sans-serif' => 'System', 'Georgia, serif' => 'Georgia', '"Trebuchet MS", sans-serif' => 'Trebuchet MS', '"Courier New", monospace' => 'Courier New' ];

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ], 12 );
		add_action( 'admin_post_' . self::ACTION, [ $this, 'run' ] );
	}

	public static function allowed(): bool {
		return current_user_can( 'manage_options' ) && Access::full();
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public function menu(): void {
		if ( self::allowed() ) {
			add_submenu_page( Start::MENU, __( 'Set up the website', 'goo1-builder' ), __( 'Setup', 'goo1-builder' ), 'manage_options', self::PAGE, [ $this, 'page' ], 2 );
		}
	}

	/** @return array<string, array{label: string, places: list<string>}> */
	private static function groups(): array {
		$groups = [
			'frame'  => [ 'label' => __( 'Header and footer', 'goo1-builder' ), 'places' => [ 'header', 'footer' ] ],
			'blog'   => [ 'label' => __( 'Single post and list of posts', 'goo1-builder' ), 'places' => [ 'single-post', 'archive-post' ] ],
			'search' => [ 'label' => __( 'Search results and "Page not found"', 'goo1-builder' ), 'places' => [ 'search', 'notfound' ] ],
		];
		return Shop::active() ? $groups + [ 'shop' => [ 'label' => __( 'Product page and shop', 'goo1-builder' ), 'places' => [ 'single-product', 'archive-product' ] ] ] : $groups;
	}

	/** @return array<string, string> */
	private static function first(): array {
		return [ 'home' => __( 'Home', 'goo1-builder' ), 'about' => __( 'About us', 'goo1-builder' ), 'contact' => __( 'Contact', 'goo1-builder' ), 'imprint' => __( 'Imprint', 'goo1-builder' ) ];
	}

	/** @return array<string, string> */
	private static function fonts(): array {
		$fonts = self::FONTS;
		foreach ( Design::families() as $family ) {
			$fonts[ "\"$family\", sans-serif" ] = $family;
		}
		return $fonts;
	}

	private static function made( string $key ): int {
		$found = get_posts( [ 'post_type' => 'page', 'post_status' => [ 'publish', 'draft', 'private', 'pending', 'future' ], 'meta_key' => self::MADE, 'meta_value' => $key, 'numberposts' => 1, 'fields' => 'ids' ] );
		return (int) ( $found[0] ?? 0 );
	}

	/** Whether nobody has done anything with this website yet. */
	private static function fresh(): bool {
		return 'page' !== get_option( 'show_on_front' ) && (int) wp_count_posts( 'page' )->publish <= 1 && (int) wp_count_posts()->publish <= 1;
	}

	/* ---------- the form ---------- */

	public function page(): void {
		$design = Design::get();
		$tokens = [ ...array_column( $design['colors'], 'value', 'id' ), ...array_column( $design['fonts'], 'value', 'id' ) ];
		$fonts  = self::fonts();
		$fresh  = self::fresh();
		$places = Site::assigned();
		$result = get_transient( self::result() );
		delete_transient( self::result() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Set up the website', 'goo1-builder' ); ?></h1>
			<?php if ( is_array( $result ) ) : ?>
				<div class="notice notice-success"><p><strong><?php esc_html_e( 'Done. You can change everything in the editor.', 'goo1-builder' ); ?></strong></p>
					<ul style="list-style:disc;padding-left:1.5em">
					<?php foreach ( $result['made'] as [ $title, $id ] ) : ?>
						<li><a href="<?php echo esc_url( Editor::url( $id ) ); ?>"><?php echo esc_html( $title ); ?></a></li>
					<?php endforeach; ?>
					</ul>
				</div>
				<?php foreach ( $result['errors'] as $error ) : ?>
					<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
				<?php endforeach; ?>
			<?php endif; ?>
			<p style="max-width:60em"><?php esc_html_e( 'Choose what you need. Nothing that exists is overwritten, and you can come back here at any time.', 'goo1-builder' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<h2><?php esc_html_e( 'Colors and fonts', 'goo1-builder' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					foreach ( [ 'link' => __( 'Accent color', 'goo1-builder' ), 'text' => __( 'Text color', 'goo1-builder' ), 'background' => __( 'Background color', 'goo1-builder' ) ] as $id => $label ) {
						$value = $tokens[ $id ] ?? '';
						if ( preg_match( '/^#[0-9a-f]{6}$/iD', $value ) ) {
							printf( '<tr><th scope="row"><label for="gwb-%1$s">%2$s</label></th><td><input type="color" id="gwb-%1$s" name="colors[%1$s]" value="%3$s"></td></tr>', esc_attr( $id ), esc_html( $label ), esc_attr( $value ) );
						}
					}
					foreach ( [ 'heading' => __( 'Font for headings', 'goo1-builder' ), 'body' => __( 'Font for texts', 'goo1-builder' ) ] as $id => $label ) {
						$value = $tokens[ $id ] ?? '';
						if ( '' === $value ) {
							continue;
						}
						printf( '<tr><th scope="row"><label for="gwb-%1$s">%2$s</label></th><td><select id="gwb-%1$s" name="fonts[%1$s]">', esc_attr( $id ), esc_html( $label ) );
						foreach ( isset( $fonts[ $value ] ) ? $fonts : [ $value => $value ] + $fonts as $stack => $name ) {
							printf( '<option value="%s"%s>%s</option>', esc_attr( $stack ), selected( $stack, $value, false ), esc_html( $name ) );
						}
						echo '</select></td></tr>';
					}
					?>
				</table>
				<p class="description"><?php esc_html_e( 'You add more fonts under Appearance → Fonts. They come from your own server.', 'goo1-builder' ); ?></p>
				<h2><?php esc_html_e( 'Parts of the website', 'goo1-builder' ); ?></h2>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Parts of the website', 'goo1-builder' ); ?></legend>
					<?php
					foreach ( self::groups() as $key => $group ) {
						self::box( "parts[$key]", $group['label'], ! array_diff_key( array_flip( $group['places'] ), $places ), $fresh );
					}
					?>
				</fieldset>
				<h2><?php esc_html_e( 'First pages', 'goo1-builder' ); ?></h2>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'First pages', 'goo1-builder' ); ?></legend>
					<?php
					foreach ( self::first() as $key => $label ) {
						self::box( "pages[$key]", 'imprint' === $key ? $label . ' ' . __( '(always a draft, because the details are missing)', 'goo1-builder' ) : $label, (bool) self::made( $key ), $fresh );
					}
					?>
					<p><label><input type="checkbox" name="publish" value="1"<?php checked( $fresh ); ?>> <strong><?php esc_html_e( 'Publish the pages, put them in a menu and make "Home" the front page', 'goo1-builder' ); ?></strong></label><br>
					<span class="description"><?php esc_html_e( 'Without this tick they are drafts and visitors see no change.', 'goo1-builder' ); ?></span></p>
				</fieldset>
				<?php if ( self::THEME !== get_template() && current_user_can( 'switch_themes' ) && ( wp_get_theme( self::THEME )->exists() || current_user_can( 'install_themes' ) ) ) : ?>
					<h2><?php esc_html_e( 'Theme', 'goo1-builder' ); ?></h2>
					<p><label><input type="checkbox" name="theme" value="1"> <?php esc_html_e( 'Switch to Bricks Base, the light theme made for this builder', 'goo1-builder' ); ?></label><br>
					<span class="description">
						<?php
						/* translators: %s: name of the current theme */
						echo esc_html( sprintf( __( 'Bricks also works with "%s". The change affects the whole website, you can undo it under Appearance → Themes.', 'goo1-builder' ), wp_get_theme()->display( 'Name', false ) ) );
						?>
					</span></p>
				<?php endif; ?>
				<?php submit_button( __( 'Set up now', 'goo1-builder' ) ); ?>
			</form>
		</div>
		<?php
	}

	private static function box( string $name, string $label, bool $exists, bool $checked ): void {
		printf(
			'<p><label><input type="checkbox" name="%s" value="1"%s> %s%s</label></p>',
			esc_attr( $name ),
			$exists ? ' disabled checked' : checked( $checked, true, false ),
			esc_html( $label ),
			$exists ? ' <em>' . esc_html__( '(exists already)', 'goo1-builder' ) . '</em>' : ''
		);
	}

	/* ---------- doing it ---------- */

	private static function result(): string {
		return 'gwb_setup_' . get_current_user_id();
	}

	public function run(): void {
		check_admin_referer( self::ACTION );
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'goo1-builder' ), 403 );
		}
		$given = fn( string $key ): array => is_array( $_POST[ $key ] ?? null ) ? array_filter( wp_unslash( $_POST[ $key ] ), 'is_string' ) : [];
		$done  = $this->build( $given( 'colors' ), $given( 'fonts' ), array_map( 'strval', array_keys( $given( 'parts' ) ) ), array_map( 'strval', array_keys( $given( 'pages' ) ) ), ! empty( $_POST['publish'] ) );
		if ( ! empty( $_POST['theme'] ) && current_user_can( 'switch_themes' ) ) {
			$error = self::theme();
			if ( '' !== $error ) {
				$done['errors'][] = $error;
			}
		}
		set_transient( self::result(), $done, HOUR_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * @param array<string> $colors
	 * @param array<string> $fonts
	 * @param list<string>  $parts
	 * @param list<string>  $pages
	 * @return array{made: list<array{string, int}>, errors: list<string>}
	 */
	public function build( array $colors, array $fonts, array $parts, array $pages, bool $publish ): array {
		$made   = [];
		$errors = [];
		$old    = Design::get();
		$design = $old;
		$chosen = [
			'colors' => array_filter( $colors, fn( $color ) => 1 === preg_match( '/^#[0-9a-f]{6}$/iD', $color ) ),
			'fonts'  => array_intersect( $fonts, array_keys( self::fonts() ) ),
		];
		foreach ( $chosen as $group => $values ) {
			foreach ( $design[ $group ] as $i => $token ) {
				if ( in_array( $token['id'], [ 'link', 'text', 'background', 'heading', 'body' ], true ) ) {
					$design[ $group ][ $i ]['value'] = $values[ $token['id'] ] ?? $token['value'];
				}
			}
		}
		if ( Design::clean( $design ) !== Design::clean( $old ) ) {
			$saved = Design::save( $design );
			if ( is_wp_error( $saved ) ) {
				$errors[] = $saved->get_error_message();
			}
		}
		$ids = [];
		// The front page links to the contact page, so that one comes first.
		foreach ( array_intersect( [ 'contact', 'home', 'about', 'imprint' ], $pages ) as $key ) {
			$id = self::made( $key );
			if ( $id ) {
				continue;
			}
			$title = self::first()[ $key ];
			$id    = wp_insert_post( [ 'post_type' => 'page', 'post_status' => $publish && 'imprint' !== $key ? 'publish' : 'draft', 'post_title' => $title, 'meta_input' => [ self::MADE => $key ] ], true );
			$saved = is_wp_error( $id ) ? $id : ( new Pages() )->save( $id, self::content( $key ) );
			if ( is_wp_error( $id ) || is_wp_error( $saved ) ) {
				$errors[] = $saved->get_error_message();
				continue;
			}
			$ids[ $key ] = $id;
			$made[]      = [ $title, $id ];
		}
		if ( $publish && $ids ) {
			self::menu_of( array_filter( array_map( fn( $key ) => $ids[ $key ] ?? 0, [ 'home', 'about', 'contact' ] ) ) );
			if ( isset( $ids['home'] ) && 'page' !== get_option( 'show_on_front' ) ) {
				update_option( 'page_on_front', $ids['home'] );
				update_option( 'show_on_front', 'page' );
			}
		}
		$titles = array_values( self::first() );
		usort( $made, fn( $a, $b ) => array_search( $a[0], $titles, true ) <=> array_search( $b[0], $titles, true ) );
		foreach ( array_intersect_key( self::groups(), array_flip( $parts ) ) as $group ) {
			foreach ( $group['places'] as $place ) {
				if ( isset( Site::assigned()[ $place ] ) ) {
					continue;
				}
				$part = Site::make( $place );
				if ( is_wp_error( $part ) ) {
					$errors[] = $part->get_error_message();
				} else {
					$made[] = [ $part['title'], $part['id'] ];
				}
			}
		}
		return [ 'made' => $made, 'errors' => $errors ];
	}

	/** @param array<int> $ids */
	private static function menu_of( array $ids ): void {
		// A website with a menu has its own order.
		$menu = $ids && ! wp_get_nav_menus() ? wp_create_nav_menu( __( 'Main menu', 'goo1-builder' ) ) : 0;
		if ( ! is_int( $menu ) || ! $menu ) {
			return;
		}
		foreach ( $ids as $id ) {
			wp_update_nav_menu_item( $menu, 0, [ 'menu-item-object-id' => $id, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ] );
		}
	}

	/** Installs the theme of this version if it is missing and switches to it. Returns what went wrong. */
	private static function theme(): string {
		if ( ! wp_get_theme( self::THEME )->exists() ) {
			if ( ! current_user_can( 'install_themes' ) ) {
				return __( 'You are not allowed to do this.', 'goo1-builder' );
			}
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			$skin = new \WP_Ajax_Upgrader_Skin();
			$done = ( new \Theme_Upgrader( $skin ) )->install( Updater\Updater::theme_package() );
			wp_clean_themes_cache();
			if ( true !== $done ) {
				$error = is_wp_error( $done ) ? $done : $skin->get_errors();
				/* translators: %s: error message */
				return sprintf( __( 'The theme could not be installed: %s', 'goo1-builder' ), $error->get_error_message() ?: __( 'WordPress may not write to the folder of themes.', 'goo1-builder' ) );
			}
		}
		switch_theme( self::THEME );
		return '';
	}

	/* ---------- the first pages ---------- */

	/**
	 * @param array<string, string> $base
	 * @param array<string, string> $phone
	 * @param array<string, mixed>  $props
	 * @param list<array<mixed>>    $children
	 * @param array<string, array<string, string>> $parts Styles of parts of the element.
	 * @return array<string, mixed>
	 */
	private static function node( string $type, array $props = [], array $base = [], array $phone = [], array $children = [], array $parts = [] ): array {
		return [ 'type' => $type, 'props' => $props, 'styles' => array_filter( [ 'base' => $base, 'sm' => $phone ] ) + $parts ] + ( $children ? [ 'children' => $children ] : [] );
	}

	/**
	 * A stripe across the page with its content in the middle.
	 *
	 * @param list<array<mixed>>    $children
	 * @param array<string, string> $base
	 * @return array<string, mixed>
	 */
	private static function stripe( array $children, array $base = [], string $width = '1152px' ): array {
		return self::node( 'container', [ 'tag' => 'section' ], $base + [ 'padding-top' => 'clamp(3rem, 2rem + 5vw, 7rem)', 'padding-bottom' => 'clamp(3rem, 2rem + 5vw, 7rem)', 'padding-left' => '24px', 'padding-right' => '24px' ], [], [
			self::node( 'container', [], [ 'width' => '100%', 'max-width' => $width, 'margin-left' => 'auto', 'margin-right' => 'auto', 'row-gap' => '24px' ], [], $children ),
		] );
	}

	/**
	 * @param array<string, string> $base
	 * @return array<string, mixed>
	 */
	private static function title( string $text, string $level, array $base = [] ): array {
		return self::node( 'heading', [ 'text' => $text, 'level' => $level ], $base + [ 'margin-top' => '0', 'margin-bottom' => '0', 'line-height' => '1.15' ] + ( 'h1' === $level ? [ 'font-size' => 'clamp(2.25rem, 1.5rem + 3.5vw, 4rem)', 'max-width' => '18ch' ] : [] ) );
	}

	/** @return array<string, mixed> */
	private static function text( string $text ): array {
		return self::node( 'text', [ 'text' => "<p>$text</p>" ], [ 'max-width' => '65ch' ] );
	}

	/** @return array<string, mixed> */
	private static function button( string $text, string $url ): array {
		return self::node( 'button', [ 'text' => $text, 'link' => [ 'url' => $url ] ], [ 'background-color' => 'var(--gwb-color-link)', 'color' => 'var(--gwb-color-background)', 'border-radius' => '6px', 'font-weight' => '600' ] );
	}

	/** @return list<array<string, mixed>> */
	private static function content( string $key ): array {
		if ( 'home' === $key ) {
			$contact = get_permalink( self::made( 'contact' ) ) ?: home_url( '/' );
			$cards = [];
			foreach ( [ __( 'What you do', 'goo1-builder' ), __( 'How you work', 'goo1-builder' ), __( 'Why people choose you', 'goo1-builder' ) ] as $title ) {
				$cards[] = self::node( 'container', [], [ 'row-gap' => '12px', 'padding-top' => '24px', 'border-style' => 'solid', 'border-top-width' => '3px', 'border-right-width' => '0', 'border-bottom-width' => '0', 'border-left-width' => '0', 'border-color' => 'var(--gwb-color-link)' ], [], [
					self::title( $title, 'h3' ),
					self::text( __( 'Two or three sentences are enough. Click here and write.', 'goo1-builder' ) ),
				] );
			}
			return [
				self::stripe( [
					self::title( __( 'Say in one sentence what you offer', 'goo1-builder' ), 'h1' ),
					self::text( __( 'Then say who it is for and what they get out of it.', 'goo1-builder' ) ),
					self::button( __( 'Get in touch', 'goo1-builder' ), $contact ),
				] ),
				self::stripe( [ self::node( 'grid', [], [ 'grid-template-columns' => 'repeat(3, minmax(0, 1fr))', 'column-gap' => '40px', 'row-gap' => '40px' ], [ 'grid-template-columns' => 'minmax(0, 1fr)' ], $cards ) ], [ 'padding-top' => '0' ] ),
				self::stripe( [
					self::title( __( 'Tell visitors what to do next', 'goo1-builder' ), 'h2' ),
					self::button( __( 'Get in touch', 'goo1-builder' ), $contact ),
				], [ 'background-color' => '#8881' ] ),
			];
		}
		if ( 'contact' === $key ) {
			return [ self::stripe( [
				self::title( __( 'Contact', 'goo1-builder' ), 'h1' ),
				self::text( __( 'Say how quickly you answer and how else people can reach you.', 'goo1-builder' ) ),
				self::node( 'form', [ 'button' => __( 'Send', 'goo1-builder' ), 'fields' => [
					[ 'label' => __( 'Name', 'goo1-builder' ), 'type' => 'text', 'required' => '1', 'width' => 'half' ],
					[ 'label' => __( 'Email', 'goo1-builder' ), 'type' => 'email', 'required' => '1', 'width' => 'half' ],
					[ 'label' => __( 'Message', 'goo1-builder' ), 'type' => 'long-text', 'required' => '1', 'width' => 'full' ],
				] ], [], [], [], [ 'button/base' => [ 'background-color' => 'var(--gwb-color-link)', 'color' => 'var(--gwb-color-background)', 'font-weight' => '600' ] ] ),
			], [], '760px' ) ];
		}
		return [ self::stripe( 'about' === $key ? [
			self::title( __( 'About us', 'goo1-builder' ), 'h1' ),
			self::text( __( 'Tell how it started, who works here and what matters to you.', 'goo1-builder' ) ),
		] : [
			self::title( __( 'Imprint', 'goo1-builder' ), 'h1' ),
			self::text( __( 'Name, address, email and telephone number of whoever is responsible for this website. Ask a professional what the law requires in your case.', 'goo1-builder' ) ),
		], [], '760px' ) ];
	}
}
