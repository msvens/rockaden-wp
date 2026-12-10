<?php
/**
 * Rockaden Theme — Membership settings.
 *
 * Everything that configures the membership form and its info letters, on a
 * page of its own under the Membership menu: who is notified, the school list,
 * birth date or personnummer, which letter goes to whom, and the letters'
 * placeholder values.
 *
 * Stored in an option of its own, not in rockaden_theme_options. Both settings
 * pages rebuild their option from scratch on save, so sharing one option would
 * mean each save had to carry the other page's values along — and silently
 * wipe them the first time someone forgot.
 *
 * @package Rockaden_Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Membership settings: option, copy-over from the theme option, admin page.
 */
class Rockaden_Theme_Membership_Settings {

	public const OPTION_KEY = 'rockaden_membership_options';

	public const PAGE_SLUG = 'rockaden-membership-settings';

	private const SAVE_ACTION = 'rockaden_save_membership_settings';

	/** Signs the "saved" redirect flag, so a crafted URL cannot fake the notice. */
	private const SAVED_NOTICE_ACTION = 'rockaden_membership_settings_saved';

	/**
	 * Changing these redirects personal data (the recipient) and decides what
	 * the form collects, so administrators only, like the theme settings.
	 */
	public const CAPABILITY = 'manage_options';

	/**
	 * Where these settings lived before (rockaden_theme_options) => key here.
	 * Read once, by get(), when this option does not exist yet.
	 */
	private const LEGACY_KEYS = [
		'membership_email'    => 'email',
		'membership_schools'  => 'schools',
		'membership_id_field' => 'id_field',
		'membership_letters'  => 'letters',
		'letter_values'       => 'letter_values',
	];

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return [
			// Where requests are emailed. Empty falls back to the theme's
			// feedback recipient; both empty turns notifications off.
			'email'         => '',
			// One school per line; feeds the Skolschack dropdown. Requests store
			// the school's name as text, so editing the list breaks nothing.
			'schools'       => '',
			// 'birthdate' or 'personnummer': which one the form collects.
			'id_field'      => 'birthdate',
			// Info letters: locale => [ 'default' | category slug => letter ID ].
			// A missing slot means none (a category then uses the default). See
			// Rockaden_Theme_Info_Letter::resolve().
			'letters'       => [],
			// Placeholder values for the letters, one "name = value" per line.
			'letter_values' => '',
		];
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * The first time it runs on a site, the settings are copied over from the
	 * theme option, where they used to live, so an update needs no manual step.
	 * The old keys are left in the theme option until its next save; nothing
	 * reads them.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION_KEY, false );
		if ( false === $saved ) {
			$saved = self::copy_from_theme_options();
			add_option( self::OPTION_KEY, $saved );
		}
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : [] );
	}

	/**
	 * The membership settings as they were stored in the theme option.
	 *
	 * @return array<string, mixed>
	 */
	private static function copy_from_theme_options(): array {
		$theme  = get_option( Rockaden_Theme_Settings::OPTION_KEY, [] );
		$copied = [];
		if ( is_array( $theme ) ) {
			foreach ( self::LEGACY_KEYS as $old => $new ) {
				if ( array_key_exists( $old, $theme ) ) {
					$copied[ $new ] = $theme[ $old ];
				}
			}
		}
		return $copied;
	}

	/*
	---------------------------------------------------------------------
	 * Admin page
	 * -------------------------------------------------------------------
	*/

	/**
	 * Wire the hooks. Called once from functions.php.
	 */
	public static function hooks(): void {
		add_action( 'admin_menu', [ self::class, 'register_page' ] );
		add_action( 'admin_post_' . self::SAVE_ACTION, [ self::class, 'handle_save' ] );
	}

	/**
	 * The page's URL.
	 *
	 * @param array<string, string> $args Extra query arguments.
	 */
	public static function url( array $args = [] ): string {
		return add_query_arg(
			array_merge(
				[
					'post_type' => Rockaden_Theme_Membership::POST_TYPE,
					'page'      => self::PAGE_SLUG,
				],
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Add "Settings" under the Membership menu.
	 */
	public static function register_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . Rockaden_Theme_Membership::POST_TYPE,
			__( 'Membership settings', 'rockaden-theme' ),
			__( 'Settings', 'rockaden-theme' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			[ self::class, 'render_page' ]
		);
	}

	/**
	 * Save the form (admin-post). Every key is set here: the option is rebuilt
	 * from the form, so a key left out would be lost.
	 */
	public static function handle_save(): void {
		check_admin_referer( self::SAVE_ACTION );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'rockaden-theme' ), 403 );
		}

		$options = [];

		$options['email']   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$options['schools'] = implode(
			"\n",
			Rockaden_Theme_Membership::parse_lines( sanitize_textarea_field( wp_unslash( $_POST['schools'] ?? '' ) ) )
		);

		$id_field            = sanitize_key( wp_unslash( $_POST['id_field'] ?? 'birthdate' ) );
		$options['id_field'] = 'personnummer' === $id_field ? 'personnummer' : 'birthdate';

		// Info letters: IDs of existing letters are kept, published or not (a
		// trashed one too). An unpublished one is not sent (resolve() checks),
		// and the page warns about it instead of dropping the choice on save.
		$letters            = isset( $_POST['letters'] ) && is_array( $_POST['letters'] )
			? map_deep( wp_unslash( $_POST['letters'] ), 'absint' )
			: [];
		$options['letters'] = [];
		foreach ( Rockaden_Theme_I18n::ALLOWED as $locale ) {
			foreach ( array_merge( [ 'default' ], Rockaden_Theme_Membership::CATEGORIES ) as $slot ) {
				$id = (int) ( $letters[ $locale ][ $slot ] ?? 0 );
				if ( Rockaden_Theme_Info_Letter::POST_TYPE === get_post_type( $id ) ) {
					$options['letters'][ $locale ][ $slot ] = $id;
				}
			}
		}

		// Kept as typed, lines that are not "name = value" included: the page
		// points those out, so a typo is fixed rather than silently lost.
		$options['letter_values'] = implode(
			"\n",
			Rockaden_Theme_Membership::parse_lines( sanitize_textarea_field( wp_unslash( $_POST['letter_values'] ?? '' ) ) )
		);

		update_option( self::OPTION_KEY, $options );

		wp_safe_redirect(
			self::url(
				[
					'updated'  => '1',
					'_wpnonce' => wp_create_nonce( self::SAVED_NOTICE_ACTION ),
				]
			)
		);
		exit;
	}

	/**
	 * Render the settings page.
	 */
	public static function render_page(): void {
		$options  = self::get();
		$theme    = Rockaden_Theme_Settings::get_options();
		$feedback = (string) ( $theme['feedback_email'] ?? '' );

		$just_saved = isset( $_GET['updated'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::SAVED_NOTICE_ACTION );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Membership settings', 'rockaden-theme' ); ?></h1>

			<?php if ( $just_saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'rockaden-theme' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>

				<h2><?php esc_html_e( 'Membership form', 'rockaden-theme' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Settings for the Membership Form block. Requests are always saved under Membership, where editors mark them handled.', 'rockaden-theme' ); ?></p>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="rc-ms-email"><?php esc_html_e( 'Recipient email', 'rockaden-theme' ); ?></label></th>
						<td>
							<input type="email" id="rc-ms-email" name="email" value="<?php echo esc_attr( (string) $options['email'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $feedback ?: 'info@example.com' ); ?>" />
							<p class="description"><?php esc_html_e( 'Where requests are emailed. Leave empty to use the Feedback recipient (Appearance → Rockaden). If both are empty, no notification is sent.', 'rockaden-theme' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rc-ms-schools"><?php esc_html_e( 'Schools', 'rockaden-theme' ); ?></label></th>
						<td>
							<textarea id="rc-ms-schools" name="schools" rows="8" class="large-text"><?php echo esc_textarea( (string) $options['schools'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One school per line, offered in the Skolschack dropdown. Leave empty to let people type the school name instead.', 'rockaden-theme' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Identify the member by', 'rockaden-theme' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="id_field" value="birthdate" <?php checked( $options['id_field'], 'birthdate' ); ?> /> <?php esc_html_e( 'Birth date', 'rockaden-theme' ); ?></label><br />
								<label><input type="radio" name="id_field" value="personnummer" <?php checked( $options['id_field'], 'personnummer' ); ?> /> <?php esc_html_e( 'Full personnummer', 'rockaden-theme' ); ?></label>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Collect only what the member register needs. A personnummer is shown in the admin only, never in the notification email.', 'rockaden-theme' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Info letters', 'rockaden-theme' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Sent below the confirmation to someone who applies, in the language they used the site in. A category without its own letter gets the default; with no default either, only the short confirmation is sent. Never a letter in the other language.', 'rockaden-theme' ); ?>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Rockaden_Theme_Info_Letter::POST_TYPE ) ); ?>"><?php esc_html_e( 'Write letters', 'rockaden-theme' ); ?></a>
				</p>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Letters', 'rockaden-theme' ); ?></th>
						<td>
							<?php self::render_letter_table( $options ); ?>
							<p class="description"><?php esc_html_e( 'Only published letters are listed.', 'rockaden-theme' ); ?></p>
							<?php self::render_letter_warnings( $options ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rc-ms-values"><?php esc_html_e( 'Letter values', 'rockaden-theme' ); ?></label></th>
						<td>
							<?php self::render_value_warnings( (string) $options['letter_values'] ); ?>
							<textarea id="rc-ms-values" name="letter_values" rows="5" class="large-text code" placeholder="fee = 940 kr"><?php echo esc_textarea( (string) $options['letter_values'] ); ?></textarea>
							<p class="description">
								<?php
								echo wp_kses(
									__( 'One <code>name = value</code> per line; write <code>{name}</code> in a letter to insert the value. Names use a–z, 0–9 and _. Change a fee or a date here once instead of in every letter. <code>{school}</code> is built in: the applicant\'s school when it is one from the Schools list, otherwise "your school".', 'rockaden-theme' ),
									[ 'code' => [] ]
								);
								?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * The info letter table: Swedish and English columns, a default row and
	 * one row per membership category, each a select of published letters.
	 *
	 * @param array<string, mixed> $options Current settings.
	 */
	private static function render_letter_table( array $options ): void {
		$letters = Rockaden_Theme_Info_Letter::all_published();
		$map     = is_array( $options['letters'] ) ? $options['letters'] : [];
		$rows    = [ 'default' => __( 'Default', 'rockaden-theme' ) ];
		foreach ( Rockaden_Theme_Membership::CATEGORIES as $category ) {
			$rows[ $category ] = Rockaden_Theme_Membership::category_label( $category );
		}
		$columns = [
			'sv_SE' => __( 'Swedish', 'rockaden-theme' ),
			'en_US' => __( 'English', 'rockaden-theme' ),
		];
		?>
		<table class="widefat striped" style="max-width:40rem">
			<thead>
				<tr>
					<th></th>
					<?php foreach ( $columns as $label ) : ?>
						<th><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $rows as $slot => $row_label ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $row_label ); ?></th>
					<?php foreach ( array_keys( $columns ) as $locale ) : ?>
						<?php $current = (int) ( $map[ $locale ][ $slot ] ?? 0 ); ?>
						<td>
							<select name="<?php echo esc_attr( 'letters[' . $locale . '][' . $slot . ']' ); ?>" aria-label="<?php echo esc_attr( $row_label . ', ' . $columns[ $locale ] ); ?>">
								<option value="0"><?php echo esc_html( 'default' === $slot ? __( '— None —', 'rockaden-theme' ) : __( '— Use default —', 'rockaden-theme' ) ); ?></option>
								<?php foreach ( $letters as $letter ) : ?>
									<option value="<?php echo esc_attr( (string) $letter->ID ); ?>" <?php selected( $current, $letter->ID ); ?>><?php echo esc_html( get_the_title( $letter ) ); ?></option>
								<?php endforeach; ?>
								<?php if ( $current && ! Rockaden_Theme_Info_Letter::published( $current ) && get_post( $current ) ) : ?>
									<option value="<?php echo esc_attr( (string) $current ); ?>" selected>
										<?php
										/* translators: %s: letter title. */
										echo esc_html( sprintf( __( '%s (not published)', 'rockaden-theme' ), get_the_title( $current ) ) );
										?>
									</option>
								<?php endif; ?>
							</select>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Warn about chosen letters that will not be sent: unpublished (back to
	 * draft, or trashed) or deleted. The applicant then gets the plain
	 * receipt, which is easy to miss otherwise.
	 *
	 * @param array<string, mixed> $options Current options.
	 */
	private static function render_letter_warnings( array $options ): void {
		$map      = is_array( $options['letters'] ) ? $options['letters'] : [];
		$names    = [
			'sv_SE' => __( 'Swedish', 'rockaden-theme' ),
			'en_US' => __( 'English', 'rockaden-theme' ),
		];
		$warnings = [];
		foreach ( $map as $locale => $slots ) {
			foreach ( (array) $slots as $slot => $id ) {
				$id = (int) $id;
				if ( Rockaden_Theme_Info_Letter::published( $id ) ) {
					continue;
				}
				$row        = 'default' === $slot ? __( 'Default', 'rockaden-theme' ) : Rockaden_Theme_Membership::category_label( (string) $slot );
				$where      = $row . ' · ' . ( $names[ $locale ] ?? (string) $locale );
				$warnings[] = get_post( $id )
					/* translators: 1: letter title, 2: row and language, e.g. "Default · Swedish". */
					? sprintf( __( '"%1$s" (%2$s) is not published, so it is not sent. Publish it or choose another letter.', 'rockaden-theme' ), get_the_title( $id ), $where )
					/* translators: %s: row and language, e.g. "Default · Swedish". */
					: sprintf( __( 'The letter chosen for %s no longer exists. Choose another one.', 'rockaden-theme' ), $where );
			}
		}
		foreach ( $warnings as $warning ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $warning ) . '</p></div>';
		}
	}

	/**
	 * Point out lines of the values field that are not used.
	 *
	 * @param string $text The values setting.
	 */
	private static function render_value_warnings( string $text ): void {
		$invalid = Rockaden_Theme_Info_Letter::invalid_value_lines( $text );
		if ( ! $invalid ) {
			return;
		}
		?>
		<div class="notice notice-warning inline">
			<p><?php esc_html_e( 'These lines are not used, because they are not "name = value" with a name of a–z, 0–9 and _ only:', 'rockaden-theme' ); ?></p>
			<ul style="list-style:disc;margin-left:2em">
				<?php foreach ( $invalid as $line ) : ?>
					<li><code><?php echo esc_html( $line ); ?></code></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}
}
