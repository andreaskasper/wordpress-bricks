<?php
/** Removes settings. Pages keep their compiled content. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'gwb_update_channel' );
delete_option( 'gwb_full_roles' );
delete_option( 'gwb_meta_keys' );
delete_option( 'gwb_welcome' );
delete_option( 'gwb_import_design' );
delete_option( 'gwb_import_design_bb' );
delete_metadata( 'post', 0, '_gwb_setup', '', true );
delete_metadata( 'user', 0, 'gwb_design_draft', '', true );
