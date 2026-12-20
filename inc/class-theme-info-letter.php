<?php
/**
 * Rockaden Theme — Info letters.
 *
 * Letters written in the block editor that the membership form sends to an
 * applicant on submit, and that the club can print as handouts. One source,
 * two outputs: the email (inline styles, columns that wrap on a phone) and a print view
 * (a standalone page the browser saves as PDF).
 *
 * Which letter goes out is set in the theme settings: per language, a default
 * letter and an optional letter per membership category. See resolve().
 *
 * Placeholders such as {school} or {fee} are filled in when a letter is
 * rendered. Only values the club controls are offered — never text a visitor
 * typed, so the form cannot be used to mail arbitrary text to someone.
 *
 * @package Rockaden_Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Info letters: post type, editor restrictions, rendering, test and print.
 */
class Rockaden_Theme_Info_Letter {

	public const POST_TYPE = 'rc_info_letter';

	/** The letter setting for requests to leave, beside 'default' and the category slugs. */
	public const LEAVE_SLOT = 'leave';

	/** Output modes. The letter-section block keeps or drops its content by these. */
	public const MODE_EMAIL = 'email';
	public const MODE_PRINT = 'print';

	/** Who may write, test and print letters: editors and up, like the requests. */
	private const CAPABILITY = 'edit_others_posts';

	private const TEST_ACTION  = 'rc_info_letter_test';
	private const PRINT_ACTION = 'rc_info_letter_print';
	private const COPY_ACTION  = 'rc_info_letter_duplicate';

	/** Handle of the letter-section block's editor script. */
	private const SECTION_SCRIPT = 'rockaden-letter-section-editor';

	/** Handle of the script that offers the tags when typing "{". */
	private const TAGS_SCRIPT = 'rockaden-letter-tags-editor';

	/**
	 * Post meta: the letter's language, a locale of Rockaden_Theme_I18n::ALLOWED.
	 * Decides which value a tag gets in test and print, where there is no
	 * applicant whose language to go by. Missing means Swedish.
	 */
	private const LANGUAGE_META = 'rc_il_locale';

	private const LANGUAGE_NONCE = 'rc_il_language';

	private const DEFAULT_LANGUAGE = 'sv_SE';

	/**
	 * The blocks a letter may contain. Kept short on purpose: everything here
	 * has to survive being turned into an email, where there is no style sheet.
	 */
	private const ALLOWED_BLOCKS = [
		'core/paragraph',
		'core/heading',
		'core/list',
		'core/list-item',
		'core/image',
		'core/columns',
		'core/column',
		'core/separator',
		'core/spacer',
		'core/buttons',
		'core/button',
		'rockaden/letter-section',
		// From the rockaden-chess plugin when it is active. Drawn in the
		// browser, so print only: see print_assets() and the email filter.
		self::QR_BLOCK,
	];

	/** The plugin's QR code block. Named, never required. */
	private const QR_BLOCK = 'rockaden/qr-code';

	/**
	 * Scripts and styles of the non-core blocks in the letter being printed,
	 * collected while it renders.
	 *
	 * @var array{scripts: array<int, string>, styles: array<int, string>}
	 */
	private static array $print_assets = [
		'scripts' => [],
		'styles'  => [],
	];

	/**
	 * The mode of the letter being rendered right now, or null outside a
	 * letter render (then letter sections show everything).
	 *
	 * @var string|null
	 */
	private static ?string $mode = null;

	/*
	---------------------------------------------------------------------
	 * Registration
	 * -------------------------------------------------------------------
	*/

