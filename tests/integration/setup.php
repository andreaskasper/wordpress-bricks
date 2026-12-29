<?php
/** Checks the setup of a new website. Runs inside WordPress through "wp eval-file". */
use Goo1\Builder\{Design, Pages, Setup, Site};

$fail  = 0;
$check = function ( string $name, mixed $got, mixed $want = true ) use ( &$fail ): void {
	$fail += $got === $want ? 0 : 1;
	echo $got === $want ? "ok   $name\n" : "FAIL $name: expected " . var_export( $want, true ) . ', got ' . var_export( $got, true ) . "\n";
};
wp_set_current_user( 1 );
delete_option( 'gwb_places' );
update_option( 'show_on_front', 'posts' );
update_option( 'page_on_front', 0 );
foreach ( wp_get_nav_menus() as $menu ) {
	wp_delete_nav_menu( $menu );
}
$setup  = new Setup();
$pages  = [ 'home', 'about', 'contact', 'imprint' ];
$before = Design::get();

$draft = $setup->build( [], [], [], [ 'about' ], false );
$check( 'one page as a draft', [ count( $draft['made'] ), $draft['errors'], get_post_status( $draft['made'][0][1] ) ], [ 1, [], 'draft' ] );
$check( 'drafts change nothing for visitors', [ get_option( 'show_on_front' ), wp_get_nav_menus(), Site::assigned(), Design::get() ], [ 'posts', [], [], $before ] );

$done = $setup->build( [ 'text' => 'red;}', 'wrong' => '#000000' ], [ 'heading' => 'x;}' ], [ 'frame', 'blog', 'search', 'wrong' ], [ ...$pages, 'wrong' ], true );
$token = fn( string $group, string $id ) => array_column( Design::get()[ $group ], 'value', 'id' )[ $id ] ?? null;
$check( 'invalid values leave the design alone', [ $done['errors'], Design::get() ], [ [], $before ] );
$check( 'the rest is there', count( $done['made'] ), 3 + 6 );
$check( 'the places are filled', array_diff( [ 'header', 'footer', 'single-post', 'archive-post', 'search', 'notfound' ], array_keys( Site::assigned() ) ), [] );
$by = array_column( $done['made'], 1, 0 );
$check( 'the imprint stays a draft', [ get_post_status( $by['Home'] ), get_post_status( $by['Imprint'] ) ], [ 'publish', 'draft' ] );
$check( 'the front page', [ get_option( 'show_on_front' ), (int) get_option( 'page_on_front' ) ], [ 'page', $by['Home'] ] );
$check( 'the menu in its order', array_map( 'intval', array_column( wp_get_nav_menu_items( wp_get_nav_menus()[0] ), 'object_id' ) ), [ $by['Home'], $by['Contact'] ] );
$html = get_post( $by['Home'] )->post_content;
$check( 'its buttons lead to the contact page', substr_count( $html, 'href="' . esc_url( get_permalink( $by['Contact'] ) ) . '"' ), 2 );
$check( 'one main heading', substr_count( $html, '<h1' ), 1 );
$check( 'the form is there', str_contains( get_post( $by['Contact'] )->post_content, 'type="email"' ) || str_contains( do_blocks( get_post( $by['Contact'] )->post_content ), 'type="email"' ) );

$again = $setup->build( [ 'link' => '#0a7d55' ], [ 'heading' => 'Georgia, serif' ], [ 'frame', 'blog', 'search' ], $pages, true );
$check( 'a second time creates nothing twice', [ $again, count( wp_get_nav_menus() ) ], [ [ 'made' => [], 'errors' => [] ], 1 ] );
$check( 'color and font are saved', [ $token( 'colors', 'link' ), $token( 'fonts', 'heading' ) ], [ '#0a7d55', 'Georgia, serif' ] );
wp_set_current_user( wp_insert_user( [ 'user_login' => 'setup-editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ] ) );
$check( 'only administrators set up the website', Setup::allowed(), false );
file_put_contents( getenv( 'IDS' ), "ABOUT={$draft['made'][0][1]} CONTACT={$by['Contact']}" );
exit( $fail ? 1 : 0 );
