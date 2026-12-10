<?php
/**
 * Rockaden Theme functions.
 *
 * @package Rockaden_Theme
 */

defined( 'ABSPATH' ) || exit;

// GitHub-based update checker. Reads release assets from the rockaden-wp
// repository and lets WordPress show the standard "update available" UI in
// Appearance → Themes. Pre-releases on GitHub are skipped automatically.
if ( file_exists( get_theme_file_path( 'vendor/autoload.php' ) ) ) {
	require_once get_theme_file_path( 'vendor/autoload.php' );

	$rockaden_theme_update_checker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
		'https://github.com/msvens/rockaden-wp/',
		get_theme_file_path( 'style.css' ),
		'rockaden-theme'
	);
	// enableReleaseAssets() lives on the GitHub API subclass, not on the base
	// Vcs\Api that getVcsApi() is typed to return. Checked by method rather than
	// by class: the library namespaces its classes by version (v5p6, v5p7, …),
	// so naming one means a routine dependency bump silently stops matching.
	// REQUIRE_RELEASE_ASSETS: a release without a matching asset must never be
	// replaced by its auto-generated source zip, which lacks vendor/ and would
	// install a broken copy. (The constant is inherited from Vcs\Api, so the
	// versioned class name is still not spelled out).
	$rockaden_vcs_api = $rockaden_theme_update_checker->getVcsApi();
	if ( method_exists( $rockaden_vcs_api, 'enableReleaseAssets' ) ) {
		$rockaden_vcs_api->enableReleaseAssets( '/rockaden-theme\.zip$/', $rockaden_vcs_api::REQUIRE_RELEASE_ASSETS );
	}
}

// Include theme classes.
require_once get_theme_file_path( 'inc/class-theme-settings.php' );
require_once get_theme_file_path( 'inc/class-theme-setup.php' );
require_once get_theme_file_path( 'inc/class-theme-shop.php' );
require_once get_theme_file_path( 'inc/class-theme-feedback.php' );
require_once get_theme_file_path( 'inc/class-theme-membership.php' );
require_once get_theme_file_path( 'inc/class-theme-membership-settings.php' );
require_once get_theme_file_path( 'inc/class-theme-info-letter.php' );
require_once get_theme_file_path( 'inc/class-theme-section-nav.php' );
require_once get_theme_file_path( 'inc/class-theme-comments.php' );
require_once get_theme_file_path( 'inc/class-theme-excerpt.php' );
require_once get_theme_file_path( 'inc/class-theme-i18n.php' );
require_once get_theme_file_path( 'inc/class-theme-reactions.php' );

// Cookie-driven front-end locale + data-lang + textdomain (visitor SV/EN switch).
Rockaden_Theme_I18n::register();

// Comments disabled site-wide (new + old posts) + admin tidy-up.
Rockaden_Theme_Comments::register();

// Content-aware post excerpts (hide "Läs mer" when nothing is truncated).
Rockaden_Theme_Excerpt::register();

// Theme activation: create stub pages + default settings.
add_action( 'after_switch_theme', [ 'Rockaden_Theme_Setup', 'activate' ] );

// Shop feature (rc_shop_item CPT + meta, REST endpoint, pricing meta box).
add_action( 'init', [ 'Rockaden_Theme_Shop', 'register' ] );
add_action( 'rest_api_init', [ 'Rockaden_Theme_Shop', 'register_routes' ] );
add_action( 'add_meta_boxes', [ 'Rockaden_Theme_Shop', 'add_meta_box' ] );
add_action( 'save_post_rc_shop_item', [ 'Rockaden_Theme_Shop', 'save' ], 10, 2 );

// Feedback feature (rc_feedback CPT to store submissions + public REST endpoint
// behind the feedback-form block on the Contact page).
add_action( 'init', [ 'Rockaden_Theme_Feedback', 'register' ] );
add_action( 'rest_api_init', [ 'Rockaden_Theme_Feedback', 'register_routes' ] );
add_action( 'add_meta_boxes', [ 'Rockaden_Theme_Feedback', 'add_meta_box' ] );
add_filter( 'manage_rc_feedback_posts_columns', [ 'Rockaden_Theme_Feedback', 'columns' ] );
add_action( 'manage_rc_feedback_posts_custom_column', [ 'Rockaden_Theme_Feedback', 'column_content' ], 10, 2 );

// Membership requests (rc_member_request CPT, public REST endpoint behind the
// membership-form block, emails, and the editor-only handled flow).
Rockaden_Theme_Membership::hooks();

// Membership settings: own option + page under the Membership menu.
Rockaden_Theme_Membership_Settings::hooks();

// Info letters (rc_info_letter CPT): written in the block editor, sent with the
// membership confirmation and printable as handouts.
Rockaden_Theme_Info_Letter::hooks();

