<?php

namespace Goo1\Builder\Import;

use Goo1\Builder\Design;
use Goo1\Builder\Elements;

/** Works with the theme of Bricks Builder switched on or off, because everything needed is in the database. */
final class BricksSource extends Source {

	private const AREAS = [ 'header' => '_bricks_page_header_2', 'footer' => '_bricks_page_footer_2', 'content' => '_bricks_page_content_2' ];
	private const MODE  = '_bricks_editor_mode';

	private ?BricksKit $kit = null;

	public function key(): string {
		return 'bricks-builder';
	}

	public function name(): string {
		return 'Bricks Builder';
	}

	public function templates(): string {
		return 'bricks_template';
	}

	protected function option(): string {
		return 'gwb_import_design_bb';
	}

	public function backup(): string {
		return '_gwb_bricks_builder';
	}

	protected function marks(): array {
		return array_values( self::AREAS );
	}

	public function query(): array {
		return [ 'relation' => 'OR', ...array_map( fn( $key ) => [ 'key' => $key, 'compare' => 'EXISTS' ], array_values( self::AREAS ) ) ];
	}

	public function data( int $id ): ?array {
		if ( 'wordpress' === get_post_meta( $id, self::MODE, true ) && ! get_post_meta( $id, $this->backup(), true ) ) {
			return null;
		}
		$data = get_post_meta( $id, self::AREAS[ $this->kind( $id ) ] ?? self::AREAS['content'], true );
		return is_array( $data ) && $data ? $data : null;
	}

	public function kind( int $id ): string {
		return get_post_type( $id ) === $this->templates() ? (string) get_post_meta( $id, '_bricks_template_type', true ) : '';
	}

	public function template( int $id ): string {
		$settings = $this->settings( $id );
		return ! empty( $settings['headerDisabled'] ) && ! empty( $settings['footerDisabled'] ) ? 'gwb-blank' : (string) get_post_meta( $id, '_wp_page_template', true );
	}

	/** @return array<mixed> */
	private function settings( int $id ): array {
		$out = [];
		foreach ( [ '_bricks_page_settings', '_bricks_template_settings' ] as $key ) {
			$value = get_post_meta( $id, $key, true );
			$out  += is_array( $value ) ? $value : [];
		}
		return $out;
	}

	private function kit(): BricksKit {
		if ( ! $this->kit ) {
			$fonts = [];
			foreach ( get_posts( [ 'post_type' => 'bricks_fonts', 'post_status' => 'any', 'numberposts' => 200 ] ) as $font ) {
				$fonts[ (string) $font->ID ] = $font->post_title;
			}
			$this->kit = new BricksKit( Elements::get(), [
				'palette'     => get_option( 'bricks_color_palette' ),
				'variables'   => get_option( 'bricks_global_variables' ),
				'classes'     => get_option( 'bricks_global_classes' ),
				'themes'      => get_option( 'bricks_theme_styles' ),
				'breakpoints' => get_option( 'bricks_breakpoints' ),
				'components'  => get_option( 'bricks_components' ),
			], $fonts, array_values( array_diff( array_column( Design::get()['classes'], 'name' ), $this->before() ) ) );
		}
		return $this->kit;
	}

	/** @return list<string> Classes an earlier import added. */
	private function before(): array {
		$names = get_option( $this->option() );
		return is_array( $names ) ? array_values( $names ) : [];
	}

	protected function remember(): mixed {
		return $this->kit()->class_names();
	}

	public function convert( int $id, array $data, array $site ): array {
		return ( new BricksBuilder( Elements::get(), $this->kit(), $site ) )->convert( $data, $this->settings( $id ), $this->kind( $id ), "popup-$id" );
	}

	public function styles( string $json ): string {
		return $this->kit()->styles_of( array_values( array_filter( $this->kit()->class_names(), fn( $name ) => str_contains( $json, "\"$name\"" ) ) ) );
	}

	protected function add_to( array $design, bool $fresh ): array {
		return $this->kit()->design( $design, $fresh, $this->before() );
	}

	public function state( int $id ): array {
		return [ 'mode' => get_post_meta( $id, self::MODE, true ) ];
	}

	/** Its data stays where it is, but the theme shows the content of WordPress. */
	public function release( int $id ): void {
		update_post_meta( $id, self::MODE, 'wordpress' );
	}

	public function restore( int $id, array $state ): void {
		$mode = $state['mode'] ?? '';
		$mode ? update_post_meta( $id, self::MODE, $mode ) : delete_post_meta( $id, self::MODE );
	}
}
