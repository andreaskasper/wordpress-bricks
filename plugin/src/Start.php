<?php

namespace Goo1\Builder;

/** The way into the builder: its own entry in the menu, a page to start from and a hint after activation. */
final class Start {

	public const MENU     = 'gwb';
	private const WELCOME = 'gwb_welcome';

	/** The three bricks of the logo in one color. WordPress paints them like its own icons. */
	private const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-60 -60 960 960"><path fill="#a7aaad" d="M60 20H602a200.500 200.500 0 0 1 0 401H60a38 38 0 0 1-38-38V58a38 38 0 0 1 38-38zM60 447H396a38 38 0 0 1 38 38V782a38 38 0 0 1-38 38H60a38 38 0 0 1-38-38V485a38 38 0 0 1 38-38zM496 447H629.500a186.500 186.500 0 0 1 0 373H496a38 38 0 0 1-38-38V485a38 38 0 0 1 38-38z"/></svg>';

	public function register(): void {
		register_activation_hook( PLUGIN_FILE, [ self::class, 'activated' ] );
		add_action( 'admin_menu', [ $this, 'menu' ], 9 );
		add_action( 'admin_notices', [ $this, 'welcome' ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'button' ] );
	}

	public static function activated(): void {
		if ( ! self::pages( true ) ) {
			update_option( self::WELCOME, '1' );
		}
	}

