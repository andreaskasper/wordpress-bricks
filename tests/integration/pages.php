<?php
/** Runs inside WordPress through "wp eval-file". Prints one line per check. */
use Goo1\Builder\{Access, Design, Elements, Fields, Pages, Parts, Site};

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

// Roles that may use the whole editor, like the setting allows.
update_option( Access::ROLES, [ 'contributor', 'author' ] );
wp_set_current_user( 1 );
$id = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Built', 'post_author' => 1 ] );
$check( 'a new page loads empty', $call( 'GET', $id )->get_data(), [ 'root' => [], 'version' => '', 'draft' => null ] );
$first = $call( 'POST', $id, [ 'version' => '', 'root' => [ $heading( 'It\'s "one" \\ & :) Wordpress' ) ] ] )->get_data();
$check( 'saving returns the compiled page', $first['html'] ?? $first, '<h2 class="g-abc123">It\'s "one" \\ &amp; :) Wordpress</h2>' );
$check( 'the stored tree is the returned one', $call( 'GET', $id )->get_data()['version'], $first['version'] );
$check( 'the content holds the HTML', str_contains( get_post( $id )->post_content, $first['html'] ) );
$file = fn() => preg_match( '/"css":"([^"]+)"/', get_post( $id )->post_content, $m ) ? $m[1] : '';
$old  = $file();
$check( 'the stylesheet exists', file_get_contents( "$dir$old.css" ), ':root .g-abc123.g-abc123{color:#123456}' );

$check( 'an outdated change is refused', $call( 'POST', $id, [ 'version' => 'somethingold', 'root' => [] ] )->get_status(), 409 );
touch( "$dir$old.css", time() - YEAR_IN_SECONDS );
$second = $call( 'POST', $id, [ 'version' => $first['version'], 'root' => [ $heading( 'Two', '#654321' ) ] ] )->get_data();
$check( 'cached pages keep their old stylesheet', is_file( "$dir$old.css" ) );
touch( "$dir$old.css", time() - YEAR_IN_SECONDS );
$call( 'POST', $id, [ 'version' => $second['version'], 'root' => [ $heading( 'Three', '#654321' ) ] ] );
$check( 'after that it is removed', is_file( "$dir$old.css" ), false );

