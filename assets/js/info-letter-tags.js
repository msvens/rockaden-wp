/**
 * Info letter editor: typing "{" offers the letter's tags ({fee}, {school} …)
 * with their current values, and inserts the chosen one.
 *
 * No-build / vanilla JS like the theme's block scripts. Enqueued on info letter
 * screens only (Rockaden_Theme_Info_Letter::enqueue_editor_assets), which also
 * prints the list as window.rcLetterTags: [{ key, value }].
 */
( function ( hooks, element ) {
	var tags = window.rcLetterTags || [];
	if ( ! tags.length ) {
		return;
	}
	var el = element.createElement;

	var completer = {
		name: 'rockaden-letter-tags',
		className: 'rockaden-letter-tags',
		triggerPrefix: '{',
		options: tags,
		getOptionKeywords: function ( tag ) {
			return [ tag.key ];
		},
		getOptionLabel: function ( tag ) {
			return el(
				'span',
				null,
				el( 'code', null, '{' + tag.key + '}' ),
				' ',
				el( 'span', { style: { opacity: 0.7 } }, tag.value )
			);
		},
		getOptionCompletion: function ( tag ) {
			return '{' + tag.key + '}';
		},
	};

	hooks.addFilter(
		'editor.Autocomplete.completers',
		'rockaden/letter-tags',
		function ( completers ) {
			return completers.concat( completer );
		}
	);
} )( window.wp.hooks, window.wp.element );
