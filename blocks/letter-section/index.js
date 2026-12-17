/**
 * Editor script for the Letter Section block (rockaden/letter-section).
 *
 * No-build / vanilla JS: uses the global `wp` packages and wp.element.createElement
 * instead of JSX, so the theme needs no compilation step (mirrors
 * theme/blocks/sidebar). Dependencies are declared in the sibling
 * index.asset.php.
 *
 * A labelled, dashed box around content that is only in the printed letter or
 * only in the email. The box exists in the editor only: render.php outputs the
 * content without a wrapper, or nothing.
 *
 * Enqueued on info letter screens only (Rockaden_Theme_Info_Letter), so the
 * block is never offered in posts or pages.
 */
( function ( blocks, blockEditor, components, element ) {
	var el = element.createElement;
	var Fragment = element.Fragment;
	var useBlockProps = blockEditor.useBlockProps;
	var useInnerBlocksProps = blockEditor.useInnerBlocksProps;
	var InnerBlocks = blockEditor.InnerBlocks;
	var InspectorControls = blockEditor.InspectorControls;
	var BlockControls = blockEditor.BlockControls;
	var PanelBody = components.PanelBody;
	var SelectControl = components.SelectControl;
	var ToolbarGroup = components.ToolbarGroup;
	var ToolbarButton = components.ToolbarButton;

	var LABELS = {
		print: 'Only in print',
		email: 'Only in email',
	};
	var COLORS = {
		print: '#d97706',
		email: '#2563eb',
	};

	blocks.registerBlockType( 'rockaden/letter-section', {
		// Declared on the block type: the InnerBlocks prop is deprecated since WP 7.2.
		template: [ [ 'core/paragraph' ] ],
		edit: function ( props ) {
			var showIn = props.attributes.showIn === 'email' ? 'email' : 'print';
			var setShowIn = function ( val ) {
				props.setAttributes( { showIn: val } );
			};

			var blockProps = useBlockProps( {
				style: {
					border: '2px dashed ' + COLORS[ showIn ],
					borderRadius: '4px',
					padding: '28px 16px 8px',
					position: 'relative',
				},
			} );
			var innerBlocksProps = useInnerBlocksProps();

			return el(
				Fragment,
				null,
				el(
					BlockControls,
					null,
					el(
						ToolbarGroup,
						null,
						el( ToolbarButton, {
							text: 'Print',
							isPressed: showIn === 'print',
							onClick: function () {
								setShowIn( 'print' );
							},
						} ),
						el( ToolbarButton, {
							text: 'Email',
							isPressed: showIn === 'email',
							onClick: function () {
								setShowIn( 'email' );
							},
						} )
					)
				),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Letter section' },
						el( SelectControl, {
							label: 'Show in',
							value: showIn,
							options: [
								{ label: LABELS.print, value: 'print' },
								{ label: LABELS.email, value: 'email' },
							],
							help: 'Content outside a section is in both.',
							onChange: setShowIn,
						} )
					)
				),
				el(
					'div',
					blockProps,
					el(
						'span',
						{
							style: {
								position: 'absolute',
								top: '4px',
								left: '8px',
								fontSize: '11px',
								fontWeight: 600,
								letterSpacing: '.05em',
								textTransform: 'uppercase',
								color: COLORS[ showIn ],
							},
						},
						LABELS[ showIn ]
					),
					el( 'div', innerBlocksProps )
				)
			);
		},
		// Server-rendered, so save() only preserves the child markup for
		// render.php to receive as $content.
		save: function () {
			return el( InnerBlocks.Content );
		},
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.components, window.wp.element );