// what the editor needs besides saving
$sub = function ( string $method, int $id, string $path, array $body = [] ): WP_REST_Response {
	$request = new WP_REST_Request( $method, "/gwb/v1/pages/$id/$path" );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$page    = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Draft', 'post_author' => 1 ] );
$saved   = $call( 'POST', $page, [ 'version' => '', 'title' => 'Title & more', 'root' => [ $heading( 'Public' ) ] ] )->get_data();
$check( 'saving changes the title and keeps the status', [ get_post( $page )->post_title, $saved['status'] ?? $saved ], [ 'Title & more', 'draft' ] );
$check( 'a draft of the changes is kept', $sub( 'POST', $page, 'draft', [ 'root' => [ $heading( 'Unsaved' ) ] ] )->get_status(), 200 );
$loaded = json_decode( (string) wp_json_encode( $call( 'GET', $page )->get_data() ), true );
$check( 'the draft is offered and the page unchanged', [ $loaded['draft']['root'][0]['props']['text'] ?? '', $loaded['root'][0]['props']['text'], $loaded['version'] ], [ 'Unsaved', 'Public', $saved['version'] ] );
$sub( 'POST', $page, 'draft', [ 'root' => [ $heading( 'Unsaved two' ) ] ] );
$author = wp_insert_user( [ 'user_login' => 'writer', 'user_pass' => 'x', 'role' => 'contributor' ] );
$editor = wp_insert_user( [ 'user_login' => 'second', 'user_pass' => 'x', 'role' => 'editor' ] );
$check( 'the page is locked by the first user', $sub( 'POST', $page, 'lock' )->get_data(), [ 'user' => '' ] );
wp_set_current_user( $editor );
$check( 'another user sees no foreign draft', $call( 'GET', $page )->get_data()['draft'], null );
$check( 'another user sees who is working', '' !== $sub( 'POST', $page, 'lock' )->get_data()['user'] );
wp_set_current_user( $author );
$check( 'a stranger may do nothing', [ $call( 'GET', $page )->get_status(), $call( 'POST', $page, [ 'version' => $saved['version'], 'root' => [] ] )->get_status(), $sub( 'POST', $page, 'draft', [ 'root' => [] ] )->get_status() ], [ 403, 403, 403 ] );
$own = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Own', 'post_author' => $author ] );
$check( 'a contributor cannot publish', $call( 'POST', $own, [ 'version' => '', 'publish' => true, 'root' => [ $heading( 'x' ) ] ] )->get_status(), 403 );
$check( 'nothing was saved by that', get_post( $own )->post_content, '' );
$check( 'without the right to HTML scripts are removed', str_contains( wp_json_encode( $call( 'POST', $own, [ 'version' => '', 'root' => [ [ 'id' => 'aaaaaa', 'type' => 'text', 'props' => [ 'text' => '<p onclick="x()">a</p><script>x()</script>' ], 'styles' => (object) [] ] ] ] )->get_data() ), 'onclick' ), false );
$icon   = [ 'id' => 'aaaaab', 'type' => 'icon', 'props' => [ 'icon' => 'M1 1h2z' ], 'styles' => (object) [] ];
$image  = [ 'id' => 'aaaaac', 'type' => 'image', 'props' => [ 'image' => [ 'url' => '/a.jpg', 'alt' => 'A', 'width' => '900', 'height' => '600', 'srcset' => '/a-300x200.jpg 300w, /a.jpg 900w', 'sizes' => '100vw' ] ], 'styles' => (object) [] ];
$before = $call( 'GET', $own )->get_data()['version'];
$result = $call( 'POST', $own, [ 'version' => $before, 'root' => [ $icon, $image, [ 'id' => 'aaaaad', 'type' => 'shortcode', 'props' => [ 'text' => '[gwb_test a="x & y"]' ], 'styles' => (object) [] ] ] ] )->get_data();
$check( 'icons survive for users without the right to HTML', str_contains( get_post( $own )->post_content, '<path d="M1 1h2z"></path>' ) );
add_shortcode( 'gwb_test', fn( $atts ) => '<b>' . esc_html( html_entity_decode( $atts['a'] ) ) . '</b>' );
$shown = apply_filters( 'the_content', get_post( $own )->post_content );
$check( 'shortcodes run on the page', str_contains( $shown, '<b>x &amp; y</b>' ) );
$check( 'phones get a smaller image', str_contains( $shown, 'srcset="/a-300x200.jpg 300w, /a.jpg 900w"' ) );
wp_set_current_user( 1 );
$done = $call( 'POST', $page, [ 'version' => $saved['version'], 'publish' => true, 'root' => [ $heading( 'Now' ) ] ] )->get_data();
$check( 'publishing works and removes the draft', [ $done['status'] ?? $done, get_post( $page )->post_status, $call( 'GET', $page )->get_data()['draft'] ], [ 'publish', 'publish', null ] );
$content = get_post( $page )->post_content;
wp_update_post( [ 'ID' => $page, 'post_title' => 'Renamed' ] );
$check( 'changing the title elsewhere keeps the content', get_post( $page )->post_content, $content );
update_post_meta( $own, '_elementor_edit_mode', 'builder' );
wp_update_post( [ 'ID' => $own, 'post_content' => 'by Elementor' ] );
$check( 'pages of Elementor are left alone', $call( 'GET', $own )->get_status(), 403 );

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

// design of the website
$rest = function ( string $method, string $path, array $body = [] ): WP_REST_Response {
	$request = new WP_REST_Request( $method, "/gwb/v1/$path" );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$design                     = Design::load();
$given                      = json_decode( (string) wp_json_encode( $design['design'] ), true );
$given['colors'][0]['value'] = '#101010';
$given['colors'][]          = [ 'id' => 'brand', 'name' => 'Brand', 'value' => '#ff0000' ];
$given['colors'][]          = [ 'id' => 'bad', 'name' => 'Bad', 'value' => 'red}body{display:none' ];
$given['classes'][]         = [ 'name' => 'card', 'styles' => [ 'base' => [ 'color' => 'var(--gwb-color-brand)' ], 'md:hover' => [ 'color' => 'evil;' ] ] ];
$given['classes'][]         = [ 'name' => 'a b{', 'styles' => [] ];
$given['css']               = '.x{color:red}</style><script>alert(1)</script>.a>.b{c:d}';
$stored                     = $rest( 'POST', 'design', [ 'design' => $given, 'version' => $design['version'] ] )->get_data();
$css                        = (string) file_get_contents( $dir . get_option( 'gwb_design_css' ) . '.css' );
$check( 'colors and classes are in the stylesheet', str_contains( $css, '--gwb-color-text:#101010' ) && str_contains( $css, ':root .card.card{color:var(--gwb-color-brand)}' ) );
$check( 'dangerous values are left out', preg_match( '~display:none|evil|a b|</|<s~', $css ), 0 );
$check( 'own CSS keeps its child selectors', str_contains( $css, '.a>.b{c:d}' ) );
$check( 'an outdated design is refused', $rest( 'POST', 'design', [ 'design' => $given, 'version' => $design['version'] ] )->get_status(), 409 );
$check( 'the design comes back as JSON objects', str_contains( (string) wp_json_encode( $rest( 'GET', 'design' )->get_data() ), '"name":"card"' ) );
$fonts = fn() => str_contains( (string) file_get_contents( $dir . get_option( 'gwb_design_css' ) . '.css' ), '@font-face{font-family:"Inter";src:url("https://example.org/inter.woff2") format("woff2");font-style:normal;font-weight:400;font-display:swap}' );
$face  = wp_insert_post( wp_slash( [ 'post_type' => 'wp_font_face', 'post_status' => 'publish', 'post_title' => 'Inter', 'post_content' => (string) wp_json_encode( [ 'fontFamily' => 'Inter', 'fontStyle' => 'normal', 'fontWeight' => '400', 'src' => 'https://example.org/inter.woff2' ] ) ] ) );
$check( 'an installed font is added', $fonts() );
wp_delete_post( $face, true );
$check( 'a removed font is taken out', $fonts(), false );
$sub( 'POST', $page, 'draft', [ 'root' => [ $heading( 'x' ) ], 'design' => $given, 'design_version' => $stored['version'] ] );
$check( 'unsaved design changes are kept', is_array( Design::draft() ) );
$sub( 'DELETE', $page, 'draft' );
$check( 'and thrown away with the draft', Design::draft(), null );

// reusable sections
$part = $rest( 'POST', 'parts', [ 'title' => 'Call to action', 'root' => [ [ 'id' => 'parta1', 'type' => 'heading', 'props' => [ 'text' => 'Shared' ], 'styles' => [ 'base' => [ 'color' => '#abcdef' ] ] ] ] ] )->get_data();
$ref  = fn( int $id ) => [ 'type' => 'part', 'props' => [ 'ref' => (string) $id ] ];
$uses = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Uses' ] );
$call( 'POST', $uses, [ 'version' => '', 'root' => [ [ 'type' => 'container', 'children' => [ $ref( $part['id'] ) ] ] ] ] );
$show = fn() => apply_filters( 'the_content', get_post( $uses )->post_content );
$check( 'a page shows its section', str_contains( $show(), 'g-parta1">Shared</h2>' ) );
$state = $call( 'GET', $part['id'] )->get_data();
$call( 'POST', $part['id'], [ 'version' => $state['version'], 'root' => [ [ 'id' => 'parta1', 'type' => 'heading', 'props' => [ 'text' => 'Changed' ], 'styles' => [ 'base' => [ 'color' => '#abcdef' ] ] ], $ref( $part['id'] ) ] ] );
$check( 'a change shows on the page, a section in itself does not hang', substr_count( $show(), 'Changed' ), 1 );
wp_update_post( [ 'ID' => $part['id'], 'post_status' => 'draft' ] );
$check( 'a section that is not public shows nothing', str_contains( $show(), 'Changed' ), false );
wp_publish_post( $part['id'] );

// people who only change texts
$simple = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Simple' ] );
$plan   = [ [ 'id' => 'outer1', 'type' => 'container', 'props' => [ 'tag' => 'section' ], 'styles' => [ 'base' => [ 'color' => '#111111' ] ], 'children' => [ $heading( 'Before' ), [ 'id' => 'icon01', 'type' => 'icon', 'props' => [ 'icon' => 'M1 1h2z' ] ], [ 'id' => 'code01', 'type' => 'html', 'props' => [ 'html' => '<script>ok()</script>' ] ] ] ] ];
$state  = $call( 'POST', $simple, [ 'version' => '', 'root' => $plan ] )->get_data();
wp_set_current_user( $editor );
$hers                                   = $plan;
$hers[0]['props']['tag']                = 'footer';
$hers[0]['styles']['base']['color']     = '#ffffff';
$hers[0]['children'][0]['props']['text'] = 'After';
$hers[0]['children'][0]['props']['level'] = 'h1';
$hers[0]['children'][2]['props']['html'] = '<script>evil()</script>';
$hers[]                                 = $heading( 'New' );
$after = $call( 'POST', $simple, [ 'version' => $state['version'], 'root' => $hers ] )->get_data();
$check( 'only texts change for them', $after['html'] ?? $after, str_replace( 'Before', 'After', $state['html'] ) );
$check( 'and the design stays', $after['css'] ?? $after, $state['css'] );
$check( 'the code of others stays on the page', str_contains( get_post( $simple )->post_content, '<script>ok()</script>' ) );
$sub( 'POST', $simple, 'draft', [ 'root' => $hers, 'design' => $given, 'design_version' => $stored['version'] ] );
$check( 'they keep no design changes', get_user_meta( $editor, 'gwb_design_draft', true ), '' );
$check( 'they cannot change the design or add sections', [ $rest( 'POST', 'design', [ 'design' => $given, 'version' => '' ] )->get_status(), $rest( 'POST', 'parts', [ 'title' => 'x', 'root' => [] ] )->get_status() ], [ 403, 403 ] );
$empty = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Empty', 'post_author' => $editor ] );
$check( 'they cannot start a new page with the builder', $call( 'GET', $empty )->get_status(), 403 );
wp_update_post( [ 'ID' => $simple, 'post_title' => 'Quick edit' ] );
$check( 'quick edit keeps the page as it was', str_contains( get_post( $simple )->post_content, '<path d="M1 1h2z">' ) && str_contains( get_post( $simple )->post_content, 'ok()' ) );
wp_set_current_user( 1 );

// dynamic values
$post = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Fish & <b>Chips</b> [gwb_test] {{site.name}}', 'post_excerpt' => 'Short', 'meta_input' => [ 'price' => '" onclick="x', 'secret' => 'hidden', 'bad_link' => 'javascript:alert(1)' ] ] );
update_option( 'gwb_meta_keys', 'price, bad_link' );
$GLOBALS['post'] = get_post( $post );
$check( 'values are escaped', Fields::fill( '<h2 title="{{post.meta.price}}">{{post.title}}</h2>' ), '<h2 title="&quot; onclick=&quot;x">Fish &amp; Chips &#091;gwb_test] &#123;&#123;site.name}}</h2>' );
$check( 'fields nobody allowed stay empty', Fields::fill( '{{post.meta.secret}}|{{post.nothing}}|{{x}}' ), '||{{x}}' );
$check( 'an address cannot run code', Fields::fill( '<a href="{{post.meta.bad_link}}">x</a><a href="{{post.url}}">y</a>' ), '<a href="">x</a><a href="' . esc_url( get_permalink( $post ) ) . '">y</a>' );
$check( 'no featured image, no tag', Fields::fill( 'a<img src="{{post.image}}" alt="">b' ), 'ab' );
wp_reset_postdata();
$other = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Second' ] );
wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Not public' ] );
$list = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'List' ] );
$call( 'POST', $list, [ 'version' => '', 'root' => [ [ 'type' => 'posts', 'props' => [ 'order' => 'title', 'count' => '50' ], 'children' => [ $heading( '{{post.title}}' ) ] ], [ 'type' => 'text', 'props' => [ 'text' => '<p>{{post.title}} {{site.year}}</p>' ] ] ] ] );
$GLOBALS['post'] = get_post( $list );
$shown           = apply_filters( 'the_content', get_post( $list )->post_content );
$check( 'a list shows every public post once', [ substr_count( $shown, '>Second</h2>' ), substr_count( $shown, 'Fish &amp;' ), substr_count( $shown, 'Not public' ) ], [ 1, 1, 0 ] );
$check( 'behind the list the page counts again', str_contains( $shown, '<p>List ' . wp_date( 'Y' ) . '</p>' ) );
$check( 'values are no shortcodes', str_contains( $shown, 'onclick' ) || str_contains( $shown, '<b>' ), false );
$self = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Self' ] );
$call( 'POST', $self, [ 'version' => '', 'root' => [ $heading( 'Once' ), [ 'type' => 'content' ] ] ] );
$block = fn( string $name, array $attributes = [] ) => $rest( 'POST', 'blocks', [ 'page' => $list, 'name' => $name, 'attributes' => $attributes ] );
$check( 'the editor gets the values of a list', array_column( $block( 'gwb/posts', [ 'order' => 'title', 'count' => '1', 'offset' => '1' ] )->get_data()['items'], 'site.name' ), [ get_bloginfo( 'name' ) ] );
$check( 'the editor shows no other blocks', $block( 'core/latest-posts' )->get_status(), 400 );

