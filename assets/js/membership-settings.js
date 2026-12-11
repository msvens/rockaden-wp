/**
 * Membership settings page: add and remove rows of the tags table.
 *
 * No-build / vanilla JS like the theme's other admin scripts. The row markup
 * lives once, in PHP (render_tag_row), as a <template> with __i__ where the
 * row index goes; a new row gets an index no saved row uses.
 */
( function () {
	var table = document.querySelector( '.rc-ms-tags tbody' );
	var template = document.getElementById( 'rc-ms-tag-template' );
	var add = document.querySelector( '.rc-ms-add-tag' );
	if ( ! table || ! template || ! add ) {
		return;
	}
	var next = table.rows.length;

	add.addEventListener( 'click', function () {
		var html = template.innerHTML.replace( /__i__/g, String( next++ ) );
		table.insertAdjacentHTML( 'beforeend', html );
		table.rows[ table.rows.length - 1 ].querySelector( 'input' ).focus();
	} );

	table.addEventListener( 'click', function ( e ) {
		if ( e.target.classList.contains( 'rc-ms-remove-tag' ) ) {
			e.target.closest( 'tr' ).remove();
		}
	} );
} )();
