/* KI-Kennzeichnung – Backend: Live-Vorschau + Tabs */
( function () {
	'use strict';

	/* ---- Live-Vorschau ---- */
	function checked( name ) {
		var el = document.querySelector( 'input[name="mvaik_settings[' + name + ']"]:checked' );
		return el ? el.value : null;
	}

	function updatePreview() {
		var badge = document.querySelector( '.mvaik-preview .mvaik-badge' );
		if ( ! badge ) {
			return;
		}
		var pos  = checked( 'position' );
		var size = checked( 'size' );

		badge.className = 'mvaik-badge';
		if ( pos ) {
			badge.classList.add( 'mvaik-pos-' + pos );
		}
		if ( size ) {
			badge.classList.add( 'mvaik-size-' + size );
		}
	}

	document.addEventListener( 'change', function ( e ) {
		if ( e.target && e.target.name &&
			( e.target.name === 'mvaik_settings[position]' || e.target.name === 'mvaik_settings[size]' ) ) {
			updatePreview();
		}
	} );

	/* ---- Tabs ---- */
	function activateTab( name ) {
		var tabs = document.querySelectorAll( '.mvaik-tab' );
		var panels = document.querySelectorAll( '.mvaik-tabpanel' );

		tabs.forEach( function ( t ) {
			var active = t.getAttribute( 'data-mvaik-tab' ) === name;
			t.classList.toggle( 'is-active', active );
			t.setAttribute( 'aria-selected', active ? 'true' : 'false' );
		} );
		panels.forEach( function ( p ) {
			p.hidden = p.getAttribute( 'data-mvaik-panel' ) !== name;
		} );

		var wrap = document.querySelector( '.mvaik-wrap' );
		if ( wrap ) {
			wrap.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var trigger = e.target.closest( '[data-mvaik-tab]' );
		if ( ! trigger ) {
			return;
		}
		e.preventDefault();
		activateTab( trigger.getAttribute( 'data-mvaik-tab' ) );
	} );

	function init() {
		updatePreview();
	}

	if ( document.readyState !== 'loading' ) {
		init();
	} else {
		document.addEventListener( 'DOMContentLoaded', init );
	}
} )();
