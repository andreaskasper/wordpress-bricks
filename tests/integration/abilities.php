<?php
/** Checks what Claude and other programs can do. Runs inside WordPress through "wp eval-file". */
use Goo1\Builder\{Design, Pages};

$fail  = 0;
$check = function ( string $name, mixed $got, mixed $want = true ) use ( &$fail ): void {
	$fail += $got === $want ? 0 : 1;
	echo $got === $want ? "ok   $name\n" : "FAIL $name: expected " . var_export( $want, true ) . ', got ' . var_export( $got, true ) . "\n";
};
$run = function ( string $name, array $input = [] ) {
	$read    = ! preg_match( '/^(change|create)/', $name );
	$request = new WP_REST_Request( $read ? 'GET' : 'POST', "/wp-abilities/v1/abilities/goo1-builder/$name/run" );
	if ( $read ) {
		// The way it arrives in an address.
		parse_str( http_build_query( [ 'input' => $input ] ), $query );
		$request->set_query_params( $query );
	} else {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'input' => $input ] ) );
	}
	$response = rest_do_request( $request );
	return [ 'http' => $response->get_status() ] + (array) json_decode( wp_json_encode( $response->get_data() ), true );
};

wp_set_current_user( 1 );
$found = array_filter( rest_do_request( '/wp-abilities/v1/abilities' )->get_data(), fn( $ability ) => 'goo1-builder' === $ability['category'] );
$check( 'the abilities are there', count( $found ), 7 );

$made = $run( 'create-page', [ 'title' => 'Made by <b>Claude</b>', 'nodes' => [
	[ 'id' => 'box001', 'type' => 'container', 'children' => [
		[ 'id' => 'title1', 'type' => 'heading', 'props' => [ 'text' => 'Hello "world" \\ <em>you</em>', 'level' => 'h1', 'wrong' => 'x' ], 'styles' => [ 'base' => [ 'color' => 'red;}', 'font-size' => '40px' ] ] ],
		[ 'type' => 'button', 'props' => [ 'text' => 'Go', 'link' => [ 'url' => 'javascript:alert(1)' ] ] ],
	] ],
] ] );
$id = $made['id'] ?? 0;
$check( 'a new page is a draft', [ $made['http'], get_post_status( $id ), get_the_title( $id ) ], [ 200, 'draft', 'Made by Claude' ] );
$button = $made['outline'][0]['children'][1]['id'];
$check( 'what was left out is named', $made['ignored'], [ 'title1: props.wrong', 'title1: styles.base.color', "$button: props.link" ] );
$check( 'the outline', $made['outline'][0]['children'][0], [ 'id' => 'title1', 'type' => 'heading', 'text' => 'Hello "world" \\ you' ] );
$check( 'the page itself', str_contains( get_post( $id )->post_content, 'Hello "world" \\ <em>you</em></h1>' ) );

$read = $run( 'get-page', [ 'id' => $id ] );
$check( 'reading gives the same', [ $read['version'], $read['outline'] ], [ $made['version'], $made['outline'] ] );
$node = $run( 'get-page', [ 'id' => $id, 'element' => $button ] )['nodes'][0];
$check( 'one element with the look of the editor', [ $node['props'], $node['styles']['base']['background-color'] ], [ [ 'text' => 'Go' ], '#1f2024' ] );
$full = rest_do_request( ( function () use ( $id ) {
	$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/goo1-builder/get-page/run' );
	$request->set_query_params( [ 'input' => [ 'id' => (string) $id, 'detail' => 'full' ] ] );
	return $request;
} )() )->get_data();
$check( 'empty values stay objects', str_contains( wp_json_encode( $full ), '"type":"container","props":{},"styles":' ) );
$check( 'an unknown element', $run( 'get-page', [ 'id' => $id, 'element' => 'nobody' ] )['http'], 404 );

