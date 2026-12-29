<?php
/** Runs inside WordPress through "wp eval-file". Prints one line per check. */
use Goo1\Builder\{Elements, Pages};

$fail  = 0;
$check = function ( string $name, mixed $got, mixed $want = true ) use ( &$fail ): void {
	$ok    = $got === $want;
	$fail += $ok ? 0 : 1;
	echo $ok ? "ok   $name\n" : "FAIL $name: expected " . var_export( $want, true ) . ', got ' . var_export( $got, true ) . "\n";
};
$call  = function ( string $method, int $id, array $body = [] ): WP_REST_Response {
	$request = new WP_REST_Request( $method, "/gwb/v1/pages/$id" );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$heading = fn( string $text, string $color = '#123456' ) => [ 'id' => 'abc123', 'type' => 'heading', 'props' => [ 'text' => $text ], 'styles' => [ 'base' => [ 'color' => $color ] ] ];
$dir     = wp_upload_dir()['basedir'] . '/gwb/';
$tree    = fn( int $id ) => get_posts( [ 'post_type' => 'gwb_doc', 'post_parent' => $id, 'post_status' => 'any' ] )[0] ?? null;

wp_set_current_user( 1 );
$id = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Built', 'post_author' => 1 ] );
$check( 'a new page loads empty', $call( 'GET', $id )->get_data(), [ 'root' => [], 'version' => '' ] );
$first = $call( 'POST', $id, [ 'version' => '', 'root' => [ $heading( 'It\'s "one" \\ & :) Wordpress' ) ] ] )->get_data();
$check( 'saving returns the compiled page', $first['html'] ?? $first, '<h2 class="g-abc123">It\'s "one" \\ &amp; :) Wordpress</h2>' );
$check( 'the stored tree is the returned one', $call( 'GET', $id )->get_data()['version'], $first['version'] );
$check( 'the content holds the HTML', str_contains( get_post( $id )->post_content, $first['html'] ) );
$file = fn() => preg_match( '/"css":"([^"]+)"/', get_post( $id )->post_content, $m ) ? $m[1] : '';
$old  = $file();
$check( 'the stylesheet exists', file_get_contents( "$dir$old.css" ), '.g-abc123.g-abc123{color:#123456}' );

$check( 'an outdated change is refused', $call( 'POST', $id, [ 'version' => 'somethingold', 'root' => [] ] )->get_status(), 409 );
touch( "$dir$old.css", time() - YEAR_IN_SECONDS );
$second = $call( 'POST', $id, [ 'version' => $first['version'], 'root' => [ $heading( 'Two', '#654321' ) ] ] )->get_data();
$check( 'cached pages keep their old stylesheet', is_file( "$dir$old.css" ) );
touch( "$dir$old.css", time() - YEAR_IN_SECONDS );
$call( 'POST', $id, [ 'version' => $second['version'], 'root' => [ $heading( 'Three', '#654321' ) ] ] );
$check( 'after that it is removed', is_file( "$dir$old.css" ), false );

// restoring a revision of the page brings the tree back too
foreach ( wp_get_post_revisions( $id ) as $revision ) {
	if ( str_contains( $revision->post_content, ':) Wordpress' ) ) {
		wp_restore_post_revision( $revision->ID );
	}
}
$check( 'a restored revision restores the page', str_contains( get_post( $id )->post_content, $first['html'] ) );
$check( 'and the tree', $call( 'GET', $id )->get_data()['version'], $first['version'] );
$check( 'and the stylesheet', is_file( $dir . $file() . '.css' ) );

// rights
wp_set_current_user( 0 );
$check( 'visitors cannot read the tree', $call( 'GET', $id )->get_status(), 401 );
$check( 'visitors cannot save', $call( 'POST', $id, [ 'version' => '', 'root' => [] ] )->get_status(), 401 );
$author = wp_insert_user( [ 'user_login' => 'author', 'user_pass' => 'x', 'role' => 'author' ] );
wp_set_current_user( $author );
$check( 'authors cannot save pages of others', $call( 'POST', $id, [ 'version' => '', 'root' => [] ] )->get_status(), 403 );
$own  = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Own', 'post_author' => $author ] );
$evil = $call( 'POST', $own, [ 'version' => '', 'root' => [
	[ 'type' => 'text', 'props' => [ 'text' => '<p onclick="x()">A<script>alert(1)</script><a href="javascript:alert(1)">b</a></p>' ] ],
	[ 'type' => 'heading', 'props' => [ 'text' => '<img src=x onerror=alert(1)>H', 'link' => [ 'url' => 'javascript:alert(1)' ] ] ],
	[ 'type' => 'acme/gone', 'props' => [ 'x' => '<script>alert(1)</script>' ] ],
] ] )->get_data();
$check( 'an author without unfiltered_html cannot store scripts', preg_match( '/<script|onclick|onerror|javascript:/', $evil['html'] . $tree( $own )->post_content ), 0 );
$check( 'the tree of an author is still valid JSON', is_array( json_decode( $tree( $own )->post_content, true ) ) );
$check( 'the core filter is active again', (bool) has_filter( 'content_save_pre', 'wp_filter_post_kses' ) );
wp_set_current_user( 1 );

$check( 'a developer element is registered', (bool) Elements::get()->find( 'acme/card' ) );
$check( 'a broken one is left out', Elements::get()->find( 'acme/broken' ), null );

$gone = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Gone' ] );
$call( 'POST', $gone, [ 'version' => '', 'root' => [ $heading( 'x' ) ] ] );
wp_delete_post( $gone, true );
$check( 'deleting a page removes its tree and files', [ $tree( $gone ), glob( "$dir$gone-*" ) ], [ null, [] ] );

// a realistic page for the performance limits: 40 sections with 8 elements each
$sections = [];
for ( $i = 0; $i < 40; $i++ ) {
	$text       = fn( string $color ) => [ 'base' => [ 'color' => $color, 'font-size' => 16 + $i . 'px' ], 'sm' => [ 'font-size' => '15px' ] ];
	$pad        = [ 'padding-top' => 40 + $i . 'px', 'padding-right' => '20px', 'padding-bottom' => '40px', 'padding-left' => '20px' ];
	$column     = fn() => [ 'type' => 'container', 'styles' => [ 'base' => [ 'width' => '50%' ], 'sm' => [ 'width' => '100%' ] ], 'children' => [
		[ 'type' => 'heading', 'props' => [ 'text' => "Heading $i" ], 'styles' => $text( '#222222' ) ],
		[ 'type' => 'text', 'props' => [ 'text' => "<p>Paragraph $i</p>" ], 'styles' => $text( '#444444' ) ],
		[ 'type' => 'button', 'styles' => [ 'base' => [ 'background-color' => '#d63a00' ], 'base:hover' => [ 'background-color' => '#a32c00' ] ] ],
	] ];
	$sections[] = [ 'type' => 'container', 'styles' => [ 'base' => [ 'flex-direction' => 'row' ] + $pad, 'sm' => [ 'flex-direction' => 'column' ] ], 'children' => [ $column(), $column() ] ];
}
$sections[] = [ 'type' => 'heading', 'props' => [ 'text' => 'It\'s "one" :) Wordpress' ] ];
$sections[] = [ 'type' => 'acme/card', 'props' => [ 'title' => 'Card' ] ];
$large      = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Large' ] );
$start      = microtime( true );
$result     = $call( 'POST', $large, [ 'version' => '', 'root' => $sections ] )->get_data();
fprintf( STDERR, "saving 363 elements took %d ms\n", ( microtime( true ) - $start ) * 1000 );
$gzip = strlen( (string) gzencode( $result['css'], 6 ) );
$check( "the stylesheet of 363 elements stays under 15 KB ($gzip bytes)", $gzip < 15 * 1024 );
$check( 'one HTML tag per element, no wrappers', preg_match_all( '/<(div|h2|a|p)\b/', $result['html'] ), 40 * 11 + 1 );
$plain = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Large', 'post_content' => wp_slash( "<!-- wp:html -->\n{$result['html']}\n<!-- /wp:html -->" ) ] );
file_put_contents( getenv( 'IDS' ), "LARGE=$large PLAIN=$plain" );
exit( $fail ? 1 : 0 );
