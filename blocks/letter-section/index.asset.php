<?php
/**
 * Asset manifest for the Letter Section editor script.
 *
 * Hand-authored (the theme has no build step) — mirrors blocks/shop-grid.
 * Registered by Rockaden_Theme_Info_Letter and enqueued on info letter screens
 * only, not through block.json, so the block is never offered elsewhere.
 *
 * @package Rockaden_Theme
 */

return [
	'dependencies' => [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components' ],
	// Version by filemtime so editing index.js always busts the editor cache.
	'version'      => (string) filemtime( __DIR__ . '/index.js' ),
];
