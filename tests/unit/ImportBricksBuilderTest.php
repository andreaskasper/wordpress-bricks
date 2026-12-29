<?php

namespace Goo1\Builder\Tests;

use Goo1\Builder\Cleaner;
use Goo1\Builder\Compiler;
use Goo1\Builder\Elements;
use Goo1\Builder\Import\BricksBuilder;
use Goo1\Builder\Import\BricksKit;
use Goo1\Builder\Import\Icons;
use PHPUnit\Framework\TestCase;

final class ImportBricksBuilderTest extends TestCase {

	private const KIT = [
		'palette'    => [ [ 'id' => 'p1', 'name' => 'Main', 'colors' => [ [ 'id' => 'abc123', 'name' => 'Sand', 'hex' => '#eeddcc' ], [ 'id' => 'def456', 'raw' => 'var(--brand)', 'light' => 'hsl(120, 100%, 25%)' ] ] ] ],
		'variables'  => [ [ 'id' => 'v1', 'name' => 'space-m', 'value' => '2rem' ], [ 'id' => 'v2', 'name' => 'space-l', 'value' => 'calc(var(--space-m) * 2)' ], [ 'id' => 'v3', 'name' => 'ink', 'value' => '#101010' ] ],
		'classes'    => [
			[ 'id' => 'cls001', 'name' => 'card__title--big', 'settings' => [ '_typography' => [ 'font-size' => '3.2rem', 'color' => [ 'id' => 'abc123', 'hex' => '#eeddcc' ] ], '_typography:mobile_portrait' => [ 'font-size' => '20' ], '_cssTransition' => 'all 0.2s', '_cssCustom' => '%root% span { color: red; }' ] ],
			[ 'id' => 'cls002', 'name' => 'mine', 'settings' => [ '_padding' => [ 'top' => '10' ] ] ],
		],
		'themes'     => [ 'main' => [ 'label' => 'Main', 'settings' => [ 'conditions' => [ 'conditions' => [ [ 'id' => 'x', 'main' => 'any' ] ] ], 'colors' => [ 'colorPrimary' => [ 'hex' => '#ff5500' ] ], 'typography' => [ 'typographyBody' => [ 'font-family' => 'Inter', 'font-size' => '18px' ], 'typographyHeadingH1' => [ 'font-size' => '6rem' ] ], 'container' => [ 'width' => '1280' ] ] ] ],
		'components' => [ [ 'id' => 'comp01', 'elements' => [ [ 'id' => 'comp01', 'name' => 'div', 'parent' => 0, 'children' => [ 'inner1' ], 'settings' => [] ], [ 'id' => 'inner1', 'name' => 'heading', 'parent' => 'comp01', 'children' => [], 'settings' => [ 'text' => 'Start' ] ] ], 'properties' => [ [ 'id' => 'prop1', 'type' => 'text', 'default' => 'Default', 'connections' => [ 'inner1' => [ 'text' ] ] ] ] ] ],
	];

	private static function elements(): Elements {
		return new Elements( __DIR__ . '/../../plugin/elements' );
	}

	/**
	 * @param array<mixed> $data
	 * @param array<string, mixed> $settings
	 * @return array{root: array<mixed>, clean: array<mixed>, codes: list<string>, css: string, html: string}
	 */
	private static function convert( array $data, string $type = '', bool $shop = false, array $settings = [] ): array {
		$elements = self::elements();
		if ( $shop ) {
			$elements->add_shop();
		}
		$icons = new Icons( '/nowhere', __DIR__ . '/../../plugin/build/icons.json' );
		$made  = ( new BricksBuilder( $elements, new BricksKit( $elements, self::KIT, [], [ 'mine' ] ), [
			'image'   => fn( $id, $url, $size ) => [ 'url' => $url ],
			'icon'    => fn( $library, $value ) => '',
			'similar' => $icons->similar( ... ),
			'svg'     => fn( $id, $url ) => 5 === $id ? 'M0 0h16v16H0z' : '',
			'part'    => fn( $id ) => 7 === $id ? 70 : 0,
			'menu'    => fn( $menu ) => $menu,
			'link'    => fn( $options ) => 'popup' === $options['name'] ? "#popup-{$options['popup']}" : "https://example.org/?p={$options['post_id']}",
		] ) )->convert( $data, $settings, $type, 'popup-7' );
		$clean    = ( new Cleaner( $elements, fn( $kind, $html ) => $html ) )->clean( $made['root'] );
		$compiler = new Compiler( $elements );
		return [ 'root' => $made['root'], 'clean' => $clean, 'codes' => array_column( $made['notes'], 'code' ), 'css' => $compiler->css( $clean ), 'html' => $compiler->html( $clean ) ];
	}

