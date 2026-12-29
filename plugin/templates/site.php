<?php
/** Shows a section as the main part of the page, between the header and the footer. */
defined( 'ABSPATH' ) || exit;

get_header();
echo '<main id="content">';
\Goo1\Builder\Site::main();
echo '</main>';
get_footer();
