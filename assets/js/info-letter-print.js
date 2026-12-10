/**
 * Info letter print view: split the letter into A4 pages on screen, and make
 * printing use exactly those pages (Rockaden_Theme_Info_Letter::handle_print).
 *
 * Measured, not predicted: the letter starts as one sheet at the printed width
 * (A4 minus the @page margins). Its top-level blocks are moved onto pages one
 * by one; a block that would run past the printable height starts a new page,
 * and takes a heading just before it along, so no heading is left alone at
 * the bottom of a page. Blocks are never split. Every page after the first
 * starts a new page in print (info-letter-print.css), so the browser makes no
 * break decisions of its own and the paper matches the screen.
 *
 * Without JavaScript the letter stays one sheet and the browser breaks it.
 *
 * No-build / vanilla JS like the theme's other scripts.
 */
( function () {
	/** Printable height: A4 297mm minus the 18mm + 20mm @page margins. */
	var PRINTABLE = '259mm';
	/** Room left unused on each page, so rounding never pushes a page over. */
	var SAFETY_PX = 12;

	function toPx( length ) {
		var probe = document.createElement( 'div' );
		probe.style.cssText = 'position:absolute;visibility:hidden;height:' + length;
		document.body.appendChild( probe );
		var px = probe.getBoundingClientRect().height;
		probe.remove();
		return px;
	}

	/** Height the content of a page takes up, floats included. */
	function used( page ) {
		var top = page.getBoundingClientRect().top + parseFloat( getComputedStyle( page ).paddingTop );
		var bottom = top;
		Array.prototype.forEach.call( page.children, function ( child ) {
			bottom = Math.max( bottom, child.getBoundingClientRect().bottom );
		} );
		return bottom - top;
	}

	function isHeading( el ) {
		return /^H[1-6]$/.test( el.tagName );
	}

	function paginate() {
		var sheet = document.querySelector( '.rc-il-page' );
		if ( ! sheet ) {
			return;
		}
		var limit = toPx( PRINTABLE ) - SAFETY_PX;
		var blocks = Array.prototype.slice.call( sheet.children );
		var pages = [];

		function newPage() {
			var page = document.createElement( 'div' );
			page.className = 'rc-il-page';
			sheet.parentNode.insertBefore( page, sheet );
			pages.push( page );
			return page;
		}

		var page = newPage();
		blocks.forEach( function ( block ) {
			page.appendChild( block );
			if ( page.children.length < 2 || used( page ) <= limit ) {
				return;
			}
			// Does not fit: start a new page with this block, and with any
			// headings right before it, unless they are all the page has.
			var carry = [ block ];
			var prev = block.previousElementSibling;
			while ( prev && isHeading( prev ) && prev !== page.firstElementChild ) {
				carry.unshift( prev );
				prev = prev.previousElementSibling;
			}
			page = newPage();
			carry.forEach( function ( el ) {
				page.appendChild( el );
			} );
		} );

		sheet.remove();
		pages.forEach( function ( p, i ) {
			p.setAttribute( 'data-page', ( i + 1 ) + ' / ' + pages.length );
		} );
	}

	// Page numbers and the removal of the browser's own header and footer
	// lines rely on @page margin boxes, which only Chromium browsers (Chrome,
	// Edge) print. navigator.userAgentData exists only in those.
	if ( ! navigator.userAgentData ) {
		var note = document.querySelector( '.rc-il-browser-note' );
		if ( note ) {
			note.hidden = false;
		}
	}

	// Measure once images and fonts are in, so every block has its final size.
	window.addEventListener( 'load', function () {
		( document.fonts ? document.fonts.ready : Promise.resolve() ).then( paginate );
	} );
} )();
