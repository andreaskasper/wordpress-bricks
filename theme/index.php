<?php
defined( 'ABSPATH' ) || exit;

get_header();

if ( \Goo1\Base\is_builder_page() ) {
	echo '<main id="content">';
	while ( have_posts() ) {
		the_post();
		the_content();
	}
	echo '</main>';
	get_footer();
	return;
}
?>
<main id="content" class="content">
<?php if ( is_404() ) : ?>
	<h1><?php esc_html_e( 'Page not found', 'goo1-base' ); ?></h1>
	<p><?php esc_html_e( 'This page does not exist. A search may help.', 'goo1-base' ); ?></p>
	<?php get_search_form(); ?>
<?php else : ?>
	<?php if ( is_search() ) : ?>
		<h1><?php /* translators: %s: search term */ echo esc_html( sprintf( __( 'Search results for "%s"', 'goo1-base' ), get_search_query( false ) ) ); ?></h1>
	<?php elseif ( is_archive() ) : ?>
		<h1><?php echo wp_kses_post( get_the_archive_title() ); ?></h1>
		<?php the_archive_description(); ?>
	<?php endif; ?>
	<?php if ( ! have_posts() ) : ?>
		<p><?php esc_html_e( 'Nothing found.', 'goo1-base' ); ?></p>
	<?php endif; ?>
	<?php while ( have_posts() ) : the_post(); ?>
		<article <?php post_class( 'entry' ); ?>>
			<?php if ( is_singular() ) : ?>
				<h1><?php the_title(); ?></h1>
			<?php else : ?>
				<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
			<?php endif; ?>
			<?php if ( 'post' === get_post_type() ) : ?>
				<p class="meta"><time datetime="<?php the_time( 'c' ); ?>"><?php the_time( get_option( 'date_format' ) ); ?></time></p>
			<?php endif; ?>
			<?php
			if ( is_singular() ) {
				the_post_thumbnail( 'large' );
				the_content();
				wp_link_pages();
			} else {
				the_excerpt();
			}
			?>
		</article>
		<?php
		if ( is_singular() && ( comments_open() || get_comments_number() ) ) {
			comments_template();
		}
		?>
	<?php endwhile; ?>
	<?php the_posts_pagination(); ?>
<?php endif; ?>
</main>
<?php
get_footer();