	/**
	 * @param array<string, mixed> $settings
	 * @param list<string> $children
	 */
	private static function el( string $id, string $name, array $settings = [], string|int $parent = 0, array $children = [] ): array {
		return compact( 'id', 'name', 'parent', 'children', 'settings' );
	}

	/** @param array<mixed> $tree */
	private static function types( array $tree ): array {
		$types = [];
		foreach ( $tree as $node ) {
			array_push( $types, $node['type'], ...self::types( $node['children'] ?? [] ) );
		}
		return $types;
	}

	public function test_the_design(): void {
		$kit    = new BricksKit( self::elements(), self::KIT, [], [ 'mine' ] );
		$design = $kit->design( [ 'colors' => [ [ 'id' => 'text', 'name' => 'Text', 'value' => '#000000' ], [ 'id' => 'link', 'name' => 'Link', 'value' => '#000000' ] ], 'fonts' => [ [ 'id' => 'body', 'name' => 'Text', 'value' => 'serif' ] ], 'sizes' => [], 'classes' => [ [ 'name' => 'mine', 'styles' => [] ] ], 'css' => "a{b:c}\n" ], true );
		$this->assertSame( [ 'text' => '#363636', 'link' => '#ff5500', 'b-ink' => '#101010', 'b-abc123' => '#eeddcc', 'b-brand' => '#008000' ], array_column( $design['colors'], 'value', 'id' ) );
		$this->assertSame( '"Inter", sans-serif', $design['fonts'][0]['value'] );
		$this->assertSame( [ 'b-space-m' => '1.25rem' ], array_column( $design['sizes'], 'value', 'id' ) );
		$classes = array_column( $design['classes'], 'styles', 'name' );
		$this->assertSame( [], $classes['mine'], 'a class of the same name stays' );
		$this->assertSame( '10px', $classes['b-mine']['base']['padding-top'] );
		$this->assertSame( '2rem', $classes['card__title--big']['base']['font-size'] );
		$this->assertSame( 'var(--gwb-color-b-abc123)', $classes['card__title--big']['base']['color'] );
		$this->assertSame( '20px', $classes['card__title--big']['sm']['font-size'] );
		$this->assertSame( '1280px', $classes['b-container']['base']['width'] );
		$this->assertSame( '3.75rem', $classes['b-h1']['base']['font-size'] );
		$this->assertSame( '18px', $classes['b-body']['base']['font-size'] );
		foreach ( [ 'a{b:c}', ':root{--gwb-v-b-space-l:calc(var(--gwb-size-b-space-m) * 2)}', '.card__title--big span { color: red; }', '.card__title--big{transition:all 0.2s}' ] as $css ) {
			$this->assertStringContainsString( $css, $design['css'] );
		}
		$this->assertEquals( $design, $kit->design( $design, false, $kit->class_names() ), 'a second time changes nothing' );
	}

	public function test_every_style_of_the_design_is_valid(): void {
		$elements = self::elements();
		foreach ( ( new BricksKit( $elements ) )->design( [ 'classes' => [] ], false )['classes'] as $class ) {
			foreach ( $class['styles'] as $set ) {
				foreach ( $set as $property => $value ) {
					$this->assertTrue( $elements->valid_style( $property, $value ), "{$class['name']} $property: $value" );
				}
			}
		}
	}