// templates
$starts = json_decode( (string) file_get_contents( WP_PLUGIN_DIR . '/goo1-builder/templates/start.json' ), true );
$places = [];
foreach ( array_keys( Site::places() ) as $place ) {
	$start            = $starts[ $place ] ?? $starts[ strtok( $place, '-' ) ];
	$made             = Parts::create( "T $place", $start );
	$places[ $place ] = $made['id'];
}
$menu = wp_create_nav_menu( 'Main' );
wp_update_nav_menu_item( $menu, 0, [ 'menu-item-title' => 'Menu entry', 'menu-item-url' => '/x', 'menu-item-status' => 'publish' ] );
$check( 'only existing places and sections are kept', Site::clean( [ 'header' => (string) $places['header'], 'footer' => $list, 'nowhere' => $places['header'] ] ), [ 'header' => $places['header'] ] );
update_option( 'gwb_test_places', $places );
wp_update_post( [ 'ID' => $other, 'post_content' => 'Body of the second post', 'comment_status' => 'open' ] );
$blank = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Blank', 'post_content' => 'Landing', 'page_template' => 'gwb-blank' ] );
$wide  = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Wide title', 'post_content' => 'Whole width', 'page_template' => 'gwb-wide' ] );

// forms
$fields = [ [ 'label' => 'Name', 'key' => 'f1' ], [ 'label' => 'Email', 'key' => 'f2', 'type' => 'email', 'required' => '1' ], [ 'label' => 'Topic', 'type' => 'dropdown', 'options' => "Shop\nOther" ], [ 'label' => 'Days', 'key' => 'f1', 'type' => 'multiple-choice', 'options' => "Mon\nTue" ], [ 'label' => 'Text', 'type' => 'long-text' ] ];
$form   = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Form' ] );
$made   = $call( 'POST', $form, [ 'version' => '', 'root' => [ [ 'id' => 'form01', 'type' => 'form', 'props' => [ 'fields' => $fields, 'to' => 'a@example.org, b@example.org', 'subject' => 'From {{site.name}}' ] ], [ 'type' => 'form', 'props' => [ 'to' => "x@example.org\nBcc: y@example.org" ] ], [ 'type' => 'popup', 'anchor' => 'popup-1' ], [ 'type' => 'carousel', 'children' => [ $heading( 'Slide' ) ] ], [ 'type' => 'container', 'styles' => [ 'base' => [ 'animation-name' => 'gwb-fade-in' ] ], 'children' => [ [ 'type' => 'slideshow' ] ] ], [ 'type' => 'accordion' ] ] ] )->get_data();
$made   = json_decode( (string) wp_json_encode( $made ), true );
$check( 'every field gets its own key', array_column( $made['root'][0]['props']['fields'], 'key' ), [ 'f1', 'f2', 'f3', 'f4', 'f5' ] );
$check( 'an invalid recipient is left out', isset( $made['root'][1]['props']['to'] ), false );
$check( 'the recipient is not on the page', str_contains( get_post( $form )->post_content, 'example.org' ), false );
$shared = Parts::create( 'Form section', [ [ 'id' => 'form02', 'type' => 'form', 'props' => [ 'fields' => [ [ 'label' => 'Mail', 'key' => 'f1', 'type' => 'email' ] ], 'next' => 'https://example.com/thanks', 'store' => '' ] ] ] );
$around = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Form in a section' ] );
$call( 'POST', $around, [ 'version' => '', 'root' => [ $ref( $shared['id'] ) ] ] );
$secret = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Hidden form' ] );
$call( 'POST', $secret, [ 'version' => '', 'root' => [ [ 'id' => 'form03', 'type' => 'form' ] ] ] );

