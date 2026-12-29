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
delete_option( 'gwb_entry_roles' );
delete_option( 'gwb_entry_days' );
wp_clear_scheduled_hook( 'gwb_clean_entries' );
// Nobody could see form entries any more, and they are personal data.
global $wpdb;
foreach ( $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type = 'gwb_entry'" ) as $gwb_entry ) {
	wp_delete_post( (int) $gwb_entry, true );
}
