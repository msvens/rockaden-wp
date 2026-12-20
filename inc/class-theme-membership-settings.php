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
			'email'          => '',
			// One school per line; feeds the Skolschack dropdown. Requests store
			// the school's name as text, so editing the list breaks nothing.
			'schools'        => '',
			// 'birthdate' or 'personnummer': which one the form collects.
			'id_field'       => 'birthdate',
			// Info letters: locale => [ 'default' | category slug | 'leave' => letter ID ].
			// A missing slot means none (a category then uses the default; leave
			// does not). See Rockaden_Theme_Info_Letter::resolve() and resolve_leave().
			'letters'        => [],
			// A school's own letter, ahead of the Skolschack one:
			// school name => [ locale => letter ID ].
			'school_letters' => [],
			// The letters' tags: [ [ 'name' => …, 'sv' => …, 'en' => … ], … ].
			// An empty English value means the Swedish one is used in English too.
			'tags'           => [],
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
		$saved = is_array( $saved ) ? $saved : [];
		// Before the tags table, the values were "name = value" lines in a
		// textarea, Swedish only. Read them as tags until the page is saved.
		if ( ! isset( $saved['tags'] ) && is_string( $saved['letter_values'] ?? null ) ) {
			$saved['tags'] = self::tags_from_lines( $saved['letter_values'] );
		}
		unset( $saved['letter_values'] );
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Tags from the old "name = value" lines, as Swedish values. A line
	 * without "=" becomes a tag with that line as its (invalid) name, so the
	 * page shows it instead of losing it.
	 *
	 * @param string $text The old textarea value.
	 * @return array<int, array{name: string, sv: string, en: string}>
	 */
	private static function tags_from_lines( string $text ): array {
		$tags = [];
		foreach ( Rockaden_Theme_Membership::parse_lines( $text ) as $line ) {
			$parts  = explode( '=', $line, 2 );
			$tags[] = [
				'name' => strtolower( trim( $parts[0] ) ),
				'sv'   => trim( $parts[1] ?? '' ),
				'en'   => '',
			];
		}
		return $tags;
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
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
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
	 * The script for the tags table, on this page only.
	 *
	 * @param string $hook_suffix The admin page being loaded.
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( ! str_ends_with( $hook_suffix, '_page_' . self::PAGE_SLUG ) ) {
			return;
		}
		$path = 'assets/js/membership-settings.js';
		wp_enqueue_script( 'rockaden-membership-settings', get_theme_file_uri( $path ), [], (string) filemtime( get_theme_file_path( $path ) ), true );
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
			foreach ( array_merge( [ 'default', Rockaden_Theme_Info_Letter::LEAVE_SLOT ], Rockaden_Theme_Membership::CATEGORIES ) as $slot ) {
				$id = (int) ( $letters[ $locale ][ $slot ] ?? 0 );
				if ( Rockaden_Theme_Info_Letter::POST_TYPE === get_post_type( $id ) ) {
					$options['letters'][ $locale ][ $slot ] = $id;
				}
			}
		}

		// A school's own letters, by the school's name. Kept for a school no
		// longer on the list (it may have been renamed): the page flags it.
		$options['school_letters'] = [];
		$posted                    = isset( $_POST['school_letters'] ) && is_array( $_POST['school_letters'] )
			? map_deep( wp_unslash( $_POST['school_letters'] ), 'sanitize_text_field' )
			: [];
		foreach ( $posted as $row ) {
			$school = is_array( $row ) ? (string) ( $row['school'] ?? '' ) : '';
			foreach ( Rockaden_Theme_I18n::ALLOWED as $locale ) {
				$id = absint( $row[ $locale ] ?? 0 );
				if ( '' !== $school && Rockaden_Theme_Info_Letter::POST_TYPE === get_post_type( $id ) ) {
					$options['school_letters'][ $school ][ $locale ] = $id;
				}
			}
		}

		// Tags: rows with nothing in them are dropped. A bad name is kept as
		// typed: the page points it out, so a typo is fixed rather than lost.
		$options['tags'] = [];
		$tags            = isset( $_POST['tags'] ) && is_array( $_POST['tags'] )
			? map_deep( wp_unslash( $_POST['tags'] ), 'sanitize_text_field' )
			: [];
		foreach ( $tags as $tag ) {
			$tag = [
				'name' => strtolower( (string) ( $tag['name'] ?? '' ) ),
				'sv'   => (string) ( $tag['sv'] ?? '' ),
				'en'   => (string) ( $tag['en'] ?? '' ),
			];
			if ( '' !== $tag['name'] || '' !== $tag['sv'] || '' !== $tag['en'] ) {
				$options['tags'][] = $tag;
			}
		}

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
					<?php esc_html_e( 'Someone who asks to leave gets the Leave letter when there is one, never the default. It is sent when the request arrives, before anyone has handled it.', 'rockaden-theme' ); ?>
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
						<th scope="row"><?php esc_html_e( 'Tags', 'rockaden-theme' ); ?></th>
						<td>
							<?php self::render_tag_warnings( $options['tags'] ); ?>
							<?php self::render_tag_table( $options['tags'] ); ?>
							<p class="description">
								<?php
								echo wp_kses(
									__( 'Write <code>{name}</code> in a letter to insert the value: in a Swedish letter the Swedish one, in an English letter the English one, or the Swedish one when that is empty. Names use a–z, 0–9 and _. Change a fee or a date here once instead of in every letter. <code>{school}</code> is built in: the applicant\'s school when it is one from the Schools list, otherwise "your school".', 'rockaden-theme' ),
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
	 * Swedish and English, by locale.
	 *
	 * @return array<string, string>
	 */
	private static function language_names(): array {
		return [
			'sv_SE' => __( 'Swedish', 'rockaden-theme' ),
			'en_US' => __( 'English', 'rockaden-theme' ),
		];
	}

	/**
	 * The rows of the letter table: a default row, one per category,
	 * one for requests to leave and, last, one per school (and per school no longer on the list that still
	 * has a letter). Last because the schools make a long list. Each row knows
	 * its field names and choices.
	 *
	 * @param array<string, mixed> $options Current settings.
	 * @return array<int, array{label: string, field: string, hidden: array<string, string>, current: array<string, int>, none: string, school: string}>
	 */
	private static function letter_rows( array $options ): array {
		$map     = is_array( $options['letters'] ) ? $options['letters'] : [];
		$by_name = is_array( $options['school_letters'] ) ? $options['school_letters'] : [];
		$current = static function ( array $per_locale ): array {
			$ids = [];
			foreach ( Rockaden_Theme_I18n::ALLOWED as $locale ) {
				$ids[ $locale ] = (int) ( $per_locale[ $locale ] ?? 0 );
			}
			return $ids;
		};
		$slot    = static function ( string $slot ) use ( $map ): array {
			$ids = [];
			foreach ( Rockaden_Theme_I18n::ALLOWED as $locale ) {
				$ids[ $locale ] = (int) ( $map[ $locale ][ $slot ] ?? 0 );
			}
			return $ids;
		};

		$rows = [
			[
				'label'   => __( 'Default', 'rockaden-theme' ),
				'field'   => 'letters[%s][default]',
				'hidden'  => [],
				'current' => $slot( 'default' ),
				'none'    => __( '— None —', 'rockaden-theme' ),
				'school'  => '',
			],
		];
		foreach ( Rockaden_Theme_Membership::CATEGORIES as $category ) {
			$rows[] = [
				'label'   => Rockaden_Theme_Membership::category_label( $category ),
				'field'   => 'letters[%s][' . $category . ']',
				'hidden'  => [],
				'current' => $slot( $category ),
				'none'    => __( '— Use default —', 'rockaden-theme' ),
				'school'  => '',
			];
		}
		$rows[] = [
			'label'   => Rockaden_Theme_Membership::kind_label( 'leave' ),
			'field'   => 'letters[%s][' . Rockaden_Theme_Info_Letter::LEAVE_SLOT . ']',
			'hidden'  => [],
			'current' => $slot( Rockaden_Theme_Info_Letter::LEAVE_SLOT ),
			'none'    => __( '— None —', 'rockaden-theme' ),
			'school'  => '',
		];
		$names  = array_values( array_unique( array_merge( Rockaden_Theme_Membership::schools(), array_map( 'strval', array_keys( $by_name ) ) ) ) );
		foreach ( $names as $i => $name ) {
			$rows[] = [
				'label'   => $name,
				'field'   => 'school_letters[' . $i . '][%s]',
				'hidden'  => [ 'school_letters[' . $i . '][school]' => $name ],
				'current' => $current( (array) ( $by_name[ $name ] ?? [] ) ),
				/* translators: %s: the Skolschack category's name. */
				'none'    => sprintf( __( '— Use %s —', 'rockaden-theme' ), Rockaden_Theme_Membership::category_label( 'skolschack' ) ),
				'school'  => $name,
			];
		}
		return $rows;
	}

	/**
	 * The info letter table: Swedish and English columns; rows from
	 * letter_rows(). A column offers the published letters in its language.
	 *
	 * @param array<string, mixed> $options Current settings.
	 */
	private static function render_letter_table( array $options ): void {
		$by_locale = [];
		foreach ( Rockaden_Theme_Info_Letter::all_published() as $letter ) {
			$by_locale[ Rockaden_Theme_Info_Letter::language( $letter ) ][] = $letter;
		}
		$columns = self::language_names();
		$schools = Rockaden_Theme_Membership::schools();
		?>
		<table class="widefat striped" style="max-width:48rem">
			<thead>
				<tr>
					<th style="width:15rem"></th>
					<?php foreach ( $columns as $label ) : ?>
						<th><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
			<?php $school_heading = false; ?>
			<?php foreach ( self::letter_rows( $options ) as $row ) : ?>
				<?php if ( '' !== $row['school'] && ! $school_heading ) : ?>
					<?php $school_heading = true; ?>
					<tr>
						<th scope="rowgroup" colspan="<?php echo esc_attr( (string) ( count( $columns ) + 1 ) ); ?>" style="padding-top:1.2em">
							<?php
							/* translators: %s: the Skolschack category's name. */
							echo esc_html( sprintf( __( '%s, per school', 'rockaden-theme' ), Rockaden_Theme_Membership::category_label( 'skolschack' ) ) );
							?>
							<br><span class="description" style="font-weight:400"><?php esc_html_e( 'Only for a school that needs a letter of its own.', 'rockaden-theme' ); ?></span>
						</th>
					</tr>
				<?php endif; ?>
				<tr>
					<th scope="row" style="<?php echo '' !== $row['school'] ? 'padding-left:1.5em;font-weight:400;white-space:nowrap' : ''; ?>">
						<?php echo esc_html( $row['label'] ); ?>
						<?php if ( '' !== $row['school'] && ! in_array( $row['school'], $schools, true ) ) : ?>
							<br><span class="description"><?php esc_html_e( 'Not on the Schools list', 'rockaden-theme' ); ?></span>
						<?php endif; ?>
						<?php foreach ( $row['hidden'] as $name => $value ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
						<?php endforeach; ?>
					</th>
					<?php foreach ( $columns as $locale => $column ) : ?>
						<?php $current = $row['current'][ $locale ] ?? 0; ?>
						<td>
							<select name="<?php echo esc_attr( sprintf( $row['field'], $locale ) ); ?>" aria-label="<?php echo esc_attr( $row['label'] . ', ' . $column ); ?>">
								<option value="0"><?php echo esc_html( $row['none'] ); ?></option>
								<?php foreach ( $by_locale[ $locale ] ?? [] as $letter ) : ?>
									<option value="<?php echo esc_attr( (string) $letter->ID ); ?>" <?php selected( $current, $letter->ID ); ?>><?php echo esc_html( get_the_title( $letter ) ); ?></option>
								<?php endforeach; ?>
								<?php
								// A saved choice the list above lacks (unpublished, or in
								// the other language) stays selected; the warnings say why.
								if ( $current && get_post( $current ) && ! in_array( $current, wp_list_pluck( $by_locale[ $locale ] ?? [], 'ID' ), true ) ) :
									?>
									<option value="<?php echo esc_attr( (string) $current ); ?>" selected><?php echo esc_html( get_the_title( $current ) . ' (!)' ); ?></option>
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
	 * Warn about chosen letters that will not be sent as intended: unpublished
	 * (back to draft, or trashed), deleted, or in the other language. Also
	 * about a school letter for a school no longer on the list.
	 *
	 * @param array<string, mixed> $options Current options.
	 */
	private static function render_letter_warnings( array $options ): void {
		$names    = self::language_names();
		$schools  = Rockaden_Theme_Membership::schools();
		$warnings = [];
		foreach ( self::letter_rows( $options ) as $row ) {
			$label = $row['label'];
			if ( '' !== $row['school'] && ! in_array( $row['school'], $schools, true ) && array_filter( $row['current'] ) ) {
				/* translators: %s: school name. */
				$warnings[] = sprintf( __( '%s is not on the Schools list, so its letters are never sent. Was it renamed? Choose them again for the new name, then set this row to none.', 'rockaden-theme' ), $row['school'] );
			}
			foreach ( $row['current'] as $locale => $id ) {
				if ( ! $id ) {
					continue;
				}
				$where = $label . ' · ' . ( $names[ $locale ] ?? $locale );
				if ( ! get_post( $id ) ) {
					/* translators: %s: row and language, e.g. "Default · Swedish". */
					$warnings[] = sprintf( __( 'The letter chosen for %s no longer exists. Choose another one.', 'rockaden-theme' ), $where );
				} elseif ( ! Rockaden_Theme_Info_Letter::published( $id ) ) {
					/* translators: 1: letter title, 2: row and language, e.g. "Default · Swedish". */
					$warnings[] = sprintf( __( '"%1$s" (%2$s) is not published, so it is not sent. Publish it or choose another letter.', 'rockaden-theme' ), get_the_title( $id ), $where );
				} elseif ( Rockaden_Theme_Info_Letter::language( $id ) !== $locale ) {
					/* translators: 1: letter title, 2: row and language, e.g. "Default · Swedish". */
					$warnings[] = sprintf( __( '"%1$s" (%2$s) is a letter in the other language: its tags would get the wrong values. Choose another letter, or change its language in the letter\'s settings.', 'rockaden-theme' ), get_the_title( $id ), $where );
				}
			}
		}
		foreach ( $warnings as $warning ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $warning ) . '</p></div>';
		}
	}

	/**
	 * The tags table: one row per tag with its Swedish and English value, plus
	 * an empty row to fill in and a template that membership-settings.js
	 * clones for more.
	 *
	 * @param mixed $tags The saved tags.
	 */
	private static function render_tag_table( $tags ): void {
		$tags   = is_array( $tags ) ? array_values( $tags ) : [];
		$tags[] = [];
		?>
		<table class="widefat striped rc-ms-tags" style="max-width:56rem">
			<thead>
				<tr>
					<th style="width:12rem"><?php esc_html_e( 'Tag', 'rockaden-theme' ); ?></th>
					<th><?php esc_html_e( 'Swedish', 'rockaden-theme' ); ?></th>
					<th><?php esc_html_e( 'English', 'rockaden-theme' ); ?></th>
					<th style="width:2.5rem"></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $tags as $i => $tag ) : ?>
					<?php self::render_tag_row( (string) $i, is_array( $tag ) ? $tag : [] ); ?>
				<?php endforeach; ?>
			</tbody>
		</table>
		<template id="rc-ms-tag-template"><?php self::render_tag_row( '__i__', [] ); ?></template>
		<p><button type="button" class="button rc-ms-add-tag"><?php esc_html_e( 'Add tag', 'rockaden-theme' ); ?></button></p>
		<?php
	}

	/**
	 * One row of the tags table.
	 *
	 * @param string               $i   Row index, or __i__ in the template.
	 * @param array<string, mixed> $tag The tag, or empty.
	 */
	private static function render_tag_row( string $i, array $tag ): void {
		$field = static fn ( string $key ): string => 'tags[' . $i . '][' . $key . ']';
		$name  = (string) ( $tag['name'] ?? '' );
		?>
		<tr>
			<td><input type="text" class="code" style="width:100%" name="<?php echo esc_attr( $field( 'name' ) ); ?>" value="<?php echo esc_attr( $name ); ?>" aria-label="<?php esc_attr_e( 'Tag', 'rockaden-theme' ); ?>" /></td>
			<td><input type="text" style="width:100%" name="<?php echo esc_attr( $field( 'sv' ) ); ?>" value="<?php echo esc_attr( (string) ( $tag['sv'] ?? '' ) ); ?>" aria-label="<?php echo esc_attr( ( '' !== $name ? $name : __( 'New tag', 'rockaden-theme' ) ) . ', ' . __( 'Swedish', 'rockaden-theme' ) ); ?>" /></td>
			<td><input type="text" style="width:100%" name="<?php echo esc_attr( $field( 'en' ) ); ?>" value="<?php echo esc_attr( (string) ( $tag['en'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Same as Swedish', 'rockaden-theme' ); ?>" aria-label="<?php echo esc_attr( ( '' !== $name ? $name : __( 'New tag', 'rockaden-theme' ) ) . ', ' . __( 'English', 'rockaden-theme' ) ); ?>" /></td>
			<td><button type="button" class="button-link rc-ms-remove-tag" aria-label="<?php esc_attr_e( 'Remove tag', 'rockaden-theme' ); ?>">&times;</button></td>
		</tr>
		<?php
	}

	/**
	 * Point out tags that are not used: a name with other characters than
	 * a–z, 0–9 and _, or one that is taken by {school} or an earlier row.
	 *
	 * @param mixed $tags The saved tags.
	 */
	private static function render_tag_warnings( $tags ): void {
		$problems = Rockaden_Theme_Info_Letter::unused_tags( is_array( $tags ) ? $tags : [] );
		if ( ! $problems ) {
			return;
		}
		?>
		<div class="notice notice-warning inline">
			<p><?php esc_html_e( 'These tags are not used. A name may only have a–z, 0–9 and _, and each name can be used once; school is built in.', 'rockaden-theme' ); ?></p>
			<ul style="list-style:disc;margin-left:2em">
				<?php foreach ( $problems as $name ) : ?>
					<li><code><?php echo esc_html( '' !== $name ? $name : __( '(no name)', 'rockaden-theme' ) ); ?></code></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}
}
