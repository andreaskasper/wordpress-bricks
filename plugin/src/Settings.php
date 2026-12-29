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

	public function menu(): void {
		add_options_page( 'Bricks', 'Bricks', 'manage_options', 'goo1-builder', [ $this, 'page' ] );
	}

	public function settings(): void {
		register_setting( 'goo1-builder', self::CHANNEL, [
			'type'              => 'string',
			'default'           => 'stable',
			'sanitize_callback' => static fn( $value ): string => 'beta' === $value ? 'beta' : 'stable',
		] );
		register_setting( 'goo1-builder', Access::ROLES, [
			'type'              => 'array',
			'default'           => [],
			'sanitize_callback' => static fn( $value ): array => array_values( array_intersect( array_filter( (array) $value, 'is_string' ), array_keys( self::roles() ) ) ),
		] );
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
		$channel = get_option( self::CHANNEL, 'stable' );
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
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