// import from Elementor
register_post_type( 'elementor_library', [ 'public' => true ] );
$widget    = fn( string $type, array $settings ) => [ 'id' => 'w', 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => [] ];
$elementor = function ( string $type, string $title, array $widgets, array $meta = [] ): int {
	$data = [ [ 'id' => 'c', 'elType' => 'container', 'settings' => [], 'elements' => $widgets ] ];
	return wp_insert_post( [ 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'Old text', 'meta_input' => wp_slash( [ '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json_encode( $data ) ] + $meta ) ] );
};
$kit = wp_insert_post( [ 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Kit', 'meta_input' => [ '_elementor_template_type' => 'kit', '_elementor_page_settings' => [ 'system_colors' => [ [ '_id' => 'accent', 'title' => 'Accent', 'color' => '#ff8800' ] ] ] ] ] );
update_option( 'elementor_active_kit', $kit );
$popup   = $elementor( 'elementor_library', 'Offer', [ $widget( 'heading', [ 'title' => 'Special offer' ] ) ], [ '_elementor_template_type' => 'popup' ] );
$section = $elementor( 'elementor_library', 'Contact', [ $widget( 'heading', [ 'title' => 'Call "us" \\o/' ] ) ], [ '_elementor_template_type' => 'section' ] );
$tag     = '[elementor-tag id="" name="popup" settings="' . rawurlencode( wp_json_encode( [ 'popup' => (string) $popup ] ) ) . '"]';
$old     = $elementor( 'page', 'From Elementor', [ $widget( 'heading', [ 'title' => 'Imported', '__globals__' => [ 'title_color' => 'globals/colors?id=accent' ] ] ), $widget( 'template', [ 'template_id' => (string) $section ] ), $widget( 'button', [ 'text' => 'Open', '__dynamic__' => [ 'link' => $tag ] ] ) ], [ '_wp_page_template' => 'elementor_canvas' ] );
$made    = $rest( 'POST', "import/elementor/$old/import" );
$copy    = get_posts( [ 'post_type' => 'page', 'post_status' => 'draft', 'meta_key' => '_gwb_source', 'meta_value' => (string) $old ] )[0] ?? null;
$check( 'the import makes a hidden copy', [ $made->get_status(), $copy?->post_status, get_post( $old )->post_content ], [ 200, 'draft', 'Old text' ] );
$check( 'sections and popups come along', [ count( get_posts( [ 'post_type' => Parts::TYPE, 'meta_key' => '_gwb_source', 'meta_compare' => 'EXISTS' ] ) ), substr_count( $copy->post_content, "#popup-$popup" ) ], [ 2, 1 ] );
$check( 'the colors of Elementor belong to the design', in_array( 'e-accent', array_column( Design::get()['colors'], 'id' ), true ) );
$rest( 'POST', "import/elementor/$old/import" );
$check( 'importing again replaces the copy', count( get_posts( [ 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => '_gwb_source', 'meta_value' => (string) $old ] ) ), 1 );
$check( 'the version of Bricks can be used', $rest( 'POST', "import/elementor/$old/use" )->get_status(), 200 );
$shown = apply_filters( 'the_content', get_post( $old )->post_content );
$check( 'the page shows the import with its section and popup', [ substr_count( $shown, 'Imported</h2>' ), substr_count( $shown, ' \\o/</h2>' ), substr_count( $shown, 'Special offer' ) ], [ 1, 1, 1 ] );
$check( 'Elementor leaves the page alone', [ get_post_meta( $old, '_elementor_edit_mode', true ), get_post_meta( $old, '_wp_page_template', true ) ], [ '', 'gwb-blank' ] );
$check( 'no import over a page in use', $rest( 'POST', "import/elementor/$old/import" )->get_status(), 400 );
$check( 'the way back', $rest( 'POST', "import/elementor/$old/back" )->get_status(), 200 );
$check( 'everything is as before', [ get_post( $old )->post_content, get_post_meta( $old, '_elementor_edit_mode', true ), get_post_meta( $old, '_wp_page_template', true ), str_contains( get_post_meta( $old, '_elementor_data', true ), 'Imported' ) ], [ 'Old text', 'builder', 'elementor_canvas', true ] );
$admin = get_current_user_id();
wp_set_current_user( wp_insert_user( [ 'user_login' => 'importer', 'user_pass' => wp_generate_password(), 'role' => 'editor' ] ) );
$check( 'only administrators import', [ $rest( 'POST', "import/elementor/$old/import" )->get_status(), $rest( 'POST', 'import/elementor/design' )->get_status() ], [ 403, 403 ] );
wp_set_current_user( $admin );

// import from Bricks Builder, whose theme is not active: WordPress does not know its templates
update_option( 'bricks_global_classes', [ [ 'id' => 'cls001', 'name' => 'lead', 'settings' => [ '_typography' => [ 'font-size' => '30px' ] ] ] ] );
update_option( 'bricks_color_palette', [ [ 'id' => 'p', 'name' => 'Main', 'colors' => [ [ 'id' => 'sand01', 'name' => 'Sand', 'hex' => '#eeddcc' ] ] ] ] );
$bricks = function ( string $type, string $title, array $elements, array $meta = [], string $area = 'content' ): int {
	return wp_insert_post( [ 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'Old text', 'meta_input' => wp_slash( [ "_bricks_page_{$area}_2" => $elements ] + $meta ) ] );
};
$one   = fn( string $id, string $name, array $settings ) => [ 'id' => $id, 'name' => $name, 'parent' => 0, 'children' => [], 'settings' => $settings ];
$foot  = $bricks( 'bricks_template', 'Foot', [ $one( 'foot01', 'heading', [ 'text' => 'The "end" \\o/' ] ) ], [ '_bricks_template_type' => 'footer' ], 'footer' );
$from  = $bricks( 'page', 'From Bricks Builder', [ $one( 'head01', 'heading', [ 'text' => 'Taken over', 'tag' => 'h2', '_cssGlobalClasses' => [ 'cls001' ], '_typography' => [ 'color' => [ 'id' => 'sand01', 'hex' => '#eeddcc' ] ] ] ), $one( 'temp01', 'template', [ 'template' => $foot ] ) ], [ '_bricks_editor_mode' => 'bricks', '_bricks_page_settings' => [ 'headerDisabled' => true, 'footerDisabled' => true ] ] );
$check( 'a page of Bricks Builder is imported', $rest( 'POST', "import/bricks-builder/$from/import" )->get_status(), 200 );
$check( 'a template on its own, too', $rest( 'POST', "import/bricks-builder/$foot/import" )->get_status(), 200 );
$design = Design::get();
$check( 'its classes and colors belong to the design', [ in_array( 'lead', array_column( $design['classes'], 'name' ), true ), in_array( 'b-sand01', array_column( $design['colors'], 'id' ), true ), in_array( 'e-accent', array_column( $design['colors'], 'id' ), true ) ], [ true, true, true ] );
$check( 'they can be taken over again', $rest( 'POST', 'import/bricks-builder/design' )->get_status(), 200 );
$check( 'without doubles', count( array_keys( array_column( Design::get()['classes'], 'name' ), 'lead', true ) ), 1 );
$check( 'the imported page can be used', $rest( 'POST', "import/bricks-builder/$from/use" )->get_status(), 200 );
$shown = apply_filters( 'the_content', get_post( $from )->post_content );
$check( 'it shows the import with its template', [ substr_count( $shown, 'Taken over</h2>' ), substr_count( $shown, ' \\o/</h3>' ), get_post_meta( $from, '_bricks_editor_mode', true ), get_post_meta( $from, '_wp_page_template', true ) ], [ 1, 1, 'wordpress', 'gwb-blank' ] );
$check( 'the way back to Bricks Builder', $rest( 'POST', "import/bricks-builder/$from/back" )->get_status(), 200 );
$check( 'its page is as before', [ get_post( $from )->post_content, get_post_meta( $from, '_bricks_editor_mode', true ), get_post_meta( $from, '_wp_page_template', true ), get_post_meta( $from, '_bricks_page_content_2', true )[0]['settings']['text'] ], [ 'Old text', 'bricks', '', 'Taken over' ] );
wp_set_current_user( get_user_by( 'login', 'importer' )->ID );
$check( 'only administrators import from it', $rest( 'POST', "import/bricks-builder/$foot/import" )->get_status(), 403 );
wp_set_current_user( $admin );

// the bar at the top of the website, the list of pages and writing all files again
require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
$bar = new WP_Admin_Bar();
( new Goo1\Builder\Bar() )->links( $bar );
$ids = array_keys( $bar->get_nodes() ?? [] );
$check( 'the bar leads to what belongs to the whole website', [ in_array( 'gwb-site-places', $ids, true ), in_array( 'gwb-site-files', $ids, true ), in_array( 'gwb-new', $ids, true ) ], [ true, true, true ] );
$listed = $rest( 'GET', 'pages', [ 'search' => '' ] );
$check( 'the pages changed last', [ $listed->get_status(), count( $listed->get_data() ) > 1, array_keys( $listed->get_data()[0] ) ], [ 200, true, [ 'title', 'type', 'url' ] ] );
$anew = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Written anew zq' ] );
$call( 'POST', $anew, [ 'version' => '', 'root' => [ [ 'type' => 'heading', 'props' => [ 'text' => 'A \\ "b"' ], 'styles' => [ 'base' => [ 'color' => '#ff0000' ] ] ] ] ] );
$check( 'a page is found by its title', array_column( $rest( 'GET', 'pages', [ 'search' => 'anew zq' ] )->get_data(), 'title' ), [ 'Written anew zq' ] );
$kept = get_post( $anew );
$path = Goo1\Builder\Files::all( (string) $anew )[0];
$css  = file_get_contents( $path );
file_put_contents( $path, 'broken' );
$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, [ 'post_content' => str_replace( 'h2', 'h3', $kept->post_content ) ], [ 'ID' => $anew ] );
clean_post_cache( $anew );
$revisions = count( wp_get_post_revisions( $anew ) );
$check( 'all pages are written again', ( new Goo1\Builder\Pages() )->rebuild() > 1, true );
$check( 'with the same result, date and revisions', [ get_post( $anew )->post_content, get_post( $anew )->post_modified, file_get_contents( $path ), count( wp_get_post_revisions( $anew ) ) ], [ $kept->post_content, $kept->post_modified, $css, $revisions ] );
wp_delete_post( $anew, true );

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
file_put_contents( getenv( 'IDS' ), "LARGE=$large PLAIN=$plain USES=$uses PART={$part['id']} SECOND=$other BLANK=$blank WIDE=$wide SELF=$self FORM=$form AROUND=$around SHARED={$shared['id']} SECRET=$secret" );
exit( $fail ? 1 : 0 );
