<?php

namespace Goo1\Builder;

/** The entry in the bar at the top of the website: this page, its header and footer, and what belongs to the whole website. */
final class Bar {

	private const REBUILD = 'gwb_rebuild';

	public function register(): void {
		add_action( 'admin_bar_menu', [ $this, 'links' ], 81 );
		add_action( 'admin_post_' . self::REBUILD, [ $this, 'rebuild' ] );
	}

	public function links( \WP_Admin_Bar $bar ): void {
		if ( current_user_can( 'edit_pages' ) && Access::full() ) {
			$bar->add_node( [ 'id' => 'gwb-new', 'parent' => 'new-content', 'title' => esc_html__( 'Page with Bricks', 'goo1-builder' ), 'href' => Editor::new_url() ] );
		}
		if ( is_admin() ) {
			return;
		}
		$page = is_singular() ? get_queried_object_id() : 0;
		$page = $page && Pages::editable( $page ) ? $page : 0;
		$used = $this->sections( $page );
		$site = $this->website( $page ?: ( array_key_first( $used ) ?? 0 ) );
		if ( ! $page && ! $used && ! $site ) {
			return;
		}
		$done  = get_transient( self::REBUILD . get_current_user_id() );
		$title = $page ? __( 'Edit with Bricks', 'goo1-builder' ) : 'Bricks';
		if ( false !== $done ) {
			delete_transient( self::REBUILD . get_current_user_id() );
			/* translators: %s: number of pages */
			$title = '✓ ' . sprintf( _n( 'Files of %s page renewed', 'Files of %s pages renewed', (int) $done, 'goo1-builder' ), number_format_i18n( (int) $done ) );
		}
		$icon = str_replace( [ '<svg ', '#a7aaad' ], [ '<svg style="width:18px;height:18px;vertical-align:-4px;margin-inline-end:6px" aria-hidden="true" ', 'currentColor' ], Start::ICON );
		$bar->add_node( [ 'id' => 'gwb-edit', 'title' => $icon . esc_html( $title ) ] + ( $page ? [ 'href' => Editor::url( $page ) ] : [] ) );
		foreach ( [ 'gwb-used' => $used, 'gwb-site' => $site ] as $group => $list ) {
			$bar->add_group( [ 'id' => $group, 'parent' => 'gwb-edit', 'meta' => [ 'class' => 'gwb-site' === $group ? 'ab-sub-secondary' : '' ] ] );
			foreach ( $list as $key => [ $name, $kind, $url ] ) {
				$bar->add_node( [
					'id'     => "$group-$key",
					'parent' => $group,
					'title'  => sprintf( '<span style="display:flex;justify-content:space-between;gap:24px">%s<span style="opacity:.65">%s</span></span>', esc_html( $name ), esc_html( $kind ) ),
					'href'   => $url,
				] );
			}
		}
	}

	/** @return array<int, array{string, string, string}> Name, kind and address of the sections on this page. */
	private function sections( int $page ): array {
		$out    = [];
		$places = Site::places();
		$ids    = array_flip( Site::used() ) + array_fill_keys( Pages::parts( $page ? get_post( $page ) : null ), '' );
		foreach ( $ids as $id => $place ) {
			$post = get_post( $id );
			if ( $post && $id !== $page && Pages::editable( $id ) ) {
				$out[ $id ] = [ $post->post_title, $places[ $place ] ?? __( 'Section', 'goo1-builder' ), Editor::url( $id ) ];
			}
		}
		return $out;
	}

	/**
	 * @param int $open Something to open the editor with, for the design of the website.
	 * @return array<string, array{string, string, string}>
	 */
	private function website( int $open ): array {
		$out  = [];
		$kind = __( 'Website', 'goo1-builder' );
		if ( $open && Access::full() ) {
			$out['design'] = [ __( 'Design of the website', 'goo1-builder' ), $kind, Editor::url( $open ) . '&panel=site' ];
		}
		if ( current_user_can( 'manage_options' ) ) {
			$out['places'] = [ __( 'Header, footer and templates', 'goo1-builder' ), $kind, admin_url( 'options-general.php?page=goo1-builder#gwb-places' ) ];
			$out['files']  = [ __( 'Renew files', 'goo1-builder' ), $kind, wp_nonce_url( admin_url( 'admin-post.php?action=' . self::REBUILD ), self::REBUILD ) ];
		}
		return $out;
	}

	public function rebuild(): void {
		check_admin_referer( self::REBUILD );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'goo1-builder' ), 403 );
		}
		wp_raise_memory_limit( 'admin' );
		set_time_limit( 0 );
		set_transient( self::REBUILD . get_current_user_id(), ( new Pages() )->rebuild(), MINUTE_IN_SECONDS );
		wp_safe_redirect( wp_get_referer() ?: home_url( '/' ) );
		exit;
	}
}