$one = $run( 'change-page', [ 'id' => $id, 'version' => $read['version'], 'title' => 'Second', 'publish' => true, 'changes' => [
	[ 'op' => 'set', 'id' => 'title1', 'props' => [ 'text' => 'Bye' ], 'styles' => [ 'sm' => [ 'font-size' => '20px' ] ] ],
	[ 'op' => 'insert', 'node' => [ 'id' => 'text01', 'type' => 'text', 'props' => [ 'text' => '<p>One</p>' ] ], 'after' => 'title1' ],
	[ 'op' => 'copy', 'id' => 'text01' ],
	[ 'op' => 'remove', 'id' => $button ],
] ] );
$check( 'several changes at once', [ $one['http'], $one['ignored'], array_column( $one['outline'][0]['children'], 'text' ), get_post_status( $id ), get_the_title( $id ) ], [ 200, [], [ 'Bye', 'One', 'One' ], 'publish', 'Second' ] );
$node = $run( 'get-page', [ 'id' => $id, 'element' => 'title1' ] )['nodes'][0];
$check( 'the rest of the element stays', [ $node['props'], $node['styles'] ], [ [ 'text' => 'Bye', 'level' => 'h1' ], [ 'base' => [ 'font-size' => '40px' ], 'sm' => [ 'font-size' => '20px' ] ] ] );

$content = get_post( $id )->post_content;
$check( 'an old version changes nothing', $run( 'change-page', [ 'id' => $id, 'version' => $read['version'], 'changes' => [ [ 'op' => 'remove', 'id' => 'title1' ] ] ] )['http'], 409 );
$bad = $run( 'change-page', [ 'id' => $id, 'version' => $one['version'], 'changes' => [ [ 'op' => 'remove', 'id' => 'title1' ], [ 'op' => 'remove', 'id' => 'nobody' ] ] ] );
$check( 'one wrong change stops all', [ $bad['http'], str_contains( $bad['message'], 'Change 1:' ), get_post( $id )->post_content ], [ 400, true, $content ] );
$check( 'without a version', $run( 'change-page', [ 'id' => $id, 'changes' => [] ] )['http'], 400 );

$other = wp_insert_user( [ 'user_login' => 'busy', 'user_pass' => wp_generate_password(), 'role' => 'editor', 'display_name' => 'Busy' ] );
update_post_meta( $id, '_edit_lock', time() . ":$other" );
$change = [ 'id' => $id, 'version' => $one['version'], 'changes' => [ [ 'op' => 'set', 'id' => 'text01', 'props' => [ 'text' => '<p>Two</p>' ] ] ] ];
$busy   = $run( 'change-page', $change );
$check( 'a page somebody works on is left alone', [ $busy['http'], str_contains( $busy['message'], 'Busy' ) ], [ 423, true ] );
$forced = $run( 'change-page', $change + [ 'ignore_lock' => true ] );
$check( 'unless it is wanted', $forced['http'], 200 );
delete_post_meta( $id, '_edit_lock' );

$plain = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Plain', 'post_content' => 'By hand' ] );
$first = [ 'id' => $plain, 'version' => '', 'changes' => [ [ 'op' => 'insert', 'node' => [ 'type' => 'text' ] ] ] ];
$check( 'a page of WordPress is not overwritten', [ isset( $run( 'get-page', [ 'id' => $plain ] )['note'] ), $run( 'change-page', $first )['http'], get_post( $plain )->post_content ], [ true, 409, 'By hand' ] );
$check( 'unless it is wanted', $run( 'change-page', $first + [ 'replace_content' => true ] )['http'], 200 );