	/**
	 * Wire every hook the feature needs. Called once from functions.php.
	 */
	public static function hooks(): void {
		add_action( 'init', [ self::class, 'register' ] );
		add_filter( 'allowed_block_types_all', [ self::class, 'allowed_blocks' ], 10, 2 );
		add_action( 'enqueue_block_editor_assets', [ self::class, 'enqueue_editor_assets' ] );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, [ self::class, 'add_meta_boxes' ] );
		add_action( 'save_post_' . self::POST_TYPE, [ self::class, 'save_language' ] );
		add_action( 'admin_post_' . self::TEST_ACTION, [ self::class, 'handle_test' ] );
		add_action( 'admin_post_' . self::PRINT_ACTION, [ self::class, 'handle_print' ] );
		add_action( 'admin_post_' . self::COPY_ACTION, [ self::class, 'handle_duplicate' ] );
		add_filter( 'post_row_actions', [ self::class, 'row_actions' ], 10, 2 );
		add_filter( 'rest_pre_dispatch', [ self::class, 'guard_rest' ], 10, 3 );
		add_filter( 'block_editor_settings_all', [ self::class, 'editor_styles' ], 10, 2 );
		add_filter( 'render_block_core/column', [ self::class, 'mark_email_column' ], 10, 2 );
		add_filter( 'render_block_core/columns', [ self::class, 'email_columns' ], 10, 2 );
		add_filter( 'render_block', [ self::class, 'collect_print_assets' ], 10, 2 );
		add_filter( 'render_block_' . self::QR_BLOCK, [ self::class, 'drop_in_email' ] );
		// Late, so the plugin's blocks are registered when the template is built.
		add_action( 'init', [ self::class, 'set_starting_blocks' ], 99 );
	}

	/**
	 * Give new letters their starting blocks. See starting_blocks().
	 */
	public static function set_starting_blocks(): void {
		$type = get_post_type_object( self::POST_TYPE );
		if ( $type ) {
			$type->template = self::starting_blocks();
		}
	}

	/**
	 * What a new letter starts with: the logo beside the heading, an intro,
	 * and one section of each kind, so the parts that are easy to miss are
	 * there from the start. Nothing is locked. Hints are placeholders (grey,
	 * gone once typed over), except {fee}, which is real text so the tag shows.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private static function starting_blocks(): array {
		return [
			[
				'core/columns',
				[ 'verticalAlignment' => 'center' ],
				[
					[
						'core/column',
						[
							'width'             => '70%',
							'verticalAlignment' => 'center',
						],
						[
							[
								'core/heading',
								[
									'level'       => 1,
									'placeholder' => __( 'Heading, e.g. Welcome to the club!', 'rockaden-theme' ),
								],
							],
						],
					],
					[
						'core/column',
						[
							'width'             => '30%',
							'verticalAlignment' => 'center',
						],
						[
							[
								'core/image',
								[
									'url'      => get_theme_file_uri( 'assets/images/logo-2024.png' ),
									'alt'      => get_bloginfo( 'name' ),
									'width'    => '140px',
									'align'    => 'center',
									'sizeSlug' => 'full',
								],
							],
						],
					],
				],
			],
			[ 'core/paragraph', [ 'placeholder' => __( 'Who the letter is for and what the club offers.', 'rockaden-theme' ) ] ],
			/* translators: {fee} is a placeholder tag and must stay as it is. */
			[ 'core/paragraph', [ 'content' => __( 'Membership costs {fee} per term.', 'rockaden-theme' ) ] ],
			[
				'rockaden/letter-section',
				[ 'showIn' => 'print' ],
				array_merge(
					[ [ 'core/paragraph', [ 'placeholder' => __( 'Only on paper, e.g. how to sign up on the website.', 'rockaden-theme' ) ] ] ],
					// An empty QR code to pick one in, when the plugin is there.
					WP_Block_Type_Registry::get_instance()->is_registered( self::QR_BLOCK )
						? [
							[
								self::QR_BLOCK,
								[
									// About 6.5 cm on paper: easy to scan from a handout.
									'size'    => 250,
									'caption' => 'url',
									'align'   => 'center',
								],
							],
						]
						: []
				),
			],
			[
				'rockaden/letter-section',
				[ 'showIn' => 'email' ],
				[ [ 'core/paragraph', [ 'placeholder' => __( 'Only in the email, e.g. how to pay now that the application is in.', 'rockaden-theme' ) ] ] ],
			],
		];
	}

	/**
	 * In the letter editor, show text at the sizes it prints at rather than
	 * the site's page sizes, whose h1 is a page header. Added to the editor's
	 * own styles, so it lands in the editor iframe, scoped to the content.
	 *
	 * @param array<string, mixed>    $settings Editor settings.
	 * @param WP_Block_Editor_Context $context  The editor being loaded.
	 * @return array<string, mixed>
	 */
	public static function editor_styles( array $settings, WP_Block_Editor_Context $context ): array {
		if ( ! $context->post instanceof WP_Post || self::POST_TYPE !== $context->post->post_type ) {
			return $settings;
		}
		// Keep in step with assets/css/info-letter-print.css.
		$css = 'body{font-size:11pt;line-height:1.45}'
			. 'h1,h2,h3,h4{line-height:1.2;font-weight:700}'
			// The printable width of A4, so lines break about where they print.
			. '.is-root-container,.editor-visual-editor__post-title-wrapper{max-width:174mm;margin-left:auto;margin-right:auto}'
			// The title names the letter and is the test mail's subject; it is not printed.
			. '.editor-visual-editor__post-title-wrapper{margin-bottom:2em}.editor-post-title{color:#6b7280}'
			. 'h1{font-size:22pt}h2{font-size:17pt}h3{font-size:13pt}h4{font-size:11pt}';
		$settings['styles']   = is_array( $settings['styles'] ?? null ) ? $settings['styles'] : [];
		$settings['styles'][] = [ 'css' => $css ];
		return $settings;
	}

	/**
	 * Email only: mark a column's outer element with its width and vertical
	 * alignment, so email_columns() can lay out its own columns and not those
	 * of a columns block nested inside them (inner blocks render first, and
	 * their marks are gone by then). A column left empty, typically one that
	 * held only print content such as a QR code, is dropped, so the others
	 * get its room.
	 *
	 * @param string               $content Rendered column.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function mark_email_column( string $content, array $block ): string {
		if ( self::MODE_EMAIL !== self::$mode ) {
			return $content;
		}
		if ( '' === trim( wp_strip_all_tags( $content ) ) && ! str_contains( $content, '<img' ) ) {
			return '';
		}
		$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : [];
		$tags  = new WP_HTML_Tag_Processor( $content );
		if ( $tags->next_tag() ) {
			$tags->set_attribute( 'data-rc-col', is_string( $attrs['width'] ?? null ) ? $attrs['width'] : '' );
			$tags->set_attribute( 'data-rc-valign', is_string( $attrs['verticalAlignment'] ?? null ) ? $attrs['verticalAlignment'] : '' );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Email only: lay columns out as inline blocks. Mail programs ignore the
	 * flex layout the site uses, so each column gets a pixel max-width from
	 * its share of the 600px email: side by side where there is room, one
	 * under the other on a phone. Outlook on Windows ignores max-width and
	 * stacks them.
	 *
	 * @param string               $content Rendered columns block.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function email_columns( string $content, array $block ): string {
		if ( self::MODE_EMAIL !== self::$mode ) {
			return $content;
		}
		$parent = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : [];
		$align  = [
			'top'    => 'top',
			'center' => 'middle',
			'bottom' => 'bottom',
		];

		// First pass: the widths of the columns that are left.
		$widths = [];
		$read   = new WP_HTML_Tag_Processor( $content );
		while ( $read->next_tag( [ 'tag_name' => 'DIV' ] ) ) {
			$width = $read->get_attribute( 'data-rc-col' );
			if ( is_string( $width ) ) {
				$widths[] = $width;
			}
		}
		if ( ! $widths ) {
			return '';
		}
		$pixels = self::email_column_widths( $widths );

		$tags = new WP_HTML_Tag_Processor( $content );
		$tags->next_tag();
		// font-size:0 removes the gap the whitespace between the columns would
		// leave; each column sets the text size back.
		$existing = $tags->get_attribute( 'style' );
		$tags->set_attribute( 'style', 'font-size:0;margin:0 0 12px;' . ( is_string( $existing ) ? $existing : '' ) );

		$index = 0;
		while ( $tags->next_tag( [ 'tag_name' => 'DIV' ] ) ) {
			if ( ! is_string( $tags->get_attribute( 'data-rc-col' ) ) ) {
				continue;
			}
			$valign = $tags->get_attribute( 'data-rc-valign' );
			$valign = is_string( $valign ) && '' !== $valign ? $valign : ( $parent['verticalAlignment'] ?? 'top' );
			$tags->remove_attribute( 'data-rc-col' );
			$tags->remove_attribute( 'data-rc-valign' );
			$tags->set_attribute(
				'style',
				sprintf(
					'display:inline-block;width:100%%;max-width:%dpx;vertical-align:%s;font-size:15px;box-sizing:border-box;padding-right:%dpx;',
					$pixels[ $index ] ?? 600,
					$align[ $valign ] ?? 'top',
					// A gap between columns, but none at the edge, so the first
					// column lines up with the text above and below.
					$index < count( $pixels ) - 1 ? 16 : 0
				)
			);
			++$index;
		}
		return $tags->get_updated_html();
	}

	/**
	 * Pixel widths in the 600px email for the columns left in a row. Widths
	 * from the editor ("70%", "200px") are kept in proportion, columns without
	 * one share what is left, and the row is scaled to fill the width: 70/30
	 * stays 70/30, and a 55% column whose neighbour was dropped gets it all.
	 *
	 * @param array<int, string> $widths Width per column; '' when not set.
	 * @return array<int, int>
	 */
	private static function email_column_widths( array $widths ): array {
		$shares = [];
		$auto   = 0;
		foreach ( $widths as $width ) {
			if ( preg_match( '/^([\d.]+)%$/', $width, $m ) ) {
				$shares[] = (float) $m[1] / 100;
			} elseif ( preg_match( '/^([\d.]+)px$/', $width, $m ) ) {
				$shares[] = (float) $m[1] / 600;
			} else {
				$shares[] = null;
				++$auto;
			}
		}
		$set  = array_sum( array_filter( $shares, 'is_float' ) );
		$each = $auto ? max( 1 - $set, 0.0 ) / $auto : 0.0;
		// Columns with no width next to ones that fill the row: share equally.
		if ( $auto && $each <= 0 ) {
			$each = 1 / count( $widths );
		}
		$shares = array_map( static fn ( ?float $share ): float => $share ?? $each, $shares );
		$total  = array_sum( $shares );

		return array_map( static fn ( float $share ): int => (int) floor( 600 * $share / ( $total > 0 ? $total : 1 ) ), $shares );
	}

	/**
	 * While a letter renders for print, note the scripts and styles of its
	 * non-core blocks (such as the QR code, which draws itself in the
	 * browser), so the print page can load them. Core blocks are covered by
	 * the print style sheet, and their site styles would change the layout.
	 *
	 * @param string $content  Rendered block.
	 * @param array  $block    Parsed block.
	 * @phpstan-param array<string, mixed> $block
	 */
	public static function collect_print_assets( string $content, array $block ): string {
		// The whitespace between blocks comes through here too, with a null name.
		$name = $block['blockName'] ?? null;
		if ( self::MODE_PRINT !== self::$mode || ! is_string( $name ) || str_starts_with( $name, 'core/' ) ) {
			return $content;
		}
		// A block whose plugin is gone (a QR code with rockaden-chess
		// deactivated) is not registered and has nothing to load.
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( $type ) {
			self::$print_assets['scripts'] = array_merge( self::$print_assets['scripts'], $type->view_script_handles );
			self::$print_assets['styles']  = array_merge( self::$print_assets['styles'], $type->style_handles, $type->view_style_handles );
		}
		return $content;
	}

	/**
	 * Email only: drop a block that needs a script to show anything, such as
	 * the QR code; a mail program runs none, so it would be an empty box.
	 *
	 * @param string $content Rendered block.
	 */
	public static function drop_in_email( string $content ): string {
		return self::MODE_EMAIL === self::$mode ? '' : $content;
	}

	/**
	 * Keep the letters' REST routes to editors. They exist for the block
	 * editor only, but core's posts controller lets anyone read a published
	 * post, even of a non-public post type.
	 *
	 * @param mixed           $result  Response so far; null to carry on.
	 * @param WP_REST_Server  $server  The server.
	 * @param WP_REST_Request $request The request.
	 * @return mixed
	 */
	public static function guard_rest( $result, WP_REST_Server $server, WP_REST_Request $request ) {
		if ( null === $result && str_starts_with( $request->get_route(), '/wp/v2/' . self::POST_TYPE ) && ! current_user_can( self::CAPABILITY ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to do that.', 'rockaden-theme' ), [ 'status' => rest_authorization_required_code() ] );
		}
		return $result;
	}

	/**
	 * Register the post type and the letter-section block's editor script.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			[
				'labels'              => [
					'name'          => __( 'Info letters', 'rockaden-theme' ),
					'singular_name' => __( 'Info letter', 'rockaden-theme' ),
					'menu_name'     => __( 'Info letters', 'rockaden-theme' ),
					'all_items'     => __( 'Info letters', 'rockaden-theme' ),
					'add_new_item'  => __( 'New info letter', 'rockaden-theme' ),
					'edit_item'     => __( 'Edit info letter', 'rockaden-theme' ),
					'search_items'  => __( 'Search info letters', 'rockaden-theme' ),
					'not_found'     => __( 'No info letters.', 'rockaden-theme' ),
				],
				// Edited and printed in the admin, sent by email: no front-end
				// pages. show_in_rest is what the block editor needs.
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'edit.php?post_type=' . Rockaden_Theme_Membership::POST_TYPE,
				'show_in_rest'        => true,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'supports'            => [ 'title', 'editor', 'revisions' ],
				'capabilities'        => [
					'edit_posts'   => self::CAPABILITY,
					'create_posts' => self::CAPABILITY,
				],
				'map_meta_cap'        => true,
			]
		);

		// Registered here but enqueued only on letter screens (see
		// enqueue_editor_assets), so the block never shows up elsewhere.
		$asset = require get_theme_file_path( 'blocks/letter-section/index.asset.php' );
		wp_register_script(
			self::SECTION_SCRIPT,
			get_theme_file_uri( 'blocks/letter-section/index.js' ),
			$asset['dependencies'],
			$asset['version'],
			true
		);
	}

	/**
	 * Limit the blocks offered in a letter. Other editors are left alone.
	 *
	 * @param bool|array<int, string> $allowed Allowed block names, or true for all.
	 * @param WP_Block_Editor_Context $context The editor being loaded.
	 * @return bool|array<int, string>
	 */
	public static function allowed_blocks( $allowed, WP_Block_Editor_Context $context ) {
		if ( $context->post instanceof WP_Post && self::POST_TYPE === $context->post->post_type ) {
			return self::ALLOWED_BLOCKS;
		}
		return $allowed;
	}

	/**
	 * Load the letter-section block in the letter editor only.
	 */
	public static function enqueue_editor_assets(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && self::POST_TYPE === $screen->post_type ) {
			wp_enqueue_script( self::SECTION_SCRIPT );

			$path = 'assets/js/info-letter-tags.js';
			wp_enqueue_script( self::TAGS_SCRIPT, get_theme_file_uri( $path ), [ 'wp-hooks', 'wp-element' ], (string) filemtime( get_theme_file_path( $path ) ), true );
			$post = get_post();
			$tags = [];
			foreach ( self::values( self::sample_context( $post instanceof WP_Post ? self::language( $post ) : self::DEFAULT_LANGUAGE ) ) as $key => $value ) {
				$tags[] = [
					'key'   => $key,
					'value' => $value,
				];
			}
			wp_add_inline_script( self::TAGS_SCRIPT, 'window.rcLetterTags = ' . wp_json_encode( $tags ) . ';', 'before' );
		}
	}

	/*
	---------------------------------------------------------------------
	 * Choosing a letter
	 * -------------------------------------------------------------------
	*/

	/**
	 * The letter for an applicant, in their language: for school chess their
	 * school's own letter first; then the category's letter; then the default;
	 * else none (the plain receipt is sent). Never a letter in the other
	 * language.
	 *
	 * @param string $category Membership category slug.
	 * @param string $locale   One of Rockaden_Theme_I18n::ALLOWED.
	 * @param string $school   The applicant's school, if any.
	 */
	public static function resolve( string $category, string $locale, string $school = '' ): ?WP_Post {
		$settings = Rockaden_Theme_Membership_Settings::get();
		$letters  = is_array( $settings['letters'] ) ? $settings['letters'] : [];
		$map      = is_array( $letters[ $locale ] ?? null ) ? $letters[ $locale ] : [];
		$ids      = [];
		if ( 'skolschack' === $category && '' !== $school && is_array( $settings['school_letters'] ) ) {
			$ids[] = (int) ( $settings['school_letters'][ $school ][ $locale ] ?? 0 );
		}
		$ids[] = (int) ( $map[ $category ] ?? 0 );
		$ids[] = (int) ( $map['default'] ?? 0 );
		return self::first_published( $ids );
	}

	/**
	 * The letter for someone asking to leave, in their language, or null. It
	 * has a setting of its own and never falls back to the default letter,
	 * which is written for people joining.
	 *
	 * @param string $locale One of Rockaden_Theme_I18n::ALLOWED.
	 */
	public static function resolve_leave( string $locale ): ?WP_Post {
		$letters = Rockaden_Theme_Membership_Settings::get()['letters'];
		return self::first_published( [ (int) ( $letters[ $locale ][ self::LEAVE_SLOT ] ?? 0 ) ] );
	}

	/**
	 * The first of these letters that is published, or null.
	 *
	 * @param array<int, int> $ids Letter IDs, 0 for none.
	 */
	private static function first_published( array $ids ): ?WP_Post {
		foreach ( $ids as $id ) {
			$letter = self::published( $id );
			if ( $letter ) {
				return $letter;
			}
		}
		return null;
	}

	/**
	 * A letter's language: a locale of Rockaden_Theme_I18n::ALLOWED.
	 *
	 * @param int|WP_Post $letter The letter or its ID.
	 */
	public static function language( $letter ): string {
		$id     = $letter instanceof WP_Post ? $letter->ID : (int) $letter;
		$locale = (string) get_post_meta( $id, self::LANGUAGE_META, true );
		return in_array( $locale, Rockaden_Theme_I18n::ALLOWED, true ) ? $locale : self::DEFAULT_LANGUAGE;
	}

	/**
	 * A published letter by ID, or null.
	 *
	 * @param int $id Post ID.
	 */
	public static function published( int $id ): ?WP_Post {
		if ( $id <= 0 ) {
			return null;
		}
		$post = get_post( $id );
		return ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status ) ? $post : null;
	}

	/**
	 * All published letters, by title. For the settings page.
	 *
	 * @return array<int, WP_Post>
	 */
	public static function all_published(): array {
		return get_posts(
			[
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			]
		);
	}

	/*
	---------------------------------------------------------------------
	 * Placeholders
	 * -------------------------------------------------------------------
	*/

	/**
	 * Whether a tag name can be used: a–z, 0–9 and _ only.
	 *
	 * @param string $name Tag name, without braces.
	 */
	private static function valid_tag_name( string $name ): bool {
		return 1 === preg_match( '/^[a-z0-9_]+$/', $name );
	}

	/**
	 * The names of tags that values() skips, so the settings page can point
	 * them out instead of ignoring them silently: a name it cannot use, one
	 * an earlier row already has, or the built-in "school".
	 *
	 * @param array<int|string, mixed> $tags Saved tags.
	 * @return array<int, string>
	 */
	public static function unused_tags( array $tags ): array {
		$seen   = [ 'school' => true ];
		$unused = [];
		foreach ( $tags as $tag ) {
			$name = is_array( $tag ) ? (string) ( $tag['name'] ?? '' ) : '';
			if ( ! self::valid_tag_name( $name ) || isset( $seen[ $name ] ) ) {
				$unused[] = $name;
			}
			$seen[ $name ] = true;
		}
		return $unused;
	}

	/**
	 * The values placeholders are filled with, as plain text, in the
	 * context's language: a tag's English value in English, or its Swedish
	 * one when the English is empty.
	 *
	 * {school} is the applicant's school only when it is one of the schools in
	 * the settings list. Anything typed freely is replaced by a neutral phrase,
	 * so no visitor text ever reaches the letter.
	 *
	 * Filter `rockaden_info_letter_values` lets other code add values; each is
	 * escaped as text when it is put in.
	 *
	 * @param array{category?: string, locale?: string, school?: string, mode?: string} $context Who the letter is for.
	 * @return array<string, string>
	 */
	public static function values( array $context ): array {
		$english = 'en_US' === ( $context['locale'] ?? '' );
		$tags    = Rockaden_Theme_Membership_Settings::get()['tags'];
		$skip    = array_flip( self::unused_tags( is_array( $tags ) ? $tags : [] ) );
		$values  = [];
		foreach ( is_array( $tags ) ? $tags : [] as $tag ) {
			$name = is_array( $tag ) ? (string) ( $tag['name'] ?? '' ) : '';
			if ( '' === $name || isset( $skip[ $name ] ) || isset( $values[ $name ] ) ) {
				continue;
			}
			$en              = (string) ( $tag['en'] ?? '' );
			$values[ $name ] = $english && '' !== $en ? $en : (string) ( $tag['sv'] ?? '' );
		}

		// Written out rather than translated: gettext follows the request's
		// language (the admin's, in a print), while this follows the letter's.
		$school           = (string) ( $context['school'] ?? '' );
		$values['school'] = in_array( $school, Rockaden_Theme_Membership::schools(), true )
			? $school
			: ( $english ? 'your school' : 'din skola' );

		/**
		 * Filters the placeholder values of an info letter.
		 *
		 * @param array<string, string> $values  Placeholder name (without braces) => plain text.
		 * @param array<string, string> $context category, locale, school and mode (email|print).
		 */
		return array_map( 'strval', apply_filters( 'rockaden_info_letter_values', $values, $context ) );
	}

	/*
	---------------------------------------------------------------------
	 * Rendering
	 * -------------------------------------------------------------------
	*/

	/**
	 * Whether a letter section shown in $show_in is part of the current
	 * render. Outside a letter render everything is shown.
	 *
	 * @param string $show_in 'print' or 'email'.
	 */
	public static function section_visible( string $show_in ): bool {
		return null === self::$mode || self::$mode === $show_in;
	}

	/**
	 * Render a letter's body for one output.
	 *
	 * @param WP_Post                                                    $letter  The letter.
	 * @param string                                                     $mode    self::MODE_EMAIL or self::MODE_PRINT.
	 * @param array{category?: string, locale?: string, school?: string} $context Who it is for.
	 * @return string HTML. For email, with inline styles.
	 */
	public static function render( WP_Post $letter, string $mode, array $context = [] ): string {
		$previous   = self::$mode;
		self::$mode = $mode;
		try {
			$html = do_blocks( $letter->post_content );
		} finally {
			self::$mode = $previous;
		}

		$values = self::values( $context + [ 'mode' => $mode ] );
		$html   = (string) preg_replace_callback(
			'/\{([a-z0-9_]+)\}/',
			// Unknown placeholders stay as typed, so a test send shows them.
			static fn ( array $m ): string => isset( $values[ $m[1] ] ) ? esc_html( $values[ $m[1] ] ) : $m[0],
			$html
		);

		return self::MODE_EMAIL === $mode ? self::inline_styles( $html ) : $html;
	}

	/**
	 * Mail clients ignore style sheets, so every element gets its look in a
	 * style attribute. Styles already on an element (set in the editor) come
	 * last and win. Columns are laid out earlier, by email_columns().
	 *
	 * @param string $html Rendered letter.
	 */
	private static function inline_styles( string $html ): string {
		$by_tag   = [
			'H1'     => 'margin:24px 0 12px;font-size:26px;line-height:1.25;font-weight:700;',
			'H2'     => 'margin:24px 0 12px;font-size:22px;line-height:1.3;font-weight:700;',
			'H3'     => 'margin:20px 0 8px;font-size:18px;line-height:1.35;font-weight:600;',
			'H4'     => 'margin:16px 0 8px;font-size:16px;line-height:1.4;font-weight:600;',
			'P'      => 'margin:0 0 12px;',
			'UL'     => 'margin:0 0 12px;padding-left:24px;',
			'OL'     => 'margin:0 0 12px;padding-left:24px;',
			'LI'     => 'margin:0 0 4px;',
			'A'      => 'color:#2563eb;',
			'IMG'    => 'max-width:100%;height:auto;border:0;',
			'FIGURE' => 'margin:0 0 12px;',
			'HR'     => 'margin:20px 0;border:0;border-top:1px solid #d1d5db;',
		];
		$by_class = [
			'wp-block-button__link' => 'display:inline-block;padding:10px 18px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:4px;font-weight:600;',
			'wp-block-buttons'      => 'margin:16px 0;',
			'has-text-align-center' => 'text-align:center;',
			'has-text-align-right'  => 'text-align:right;',
			'aligncenter'           => 'text-align:center;',
		];

		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$style = $by_tag[ $tags->get_tag() ] ?? '';
			foreach ( $by_class as $class => $rule ) {
				if ( $tags->has_class( $class ) ) {
					$style .= $rule;
				}
			}
			if ( '' === $style ) {
				continue;
			}
			$existing = $tags->get_attribute( 'style' );
			$tags->set_attribute( 'style', $style . ( is_string( $existing ) ? $existing : '' ) );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Wrap email content in the same outer styles as the club's notification.
	 *
	 * @param string $inner HTML.
	 */
	public static function email_wrapper( string $inner ): string {
		return '<div style="font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#111827;max-width:600px;">'
			. $inner . '</div>';
	}

	/*
	---------------------------------------------------------------------
	 * Admin: test and print
	 * -------------------------------------------------------------------
	*/

	/**
	 * The "Test & print" box beside the letter editor.
	 */
	public static function add_meta_boxes(): void {
		add_meta_box(
			'rc_il_tools',
			__( 'Tags, test & print', 'rockaden-theme' ),
			[ self::class, 'render_tools_box' ],
			self::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * Render the "Test & print" box.
	 *
	 * @param WP_Post $post The letter.
	 */
	public static function render_tools_box( WP_Post $post ): void {
		$language = self::language( $post );
		wp_nonce_field( self::LANGUAGE_NONCE, self::LANGUAGE_NONCE );
		?>
		<p>
			<label for="rc-il-language"><strong><?php esc_html_e( 'Language', 'rockaden-theme' ); ?></strong></label><br>
			<select id="rc-il-language" name="rc_il_locale">
				<option value="sv_SE" <?php selected( $language, 'sv_SE' ); ?>><?php esc_html_e( 'Swedish', 'rockaden-theme' ); ?></option>
				<option value="en_US" <?php selected( $language, 'en_US' ); ?>><?php esc_html_e( 'English', 'rockaden-theme' ); ?></option>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'Decides which value each tag gets, and in which column of the membership settings the letter can be chosen. The list below follows after saving and reloading.', 'rockaden-theme' ); ?></p>
		<hr>
		<?php
		self::render_tag_list( $language );
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Save the letter first to test or print it.', 'rockaden-theme' ) . '</p>';
			return;
		}
		$test  = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::TEST_ACTION . '&post=' . $post->ID ), self::TEST_ACTION );
		$print = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::PRINT_ACTION . '&post=' . $post->ID ), self::PRINT_ACTION );
		$user  = wp_get_current_user();
		?>
		<p><a class="button" href="<?php echo esc_url( $test ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Send test to me', 'rockaden-theme' ); ?></a></p>
		<p class="description">
			<?php
			/* translators: %s: email address. */
			echo esc_html( sprintf( __( 'Sent to %s, as the email version.', 'rockaden-theme' ), $user->user_email ) );
			?>
		</p>
		<p><a class="button" href="<?php echo esc_url( $print ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print / Save as PDF', 'rockaden-theme' ); ?></a></p>
		<p class="description"><?php esc_html_e( 'Both use the last saved version — save your changes first.', 'rockaden-theme' ); ?></p>
		<hr>
		<p><a class="button" href="<?php echo esc_url( self::duplicate_url( $post->ID ) ); ?>"><?php esc_html_e( 'Duplicate', 'rockaden-theme' ); ?></a></p>
		<p class="description"><?php esc_html_e( 'Makes a draft copy of the last saved version and opens it.', 'rockaden-theme' ); ?></p>
		<?php
	}

	/**
	 * Store the language chosen in the side box. The block editor posts meta
	 * boxes in a request of their own after saving the post; this runs then.
	 *
	 * @param int $post_id The letter.
	 */
	public static function save_language( int $post_id ): void {
		if ( ! isset( $_POST[ self::LANGUAGE_NONCE ], $_POST['rc_il_locale'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::LANGUAGE_NONCE ] ) ), self::LANGUAGE_NONCE )
			|| ! current_user_can( 'edit_post', $post_id )
		) {
			return;
		}
		$locale = sanitize_text_field( wp_unslash( $_POST['rc_il_locale'] ) );
		if ( in_array( $locale, Rockaden_Theme_I18n::ALLOWED, true ) ) {
			update_post_meta( $post_id, self::LANGUAGE_META, $locale );
		}
	}

	/**
	 * The tags a letter can use, with what they become, so nobody has to
	 * look them up in the guide. Typing "{" in the text offers the same list.
	 *
	 * @param string $language The letter's language.
	 */
	private static function render_tag_list( string $language ): void {
		$values = self::values( self::sample_context( $language ) );
		?>
		<p><strong><?php esc_html_e( 'Tags', 'rockaden-theme' ); ?></strong></p>
		<p class="description"><?php esc_html_e( 'Type { in the text to insert one.', 'rockaden-theme' ); ?></p>
		<table style="width:100%;margin:6px 0 12px;border-collapse:collapse">
			<?php foreach ( $values as $key => $value ) : ?>
				<tr>
					<td style="padding:2px 8px 2px 0;vertical-align:top;white-space:nowrap"><code><?php echo esc_html( '{' . $key . '}' ); ?></code></td>
					<td style="padding:2px 0;vertical-align:top">
						<?php
						echo esc_html( $value );
						if ( 'school' === $key ) {
							echo '<br><span class="description">' . esc_html__( 'The applicant\'s school; shown with the first school on the list.', 'rockaden-theme' ) . '</span>';
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php if ( current_user_can( Rockaden_Theme_Membership_Settings::CAPABILITY ) ) : ?>
			<p><a href="<?php echo esc_url( Rockaden_Theme_Membership_Settings::url() ); ?>"><?php esc_html_e( 'Change the values', 'rockaden-theme' ); ?></a></p>
		<?php endif; ?>
		<hr>
		<?php
	}

	/**
	 * Link that duplicates a letter.
	 *
	 * @param int $post_id Letter to copy.
	 */
	private static function duplicate_url( int $post_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::COPY_ACTION . '&post=' . $post_id ), self::COPY_ACTION . '_' . $post_id );
	}

	/**
	 * "Duplicate" under each letter in the list.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param WP_Post               $post    The row's post.
	 * @return array<string, string>
	 */
	public static function row_actions( array $actions, WP_Post $post ): array {
		if ( self::POST_TYPE === $post->post_type && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['rc_duplicate'] = '<a href="' . esc_url( self::duplicate_url( $post->ID ) ) . '">' . esc_html__( 'Duplicate', 'rockaden-theme' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Copy a letter to a new draft and open it. A draft is never sent, and
	 * the settings keep pointing at the original until someone changes them.
	 */
	public static function handle_duplicate(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( self::COPY_ACTION . '_' . $post_id );
		$letter = self::letter_or_die( $post_id );

		$copy = wp_insert_post(
			[
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'draft',
				/* translators: %s: title of the letter being copied. */
				'post_title'   => sprintf( __( '%s (copy)', 'rockaden-theme' ), $letter->post_title ),
				// wp_insert_post unslashes, so block JSON with backslashes survives.
				'post_content' => wp_slash( $letter->post_content ),
			],
			true
		);
		if ( is_wp_error( $copy ) ) {
			wp_die( esc_html( $copy->get_error_message() ) );
		}
		update_post_meta( $copy, self::LANGUAGE_META, self::language( $letter ) );
		wp_safe_redirect( (string) get_edit_post_link( $copy, 'raw' ) );
		exit;
	}

	/**
	 * The letter named by ?post=, if the current user may edit it; else die.
	 * Callers verify the nonce first.
	 *
	 * @param int $post_id Requested letter ID.
	 */
	private static function letter_or_die( int $post_id ): WP_Post {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'rockaden-theme' ), 403 );
		}
		return $post;
	}

	/**
	 * Sample values for a test send or a print: the first school in the list,
	 * in the letter's language.
	 *
	 * @param string $language The letter's language.
	 * @return array{school: string, locale: string}
	 */
	private static function sample_context( string $language ): array {
		$schools = Rockaden_Theme_Membership::schools();
		return [
			'school' => $schools[0] ?? '',
			'locale' => $language,
		];
	}

	/**
	 * Send the email version of a letter to the current user (admin-post).
	 */
	public static function handle_test(): void {
		check_admin_referer( self::TEST_ACTION );
		$letter = self::letter_or_die( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 );

		$user = wp_get_current_user();
		$note = '<p style="margin:0 0 20px;padding:8px 12px;background:#fef3c7;border-left:4px solid #d97706;">'
			. esc_html__( 'Test of an info letter. An applicant gets a line confirming their application above the letter.', 'rockaden-theme' )
			. '</p>';
		$body = self::email_wrapper( $note . self::render( $letter, self::MODE_EMAIL, self::sample_context( self::language( $letter ) ) ) );

		$subject = '[Test] ' . wp_specialchars_decode( get_the_title( $letter ), ENT_QUOTES );
		$sent    = Rockaden_Theme_Settings::send_mail( $user->user_email, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );

		$message = $sent
			/* translators: %s: email address. */
			? sprintf( __( 'Test sent to %s. You can close this tab.', 'rockaden-theme' ), $user->user_email )
			: __( 'The test could not be sent. Check the site\'s email setup.', 'rockaden-theme' );
		wp_die( esc_html( $message ), esc_html__( 'Info letter test', 'rockaden-theme' ), [ 'response' => 200 ] );
	}

	/**
	 * Output the print view of a letter (admin-post): a standalone page,
	 * without the admin around it, that the browser prints or saves as PDF.
	 */
	public static function handle_print(): void {
		check_admin_referer( self::PRINT_ACTION );
		$letter  = self::letter_or_die( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 );
		$schools = Rockaden_Theme_Membership::schools();
		$school  = isset( $_GET['school'] ) ? sanitize_text_field( wp_unslash( $_GET['school'] ) ) : ( $schools[0] ?? '' );
		$body    = self::render(
			$letter,
			self::MODE_PRINT,
			[
				'school' => $school,
				'locale' => self::language( $letter ),
			]
		);
		// On unless switched off; the form sends 0, then 1 if ticked, and the last wins.
		$numbers = ! isset( $_GET['numbers'] ) || '1' === $_GET['numbers'];

		$path = 'assets/css/info-letter-print.css';
		wp_register_style( 'rockaden-info-letter-print', get_theme_file_uri( $path ), [], (string) filemtime( get_theme_file_path( $path ) ) );
		// Splits the letter into the A4 pages shown on screen and printed.
		$script = 'assets/js/info-letter-print.js';
		wp_register_script( 'rockaden-info-letter-print', get_theme_file_uri( $script ), [], (string) filemtime( get_theme_file_path( $script ) ), true );

		header( 'Content-Type: text/html; charset=UTF-8' );
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>">
<head>
	<meta charset="UTF-8">
	<title><?php echo esc_html( get_the_title( $letter ) ); ?></title>
		<?php wp_print_styles( array_merge( self::$print_assets['styles'], [ 'rockaden-info-letter-print' ] ) ); ?>
</head>
<body class="<?php echo $numbers ? '' : 'rc-il-no-numbers'; ?>">
	<form class="rc-il-toolbar" method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( self::PRINT_ACTION ); ?>">
		<input type="hidden" name="post" value="<?php echo esc_attr( (string) $letter->ID ); ?>">
		<?php wp_nonce_field( self::PRINT_ACTION, '_wpnonce', false ); ?>
		<?php if ( $schools ) : ?>
			<label>
				<?php esc_html_e( 'School', 'rockaden-theme' ); ?>
				<select name="school" onchange="this.form.submit()">
					<?php foreach ( $schools as $name ) : ?>
						<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $name, $school ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		<?php endif; ?>
		<label>
			<input type="hidden" name="numbers" value="0">
			<input type="checkbox" name="numbers" value="1" <?php checked( $numbers ); ?> onchange="this.form.submit()">
			<?php esc_html_e( 'Page numbers', 'rockaden-theme' ); ?>
		</label>
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Print / Save as PDF', 'rockaden-theme' ); ?></button>
		<span><?php esc_html_e( 'This bar is not printed.', 'rockaden-theme' ); ?></span>
		<?php // Shown by info-letter-print.js outside Chrome and Edge. ?>
		<span class="rc-il-browser-note" hidden><?php esc_html_e( 'Tip: make the PDF in Chrome or Edge. In this browser the page numbers may be missing and the browser\'s own headers may be printed.', 'rockaden-theme' ); ?></span>
	</form>
	<main class="rc-il-page">
		<?php echo wp_kses_post( $body ); ?>
	</main>
		<?php wp_print_scripts( array_merge( self::$print_assets['scripts'], [ 'rockaden-info-letter-print' ] ) ); ?>
</body>
</html>
		<?php
		exit;
	}
}
