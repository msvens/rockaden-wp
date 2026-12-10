<?php
/**
 * Server-side render for the Letter Section block.
 *
 * Keeps its content in the output it is meant for (print or email) and drops it
 * from the other. Outside a letter render — which should not happen, since the
 * block can only be inserted in info letters — the content is shown as is.
 *
 * No wrapper element: the section is an editing aid, and an extra div would
 * only get in the way of the email's inline styling.
 *
 * @package Rockaden
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Rendered child blocks.
 * @var WP_Block             $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

$rc_show_in = 'email' === ( $attributes['showIn'] ?? 'print' ) ? 'email' : 'print';

if ( Rockaden_Theme_Info_Letter::section_visible( $rc_show_in ) ) {
	echo wp_kses_post( $content );
}