$section = $run( 'create-page', [ 'type' => 'section', 'title' => 'Banner', 'nodes' => [ [ 'type' => 'text', 'props' => [ 'text' => '<p>Everywhere</p>' ] ] ] ] );
$used    = $run( 'change-page', [ 'id' => $id, 'version' => $forced['version'], 'changes' => [ [ 'op' => 'insert', 'node' => [ 'type' => 'part', 'props' => [ 'ref' => $section['id'] ] ] ] ] ] );
$check( 'a section on a page', [ $section['http'], $used['ignored'], str_contains( do_blocks( get_post( $id )->post_content ), 'Everywhere' ) ], [ 200, [], true ] );
$check( 'lists', [ in_array( $id, array_column( $run( 'list-pages', [ 'search' => 'Second' ] )['pages'], 'id' ), true ), in_array( $section['id'], array_column( $run( 'list-pages', [ 'type' => 'section' ] )['pages'], 'id' ), true ) ], [ true, true ] );

$all = $run( 'describe-elements' );
$check( 'the list of elements', count( array_filter( $all['elements'], fn( $def ) => 'container' === $def['type'] && $def['holds_elements'] ) ), 1 );
$one = $run( 'describe-elements', [ 'types' => [ 'heading' ] ] );
$check( 'one element in detail', [ $one['elements'][0]['props']['level']['kind'], in_array( 'font-size', $one['elements'][0]['style_parts'][''], true ), in_array( 'center', $one['style_values']['text-align'], true ) ], [ 'enum', true, true ] );
$check( 'an unknown type', $run( 'describe-elements', [ 'types' => [ 'wrong' ] ] )['http'], 404 );

$before = Design::get();
$design = $run( 'get-design' );
$new    = $run( 'change-design', [ 'version' => $design['version'], 'colors' => [ [ 'id' => 'claude', 'name' => 'Claude', 'value' => '#d97757' ], [ 'id' => 'wrong', 'name' => 'Wrong', 'value' => 'x;}' ] ], 'classes' => [ [ 'name' => 'claude-card', 'styles' => [ 'base' => [ 'color' => '#111111', 'nope' => '1' ] ] ] ] ] );
$check( 'the design', [ $new['http'], $new['ignored'], count( Design::get()['colors'] ) ], [ 200, [ 'colors.wrong', 'classes.claude-card.base.nope' ], count( $before['colors'] ) + 1 ] );
$check( 'an old design changes nothing', $run( 'change-design', [ 'version' => $design['version'], 'css' => 'x' ] )['http'], 409 );
$run( 'change-design', [ 'version' => $new['version'], 'colors' => [ [ 'id' => 'claude', 'value' => null ] ], 'classes' => [ [ 'name' => 'claude-card', 'styles' => null ] ] ] );
$check( 'and back', Design::get(), $before );

// the same rights as in the editor
wp_set_current_user( $other );
$version = $run( 'get-page', [ 'id' => $id ] )['version'];
$check( 'the simple view changes texts', $run( 'change-page', [ 'id' => $id, 'version' => $version, 'changes' => [ [ 'op' => 'set', 'id' => 'title1', 'props' => [ 'text' => 'By an editor', 'level' => 'h2' ], 'styles' => [ 'base' => [ 'font-size' => '99px' ] ] ] ] ] )['ignored'], [ 'title1: props.level (stored differently)', 'title1: styles.base.font-size' ] );
$version = $run( 'get-page', [ 'id' => $id ] )['version'];
$check( 'but no layout', $run( 'change-page', [ 'id' => $id, 'version' => $version, 'changes' => [ [ 'op' => 'remove', 'id' => 'title1' ] ] ] )['http'], 403 );
$check( 'no new pages and no design', [ $run( 'create-page', [ 'title' => 'x', 'nodes' => [] ] )['http'], $run( 'change-design', [ 'version' => '', 'css' => '' ] )['http'] ], [ 403, 403 ] );
wp_set_current_user( 0 );
$check( 'visitors get nothing', array_map( fn( $name ) => $run( $name, 'get-page' === $name ? [ 'id' => $id ] : [] )['http'], [ 'list-pages', 'get-page', 'get-design', 'describe-elements' ] ), [ 401, 401, 401, 401 ] );
exit( $fail ? 1 : 0 );
