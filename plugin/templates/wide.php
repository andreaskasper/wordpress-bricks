<?php
/** A page between the header and the footer of the website, in full width and without a title. */
defined( 'ABSPATH' ) || exit;

get_header();
echo '<main id="content">';
while ( have_posts() ) {
	the_post();
	the_content();
}
echo '</main>';
get_footer();
