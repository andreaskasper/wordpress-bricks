<?php
/** Removes settings. Pages keep their compiled content. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'gwb_update_channel' );
