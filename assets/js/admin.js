/* Codevyne AI Chat Assistant: settings page helpers (section menu, unsaved-changes bar, copy), colour and image pickers. */
( function () {
	'use strict';
	var page = document.querySelector( '.codevynewp-ai-settings' );
	if ( ! page ) {
		return;
	}

	// Highlight the menu link of the section in view.
	var links = Array.prototype.slice.call( page.querySelectorAll( '.codevynewp-ai-nav a' ) );
	var sections = links.map( function ( a ) {
		return document.getElementById( a.getAttribute( 'href' ).slice( 1 ) );
	} );
	function mark() {
		var current = 0;
		sections.forEach( function ( sec, i ) {
			if ( sec && sec.getBoundingClientRect().top < 140 ) {
				current = i;
			}
		} );
		if ( window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4 ) {
			current = sections.length - 1;
		}
		links.forEach( function ( a, i ) {
			a.classList.toggle( 'is-current', i === current );
			if ( i === current ) {
				a.setAttribute( 'aria-current', 'true' );
			} else {
				a.removeAttribute( 'aria-current' );
			}
		} );
	}
	window.addEventListener( 'scroll', mark, { passive: true } );
	window.addEventListener( 'resize', mark );
	mark();

	// Show "You have unsaved changes" in the save bar after any change.
	var form = document.getElementById( 'codevynewp-ai-settings-form' );
	var bar = page.querySelector( '.codevynewp-ai-savebar' );
	var text = bar ? bar.querySelector( '.codevynewp-ai-savebar__text' ) : null;
	function dirty() {
		if ( bar && ! bar.classList.contains( 'is-dirty' ) ) {
			bar.classList.add( 'is-dirty' );
			text.textContent = text.getAttribute( 'data-dirty' );
		}
	}
	if ( form ) {
		form.addEventListener( 'input', dirty );
		form.addEventListener( 'change', dirty );
		form.addEventListener( 'codevynewp-ai-changed', dirty );
	}

	// Move AI services up and down in the order list.
	var order = document.getElementById( 'codevynewp-ai-order' );
	if ( order ) {
		order.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.codevynewp-ai-order__up, .codevynewp-ai-order__down' );
			if ( ! btn ) {
				return;
			}
			var item = btn.closest( '.codevynewp-ai-order__item' );
			var up = btn.classList.contains( 'codevynewp-ai-order__up' );
			var other = up ? item.previousElementSibling : item.nextElementSibling;
			if ( ! other ) {
				return;
			}
			if ( up ) {
				order.insertBefore( item, other );
			} else {
				order.insertBefore( other, item );
			}
			// At the top or bottom this button hides, so keep focus on the item's other button.
			var edge = up ? ! item.previousElementSibling : ! item.nextElementSibling;
			var target = edge ? item.querySelector( up ? '.codevynewp-ai-order__down' : '.codevynewp-ai-order__up' ) : btn;
			( target || btn ).focus();
			order.dispatchEvent( new window.CustomEvent( 'codevynewp-ai-changed', { bubbles: true } ) );
		} );
	}

	// Click the shortcode to copy it.
	Array.prototype.forEach.call( page.querySelectorAll( '.codevynewp-ai-copy' ), function ( code ) {
		function copy() {
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( code.textContent ).then( function () {
					code.classList.add( 'is-copied' );
					window.setTimeout( function () {
						code.classList.remove( 'is-copied' );
					}, 1500 );
				} ).catch( function () {} );
			}
		}
		code.addEventListener( 'click', copy );
		code.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				copy();
			}
		} );
	} );
}() );

/* Colour and image pickers. */
( function ( $ ) {
	'use strict';
	function changed( el ) {
		el.dispatchEvent( new window.CustomEvent( 'codevynewp-ai-changed', { bubbles: true } ) );
	}
	if ( $.fn.wpColorPicker ) {
		$( '.codevynewp-ai-color' ).wpColorPicker( {
			change: function ( e ) {
				changed( e.target );
			},
			clear: function ( e ) {
				changed( e.target );
			}
		} );
	}
	if ( ! window.wp || ! wp.media ) {
		return;
	}
	var strings = window.codevynewpAiAdmin || {};

	$( '[data-codevynewp-ai-image]' ).each( function () {
		var box = $( this );
		var input = box.find( '[data-codevynewp-ai-image-id]' );
		var preview = box.find( '.codevynewp-ai-image-field__preview' );
		var choose = box.find( '[data-codevynewp-ai-image-choose]' );
		var remove = box.find( '[data-codevynewp-ai-image-remove]' );
		var frame;

		function show( url ) {
			preview.empty();
			if ( url ) {
				$( '<img alt="">' ).attr( 'src', url ).appendTo( preview );
			}
			preview.prop( 'hidden', ! url );
			remove.prop( 'hidden', ! url );
			choose.text( choose.attr( url ? 'data-label-change' : 'data-label-choose' ) );
			changed( box[ 0 ] );
		}

		choose.on( 'click', function ( e ) {
			e.preventDefault();
			if ( ! frame ) {
				frame = wp.media( {
					title: strings.choose || 'Choose an image',
					button: { text: strings.use || 'Use this image' },
					library: { type: 'image' },
					multiple: false
				} );
				frame.on( 'select', function () {
					var file = frame.state().get( 'selection' ).first().toJSON();
					var sizes = file.sizes || {};
					var url = ( sizes.thumbnail || sizes.medium || sizes.full || file ).url;
					input.val( file.id );
					show( url );
				} );
			}
			frame.open();
		} );

		remove.on( 'click', function ( e ) {
			e.preventDefault();
			input.val( '0' );
			show( '' );
		} );
	} );
}( jQuery ) );
