<?php

namespace Goo1\Base;

defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', static function (): void {
	load_theme_textdomain( 'goo1-base', get_template_directory() . '/languages' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'custom-logo', [ 'flex-width' => true, 'flex-height' => true ] );
	add_theme_support( 'html5', [ 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ] );
	add_theme_support( 'align-wide' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'woocommerce' );
	register_nav_menus( [ 'header' => __( 'Header', 'goo1-base' ), 'footer' => __( 'Footer', 'goo1-base' ) ] );
	// Browsers draw emoji themselves; the script would be the only JavaScript on the page.
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
} );

add_action( 'wp_enqueue_scripts', static function (): void {
	wp_enqueue_style( 'goo1-base', get_stylesheet_uri(), [], (string) wp_get_theme()->get( 'Version' ) );
	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
} );

/** Pages made with the builder bring their own heading and use the full width. */
function is_builder_page(): bool {
	$page = is_singular() ? get_queried_object() : null;
	$built = $page instanceof \WP_Post && str_starts_with( $page->post_content, '<!-- wp:gwb/page ' );
	/** The plugin sets this while a page is being edited. */
	return (bool) apply_filters( 'gwb_is_builder_page', $built );
}
