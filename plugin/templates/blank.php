<?php
/** A page without the header and footer of the website. */
defined( 'ABSPATH' ) || exit;

$html = '';
require __DIR__ . '/header.php';
echo '<main id="content">';
while ( have_posts() ) {
	the_post();
	the_content();
}
echo '</main>';
require __DIR__ . '/footer.php';