	public function menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( self::ICON ); // phpcs:ignore -- the format WordPress expects
		$page = add_menu_page( 'Bricks', 'Bricks', 'edit_pages', self::MENU, [ $this, 'page' ], $icon, 21 );
		add_submenu_page( self::MENU, 'Bricks', __( 'Start', 'goo1-builder' ), 'edit_pages', self::MENU, [ $this, 'page' ] );
		if ( Access::full() ) {
			add_submenu_page( self::MENU, '', __( 'New page', 'goo1-builder' ), 'edit_pages', 'admin.php?action=gwb_new&_wpnonce=' . wp_create_nonce( 'gwb_new' ) );
		}
		add_submenu_page( self::MENU, '', __( 'Settings', 'goo1-builder' ), 'manage_options', 'options-general.php?page=goo1-builder', '', 20 );
		add_action( "load-$page", static function (): void {
			delete_option( self::WELCOME );
		} );
	}

	/** Shown to those who can start until they have opened the start page once. */
	public function welcome(): void {
		$screen = get_current_screen();
		if ( ! get_option( self::WELCOME ) || ! current_user_can( 'edit_pages' ) || ! Access::full() || ( $screen && 'toplevel_page_' . self::MENU === $screen->id ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><strong>%s</strong> %s</p><p><a class="button button-primary" href="%s">%s</a> <a class="button" href="%s">%s</a></p></div>',
			esc_html__( 'Bricks is ready.', 'goo1-builder' ),
			esc_html__( 'Your website stays as it is until you build a page with it.', 'goo1-builder' ),
			esc_url( Setup::allowed() ? Setup::url() : Editor::new_url() ),
			Setup::allowed() ? esc_html__( 'Set up the website', 'goo1-builder' ) : esc_html__( 'Create the first page', 'goo1-builder' ),
			esc_url( admin_url( 'admin.php?page=' . self::MENU ) ),
			esc_html__( 'Show the start page', 'goo1-builder' )
		);
	}

	/** A button at the top of the editor of WordPress. */
	public function button(): void {
		$post = get_post();
		if ( ! $post || ! Pages::editable( $post->ID ) ) {
			return;
		}
		$file = 'assets/core-editor.js';
		wp_enqueue_script( 'gwb-core-editor', plugins_url( $file, PLUGIN_FILE ), [ 'wp-data', 'wp-editor' ], (string) filemtime( dirname( PLUGIN_FILE ) . "/$file" ), true );
		wp_add_inline_script( 'gwb-core-editor', 'window.gwbCore=' . wp_json_encode( [
			'url'   => Editor::url( $post->ID ),
			'label' => __( 'Edit with Bricks', 'goo1-builder' ),
			'title' => __( 'New page', 'goo1-builder' ),
		], JSON_HEX_TAG ), 'before' );
	}

	/** @return list<\WP_Post> The pages changed last. */
	private static function pages( bool $built ): array {
		$found = get_posts( [ 'post_type' => 'page', 'post_status' => [ 'publish', 'draft', 'private', 'pending', 'future' ], 'numberposts' => 10, 'orderby' => 'modified', 's' => $built ? 'wp:gwb/page' : '', 'search_columns' => [ 'post_content' ] ] );
		return array_values( array_filter( $found, fn( $post ) => $post instanceof \WP_Post && ( ! $built || Pages::built( $post ) ) ) );
	}

	public function page(): void {
		$pages = array_filter( self::pages( false ), fn( $post ) => current_user_can( 'edit_post', $post->ID ) );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">Bricks</h1>
			<?php if ( Access::full() ) : ?>
				<a class="page-title-action" href="<?php echo esc_url( Editor::new_url() ); ?>"><?php esc_html_e( 'New page', 'goo1-builder' ); ?></a>
			<?php endif; ?>
			<hr class="wp-header-end">
			<p style="max-width:60em"><?php esc_html_e( 'Create a new page or open an existing one. In the editor you drag elements onto the page, type texts right where they stand and choose colors, fonts and spacing on the left.', 'goo1-builder' ); ?></p>
			<h2><?php esc_html_e( 'Pages changed last', 'goo1-builder' ); ?></h2>
			<table class="wp-list-table widefat striped" style="max-width:60em">
				<thead><tr><th scope="col"><?php esc_html_e( 'Title', 'goo1-builder' ); ?></th><th scope="col"><?php esc_html_e( 'Made with', 'goo1-builder' ); ?></th><th scope="col"><?php esc_html_e( 'Edit', 'goo1-builder' ); ?></th></tr></thead>
				<tbody>
				<?php $importers = Import\Importer::all(); ?>
				<?php foreach ( $pages as $post ) : ?>
					<?php $other = Pages::built( $post ) ? null : $importers[ Pages::other( $post->ID ) ] ?? null; ?>
					<tr>
						<td><strong><?php echo esc_html( get_the_title( $post ) ?: __( '(no title)', 'goo1-builder' ) ); ?></strong><?php echo 'publish' === $post->post_status ? '' : ' (' . esc_html( get_post_status_object( $post->post_status )->label ?? '' ) . ')'; ?></td>
						<td><?php echo Pages::built( $post ) ? 'Bricks' : ( $other ? $other->name() : 'WordPress' ); ?></td>
						<td>
							<?php if ( Pages::editable( $post->ID ) ) : ?>
								<a class="button" href="<?php echo esc_url( Editor::url( $post->ID ) ); ?>"><?php esc_html_e( 'Edit with Bricks', 'goo1-builder' ); ?></a>
							<?php elseif ( $other && current_user_can( 'manage_options' ) ) : ?>
								<a class="button" href="<?php echo esc_url( $other->url() ); ?>"><?php echo esc_html( $other->title() ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<?php if ( ! $pages ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'There are no pages yet.', 'goo1-builder' ); ?></td></tr>
				<?php endif; ?>
				</tbody>
			</table>
			<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'All pages', 'goo1-builder' ); ?></a></p>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<h2><?php esc_html_e( 'More', 'goo1-builder' ); ?></h2>
				<p style="max-width:60em"><a href="<?php echo esc_url( 'https://github.com/andreaskasper/wordpress-bricks/blob/main/docs/' . ( str_starts_with( get_user_locale(), 'de' ) ? 'ANLEITUNG.md' : 'GUIDE.md' ) ); ?>"><?php esc_html_e( 'Read the guide', 'goo1-builder' ); ?></a></p>
				<?php if ( Setup::allowed() ) : ?>
					<p style="max-width:60em"><?php esc_html_e( 'Colors, header, footer and first pages for a new website in one step:', 'goo1-builder' ); ?> <a href="<?php echo esc_url( Setup::url() ); ?>"><?php esc_html_e( 'Set up the website', 'goo1-builder' ); ?></a></p>
				<?php endif; ?>
				<p style="max-width:60em"><?php esc_html_e( 'Header, footer and templates for posts, and who gets the whole editor, are under Settings.', 'goo1-builder' ); ?> <a href="<?php echo esc_url( admin_url( 'options-general.php?page=goo1-builder' ) ); ?>"><?php esc_html_e( 'Settings', 'goo1-builder' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