	public function test_tree_layout_and_texts(): void {
		$made = self::convert( [
			self::el( 'sec001', 'section', [ '_background' => [ 'color' => [ 'hex' => '#fafafa' ], 'image' => [ 'url' => 'https://example.org/a b.jpg' ] ], '_gradient' => [ 'applyTo' => 'overlay', 'colors' => [ [ 'color' => [ 'rgb' => 'rgba(0,0,0,0.5)' ], 'stop' => '0' ], [ 'color' => [ 'hex' => '#000000' ], 'stop' => '100' ] ] ], '_padding:tablet_portrait' => [ 'top' => 'var(--space-l)' ] ], 0, [ 'con001' ] ),
			// The order is the one the parent names.
			self::el( 'txt001', 'text', [ 'text' => '<p>One {post_title}</p>' ], 'con001' ),
			self::el( 'con001', 'container', [ '_display' => 'grid', '_gridTemplateColumns' => '1fr 2fr', '_gridGap' => '20 3rem' ], 'sec001', [ 'hea001', 'txt001', 'btn001' ] ),
			self::el( 'hea001', 'heading', [ 'text' => 'Hello', 'tag' => 'h1', '_cssGlobalClasses' => [ 'cls001' ], '_typography:hover' => [ 'color' => [ 'raw' => 'var(--ink)' ] ], '_transform' => [ 'rotateZ' => '5' ] ], 'con001' ),
			self::el( 'btn001', 'button', [ 'text' => 'Go', 'style' => 'primary', 'link' => [ 'type' => 'internal', 'postId' => 12, 'newTab' => true ] ], 'con001' ),
		] );
		$this->assertSame( [ 'container', 'grid', 'heading', 'text', 'button', 'html' ], self::types( $made['clean'] ) );
		foreach ( [ 'linear-gradient(180deg, #00000080 0%, #000000 100%), url("https://example.org/a%20b.jpg")', 'grid-template-columns:1fr 2fr', 'row-gap:20px', 'column-gap:1.875rem', 'padding-top:var(--gwb-v-b-space-l)', 'color:var(--gwb-color-b-ink)' ] as $css ) {
			$this->assertStringContainsString( $css, $made['css'] );
		}
		$this->assertStringContainsString( ' gwb-container b-body b-section"', $made['html'] );
		$this->assertMatchesRegularExpression( '~<h1 [^>]*b-h1 card__title--big b-hea001[^>]*>Hello</h1>~', $made['html'] );
		$this->assertStringContainsString( '{{post.title}}', $made['html'] );
		$this->assertStringContainsString( 'href="https://example.org/?p=12" target="_blank"', $made['html'] );
		$this->assertStringContainsString( '.b-hea001.b-hea001{transform:rotateZ(5deg)}', $made['html'] );
	}

	public function test_entrances(): void {
		$made = self::convert( [
			self::el( 'a00001', 'heading', [ 'text' => 'A', '_interactions' => [ [ 'trigger' => 'enterView', 'action' => 'startAnimation', 'animationType' => 'fadeInLeft', 'animationDuration' => '2s' ] ] ] ),
			self::el( 'a00002', 'heading', [ 'text' => 'B', '_animation' => 'zoomIn' ] ),
		] );
		$this->assertSame( [], $made['codes'] );
		$this->assertStringContainsString( 'animation-name:gwb-from-left;animation-timing-function:ease-out;animation-fill-mode:backwards;animation-duration:2s', $made['css'] );
		$this->assertStringContainsString( 'animation-duration:1s', $made['css'] );
	}

