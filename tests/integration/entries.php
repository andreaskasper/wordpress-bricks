<?php
/** Checks what is kept of forms. Runs inside WordPress after the forms of run.sh were sent. */
use Goo1\Builder\Entries;

$fail  = 0;
$check = function ( string $name, mixed $got, mixed $want = true ) use ( &$fail ): void {
	$fail += $got === $want ? 0 : 1;
	echo $got === $want ? "ok   $name\n" : "FAIL $name: expected " . var_export( $want, true ) . ', got ' . var_export( $got, true ) . "\n";
};
require_once ABSPATH . 'wp-admin/includes/admin.php';
$form  = (int) getenv( 'FORM' );
$all   = fn( string $status = 'any' ) => get_posts( [ 'post_type' => Entries::TYPE, 'post_status' => 'any' === $status ? [ 'gwb-unread', 'gwb-read', 'trash' ] : $status, 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ] );
$list  = $all();
$first = json_decode( $list[0]->post_content, true );
$last  = json_decode( end( $list )->post_content, true );
$check( 'three messages were stored, none of the refused ones', [ count( $list ), array_unique( array_column( $list, 'post_status' ) ) ], [ 3, [ 'gwb-unread' ] ] );
$check( 'with everything the visitor wrote', [ array_column( $first['answers'], 'value' ), $first['mailed'], $list[0]->post_parent, $list[0]->post_title ], [ [ 'Eve Bcc: z@example.org', 'me@example.com', 'Shop', 'Tue', "One\nTwo" ], true, $form, 'Eve Bcc: z@example.org, me@example.com' ] );
$check( 'odd signs survive, and the missing mail is noted', [ $last['answers'][0]['value'], $last['mailed'] ], [ '=1+1 "\\ü😀', false ] );
$check( 'the section that does not store has none', $all( 'any' ) && ! get_posts( [ 'post_type' => Entries::TYPE, 'post_status' => 'any', 'post_parent' => (int) getenv( 'SHARED' ) ] ) );
$check( 'no address of the visitor', str_contains( implode( '', array_column( $list, 'post_content' ) ), '127.0.0.1' ), false );

// who may read
$editor = get_user_by( 'login', 'entries-editor' ) ?: get_userdata( wp_insert_user( [ 'user_login' => 'entries-editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ] ) );
wp_set_current_user( $editor->ID );
$may = fn() => [ current_user_can( 'edit_post', $list[0]->ID ), current_user_can( 'delete_post', $list[0]->ID ), current_user_can( get_post_type_object( Entries::TYPE )->cap->edit_posts ) ];
$check( 'editors see nothing', $may(), [ false, false, false ] );
update_option( Entries::ROLES, [ 'editor' ] );
$check( 'unless the settings allow it', $may(), [ true, true, true ] );
delete_option( Entries::ROLES );
wp_set_current_user( 0 );
$check( 'visitors see nothing', $may(), [ false, false, false ] );
$check( 'not in the REST API', rest_do_request( '/wp/v2/types/gwb_entry' )->get_status() >= 400 );
wp_set_current_user( 1 );
$check( 'administrators do', $may(), [ true, true, true ] );
$check( 'nobody creates entries by hand', current_user_can( get_post_type_object( Entries::TYPE )->cap->create_posts ), false );

// one entry
set_current_screen( Entries::TYPE );
$entries = new Entries();
$entries->boxes( $list[0] );
$check( 'opening marks as read', get_post_status( $list[0]->ID ), 'gwb-read' );
$check( 'and keeps the text', get_post( $list[0]->ID )->post_content, $list[0]->post_content );
$evil = Entries::store( "$form.form01", home_url(), [ [ 'key' => 'f1', 'label' => '<b>Name</b>', 'type' => 'text', 'value' => '<script>x()</script>' ], [ 'key' => 'f2', 'label' => 'Tel', 'type' => 'phone', 'value' => '+49 170 1' ], [ 'key' => 'f3', 'label' => 'Tel', 'type' => 'text', 'value' => '+1+cmd|x' ] ] );
ob_start();
$entries->show( get_post( $evil ) );
foreach ( [ 'gwb_message', 'gwb_page', 'gwb_mail' ] as $column ) {
	$entries->column( $column, $evil );
}
$html = ob_get_clean();
$check( 'nothing a visitor wrote runs', [ str_contains( $html, '<script' ), str_contains( $html, '<b>' ), str_contains( $html, '&lt;script&gt;x()' ) ], [ false, false, true ] );

// export
$csv = Entries::csv( $form );
$check( 'the export opens in Excel', str_starts_with( $csv, "\xEF\xBB\xBFDate,Page," ) );
$check( 'formulas do not run, phone numbers stay', [ str_contains( $csv, '\'=1+1 ""\\ü😀' ), str_contains( $csv, "'+1+cmd|x" ), str_contains( $csv, ',"+49 170 1",' ) ], [ true, true, true ] );
$check( 'fields with the same name keep their own column', str_contains( strtok( $csv, "\n" ), 'Tel,"Tel (2)"' ) );
$check( 'the export of another page is empty', substr_count( Entries::csv( 999999 ), "\n" ), 1 );

// trash and back
wp_trash_post( $list[0]->ID );
wp_untrash_post( $list[0]->ID );
$check( 'back from the trash', get_post_status( $list[0]->ID ), 'gwb-read' );
$entries->handle_bulk( '', 'gwb-unread', [ $list[0]->ID, $form ] );
$check( 'marked as new again, and nothing else is touched', [ get_post_status( $list[0]->ID ), get_post_status( $form ) ], [ 'gwb-unread', 'publish' ] );

// requests of visitors about their data
$export = apply_filters( 'wp_privacy_personal_data_exporters', [] )['gwb-entries']['callback'];
$erase  = apply_filters( 'wp_privacy_personal_data_erasers', [] )['gwb-entries']['callback'];
$check( 'the privacy export finds entries by email', [ count( $export( 'ME@example.com', 1 )['data'] ), count( $export( 'e@example.com', 1 )['data'] ), count( $export( '%', 1 )['data'] ) ], [ 2, 0, 0 ] );
wp_trash_post( $list[0]->ID );
$check( 'the eraser too, also in the trash', $erase( 'me@example.com', 1 ), [ 'items_removed' => true, 'items_retained' => false, 'messages' => [], 'done' => true ] );
$check( 'the others stay', count( $all() ), 2 );

// keeping only for some time
$check( 'nothing is deleted by default', wp_next_scheduled( 'gwb_clean_entries' ), false );
update_option( Entries::DAYS, 30 );
$check( 'the daily task starts with the setting', is_int( wp_next_scheduled( 'gwb_clean_entries' ) ) );
$old = gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS );
$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, [ 'post_date' => $old, 'post_date_gmt' => $old ], [ 'ID' => $evil ] );
clean_post_cache( $evil );
do_action( 'gwb_clean_entries' );
$check( 'old entries go', [ get_post( $evil ), count( $all() ) ], [ null, 1 ] );
update_option( Entries::DAYS, 0 );
$check( 'and it stops again', wp_next_scheduled( 'gwb_clean_entries' ), false );
exit( $fail ? 1 : 0 );
