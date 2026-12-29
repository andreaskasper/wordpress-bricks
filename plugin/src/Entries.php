<?php

namespace Goo1\Builder;

/**
 * Keeps what visitors sent through forms, next to the email. Entries are personal data: only
 * chosen roles see them, they can be deleted after some time, and the privacy tools of
 * WordPress find them. Neither the address nor the browser of the visitor is stored.
 *
 * @phpstan-type Answer array{key: string, label: string, type: string, value: string}
 * @phpstan-type Entry array{form: string, page: string, mailed: bool, answers: list<Answer>}
 */
final class Entries {

	public const TYPE  = 'gwb_entry';
	public const ROLES = 'gwb_entry_roles';
	public const DAYS  = 'gwb_entry_days';

	private const UNREAD = 'gwb-unread';
	private const READ   = 'gwb-read';
	private const CAP    = 'gwb_read_entries';
	private const EXPORT = 'gwb_export_entries';
	private const CLEAN  = 'gwb_clean_entries';
	private const BATCH  = 100;

	public function register(): void {
		add_action( 'init', [ $this, 'types' ] );
		add_filter( 'user_has_cap', [ $this, 'allow' ], 10, 4 );
		add_action( self::CLEAN, [ $this, 'clean' ] );
		add_action( 'update_option_' . self::DAYS, [ self::class, 'schedule' ] );
		add_action( 'add_option_' . self::DAYS, [ self::class, 'schedule' ] );
		register_deactivation_hook( PLUGIN_FILE, fn() => wp_clear_scheduled_hook( self::CLEAN ) );
		register_activation_hook( PLUGIN_FILE, [ self::class, 'schedule' ] );
		add_filter( 'wp_untrash_post_status', fn( $status, $id, $before ) => self::TYPE === get_post_type( $id ) ? $before : $status, 10, 3 );
		add_filter( 'wp_privacy_personal_data_exporters', fn( array $list ): array => $list + [ 'gwb-entries' => [ 'exporter_friendly_name' => __( 'Form entries', 'goo1-builder' ), 'callback' => [ $this, 'personal_data' ] ] ] );
		add_filter( 'wp_privacy_personal_data_erasers', fn( array $list ): array => $list + [ 'gwb-entries' => [ 'eraser_friendly_name' => __( 'Form entries', 'goo1-builder' ), 'callback' => [ $this, 'erase' ] ] ] );
		if ( is_admin() ) {
			add_action( 'admin_init', [ $this, 'policy' ] );
			add_action( 'admin_menu', [ $this, 'bubble' ], 11 );
			add_filter( 'manage_' . self::TYPE . '_posts_columns', [ $this, 'columns' ] );
			add_action( 'manage_' . self::TYPE . '_posts_custom_column', [ $this, 'column' ], 10, 2 );
			add_filter( 'post_date_column_status', fn( $status, $post ) => self::TYPE === $post->post_type ? '' : $status, 10, 2 );
			add_filter( 'post_row_actions', [ $this, 'actions' ], 10, 2 );
			add_filter( 'bulk_actions-edit-' . self::TYPE, [ $this, 'bulk' ] );
			add_filter( 'handle_bulk_actions-edit-' . self::TYPE, [ $this, 'handle_bulk' ], 10, 3 );
			add_action( 'restrict_manage_posts', [ $this, 'filter' ] );
			add_action( 'pre_get_posts', [ $this, 'filtered' ] );
			add_action( 'admin_post_' . self::EXPORT, [ $this, 'export' ] );
		}
	}

	/* ---------- storing ---------- */