// Emoji reactions on news posts (rc_reactions meta + public REST endpoint
// behind the reactions block and the latest-news cards).
add_action( 'init', [ 'Rockaden_Theme_Reactions', 'register' ] );
add_action( 'rest_api_init', [ 'Rockaden_Theme_Reactions', 'register_routes' ] );

// Admin settings page.
add_action( 'admin_menu', [ 'Rockaden_Theme_Settings', 'register_page' ] );
add_action( 'admin_enqueue_scripts', [ 'Rockaden_Theme_Settings', 'enqueue_admin_assets' ] );
add_action( 'admin_post_rockaden_save_settings', [ 'Rockaden_Theme_Settings', 'handle_save' ] );

// Page display meta box (title visibility + sidebar override).
add_action( 'add_meta_boxes', [ 'Rockaden_Theme_Settings', 'register_page_display_meta_box' ] );
add_action( 'save_post_page', [ 'Rockaden_Theme_Settings', 'save_page_display_meta' ] );
add_filter( 'body_class', [ 'Rockaden_Theme_Settings', 'body_class_for_page_display' ] );

// Swap in the English home page at / for English visitors. Front end only;
// see Rockaden_Theme_Settings::filter_front_page() for why.
add_filter( 'pre_option_page_on_front', [ 'Rockaden_Theme_Settings', 'filter_front_page' ] );

// Section menu meta box (editor view + reorder/label/hide of the section sidebar menu).
add_action( 'init', [ 'Rockaden_Theme_Section_Nav', 'register' ] );
add_action( 'add_meta_boxes', [ 'Rockaden_Theme_Settings', 'register_section_menu_meta_box' ] );
add_action( 'admin_enqueue_scripts', [ 'Rockaden_Theme_Settings', 'enqueue_section_menu_assets' ] );


/**
 * Inline <head> script to apply dark mode class before render (prevents flash).
 * Also outputs the logo URL as a CSS custom property.
 */
add_action(
	'wp_head',
	function (): void {
		?>
	<script>
	(function(){var t=localStorage.getItem('theme');if(t==='dark')document.documentElement.classList.add('dark');})();
	</script>
	<style>
	:root { --rockaden-logo-url: url('<?php echo esc_url( get_theme_file_uri( 'assets/images/logo-2024.png' ) ); ?>'); }
	</style>
		<?php
	},
	1
);

/**
 * Enqueue custom styles (dark mode, etc.).
 */
add_action(
	'wp_enqueue_scripts',
	function (): void {
		wp_enqueue_style(
			'rockaden-custom',
			get_theme_file_uri( 'assets/css/custom.css' ),
			[ 'global-styles' ],
			wp_get_theme()->get( 'Version' )
		);
	}
);

/**
 * Load custom.css inside the block editor canvas so the editor renders
 * landing-page sections (and other custom layouts) the same way as the
 * frontend. Without this, editors see raw stacked blocks and can't
 * predict the final layout.
 */
add_action(
	'after_setup_theme',
	function (): void {
		add_editor_style( 'assets/css/custom.css' );
	}
);

/**
 * Enqueue dark mode toggle script.
 */
add_action(
	'wp_enqueue_scripts',
	function (): void {
		wp_enqueue_script(
			'rockaden-dark-mode',
			get_theme_file_uri( 'assets/js/dark-mode.js' ),
			[],
			wp_get_theme()->get( 'Version' ),
			true
		);
	}
);

/**
 * Enqueue language switcher script.
 */
add_action(
	'wp_enqueue_scripts',
	function (): void {
		wp_enqueue_script(
			'rockaden-language',
			get_theme_file_uri( 'assets/js/language.js' ),
			[],
			wp_get_theme()->get( 'Version' ),
			true
		);
	}
);

/**
 * Enqueue i18n post script (dates + "Läs mer" translation).
 */
add_action(
	'wp_enqueue_scripts',
	function (): void {
		wp_enqueue_script(
			'rockaden-i18n-post',
			get_theme_file_uri( 'assets/js/i18n-post.js' ),
			[ 'rockaden-language' ],
			wp_get_theme()->get( 'Version' ),
			true
		);
	}
);

/**
 * Enqueue navigation script (Mer dropdown + mobile drawer).
 * Pass settings to JS via wp_localize_script.
 */
add_action(
	'wp_enqueue_scripts',
	function (): void {
		wp_enqueue_script(
			'rockaden-navigation',
			get_theme_file_uri( 'assets/js/navigation.js' ),
			[ 'rockaden-dark-mode', 'rockaden-language' ],
			wp_get_theme()->get( 'Version' ),
			true
		);

		wp_localize_script(
			'rockaden-navigation',
			'rockadenNav',
			Rockaden_Theme_Settings::get_frontend_config()
		);
	}
);

/**
 * Register block patterns category.
 */
add_action(
	'init',
	function (): void {
		register_block_pattern_category(
			'rockaden',
			[
				'label' => __( 'Rockaden', 'rockaden-theme' ),
			]
		);
	}
);

/**
 * Register theme documentation pages with the plugin's docs system.
 */
