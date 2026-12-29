<?php

namespace Goo1\Builder;

use Goo1\Builder\Updater\Updater;

/** Settings page. For now it only holds the update channel. */
final class Settings {

	public const CHANNEL = 'gwb_update_channel';

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_action( 'admin_init', [ $this, 'settings' ] );
		// A new channel must not wait for the next scheduled check.
		add_action( 'update_option_' . self::CHANNEL, [ Updater::class, 'forget' ] );
		add_action( 'add_option_' . self::CHANNEL, [ Updater::class, 'forget' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), [ $this, 'link' ] );
	}

	/** Whoever installed a preview gets the next one too. Otherwise that website would never see an update. */
	public static function channel(): string {
		return (string) get_option( self::CHANNEL, str_contains( get_file_data( PLUGIN_FILE, [ 'Version' ] )[0], '-' ) ? 'beta' : 'stable' );
	}

	public function menu(): void {
		add_options_page( 'Bricks', 'Bricks', 'manage_options', 'goo1-builder', [ $this, 'page' ] );
	}

	public function settings(): void {
		register_setting( 'goo1-builder', self::CHANNEL, [
			'type'              => 'string',
			'default'           => 'stable',
			'sanitize_callback' => static fn( $value ): string => 'beta' === $value ? 'beta' : 'stable',
		] );
		register_setting( 'goo1-builder', Site::option(), [ 'type' => 'array', 'default' => [], 'sanitize_callback' => [ Site::class, 'clean' ] ] );
		register_setting( 'goo1-builder', 'gwb_meta_keys', [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'goo1-builder', Access::ROLES, [
			'type'              => 'array',
			'default'           => [],
			'sanitize_callback' => static fn( $value ): array => array_values( array_intersect( array_filter( (array) $value, 'is_string' ), array_keys( self::roles() ) ) ),
		] );
		register_setting( 'goo1-builder', Entries::ROLES, [
			'type'              => 'array',
			'default'           => [],
			'sanitize_callback' => static fn( $value ): array => array_values( array_intersect( array_filter( (array) $value, 'is_string' ), array_keys( self::roles() ) ) ),
		] );
		register_setting( 'goo1-builder', Entries::DAYS, [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => static fn( $value ): int => min( 36500, absint( $value ) ) ] );
	}

	/**
	 * Administrators always have the whole editor, so only the other roles that can edit pages are offered.
	 *
	 * @return array<string, string>
	 */
	private static function roles(): array {
		$roles = array_filter( wp_roles()->roles, fn( $role ) => ! empty( $role['capabilities']['edit_posts'] ) && empty( $role['capabilities']['edit_theme_options'] ) );
		return array_map( fn( $role ) => translate_user_role( $role['name'] ), $roles );
	}

	/**
	 * @param array<string,string> $links
	 * @return array<string,string>
	 */
	public function link( array $links ): array {
		$link = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'options-general.php?page=goo1-builder' ) ), esc_html__( 'Settings', 'goo1-builder' ) );
		return [ 'settings' => $link ] + $links;
	}

	public function page(): void {
		$channel  = self::channel();
		$sections = get_posts( [ 'post_type' => Parts::TYPE, 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ] );
		?>
		<div class="wrap">
			<h1>Bricks</h1>
			<form action="options.php" method="post">
				<?php settings_fields( 'goo1-builder' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Updates', 'goo1-builder' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Updates', 'goo1-builder' ); ?></legend>
								<label><input type="radio" name="<?php echo esc_attr( self::CHANNEL ); ?>" value="stable" <?php checked( $channel, 'stable' ); ?>> <?php esc_html_e( 'Stable versions', 'goo1-builder' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( self::CHANNEL ); ?>" value="beta" <?php checked( $channel, 'beta' ); ?>> <?php esc_html_e( 'Preview versions too', 'goo1-builder' ); ?></label>
								<p class="description"><?php esc_html_e( 'Preview versions can contain bugs. Use them on test sites only.', 'goo1-builder' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Whole editor for', 'goo1-builder' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Whole editor for', 'goo1-builder' ); ?></legend>
								<?php foreach ( self::roles() as $role => $name ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( Access::ROLES ); ?>[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, (array) get_option( Access::ROLES, [] ), true ) ); ?>> <?php echo esc_html( $name ); ?></label><br>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Administrators always have it. All others change only texts, links and images on pages they may edit, so they cannot break the layout.', 'goo1-builder' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Form entries', 'goo1-builder' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Form entries', 'goo1-builder' ); ?></legend>
								<p><?php esc_html_e( 'Administrators read and delete entries. These roles may too:', 'goo1-builder' ); ?></p>
								<?php foreach ( self::roles() as $role => $name ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( Entries::ROLES ); ?>[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, (array) get_option( Entries::ROLES, [] ), true ) ); ?>> <?php echo esc_html( $name ); ?></label><br>
								<?php endforeach; ?>
								<p><label for="gwb-days"><?php esc_html_e( 'Delete entries after this many days:', 'goo1-builder' ); ?></label>
								<input type="number" class="small-text" id="gwb-days" name="<?php echo esc_attr( Entries::DAYS ); ?>" min="0" max="36500" value="<?php echo (int) get_option( Entries::DAYS, 0 ); ?>"></p>
								<p class="description"><?php esc_html_e( '0 keeps them until somebody deletes them. Entries are personal data, so keep them only as long as you need them.', 'goo1-builder' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="gwb-meta"><?php esc_html_e( 'Custom fields', 'goo1-builder' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="gwb-meta" name="gwb_meta_keys" value="<?php echo esc_attr( (string) get_option( 'gwb_meta_keys', '' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Names of custom fields that may be shown on the website, separated by commas. The editor then offers them as dynamic values.', 'goo1-builder' ); ?></p>
						</td>
					</tr>
				</table>
				<h2 id="gwb-places"><?php esc_html_e( 'Parts of the website', 'goo1-builder' ); ?></h2>
				<p><?php esc_html_e( 'Sections made with Bricks can replace the header, the footer and the templates of the theme.', 'goo1-builder' ); ?></p>
				<table class="form-table" role="presentation">

					<?php foreach ( Site::places() as $place => $name ) : ?>
						<?php $assigned = Site::section( $place ); ?>
						<tr>
							<th scope="row"><label for="gwb-<?php echo esc_attr( $place ); ?>"><?php echo esc_html( $name ); ?></label></th>
							<td>
								<select id="gwb-<?php echo esc_attr( $place ); ?>" name="<?php echo esc_attr( Site::option() . "[$place]" ); ?>">
									<option value="0"><?php esc_html_e( 'From the theme', 'goo1-builder' ); ?></option>
									<?php foreach ( $sections as $section ) : ?>
										<option value="<?php echo (int) $section->ID; ?>" <?php selected( $assigned, $section->ID ); ?>><?php echo esc_html( $section->post_title ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php if ( $assigned ) : ?>
									<a class="button" href="<?php echo esc_url( Editor::url( $assigned ) ); ?>"><?php esc_html_e( 'Edit with Bricks', 'goo1-builder' ); ?></a>
								<?php else : ?>
									<a class="button" href="<?php echo esc_url( Site::create_url( $place ) ); ?>"><?php esc_html_e( 'Create', 'goo1-builder' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