	public function types(): void {
		register_post_type( self::TYPE, [
			'labels'            => [
				'name'               => __( 'Form entries', 'goo1-builder' ),
				'singular_name'      => __( 'Form entry', 'goo1-builder' ),
				'edit_item'          => __( 'Form entry', 'goo1-builder' ),
				'search_items'       => __( 'Search entries', 'goo1-builder' ),
				'not_found'          => __( 'There are no entries yet.', 'goo1-builder' ),
				'not_found_in_trash' => __( 'There are no entries in the trash.', 'goo1-builder' ),
				'all_items'          => __( 'Form entries', 'goo1-builder' ),
			],
			'public'               => false,
			'show_ui'              => true,
			'show_in_menu'         => Start::MENU,
			'show_in_admin_bar'    => false,
			'supports'             => false,
			'rewrite'              => false,
			'query_var'            => false,
			// Personal data does not belong into a file that is handed on with the pages.
			'can_export'           => false,
			'delete_with_user'     => false,
			'capabilities'         => [ 'create_posts' => 'do_not_allow' ] + array_fill_keys( [ 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'edit_private_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'delete_private_posts' ], self::CAP ),
			'map_meta_cap'         => true,
			'register_meta_box_cb' => [ $this, 'boxes' ],
		] );
		foreach ( [
			/* translators: %s: number of entries */
			self::UNREAD => [ __( 'New', 'goo1-builder' ), _n_noop( 'New <span class="count">(%s)</span>', 'New <span class="count">(%s)</span>', 'goo1-builder' ) ],
			/* translators: %s: number of entries */
			self::READ   => [ __( 'Read', 'goo1-builder' ), _n_noop( 'Read <span class="count">(%s)</span>', 'Read <span class="count">(%s)</span>', 'goo1-builder' ) ],
		] as $status => [ $label, $count ] ) {
			register_post_status( $status, [ 'label' => $label, 'label_count' => $count, 'public' => false, 'internal' => false, 'protected' => true, 'exclude_from_search' => true, 'show_in_admin_all_list' => true, 'show_in_admin_status_list' => true ] );
		}
	}

	/**
	 * Administrators read entries, and the roles chosen in the settings.
	 *
	 * @param array<string, bool> $caps
	 * @param list<string>        $wanted
	 * @param array<mixed>        $args
	 * @return array<string, bool>
	 */
	public function allow( array $caps, array $wanted, array $args, \WP_User $user ): array {
		if ( in_array( self::CAP, $wanted, true ) && ( ! empty( $caps['manage_options'] ) || array_intersect( $user->roles, (array) get_option( self::ROLES, [] ) ) ) ) {
			$caps[ self::CAP ] = true;
		}
		return $caps;
	}

	/**
	 * @param list<Answer> $answers
	 * @return int Number of the entry, 0 if it could not be stored.
	 */
	public static function store( string $form, string $page, array $answers ): int {
		$given = array_filter( array_column( $answers, 'value' ), fn( $value ) => '' !== $value );
		return Pages::unfiltered( fn() => wp_insert_post( wp_slash( [
			'post_type'    => self::TYPE,
			'post_status'  => self::UNREAD,
			'post_author'  => 0,
			'post_parent'  => (int) $form,
			'post_title'   => mb_substr( str_replace( "\n", ' ', implode( ', ', array_slice( $given, 0, 2 ) ) ), 0, 100 ),
			'post_content' => self::encode( [ 'form' => $form, 'page' => $page, 'mailed' => false, 'answers' => $answers ] ),
		] ) ) );
	}

	public static function mailed( int $id ): void {
		$entry = self::read( get_post( $id ) );
		if ( $entry ) {
			Pages::unfiltered( fn() => wp_update_post( wp_slash( [ 'ID' => $id, 'post_content' => self::encode( [ 'mailed' => true ] + $entry ) ] ) ) );
		}
	}

	/** @param array<string, mixed> $entry */
	private static function encode( array $entry ): string {
		// Without escapes, so that the search of WordPress finds every word.
		return (string) wp_json_encode( $entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/** @return Entry|null */
	private static function read( ?\WP_Post $post ): ?array {
		$data = $post && self::TYPE === $post->post_type ? json_decode( $post->post_content, true ) : null;
		if ( ! is_array( $data ) || ! is_array( $data['answers'] ?? null ) ) {
			return null;
		}
		$text = fn( mixed $from, string $key ): string => is_array( $from ) && is_scalar( $from[ $key ] ?? null ) ? (string) $from[ $key ] : '';
		return [
			'form'    => $text( $data, 'form' ),
			'page'    => $text( $data, 'page' ),
			'mailed'  => ! empty( $data['mailed'] ),
			'answers' => array_values( array_map( fn( $answer ) => [ 'key' => $text( $answer, 'key' ), 'label' => $text( $answer, 'label' ), 'type' => $text( $answer, 'type' ), 'value' => $text( $answer, 'value' ) ], $data['answers'] ) ),
		];
	}

	/** @param Answer $answer */
	public static function text( array $answer ): string {
		return 'consent' !== $answer['type'] ? $answer['value'] : ( '1' === $answer['value'] ? __( 'Yes', 'goo1-builder' ) : __( 'No', 'goo1-builder' ) );
	}

	/* ---------- deleting ---------- */

	public static function schedule(): void {
		wp_clear_scheduled_hook( self::CLEAN );
		if ( (int) get_option( self::DAYS, 0 ) > 0 ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', self::CLEAN );
		}
	}

	/** Deletes entries older than the settings allow, for good. */
	public function clean(): void {
		$days = (int) get_option( self::DAYS, 0 );
		if ( $days < 1 ) {
			return;
		}
		$old = $this->ids( [ 'date_query' => [ [ 'column' => 'post_date_gmt', 'before' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ] ] ], 500 );
		foreach ( $old as $id ) {
			wp_delete_post( $id, true );
		}
		if ( 500 === count( $old ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CLEAN );
		}
	}

	/**
	 * @param array<string, mixed> $query
	 * @return list<int>
	 */
	private function ids( array $query, int $number, int $page = 1 ): array {
		return array_values( array_filter( get_posts( $query + [ 'post_type' => self::TYPE, 'post_status' => [ self::UNREAD, self::READ, 'trash' ], 'numberposts' => $number, 'paged' => $page, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids' ] ), 'is_int' ) );
	}

	/**
	 * Entries where somebody gave this email address.
	 *
	 * @return list<int>
	 */
	private function of( string $email, int $page ): array {
		global $wpdb;
		$like  = '%' . $wpdb->esc_like( '"type":"email","value":' . wp_json_encode( trim( $email ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '%';
		$where = fn( string $sql ): string => $sql . $wpdb->prepare( " AND {$wpdb->posts}.post_content LIKE %s", $like );
		add_filter( 'posts_where', $where );
		try {
			return $this->ids( [ 'suppress_filters' => false ], self::BATCH, $page );
		} finally {
			remove_filter( 'posts_where', $where );
		}
	}

	/** @return array{data: list<array<string, mixed>>, done: bool} */
	public function personal_data( string $email, int $page = 1 ): array {
		$ids  = $this->of( $email, $page );
		$data = [];
		foreach ( $ids as $id ) {
			$entry = self::read( get_post( $id ) );
			$data[] = [
				'group_id'    => 'gwb-entries',
				'group_label' => __( 'Form entries', 'goo1-builder' ),
				'item_id'     => "gwb-entry-$id",
				'data'        => [
					[ 'name' => __( 'Date', 'goo1-builder' ), 'value' => get_the_date( '', $id ) . ' ' . get_the_time( '', $id ) ],
					...array_map( fn( $answer ) => [ 'name' => $answer['label'], 'value' => self::text( $answer ) ], $entry['answers'] ?? [] ),
				],
			];
		}
		return [ 'data' => $data, 'done' => count( $ids ) < self::BATCH ];
	}

	/** @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool} */
	public function erase( string $email ): array {
		// Always the first ones, the others move up.
		$ids  = $this->of( $email, 1 );
		$gone = array_filter( $ids, fn( $id ) => (bool) wp_delete_post( $id, true ) );
		$kept = count( $gone ) < count( $ids );
		return [ 'items_removed' => (bool) $gone, 'items_retained' => $kept, 'messages' => [], 'done' => $kept || count( $ids ) < self::BATCH ];
	}

	public function policy(): void {
		$days = (int) get_option( self::DAYS, 0 );
		$text = __( 'When you send a form on this website, we receive your entries by email and store them on this website so that we can answer. We store neither your IP address nor your browser with them.', 'goo1-builder' )
			/* translators: %s: number of days */
			. ( $days > 0 ? ' ' . sprintf( _n( 'Stored entries are deleted after %s day.', 'Stored entries are deleted after %s days.', $days, 'goo1-builder' ), number_format_i18n( $days ) ) : '' );
		wp_add_privacy_policy_content( 'Bricks', '<p>' . esc_html( $text ) . '</p>' );
	}

	/* ---------- list ---------- */

	/** Shows the number of new entries in the menu. */
	public function bubble(): void {
		global $submenu;
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$new = (int) ( wp_count_posts( self::TYPE )->{ self::UNREAD } ?? 0 );
		foreach ( $new && isset( $submenu[ Start::MENU ] ) ? $submenu[ Start::MENU ] : [] as $i => $item ) {
			if ( 'edit.php?post_type=' . self::TYPE === $item[2] ) {
				$submenu[ Start::MENU ][ $i ][0] .= ' <span class="awaiting-mod">' . number_format_i18n( $new ) . '</span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- there is no function for it
			}
		}
	}

	/**
	 * @param array<string, string> $columns
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		return [
			'cb'          => $columns['cb'] ?? '',
			'title'       => __( 'Entry', 'goo1-builder' ),
			'gwb_message' => __( 'Message', 'goo1-builder' ),
			'gwb_page'    => __( 'Page', 'goo1-builder' ),
			'gwb_mail'    => __( 'Email', 'goo1-builder' ),
			'date'        => __( 'Date', 'goo1-builder' ),
		];
	}

	public function column( string $column, int $id ): void {
		$entry = self::read( get_post( $id ) );
		if ( ! $entry ) {
			return;
		}
		if ( 'gwb_message' === $column ) {
			$rest = array_slice( array_filter( array_map( self::text( ... ), $entry['answers'] ), fn( $text ) => '' !== $text ), 2 );
			echo esc_html( wp_html_excerpt( implode( ' · ', $rest ), 140, '…' ) );
		} elseif ( 'gwb_page' === $column ) {
			echo esc_html( self::page_name( $entry ) );
		} elseif ( 'gwb_mail' === $column ) {
			echo $entry['mailed'] ? esc_html__( 'Sent', 'goo1-builder' ) : '<strong>' . esc_html__( 'Not sent', 'goo1-builder' ) . '</strong>';
		}
	}

	/** @param Entry $entry */
	private static function page_name( array $entry ): string {
		$title = get_the_title( (int) $entry['form'] );
		return '' !== $title ? $title : (string) wp_parse_url( $entry['page'], PHP_URL_PATH );
	}

	/**
	 * @param array<string, string> $actions
	 * @return array<string, string>
	 */
	public function actions( array $actions, \WP_Post $post ): array {
		if ( self::TYPE !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'] );
		if ( isset( $actions['edit'] ) ) {
			$actions['edit'] = sprintf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $post->ID ) ), esc_html__( 'Show', 'goo1-builder' ) );
		}
		return $actions;
	}

	/**
	 * @param array<string, string> $actions
	 * @return array<string, string>
	 */
	public function bulk( array $actions ): array {
		unset( $actions['edit'] );
		return 'trash' === ( $_GET['post_status'] ?? '' ) ? $actions : [ self::READ => __( 'Mark as read', 'goo1-builder' ), self::UNREAD => __( 'Mark as new', 'goo1-builder' ) ] + $actions;
	}

	/** @param array<int|string> $ids */
	public function handle_bulk( string $back, string $action, array $ids ): string {
		if ( in_array( $action, [ self::READ, self::UNREAD ], true ) ) {
			foreach ( array_map( 'intval', $ids ) as $id ) {
				$this->mark( $id, $action );
			}
		}
		return $back;
	}

	private function mark( int $id, string $status ): void {
		$post = get_post( $id );
		if ( $post && self::TYPE === $post->post_type && current_user_can( 'edit_post', $id ) && in_array( $post->post_status, [ self::READ, self::UNREAD ], true ) && $status !== $post->post_status ) {
			Pages::unfiltered( fn() => wp_update_post( [ 'ID' => $id, 'post_status' => $status ] ) );
		}
	}

	/** A choice of pages above the list, and the button for the export. */
	public function filter( string $type ): void {
		global $wpdb;
		if ( self::TYPE !== $type || ! current_user_can( self::CAP ) ) {
			return;
		}
		$chosen = (int) ( $_GET['gwb_page'] ?? 0 );
		$pages  = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_parent FROM $wpdb->posts WHERE post_type = %s AND post_parent > 0 LIMIT 200", self::TYPE ) ) );
		_prime_post_caches( $pages, false, false );
		echo '<select name="gwb_page" aria-label="' . esc_attr__( 'Page', 'goo1-builder' ) . '"><option value="0">' . esc_html__( 'All pages', 'goo1-builder' ) . '</option>';
		foreach ( $pages as $id ) {
			printf( '<option value="%d" %s>%s</option>', (int) $id, selected( $chosen, $id, false ), esc_html( get_the_title( $id ) ?: "#$id" ) );
		}
		echo '</select>';
		$url = add_query_arg( [ 'action' => self::EXPORT, 'gwb_page' => $chosen ], admin_url( 'admin-post.php' ) );
		echo '<a class="button" style="float:right;margin:0 0 0 6px" href="' . esc_url( wp_nonce_url( $url, self::EXPORT ) ) . '">' . esc_html__( 'Export as CSV', 'goo1-builder' ) . '</a>';
	}

	public function filtered( \WP_Query $query ): void {
		$page = (int) ( $_GET['gwb_page'] ?? 0 );
		if ( $page && $query->is_main_query() && self::TYPE === $query->get( 'post_type' ) ) {
			$query->set( 'post_parent', $page );
		}
	}

	/* ---------- one entry ---------- */

	public function boxes( \WP_Post $post ): void {
		remove_meta_box( 'submitdiv', self::TYPE, 'side' );
		remove_meta_box( 'slugdiv', self::TYPE, 'normal' );
		add_meta_box( 'gwb-entry', __( 'Answers', 'goo1-builder' ), [ $this, 'show' ], self::TYPE, 'normal', 'high' );
		$this->mark( $post->ID, self::READ );
	}

	public function show( \WP_Post $post ): void {
		$entry = self::read( $post );
		if ( ! $entry ) {
			return;
		}
		$rows = array_map( fn( $answer ) => [ $answer['label'], $this->value( $answer ) ], $entry['answers'] );
		$rows[] = [ __( 'Date', 'goo1-builder' ), esc_html( get_the_date( '', $post ) . ' ' . get_the_time( '', $post ) ) ];
		$rows[] = [ __( 'Page', 'goo1-builder' ), '<a href="' . esc_url( $entry['page'] ) . '">' . esc_html( self::page_name( $entry ) ) . '</a>' ];
		$rows[] = [ __( 'Email', 'goo1-builder' ), esc_html( $entry['mailed'] ? __( 'Sent', 'goo1-builder' ) : __( 'Not sent. Check whether this website can send email.', 'goo1-builder' ) ) ];
		echo '<table class="widefat striped" style="border:0"><tbody>';
		foreach ( $rows as [ $label, $html ] ) {
			echo '<tr><th scope="row" style="width:25%">' . esc_html( $label ) . '</th><td style="overflow-wrap:anywhere">' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above
		}
		echo '</tbody></table><p><a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . self::TYPE ) ) . '">' . esc_html__( 'All entries', 'goo1-builder' ) . '</a> ';
		if ( current_user_can( 'delete_post', $post->ID ) ) {
			echo '<a class="button button-link-delete" href="' . esc_url( (string) get_delete_post_link( $post->ID ) ) . '">' . esc_html__( 'Move to trash', 'goo1-builder' ) . '</a>';
		}
		echo '</p>';
	}

	/** @param Answer $answer */
	private function value( array $answer ): string {
		$text = self::text( $answer );
		return match ( true ) {
			'' === $text                                             => '–',
			'email' === $answer['type'] && false !== is_email( $text ) => '<a href="' . esc_url( "mailto:$text" ) . '">' . esc_html( $text ) . '</a>',
			'phone' === $answer['type']                              => '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $text ) ) . '">' . esc_html( $text ) . '</a>',
			default                                                  => nl2br( esc_html( $text ) ),
		};
	}

	/* ---------- export ---------- */

	public function export(): void {
		check_admin_referer( self::EXPORT );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to read form entries.', 'goo1-builder' ), 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="form-entries-' . wp_date( 'Y-m-d' ) . '.csv"' );
		echo self::csv( (int) ( $_GET['gwb_page'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- a file, not a page
		exit;
	}

	/** All entries, one per line. Fields with the same name share a column. */
	public static function csv( int $page = 0 ): string {
		$labels = [];
		$rows   = [];
		$number = 1;
		do {
			$posts = get_posts( [ 'post_type' => self::TYPE, 'post_status' => [ self::UNREAD, self::READ ], 'numberposts' => 500, 'paged' => $number++, 'orderby' => 'ID', 'order' => 'ASC', 'update_post_meta_cache' => false, 'update_post_term_cache' => false ] + ( $page ? [ 'post_parent' => $page ] : [] ) );
			foreach ( $posts as $post ) {
				$entry = self::read( $post );
				$row   = [];
				foreach ( $entry['answers'] ?? [] as $answer ) {
					$name = '' !== $answer['label'] ? $answer['label'] : $answer['key'];
					for ( $i = 2, $label = $name; isset( $row[ $label ] ); $i++ ) {
						$label = "$name ($i)";
					}
					$row[ $label ]    = self::text( $answer );
					$labels[ $label ] = true;
				}
				$rows[] = [ $post->post_date, $entry ? self::page_name( $entry ) : '', $row ];
			}
		} while ( 500 === count( $posts ) );
		$file = fopen( 'php://temp', 'w+' );
		if ( ! $file ) {
			return '';
		}
		// The mark tells Excel that the file is UTF-8.
		fwrite( $file, "\xEF\xBB\xBF" );
		$names = array_map( 'strval', array_keys( $labels ) );
		fputcsv( $file, array_map( self::cell( ... ), [ __( 'Date', 'goo1-builder' ), __( 'Page', 'goo1-builder' ), ...$names ] ), ',', '"', '' );
		foreach ( $rows as [ $date, $title, $row ] ) {
			fputcsv( $file, array_map( self::cell( ... ), [ $date, $title, ...array_map( fn( $name ) => $row[ $name ] ?? '', $names ) ] ), ',', '"', '' );
		}
		rewind( $file );
		return (string) stream_get_contents( $file );
	}

	/** A spreadsheet would run a cell that starts like a formula. Phone numbers may stay. */
	private static function cell( string $text ): string {
		return preg_match( '/^[=@\t\r]|^[+-](?![0-9 ().\/-]*$)/', $text ) ? "'$text" : $text;
	}
}
