<?php
/** Fills a shop for the checks in run.sh. Runs inside WordPress with WooCommerce through "wp eval-file". */
use Goo1\Builder\{Elements, Pages, Parts, Shop, Site};

$fail  = 0;
$check = function ( string $name, mixed $got, mixed $want = true ) use ( &$fail ): void {
	$fail += $got === $want ? 0 : 1;
	echo $got === $want ? "ok   $name\n" : "FAIL $name: expected " . var_export( $want, true ) . ', got ' . var_export( $got, true ) . "\n";
};
wp_set_current_user( 1 );
WC_Install::create_pages();
foreach ( [ 'woocommerce_coming_soon' => 'no', 'woocommerce_currency' => 'EUR', 'woocommerce_cod_settings' => [ 'enabled' => 'yes', 'title' => 'Cash' ] ] as $name => $value ) {
	update_option( $name, $value );
}
$make   = function ( WC_Product $product, array $props ): int {
	$product->set_props( $props );
	return $product->save();
};
$mug    = $make( new WC_Product_Simple(), [ 'name' => 'Mug', 'regular_price' => '20', 'sale_price' => '15', 'sku' => 'mug-1', 'description' => 'About the mug' ] );
$cap    = $make( new WC_Product_Simple(), [ 'name' => 'Cap', 'regular_price' => '9' ] );
$hidden = $make( new WC_Product_Simple(), [ 'name' => 'Hidden thing', 'regular_price' => '9', 'catalog_visibility' => 'hidden' ] );
$locked = $make( new WC_Product_Simple(), [ 'name' => 'Locked', 'regular_price' => '77', 'post_password' => 'secret', 'catalog_visibility' => 'hidden' ] );
$color  = new WC_Product_Attribute();
$color->set_name( 'Color' );
$color->set_options( [ 'Red', 'Blue' ] );
$color->set_variation( true );
$shirt = $make( new WC_Product_Variable(), [ 'name' => 'Shirt', 'attributes' => [ $color ] ] );
foreach ( [ 'Red' => '25', 'Blue' => '29' ] as $name => $price ) {
	$make( new WC_Product_Variation(), [ 'parent_id' => $shirt, 'attributes' => [ 'color' => $name ], 'regular_price' => $price ] );
}
WC_Product_Variable::sync( $shirt );
$size = wc_create_attribute( [ 'name' => 'Size' ] );
register_taxonomy( 'pa_size', 'product' );
foreach ( [ 'Small' => [ $cap, $shirt ], 'Groß' => [ $mug ], 'Синий' => [ $shirt ] ] as $name => $with ) {
	$term = wp_insert_term( $name, 'pa_size' )['term_id'];
	foreach ( $with as $id ) {
		$of        = wc_get_product( $id );
		$given     = $of->get_attributes();
		$attribute = new WC_Product_Attribute();
		$attribute->set_id( $size );
		$attribute->set_name( 'pa_size' );
		$attribute->set_options( [ ...( isset( $given['pa_size'] ) ? $given['pa_size']->get_options() : [] ), $term ] );
		$attribute->set_visible( true );
		$of->set_attributes( [ 'pa_size' => $attribute ] + $given );
		$of->save();
	}
}
$cups = wp_insert_term( 'Cups', 'product_cat' )['term_id'];
wp_set_object_terms( $mug, $cups, 'product_cat' );
wp_update_term_count_now( [ $cups ], 'product_cat' );
wc_recount_all_terms();
$filter = fn( string $by, string $title ) => [ 'type' => 'filter', 'props' => [ 'by' => $by, 'title' => $title ] ];
$starts_with_filters = [ 'type' => 'container', 'children' => [ $filter( 'chosen', 'Chosen' ), $filter( 'category', 'Kinds' ), $filter( 'price', 'Price' ), $filter( 'attribute', 'Size' ), $filter( 'rating', 'Stars' ), $filter( 'offers', 'Offers' ) ] ];

$check( 'the elements of the shop are there', (bool) Elements::get()->find( 'price' ) );
$cart = wc_get_page_id( 'cart' );
$check( 'the cart page starts with the cart', Shop::first_content( $cart ), 'cart' );
foreach ( [ 'cart' => 'cart', 'checkout' => 'checkout', 'myaccount' => 'account' ] as $page => $name ) {
	$saved = ( new Pages() )->save( wc_get_page_id( $page ), [ [ 'type' => 'shop', 'props' => [ 'page' => $name ] ] ] );
	$check( "the page $page can be built", is_wp_error( $saved ) ? $saved->get_error_message() : true );
}
$starts = json_decode( (string) file_get_contents( WP_PLUGIN_DIR . '/goo1-builder/templates/start.json' ), true );
$places = [ 'header' => Parts::create( 'Shop header', [ [ 'type' => 'container', 'props' => [ 'tag' => 'header' ], 'children' => [ [ 'type' => 'cart', 'props' => [ 'show' => 'both' ] ] ] ] ] )['id'] ];
foreach ( [ 'single-product', 'archive-product' ] as $place ) {
	$places[ $place ] = Parts::create( $place, 'archive-product' === $place ? [ $starts_with_filters, ...$starts[ $place ] ] : $starts[ $place ] )['id'];
}
update_option( 'gwb_places', $places, true );
$check( 'the places of the shop are kept', array_diff_assoc( $places, Site::assigned() ), [] );
file_put_contents( getenv( 'IDS' ), "MUG=$mug CAP=$cap HIDDEN=$hidden LOCKED=$locked SHIRT=$shirt CART=$cart CHECKOUT=" . wc_get_page_id( 'checkout' ) . ' ACCOUNT=' . wc_get_page_id( 'myaccount' ) );
exit( $fail ? 1 : 0 );
