<?php

namespace Goo1\Builder\Tests;

use Goo1\Builder\Cleaner;
use Goo1\Builder\Compiler;
use Goo1\Builder\Elements;
use Goo1\Builder\Import\Elementor;
use Goo1\Builder\Import\Kit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImportTest extends TestCase {

	private const KIT = [
		'system_colors'     => [ [ '_id' => 'primary', 'title' => 'Primary', 'color' => '#112233' ], [ '_id' => 'accent', 'title' => 'Accent', 'color' => '#ff8800' ] ],
		'custom_colors'     => [ [ '_id' => 'a1b2c3d', 'title' => 'Sand', 'color' => '#EEDDCC80' ] ],
		'custom_typography' => [ [ '_id' => 'big', 'title' => 'Big', 'typography_typography' => 'custom', 'typography_font_family' => 'Example Sans', 'typography_font_size' => [ 'unit' => 'px', 'size' => 60 ], 'typography_font_size_mobile' => [ 'unit' => 'px', 'size' => 32 ] ] ],
	];

	/**
	 * @param array<mixed> $data
	 * @param array<string, mixed> $kit
	 * @return array{root: array<mixed>, clean: array<mixed>, codes: list<string>, css: string, html: string}
	 */
	private static function convert( array $data, array $kit = [], string $type = 'page', bool $shop = false ): array {
		$elements = new Elements( __DIR__ . '/../../plugin/elements' );
		if ( $shop ) {
			$elements->add_shop();
		}
		$made     = ( new Elementor( $elements, new Kit( $kit ), [
			'image' => fn( $id, $url, $size ) => [ 'url' => $url ],
			'icon'  => fn( $library, $value ) => 'fas fa-star' === $value ? 'M0 0h16v16H0z' : '',
			'similar' => fn( $value ) => '',
			'svg'   => fn( $id, $url ) => '',
			'part'  => fn( $id ) => 7 === $id ? 70 : 0,
			'menu'  => fn( $menu ) => $menu,
			'link'  => fn( $options ) => 'popup' === $options['name'] ? '#popup-7' : '',
		] ) )->convert( $data, [], $type, 'popup-7' );
		$clean    = ( new Cleaner( $elements, fn( $kind, $html ) => $html ) )->clean( $made['root'] );
		$compiler = new Compiler( $elements );
		return [ 'root' => $made['root'], 'clean' => $clean, 'codes' => array_column( $made['notes'], 'code' ), 'css' => $compiler->css( $clean ), 'html' => $compiler->html( $clean ) ];
	}

	/** @param array<string, mixed> $settings */
	private static function widget( string $type, array $settings = [] ): array {
		return [ 'id' => substr( md5( $type ), 0, 7 ), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => [] ];
	}

	/** @param array<string, mixed> $settings */
	private static function container( array $settings, array ...$children ): array {
		return [ 'id' => 'aaaaaaa', 'elType' => 'container', 'settings' => $settings, 'elements' => $children ];
	}

	/** @param array<mixed> $tree */
	private static function types( array $tree ): array {
		$types = [];
		array_walk_recursive( $tree, function ( $value, $key ) use ( &$types ): void {
			if ( 'type' === $key ) {
				$types[] = $value;
			}
		} );
		return $types;
	}

	public function test_colors_and_fonts_of_the_kit(): void {
		$design = ( new Kit( self::KIT ) )->design( [ 'colors' => [], 'fonts' => [], 'classes' => [], 'css' => '' ], true );
		$json   = (string) json_encode( $design );
		$this->assertStringContainsString( 'e-primary', $json );
		$this->assertStringContainsString( 'e-a1b2c3d', $json );
		$this->assertStringContainsString( 'e-big', $json );
		$made = self::convert( [ self::container( [], self::widget( 'heading', [ 'title' => 'Hi', '__globals__' => [ 'title_color' => 'globals/colors?id=accent', 'typography_typography' => 'globals/typography?id=big' ] ] ) ) ], self::KIT );
		$this->assertStringContainsString( 'color:var(--gwb-color-e-accent)', $made['css'] );
		$this->assertStringContainsString( 'e-big', $made['html'] );
	}

	public function test_taking_over_twice_changes_nothing(): void {
		$kit = new Kit( self::KIT );
		$own = [ 'colors' => [ 'mine' => [ 'name' => 'Mine', 'value' => '#abcdef' ] ], 'classes' => [] ];
		$one = $kit->design( $own, false );
		$this->assertEquals( $one, $kit->design( $one, false ) );
		$this->assertStringContainsString( '#abcdef', (string) json_encode( $one ) );
	}

	public function test_sections_and_columns(): void {
		$column = fn( int $size, array ...$widgets ) => [ 'id' => 'ccccccc', 'elType' => 'column', 'settings' => [ '_column_size' => $size ], 'elements' => $widgets ];
		$made   = self::convert( [ [ 'id' => 'sssssss', 'elType' => 'section', 'settings' => [ 'background_background' => 'classic', 'background_color' => '#101010' ], 'elements' => [ $column( 33, self::widget( 'heading', [ 'title' => 'Left' ] ) ), $column( 66, self::widget( 'text-editor', [ 'editor' => '<p>Right</p>' ] ) ) ] ] ] );
		$this->assertSame( [], $made['codes'] );
		$this->assertStringContainsString( 'width:33%', $made['css'] );
		$this->assertStringContainsString( 'background-color:#101010', $made['css'] );
		$this->assertMatchesRegularExpression( '/@media[^{]*767px.*width:100%/s', $made['css'] );
		$this->assertStringContainsString( 'Left', $made['html'] );
		$this->assertStringContainsString( '<p>Right</p>', $made['html'] );
	}

	public function test_a_time_zone_alone_is_no_condition(): void {
		$codes = fn( array $set ) => self::convert( [ self::widget( 'heading', [ 'title' => 'A' ] + $set ) ] )['codes'];
		$this->assertSame( [], $codes( [ 'x_RestrictContent_timezone' => 'UTC', 'x_RestrictContent_products' => [], 'x_RestrictContent_enabled' => '' ] ) );
		$this->assertSame( [ 'condition' ], $codes( [ 'x_RestrictContent_timezone' => 'UTC', 'x_RestrictContent_enabled' => 'yes' ] ) );
	}

	public function test_entrances(): void {
		$made = self::convert( [ self::container( [ 'animation' => 'zoomIn', 'animation_mobile' => 'none' ], self::widget( 'heading', [ 'title' => 'A', '_animation' => 'fadeInUp', 'animation_duration' => 'slow', '_animation_delay' => 300 ] ) ) ] );
		$this->assertSame( [], $made['codes'] );
		$this->assertStringContainsString( 'animation-name:gwb-from-below;animation-timing-function:ease-out;animation-fill-mode:backwards;animation-duration:2s;animation-delay:300ms', $made['css'] );
		$this->assertStringContainsString( 'animation-name:gwb-zoom-in;', $made['css'] );
		$this->assertStringContainsString( '@keyframes gwb-zoom-in{', $made['css'] );
		$this->assertStringContainsString( 'animation-name:none', $made['css'] );
		$this->assertContains( 'animation', self::convert( [ self::widget( 'heading', [ 'title' => 'A', '_animation' => 'bounce' ] ) ] )['codes'] );
	}

	public function test_background_slideshow(): void {
		$made = self::convert( [ self::container( [
			'background_background' => 'slideshow', 'background_slideshow_gallery' => [ [ 'id' => 1, 'url' => 'https://example.com/1.jpg' ], [ 'id' => 2, 'url' => 'https://example.com/2.jpg' ] ],
			'background_slideshow_slide_duration' => 7000, 'background_slideshow_ken_burns' => 'yes', 'background_overlay_background' => 'classic', 'background_overlay_color' => '#112233',
		], self::widget( 'heading', [ 'title' => 'A' ] ) ) ] );
		$this->assertSame( [], $made['codes'] );
		$this->assertSame( [ 'container', 'slideshow', 'container', 'heading' ], self::types( $made['clean'] ) );
		$this->assertMatchesRegularExpression( '~data-seconds="7" data-zoom.*1\.jpg.*loading="lazy"[^>]*2\.jpg~s', $made['html'] );
		$this->assertMatchesRegularExpression( '/gp-overlay\{[^}]*background-image/', $made['css'] );
	}

	/** Everything that comes out must be allowed, or the page would lose it without a word. */
	public function test_nothing_is_lost_while_saving(): void {
		$size = fn( int $size, string $unit = 'px' ) => [ 'unit' => $unit, 'size' => $size ];
		$box  = fn( string $all, string $unit = 'px' ) => [ 'unit' => $unit, 'top' => $all, 'right' => $all, 'bottom' => $all, 'left' => $all ];
		$made = self::convert( [ self::container(
			[ 'content_width' => 'full', 'flex_direction' => 'row', 'flex_gap' => $size( 24 ), 'padding' => [ 'unit' => 'custom', 'top' => '10px', 'right' => 'max(24px, calc(50% - 570px))', 'bottom' => '10px', 'left' => 'max(24px, calc(50% - 570px))' ], 'border_radius' => [ 'unit' => 'px', 'top' => '8', 'right' => '0', 'bottom' => '8', 'left' => '0' ], 'min_height' => $size( 60, 'vh' ), 'background_background' => 'gradient', 'background_color' => '#000000', 'background_color_b' => '#ffffff' ],
			self::widget( 'button', [ 'text' => 'Go', 'link' => [ 'url' => 'https://example.com', 'is_external' => 'on' ], 'text_padding' => $box( '12' ), 'align' => 'center', 'hover_color' => '#ffffff', 'button_box_shadow_box_shadow_type' => 'yes', 'button_box_shadow_box_shadow' => [ 'horizontal' => 0, 'vertical' => 2, 'blur' => 10, 'spread' => 0, 'color' => 'rgba(0,0,0,0.5)' ] ] ),
			self::widget( 'icon-list', [ 'icon_list' => [ [ 'text' => 'One', 'selected_icon' => [ 'value' => 'fas fa-star', 'library' => 'fa-solid' ] ], [ 'text' => 'Two', 'link' => [ 'url' => '/two' ] ] ], 'icon_size' => $size( 18 ) ] ),
			self::widget( 'image', [ 'image' => [ 'id' => 3, 'url' => 'https://example.com/a.jpg' ], 'width' => $size( 50, '%' ), 'image_border_radius' => $box( '50', '%' ) ] ),
			self::widget( 'divider', [ 'color' => '#cccccc', 'gap' => $size( 10 ) ] ),
			self::widget( 'spacer', [ 'space' => $size( 40 ) ] ),
			self::widget( 'accordion', [ 'tabs' => [ [ 'tab_title' => 'Q', 'tab_content' => '<p>A</p>' ] ] ] ),
			self::widget( 'form', [ 'form_fields' => [ [ 'custom_id' => 'mail', 'field_type' => 'email', 'field_label' => 'Mail', 'required' => 'true' ] ], 'email_to' => 'a@example.org' ] ),
			self::widget( 'social-icons', [ 'social_icon_list' => [ [ 'social_icon' => [ 'value' => 'fas fa-star', 'library' => 'fa-solid' ], 'link' => [ 'url' => 'https://example.com' ] ] ] ] ),
		) ] );
		$count = fn( array $tree ) => count( self::types( $tree ) );
		$this->assertSame( $count( $made['root'] ), $count( $made['clean'] ) );
		$styles = function ( array $tree ) use ( &$styles ): array {
			$all = [];
			foreach ( $tree as $node ) {
				$set = $node['styles'] ?? [];
				ksort( $set );
				$all[] = array_map( function ( $values ) {
					ksort( $values );
					return $values;
				}, array_filter( $set ) );
				$all   = [ ...$all, ...$styles( $node['children'] ?? [] ) ];
			}
			return $all;
		};
		$this->assertEquals( $styles( $made['root'] ), $styles( $made['clean'] ) );
		$this->assertStringContainsString( 'max(24px, calc(50% - 570px))', $made['css'] );
		$this->assertStringContainsString( 'border-radius:8px 0 8px 0', str_replace( '0px', '0', $made['css'] ) );
	}

	public static function remarks(): array {
		return [
			'unknown widget'  => [ [ 'acme-thing' ], 'widget' ],
			'unknown icon'    => [ [ 'icon', [ 'selected_icon' => [ 'value' => 'fad fa-x', 'library' => 'duotone' ] ] ], 'icon' ],
			'animation'       => [ [ 'heading', [ 'title' => 'A', 'hover_animation' => 'grow' ] ], 'animation' ],
			'own CSS'         => [ [ 'heading', [ 'title' => 'A', 'custom_css' => 'selector{color:red}' ] ], 'css' ],
			'missing section' => [ [ 'template', [ 'template_id' => '9' ] ], 'template' ],
			'tabs'            => [ [ 'tabs', [ 'tabs' => [ [ 'tab_title' => 'A', 'tab_content' => 'B' ] ] ] ], 'tabs' ],
		];
	}

	#[DataProvider( 'remarks' )]
	public function test_what_cannot_be_taken_over_is_reported( array $widget, string $code ): void {
		$this->assertContains( $code, self::convert( [ self::container( [], self::widget( ...$widget ) ) ] )['codes'] );
	}

	public function test_widgets_of_a_shop(): void {
		$data = [ self::container( [],
			self::widget( 'woocommerce-product-price', [ 'price_color' => '#123456' ] ), self::widget( 'woocommerce-product-add-to-cart' ), self::widget( 'woocommerce-checkout-page' ),
			self::widget( 'woocommerce-products', [ 'columns' => 3, 'rows' => 2, 'query_post_type' => 'sale' ] ), self::widget( 'wc-archive-products' ), self::widget( 'woocommerce-product-unknown' )
		) ];
		$made = self::convert( $data, [], 'page', true );
		$json = (string) json_encode( $made['clean'] );
		foreach ( [ '"type":"price"', '"type":"addtocart"', '"page":"checkout"', '"source":"sale","count":"6"', '"source":"current"', '"type":"sorting"' ] as $part ) {
			$this->assertStringContainsString( $part, $json );
		}
		$this->assertStringContainsString( 'color:#123456', $made['css'] );
		$this->assertStringContainsString( 'repeat(3, minmax(0, 1fr))', $made['css'] );
		$this->assertCount( 1, array_keys( $made['codes'], 'widget', true ) );
		$this->assertCount( 6, array_keys( self::convert( $data )['codes'], 'widget', true ) );
	}

	public function test_popups_and_sections(): void {
		$popup = self::convert( [ self::container( [], self::widget( 'heading', [ 'title' => 'Offer' ] ) ) ], [], 'popup' );
		$this->assertSame( [ 'popup', 'popup-7' ], [ $popup['clean'][0]['type'], $popup['clean'][0]['anchor'] ] );
		$made = self::convert( [ self::container( [], self::widget( 'template', [ 'template_id' => '7' ] ) ) ] );
		$this->assertStringContainsString( '"ref":"70"', (string) json_encode( $made['clean'] ) );
	}

	public function test_broken_data_does_no_harm(): void {
		$made = self::convert( [ null, 'x', [ 'elType' => 'widget' ], [ 'elType' => 'container', 'settings' => 'x', 'elements' => 'y' ], self::container( [ 'padding' => 'x', 'flex_gap' => [ 'size' => [] ], '__globals__' => 'x' ], self::widget( 'heading', [ 'title' => [ 'x' ], 'typography_font_size' => 5, 'link' => 'x' ] ), self::widget( 'icon-list', [ 'icon_list' => 'x' ] ) ) ], [ 'system_colors' => 'x', 'custom_typography' => [ 'x', [ '_id' => [] ] ] ] );
		$this->assertIsArray( $made['clean'] );
	}
}
