/**
 * KI-Kennzeichnung – Overlay an das Layout des Themes anpassen.
 *
 * Das Label steckt mit dem Bild in einem Wrapper (span.mvaik-overlay). Positioniert
 * ein Theme oder Page-Builder das Bild absolut in einem Kasten mit festem
 * Seitenverhältnis (z. B. Elementor-Raster), würde der Wrapper zum 0×0 großen
 * Bezugsrahmen und das Bild schrumpfen. Dann füllt der Wrapper den Kasten aus
 * (.mvaik-overlay--fill). Erzwingt der Elternkasten ein Seitenverhältnis per
 * aspect-ratio, streckt sich der Wrapper auf dessen Größe (.mvaik-overlay--stretch).
 *
 * Geprüft wird mehrfach, weil Layout-CSS (Page-Builder, Optimierungs-Plugins mit
 * asynchronem CSS) oft erst nach dem Skript greift.
 */
( function () {
	'use strict';

	function check( span ) {
		var img = span.querySelector( 'img' );
		var parent = span.parentElement;
		if ( ! img || ! parent ) {
			return;
		}
		var pos = window.getComputedStyle( img ).position;
		if ( 'absolute' === pos || 'fixed' === pos ) {
			span.classList.add( 'mvaik-overlay--fill' );
			span.classList.remove( 'mvaik-overlay--stretch' );
			return;
		}
		if ( span.classList.contains( 'mvaik-overlay--fill' ) ) {
			return;
		}
		var ratio = window.getComputedStyle( parent ).aspectRatio;
		if ( ratio && 'auto' !== ratio ) {
			span.classList.add( 'mvaik-overlay--stretch' );
		}
	}

	function run() {
		var spans = document.querySelectorAll( '.mvaik-overlay' );
		for ( var i = 0; i < spans.length; i++ ) {
			check( spans[ i ] );
		}
	}

	var timer = null;
	function soon( delay ) {
		if ( timer ) {
			return;
		}
		timer = window.setTimeout( function () {
			timer = null;
			run();
		}, delay || 50 );
	}

	run();
	document.addEventListener( 'DOMContentLoaded', run );
	window.addEventListener( 'load', function () {
		run();
		window.setTimeout( run, 500 );
		window.setTimeout( run, 2000 );
	} );
	window.addEventListener( 'resize', function () {
		soon( 150 );
	} );

	// Bild fertig geladen (load blubbert nicht, daher in der Capture-Phase).
	document.addEventListener( 'load', function ( e ) {
		if ( e.target && 'IMG' === e.target.tagName && e.target.closest && e.target.closest( '.mvaik-overlay' ) ) {
			soon();
		}
	}, true );

	// Nachgeladene Inhalte (z. B. „Mehr laden“, Filter, Infinite Scroll).
	if ( 'MutationObserver' in window ) {
		new MutationObserver( function ( list ) {
			for ( var i = 0; i < list.length; i++ ) {
				if ( list[ i ].addedNodes.length ) {
					soon();
					return;
				}
			}
		} ).observe( document.documentElement, { childList: true, subtree: true } );
	}
} )();