add_action(
	'rc_register_docs',
	function (): void {
		if ( ! class_exists( 'Rockaden\Docs\DocsRegistry' ) ) {
			return;
		}
		$docs_dir = get_theme_file_path( 'docs/' );
		$entries  = [
			[
				'slug'       => 'sidor-och-mallar',
				'title_sv'   => 'Sidor och mallar',
				'title_en'   => 'Pages & templates',
				'section_sv' => 'Tema',
				'section_en' => 'Theme',
				'file'       => $docs_dir . 'sidor-och-mallar.html',
				'order'      => 10,
			],
			[
				'slug'       => 'monster',
				'title_sv'   => 'Mönster',
				'title_en'   => 'Patterns',
				'section_sv' => 'Tema',
				'section_en' => 'Theme',
				'file'       => $docs_dir . 'monster.html',
				'order'      => 15,
			],
			[
				'slug'       => 'innehall',
				'title_sv'   => 'Innehåll',
				'title_en'   => 'Content',
				'section_sv' => 'Tema',
				'section_en' => 'Theme',
				'file'       => $docs_dir . 'innehall.html',
				'order'      => 20,
			],
			[
				'slug'       => 'installningar',
				'title_sv'   => 'Inställningar',
				'title_en'   => 'Settings',
				'section_sv' => 'Tema',
				'section_en' => 'Theme',
				'file'       => $docs_dir . 'installningar.html',
				'order'      => 30,
			],
			[
				'slug'       => 'guide-lagg-till-vara',
				'title_sv'   => 'Lägg till en vara i butiken',
				'title_en'   => 'Add a shop item',
				'section_sv' => 'How-Tos',
				'section_en' => 'How-Tos',
				'file'       => $docs_dir . 'guide-lagg-till-vara.html',
				'order'      => 40,
			],
			[
				'slug'       => 'guide-sektionssida',
				'title_sv'   => 'Skapa en sektionssida med sidomeny',
				'title_en'   => 'Set up a section page with a side menu',
				'section_sv' => 'How-Tos',
				'section_en' => 'How-Tos',
				'file'       => $docs_dir . 'guide-sektionssida.html',
				'order'      => 60,
			],
			[
				'slug'       => 'guide-landing-hero',
				'title_sv'   => 'Redigera startsidans hero',
				'title_en'   => 'Edit the landing hero',
				'section_sv' => 'How-Tos',
				'section_en' => 'How-Tos',
				'file'       => $docs_dir . 'guide-landing-hero.html',
				'order'      => 70,
			],
			[
				'slug'       => 'guide-medlemsformular',
				'title_sv'   => 'Ta emot medlemsanmälningar',
				'title_en'   => 'Receive membership requests',
				'section_sv' => 'How-Tos',
				'section_en' => 'How-Tos',
				'file'       => $docs_dir . 'guide-medlemsformular.html',
				'order'      => 80,
			],
		];
		foreach ( $entries as $entry ) {
			\Rockaden\Docs\DocsRegistry::register( $entry );
		}
	}
);

/**
 * Register theme blocks.
 */
add_action(
	'init',
	function (): void {
		register_block_type( get_theme_file_path( 'blocks/section-nav' ) );
		register_block_type( get_theme_file_path( 'blocks/sidebar-panel' ) );
		register_block_type( get_theme_file_path( 'blocks/page-title' ) );
		register_block_type( get_theme_file_path( 'blocks/shop-grid' ) );
		register_block_type( get_theme_file_path( 'blocks/feedback-form' ) );
		register_block_type( get_theme_file_path( 'blocks/membership-form' ) );
		register_block_type( get_theme_file_path( 'blocks/letter-section' ) );
		register_block_type( get_theme_file_path( 'blocks/footer-nav' ) );
		register_block_type( get_theme_file_path( 'blocks/sidebar' ) );
		register_block_type( get_theme_file_path( 'blocks/sidebar-card' ) );
		register_block_type( get_theme_file_path( 'blocks/latest-news' ) );
		register_block_type( get_theme_file_path( 'blocks/reactions' ) );
	}
);

/**
 * Register per-block CSS files for core block overrides.
 * Each file loads only when its block is present on the page,
 * and automatically after global styles (correct cascade order).
 */
add_action(
	'init',
	function (): void {
		$blocks = [
			'core/post-template',
			'core/post-excerpt',
			'core/post-author',
			'core/post-title',
			'core/query',
			'core/heading',
		];
		foreach ( $blocks as $block ) {
			$slug = str_replace( '/', '-', $block );
			$path = "assets/blocks/{$slug}.css";
			if ( file_exists( get_theme_file_path( $path ) ) ) {
				wp_enqueue_block_style(
					$block,
					[
						'handle' => "rockaden-block-{$slug}",
						'src'    => get_theme_file_uri( $path ),
						'path'   => get_theme_file_path( $path ),
					]
				);
			}
		}
	}
);