	public function test_nothing_is_lost_silently(): void {
		$made = self::convert( [ self::el( 'a00001', 'heading', [ 'text' => 'Members', '_conditions' => [ [ [ 'key' => 'user_logged_in' ] ] ] ] ), self::el( 'a00002', 'pie-chart' ), self::el( 'a00003', 'code', [ 'code' => '<?php echo 1;', 'executeCode' => true ] ), self::el( 'a00004', 'text-basic', [ 'text' => 'Hi {echo:my_function}', '_padding:custom_wide' => [ 'top' => '1' ] ] ), self::el( 'a00005', 'heading', [ 'text' => 'Off', '_hideElementFrontend' => true ] ) ] );
		$this->assertEqualsCanonicalizing( [ 'condition', 'widget', 'code', 'dynamic', 'extra' ], $made['codes'] );
		$this->assertStringNotContainsString( '<?php', $made['html'] );
		$this->assertStringNotContainsString( 'Off', $made['html'] );
	}

	public function test_components(): void {
		$made = self::convert( [ [ 'cid' => 'comp01' ] + self::el( 'use001', 'div' ), [ 'cid' => 'comp01', 'properties' => [ 'prop1' => 'Changed' ] ] + self::el( 'use002', 'div' ) ] );
		$this->assertStringContainsString( '>Default</h3>', $made['html'] );
		$this->assertStringContainsString( '>Changed</h3>', $made['html'] );
	}

	public function test_a_query_loop_becomes_a_list(): void {
		$loop = self::el( 'loop01', 'block', [ 'hasLoop' => true, 'query' => [ 'objectType' => 'post', 'post_type' => [ 'page' ], 'posts_per_page' => 5, 'orderby' => 'title' ] ], 'grid01', [ 'tit001' ] );
		$made = self::convert( [ self::el( 'grid01', 'container', [ '_display' => 'grid', '_gridTemplateColumns' => 'repeat(3, 1fr)' ], 0, [ 'loop01' ] ), $loop, self::el( 'tit001', 'heading', [ 'text' => '{post_title}', 'link' => [ 'type' => 'meta', 'useDynamicData' => '{post_url}' ] ], 'loop01' ) ] );
		$this->assertSame( [ 'posts', 'container', 'heading' ], self::types( $made['clean'] ) );
		$this->assertSame( [ 'source' => 'latest', 'type' => 'page', 'count' => '5', 'order' => 'title' ], $made['root'][0]['props'] );
		$this->assertSame( '{{post.url}}', $made['root'][0]['children'][0]['children'][0]['props']['link']['url'] );
	}

	public function test_accordions_and_tabs(): void {
		$made = self::convert( [
			self::el( 'acc001', 'accordion', [ 'accordions' => [ [ 'title' => 'Q1', 'content' => '<p>A1</p>' ] ], 'titleTypography' => [ 'font-size' => '22' ] ] ),
			self::el( 'nes001', 'accordion-nested', [], 0, [ 'ite001' ] ),
			self::el( 'ite001', 'block', [], 'nes001', [ 'head01', 'body01' ] ),
			self::el( 'head01', 'block', [], 'ite001', [ 'h00001' ] ),
			self::el( 'h00001', 'heading', [ 'text' => 'Q2' ], 'head01' ),
			self::el( 'body01', 'block', [], 'ite001', [ 't00001' ] ),
			self::el( 't00001', 'text', [ 'text' => '<p>A2</p>' ], 'body01' ),
		] );
		$this->assertSame( [ 'accordion', 'accordion' ], self::types( $made['clean'] ) );
		$this->assertStringContainsString( 'font-size:22px', $made['css'] );
		$this->assertStringContainsString( '<p>A2</p>', $made['html'] );
	}

