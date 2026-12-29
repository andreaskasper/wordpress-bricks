<?php

namespace Goo1\Builder\Import;

use Goo1\Builder\Elements;

final class ElementorSource extends Source {

	private ?Kit $kit = null;

	public function key(): string {
		return 'elementor';
	}

	public function name(): string {
		return 'Elementor';
	}

	public function templates(): string {
		return 'elementor_library';
	}

	protected function option(): string {
		return 'gwb_import_design';
	}

	public function backup(): string {
		return '_gwb_elementor';
	}

	protected function marks(): array {
		return [ '_elementor_edit_mode' ];
	}

	public function query(): array {
		return [ 'key' => '_elementor_edit_mode', 'value' => 'builder' ];
	}

	public function data( int $id ): ?array {
		$data = get_post_meta( $id, '_elementor_data', true );
		$data = is_string( $data ) ? json_decode( $data, true ) : $data;
		return is_array( $data ) && $data && 'kit' !== $this->kind( $id ) ? $data : null;
	}

	public function kind( int $id ): string {
		return (string) get_post_meta( $id, '_elementor_template_type', true );
	}

	/** Elementor has its own templates for a page without header and footer and for one in full width. */
	public function template( int $id ): string {
		$template = (string) get_post_meta( $id, '_wp_page_template', true );
		if ( in_array( $template, [ '', 'default' ], true ) && 'page' === get_post_type( $id ) ) {
			$kit      = get_post_meta( (int) get_option( 'elementor_active_kit' ), '_elementor_page_settings', true );
			$template = is_array( $kit ) && is_string( $kit['default_page_template'] ?? null ) ? $kit['default_page_template'] : $template;
			$page     = get_post_meta( $id, '_elementor_page_settings', true );
			if ( in_array( $template, [ '', 'default' ], true ) && 'hello-elementor' === get_template() && is_array( $page ) && 'yes' === ( $page['hide_title'] ?? '' ) ) {
				return 'gwb-wide';
			}
		}
		return [ 'elementor_canvas' => 'gwb-blank', 'elementor_header_footer' => 'gwb-wide', 'elementor_theme' => 'default' ][ $template ] ?? $template;
	}

	private function kit(): Kit {
		if ( ! $this->kit ) {
			$settings  = get_post_meta( (int) get_option( 'elementor_active_kit' ), '_elementor_page_settings', true );
			$this->kit = new Kit( is_array( $settings ) ? $settings : [], 'yes' !== get_option( 'elementor_disable_color_schemes' ), 'yes' !== get_option( 'elementor_disable_typography_schemes' ) );
		}
		return $this->kit;
	}

	public function convert( int $id, array $data, array $site ): array {
		$settings = get_post_meta( $id, '_elementor_page_settings', true );
		return ( new Elementor( Elements::get(), $this->kit(), $site ) )->convert( $data, is_array( $settings ) ? $settings : [], 'popup' === $this->kind( $id ) ? 'popup' : 'page', "popup-$id" );
	}

	public function styles( string $json ): string {
		return (string) wp_json_encode( array_column( array_filter( $this->kit()->fonts, fn( $font ) => str_contains( $json, "\"{$font['class']}\"" ) ), 'styles' ) );
	}

	protected function add_to( array $design, bool $fresh ): array {
		return $this->kit()->design( $design, $fresh );
	}

	public function state( int $id ): array {
		return [ 'mode' => get_post_meta( $id, '_elementor_edit_mode', true ) ];
	}

	public function release( int $id ): void {
		delete_post_meta( $id, '_elementor_edit_mode' );
	}

	public function restore( int $id, array $state ): void {
		update_post_meta( $id, '_elementor_edit_mode', $state['mode'] ?? 'builder' );
	}
}
