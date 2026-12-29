<?php
/**
 * Plugin Name: Bricks M0 prototype
 * Description: Throwaway prototype. Do not install on real sites.
 * Version: 0.0.1
 * Requires PHP: 8.1
 */
namespace Goo1\Builder\Proto;

defined( 'ABSPATH' ) || exit;
require __DIR__ . '/php/Compiler.php';

const DOC = 'gwb_doc';

function compiler(): Compiler {
	static $compiler;
	return $compiler ??= Compiler::load( __DIR__ . '/elements', defined( 'GWB_STRATEGY' ) ? GWB_STRATEGY : 'double' );
}

/* ---------- storage ---------- */

add_action( 'init', function () {
	register_post_type( DOC, [
		'public'          => false,
		'supports'        => [ 'revisions' ],
		'capability_type' => 'page',
		'can_export'      => true,
	] );
	// The block keeps wpautop away and lets nested dynamic blocks render on their own.
	register_block_type( 'gwb/page', [
		'attributes'      => [ 'css' => [ 'type' => 'string' ] ],
		'supports'        => [ 'inserter' => false, 'className' => false ],
		'render_callback' => fn( $attributes, $content ) => trim( $content, "\n" ),
	] );
} );

function doc_id( int $post_id ): int {
	$ids = get_posts( [ 'post_type' => DOC, 'post_parent' => $post_id, 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 1 ] );
	return $ids[0] ?? 0;
}

function load( int $post_id ): array {
	$doc = doc_id( $post_id );
	return $doc ? ( json_decode( get_post( $doc )->post_content, true )['root'] ?? [] ) : [];
}

function inline( string $html ): string {
	$html = wp_kses( $html, [ 'a' => [ 'href' => true, 'target' => true, 'rel' => true ], 'strong' => [], 'em' => [], 'br' => [], 'b' => [], 'i' => [], 'span' => [] ], [ 'http', 'https', 'mailto', 'tel' ] );
	return str_replace( [ '<!--', '-->' ], '', force_balance_tags( $html ) );
}

function save( int $post_id, array $root ): array|\WP_Error {
	$root = compiler()->clean( $root, __NAMESPACE__ . '\inline' );
	$css  = compiler()->css( $root );
	$file = $post_id . '-' . substr( hash( 'sha256', $css ), 0, 12 );
	$dir  = wp_upload_dir()['basedir'] . '/gwb';
	if ( ! wp_mkdir_p( $dir ) || false === file_put_contents( "$dir/$file.css.tmp", $css ) || ! rename( "$dir/$file.css.tmp", "$dir/$file.css" ) ) {
		return new \WP_Error( 'gwb_css', 'Could not write the stylesheet.', [ 'status' => 500 ] );
	}
	// Every value was cleaned above. The core HTML filter would damage the JSON.
	$filtered = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	kses_remove_filters();
	try {
		$json = wp_json_encode( [ 'v' => 1, 'root' => $root ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$doc  = wp_insert_post( wp_slash( [ 'ID' => doc_id( $post_id ), 'post_type' => DOC, 'post_status' => 'private', 'post_parent' => $post_id, 'post_title' => "gwb $post_id", 'post_content' => $json ] ), true );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$html = '<!-- wp:gwb/page {"css":"' . $file . "\"} -->\n" . compiler()->html( $root ) . "\n<!-- /wp:gwb/page -->";
		$page = wp_update_post( wp_slash( [ 'ID' => $post_id, 'post_content' => $html ] ), true );
	} finally {
		if ( $filtered ) {
			kses_init_filters();
		}
	}
	return is_wp_error( $page ) ? $page : [ 'root' => $root, 'html' => compiler()->html( $root ), 'css' => $css ];
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'gwb-proto/v1', '/pages/(?P<id>\d+)', [
		'methods'             => 'POST',
		'permission_callback' => fn( $request ) => current_user_can( 'edit_post', (int) $request['id'] ) && in_array( get_post_type( (int) $request['id'] ), [ 'page', 'post' ], true ),
		'args'                => [ 'root' => [ 'type' => 'array', 'required' => true ] ],
		'callback'            => fn( $request ) => save( (int) $request['id'], $request['root'] ),
	] );
} );

/* ---------- front end ---------- */

function css_of( ?\WP_Post $post ): string {
	return $post && preg_match( '/^<!-- wp:gwb\/page \{"css":"([0-9]+-[0-9a-f]{12})"\} -->/', $post->post_content, $m ) ? $m[1] : '';
}

add_action( 'wp_enqueue_scripts', function () {
	$file = is_singular() ? css_of( get_queried_object() ) : '';
	if ( $file && ! canvas_id() ) {
		wp_enqueue_style( 'gwb-page', wp_upload_dir()['baseurl'] . "/gwb/$file.css", [], null );
	}
}, 100 );

// Typographic replacement would change compiled HTML behind the editor's back.
add_filter( 'the_content', function ( $content ) {
	if ( str_starts_with( $content, '<!-- wp:gwb/page ' ) ) {
		remove_filter( 'the_content', 'wptexturize' );
		add_filter( 'the_content', __NAMESPACE__ . '\restore_texturize', 11 );
	}
	return $content;
}, 1 );

function restore_texturize( $content ) {
	remove_filter( 'the_content', __NAMESPACE__ . '\restore_texturize', 11 );
	add_filter( 'the_content', 'wptexturize' );
	return $content;
}

/* ---------- editor ---------- */

function canvas_id(): int {
	$id = (int) ( $_GET['gwb_canvas'] ?? 0 );
	return $id && current_user_can( 'edit_post', $id ) ? $id : 0;
}

add_filter( 'show_admin_bar', fn( $show ) => canvas_id() ? false : $show );
add_filter( 'the_content', fn( $content ) => canvas_id() && get_the_ID() === canvas_id() && in_the_loop() ? '<!--gwb:start--><!--gwb:end-->' : $content, 999 );

add_action( 'admin_action_gwb_edit', function () {
	$id = (int) ( $_GET['post'] ?? 0 );
	if ( ! current_user_can( 'edit_post', $id ) ) {
		wp_die( 'Not allowed.', 403 );
	}
	$data = wp_json_encode( [
		'canvas' => add_query_arg( 'gwb_canvas', $id, get_permalink( $id ) ),
		'save'   => rest_url( "gwb-proto/v1/pages/$id" ),
		'nonce'  => wp_create_nonce( 'wp_rest' ),
		'view'   => get_permalink( $id ),
		'title'  => get_the_title( $id ),
		'root'   => load( $id ),
	], JSON_HEX_TAG | JSON_HEX_AMP );
	$url  = plugins_url( 'build/', __FILE__ );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo "<!doctype html><html lang=\"en\"><meta charset=\"utf-8\"><title>Editor</title><link rel=\"stylesheet\" href=\"{$url}editor.css\"><div id=\"app\"></div><script type=\"application/json\" id=\"data\">$data</script><script src=\"{$url}editor.js\"></script></html>";
	exit;
} );

add_filter( 'page_row_actions', function ( $actions, $post ) {
	if ( current_user_can( 'edit_post', $post->ID ) ) {
		$actions['gwb'] = '<a href="' . esc_url( admin_url( "admin.php?action=gwb_edit&post=$post->ID" ) ) . '">Edit with Bricks</a>';
	}
	return $actions;
}, 10, 2 );