	public function test_popups_icons_and_forms(): void {
		$made = self::convert( [
			self::el( 'b00001', 'button', [ 'text' => 'Open', '_interactions' => [ [ 'trigger' => 'click', 'action' => 'show', 'target' => 'popup', 'templateId' => 9 ] ] ] ),
			self::el( 'i00001', 'icon', [ 'icon' => [ 'library' => 'themify', 'icon' => 'ti-check' ] ] ),
			self::el( 'i00002', 'svg', [ 'file' => [ 'id' => 5, 'url' => 'https://example.org/a.svg' ], 'width' => '40', 'fill' => [ 'hex' => '#ff0000' ] ] ),
			self::el( 'f00001', 'form', [ 'fields' => [ [ 'id' => 'x', 'type' => 'email', 'label' => 'Mail', 'required' => true ], [ 'type' => 'file', 'label' => 'File' ] ], 'emailTo' => 'custom', 'emailToCustom' => 'a@example.org', 'submitButtonText' => 'Send it' ] ),
			self::el( 'o00001', 'offcanvas', [], 0, [ 'h00009' ] ),
			self::el( 'h00009', 'heading', [ 'text' => 'Panel' ], 'o00001' ),
			self::el( 't00009', 'toggle' ),
		] );
		$this->assertStringContainsString( 'href="#popup-9"', $made['html'] );
		$this->assertStringContainsString( 'href="#panel-o00001"', $made['html'] );
		$this->assertStringContainsString( 'font-size:40px', $made['css'] );
		$this->assertContains( 'similar', $made['codes'] );
		$this->assertContains( 'field', $made['codes'] );
		$this->assertSame( 'popup', $made['root'][ array_key_last( $made['root'] ) ]['type'] );
		$popup = self::convert( [ self::el( 'h00001', 'heading', [ 'text' => 'Hi' ] ) ], 'popup', false, [ 'popupContentWidth' => '500' ] );
		$this->assertSame( 'popup-7', $popup['root'][0]['anchor'] );
		$this->assertStringContainsString( 'width:500px', $popup['css'] );
	}

	public function test_shop(): void {
		$made = self::convert( [ self::el( 's00001', 'product-title' ), self::el( 's00002', 'product-price' ), self::el( 's00003', 'product-add-to-cart' ), self::el( 's00004', 'woocommerce-products', [ 'columns' => 3 ] ) ], '', true );
		$this->assertSame( [ 'heading', 'price', 'addtocart', 'products', 'container', 'image', 'heading', 'price', 'addtocart' ], self::types( $made['clean'] ) );
	}

	public function test_broken_data_does_no_harm(): void {
		foreach ( [ [ 'x', 5, null, [] ], [ [ 'id' => 'a', 'name' => 7, 'settings' => 'x', 'children' => 'y' ] ], [ self::el( 'a', 'block', [], 'a' ), self::el( 'b', 'block', [ '_padding' => 5, '_typography' => 'x', '_background' => 7, '_boxShadow' => [ 'values' => 3 ], '_border' => [ 'width' => [ [] ] ] ] ) ] ] as $data ) {
			$this->assertIsArray( self::convert( $data )['clean'] );
		}
		$every = [ 'heading', 'text', 'text-basic', 'text-link', 'button', 'icon', 'svg', 'image', 'logo', 'video', 'divider', 'icon-box', 'list', 'social-icons', 'accordion', 'tabs', 'accordion-nested', 'tabs-nested', 'slider-nested', 'slider', 'carousel', 'image-gallery', 'testimonials', 'team-members', 'pricing-tables', 'alert', 'counter', 'animated-typing', 'html', 'code', 'shortcode', 'map', 'form', 'search', 'nav-menu', 'nav-nested', 'dropdown', 'offcanvas', 'toggle', 'template', 'posts', 'related-posts', 'post-title', 'post-excerpt', 'post-content', 'post-comments', 'post-meta', 'post-author', 'post-taxonomy', 'pagination', 'nothing-known' ];
		$made  = self::convert( array_map( fn( $name, $i ) => self::el( "e$i", $name ), $every, array_keys( $every ) ) );
		$this->assertGreaterThanOrEqual( count( $every ), count( $made['clean'] ) );
	}
}
