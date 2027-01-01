/**
 * Bookalia Elementor kit: page numbers and "Load more" for lists, and the optional search box.
 * Works on lists drawn on the server and on lists the website script draws later. Category chips
 * and searching reset to the first page.
 */
( function () {
	// Add-ons name their own lists and cards in window.bookaliaKit, set before this script.
	var more = window.bookaliaKit || {};
	var LIST = [ '.bkw-grid' ].concat( more.lists || [] ).join( ',' );
	// Every kind of card a list widget draws. Search hides the outermost match.
	var CARDS = [ '.bkw-card' ].concat( more.cards || [] ).join( ',' );

	function plain( text ) {
		text = String( text || '' ).toLowerCase();
		return text.normalize ? text.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ) : text;
	}

	function cards( w ) {
		return Array.prototype.filter.call( w.querySelectorAll( CARDS ), function ( c ) {
			return ! ( c.parentElement && c.parentElement.closest( CARDS ) );
		} );
	}

	function search( w ) {
		var input = w.querySelector( '.bk-el-search input' );
		if ( ! input ) {
			return;
		}
		var words = plain( input.value ).split( /\s+/ ).filter( Boolean );
		var shown = 0;
		cards( w ).forEach( function ( c ) {
			var text = plain( c.textContent );
			var hit = words.every( function ( word ) {
				return -1 !== text.indexOf( word );
			} );
			c.classList.toggle( 'bk-miss', ! hit );
			if ( hit && ! c.hidden ) {
				shown++;
			}
		} );
		var none = w.querySelector( '.bk-el-none' );
		if ( none ) {
			var text = words.length && ! shown ? none.getAttribute( 'data-text' ) || '' : '';
			if ( none.textContent !== text ) {
				none.textContent = text;
			}
		}
		if ( w.hasAttribute( 'data-per-page' ) ) {
			w.setAttribute( 'data-page', '1' );
			draw( w );
		}
	}

	function draw( w ) {
		var g = w.querySelector( LIST );
		if ( ! g || ! g.children.length ) {
			return false;
		}
		var per = parseInt( w.getAttribute( 'data-per-page' ), 10 ) || 0;
		var mode = w.getAttribute( 'data-paging' );
		var page = parseInt( w.getAttribute( 'data-page' ) || '1', 10 );
		Array.prototype.forEach.call( g.children, function ( c ) {
			c.classList.remove( 'bk-off' );
		} );
		var list = Array.prototype.filter.call( g.children, function ( c ) {
			return ! c.hidden && ! c.classList.contains( 'bk-miss' );
		} );
		var pages = Math.max( 1, Math.ceil( list.length / per ) );
		page = Math.min( page, pages );
		list.forEach( function ( c, i ) {
			var on = 'more' === mode ? i < page * per : i >= ( page - 1 ) * per && i < page * per;
			if ( ! on ) {
				c.classList.add( 'bk-off' );
			}
		} );
		var nav = w.querySelector( '.bk-el-pages' );
		if ( ! nav ) {
			nav = document.createElement( 'nav' );
			nav.className = 'bk-el-pages';
			g.parentNode.insertBefore( nav, g.nextSibling );
		}
		nav.innerHTML = '';
		var add = function ( text, to, current ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.textContent = text;
			if ( current ) {
				b.setAttribute( 'aria-current', 'page' );
			}
			b.addEventListener( 'click', function () {
				w.setAttribute( 'data-page', String( to ) );
				draw( w );
			} );
			nav.appendChild( b );
		};
		if ( 'more' === mode ) {
			if ( page < pages ) {
				add( w.getAttribute( 'data-more' ) || '+', page + 1, false );
			}
		} else if ( pages > 1 ) {
			for ( var p = 1; p <= pages; p++ ) {
				add( String( p ), p, p === page );
			}
		}
		return true;
	}

	function all( root ) {
		( root || document ).querySelectorAll( '.bk-el[data-per-page]' ).forEach( function ( w ) {
			if ( draw( w ) || ! window.MutationObserver ) {
				return;
			}
			var mo = new window.MutationObserver( function () {
				if ( draw( w ) ) {
					mo.disconnect();
				}
			} );
			mo.observe( w, { childList: true, subtree: true } );
		} );
	}

	document.addEventListener( 'input', function ( e ) {
		var input = e.target.closest && e.target.closest( '.bk-el-search input' );
		if ( input ) {
			search( input.closest( '.bk-el' ) );
		}
	} );
	// Enter in the search box never sends a form the widget sits in.
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' === e.key && e.target.closest && e.target.closest( '.bk-el-search input' ) ) {
			e.preventDefault();
		}
	} );
	document.addEventListener( 'click', function ( e ) {
		var chip = e.target.closest && e.target.closest( '.bk-el .bkf-chip' );
		if ( chip ) {
			var w = chip.closest( '.bk-el' );
			setTimeout( function () {
				if ( w.querySelector( '.bk-el-search input' ) ) {
					// Counts the cards the chip left, and redraws the pages.
					search( w );
				} else if ( w.hasAttribute( 'data-per-page' ) ) {
					w.setAttribute( 'data-page', '1' );
					draw( w );
				}
			}, 0 );
		}
	} );
	if ( 'loading' !== document.readyState ) {
		all();
	} else {
		document.addEventListener( 'DOMContentLoaded', function () {
			all();
		} );
	}
	window.addEventListener( 'elementor/frontend/init', function () {
		if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/widget', function ( s ) {
				var el = s && s[ 0 ] ? s[ 0 ] : s;
				if ( el && el.querySelectorAll ) {
					all( el );
				}
			} );
		}
	} );
} )();

/**
 * Bookalia sliders: a native scroll-snap row with arrows, dots, autoplay, loop, keyboard and mouse
 * drag. Touch swiping is the browser's own scrolling. Works right to left, waits for lists the
 * website script draws, and never plays by itself for visitors who ask for less motion.
 */
( function () {
	var more = window.bookaliaKit || {};
	var TRACK = [ '.bkw-grid' ].concat( more.tracks || [] ).join( ',' );
	var SLIDES = [ '.bkw-card' ].concat( more.slides || [] ).join( ',' );
	var SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>';
	var calm = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	// Change hidden only when it differs, so the watcher below does not wake itself up.
	function hide( el, yes ) {
		if ( el.hidden !== yes ) {
			el.hidden = yes;
		}
	}

	function slidesOf( track ) {
		return Array.prototype.filter.call( track.children, function ( c ) {
			return ! c.hidden && c.matches( SLIDES );
		} );
	}

	function setup( w ) {
		if ( w.bkSlider ) {
			w.bkSlider.sync();
			return true;
		}
		var track = w.querySelector( TRACK );
		if ( ! track || ! slidesOf( track ).length ) {
			return false;
		}
		var cfg = {};
		try {
			cfg = JSON.parse( w.getAttribute( 'data-bk-slider' ) || '{}' );
		} catch ( e ) {
			cfg = {};
		}
		var text = cfg.text || {};
		var rtl = 'rtl' === window.getComputedStyle( track ).direction;
		var timer = 0;
		var anim = 0;
		var hold = false;
		var at = 0;

		track.setAttribute( 'tabindex', '0' );
		track.setAttribute( 'aria-live', cfg.autoplay && ! calm ? 'off' : 'polite' );

		// Arrows and dots live outside the list, so the website script can draw the list again.
		var prev;
		var next;
		var dots;
		if ( cfg.arrows ) {
			var make = function ( cls, label ) {
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'bk-sl-btn ' + cls;
				b.setAttribute( 'aria-label', label || '' );
				b.innerHTML = SVG;
				return b;
			};
			prev = make( 'bk-sl-prev', text.prev );
			next = make( 'bk-sl-next', text.next );
			// The arrow drawing points back; flip the one that points forward (right to left too).
			( rtl ? prev : next ).querySelector( 'svg' ).style.transform = 'scaleX(-1)';
			if ( 'sides' === cfg.arrows_at ) {
				w.appendChild( prev );
				w.appendChild( next );
			} else {
				var nav = document.createElement( 'div' );
				nav.className = 'bk-sl-nav is-arrows';
				nav.appendChild( prev );
				nav.appendChild( next );
				if ( 'above' === cfg.arrows_at ) {
					var head = w.querySelector( '.bk-el-head' );
					w.insertBefore( nav, head ? head.nextSibling : w.firstChild );
				} else {
					w.appendChild( nav );
				}
			}
			prev.addEventListener( 'click', function () {
				go( at - 1, true );
			} );
			next.addEventListener( 'click', function () {
				go( at + 1, true );
			} );
		}
		if ( cfg.dots ) {
			dots = document.createElement( 'div' );
			dots.className = 'bk-sl-dots';
			w.appendChild( dots );
		}

		// How far each slide is from the start (or centre) of the row, in scroll pixels.
		function offset( slide ) {
			var t = track.getBoundingClientRect();
			var r = slide.getBoundingClientRect();
			var cs = window.getComputedStyle( track );
			if ( cfg.center ) {
				return r.left + r.width / 2 - ( t.left + t.width / 2 );
			}
			return rtl ? r.right - ( t.right - parseFloat( cs.paddingRight || 0 ) ) : r.left - ( t.left + parseFloat( cs.paddingLeft || 0 ) );
		}

		// Last slide that can be the first one shown (later ones are already in view).
		function last() {
			var list = slidesOf( track );
			if ( cfg.center ) {
				return list.length - 1;
			}
			var max = track.scrollWidth - track.clientWidth;
			for ( var i = 0; i < list.length; i++ ) {
				// How far along the row the slide starts; right to left counts the other way.
				var along = Math.abs( track.scrollLeft ) + ( rtl ? -offset( list[ i ] ) : offset( list[ i ] ) );
				if ( along >= max - 2 ) {
					return i;
				}
			}
			return list.length - 1;
		}

		function current() {
			var list = slidesOf( track );
			var best = 0;
			var near = Infinity;
			list.forEach( function ( s, i ) {
				var d = Math.abs( offset( s ) );
				if ( d < near ) {
					near = d;
					best = i;
				}
			} );
			return best;
		}

		function go( i, user ) {
			var list = slidesOf( track );
			var end = last();
			if ( i > end ) {
				i = cfg.loop ? 0 : end;
			} else if ( i < 0 ) {
				i = cfg.loop ? end : 0;
			}
			at = i;
			var delta = offset( list[ i ] );
			var from = track.scrollLeft;
			var ms = calm ? 0 : cfg.speed;
			window.cancelAnimationFrame( anim );
			if ( ! ms ) {
				track.scrollLeft = from + delta;
				paint();
				return;
			}
			track.classList.add( 'is-moving' );
			var start = 0;
			var step = function ( now ) {
				start = start || now;
				var p = Math.min( 1, ( now - start ) / ms );
				var e = p < 0.5 ? 2 * p * p : 1 - Math.pow( -2 * p + 2, 2 ) / 2;
				track.scrollLeft = from + delta * e;
				if ( p < 1 ) {
					anim = window.requestAnimationFrame( step );
				} else {
					track.classList.remove( 'is-moving' );
					paint();
				}
			};
			anim = window.requestAnimationFrame( step );
			if ( user ) {
				restart();
			}
		}

		function paint() {
			var list = slidesOf( track );
			var end = last();
			at = Math.min( current(), end );
			list.forEach( function ( s, i ) {
				var label = ( text.slide || '%1$d / %2$d' ).replace( '%1$d', i + 1 ).replace( '%2$d', list.length );
				if ( s.getAttribute( 'aria-label' ) !== label ) {
					s.setAttribute( 'role', 'group' );
					s.setAttribute( 'aria-roledescription', text.role || 'slide' );
					s.setAttribute( 'aria-label', label );
				}
			} );
			if ( prev ) {
				prev.disabled = ! cfg.loop && at <= 0;
				next.disabled = ! cfg.loop && at >= end;
				hide( prev, end <= 0 );
				hide( next, end <= 0 );
			}
			if ( dots ) {
				if ( dots.children.length !== end + 1 ) {
					dots.innerHTML = '';
					for ( var d = 0; d <= end; d++ ) {
						var b = document.createElement( 'button' );
						b.type = 'button';
						b.setAttribute( 'aria-label', ( text.go || '%d' ).replace( '%d', d + 1 ) );
						b.addEventListener( 'click', go.bind( null, d, true ) );
						dots.appendChild( b );
					}
				}
				hide( dots, end <= 0 );
				Array.prototype.forEach.call( dots.children, function ( b, n ) {
					b.setAttribute( 'aria-current', n === at ? 'true' : 'false' );
				} );
			}
			// Side arrows sit in the middle of the row, below any heading.
			w.style.setProperty( '--bk-sl-mid', track.offsetTop + track.offsetHeight / 2 + 'px' );
		}

		function stop() {
			window.clearInterval( timer );
			timer = 0;
		}

		function restart() {
			stop();
			if ( cfg.autoplay && ! calm && ! hold && ! document.hidden ) {
				timer = window.setInterval( function () {
					go( at + 1, false );
				}, cfg.delay || 5000 );
			}
		}

		var settle = 0;
		track.addEventListener(
			'scroll',
			function () {
				window.clearTimeout( settle );
				settle = window.setTimeout( paint, 80 );
			},
			{ passive: true }
		);
		track.addEventListener( 'keydown', function ( e ) {
			var back = rtl ? 'ArrowRight' : 'ArrowLeft';
			var fwd = rtl ? 'ArrowLeft' : 'ArrowRight';
			if ( e.target !== track ) {
				return;
			}
			if ( e.key === back || e.key === fwd ) {
				e.preventDefault();
				go( at + ( e.key === fwd ? 1 : -1 ), true );
			} else if ( 'Home' === e.key || 'End' === e.key ) {
				e.preventDefault();
				go( 'Home' === e.key ? 0 : last(), true );
			}
		} );
		if ( cfg.pause ) {
			w.addEventListener( 'mouseenter', function () {
				hold = true;
				stop();
			} );
			w.addEventListener( 'mouseleave', function () {
				hold = false;
				restart();
			} );
		}
		w.addEventListener( 'focusin', function () {
			hold = true;
			stop();
		} );
		w.addEventListener( 'focusout', function ( e ) {
			if ( ! w.contains( e.relatedTarget ) ) {
				hold = false;
				restart();
			}
		} );
		document.addEventListener( 'visibilitychange', restart );

		// Drag with a mouse. Touch uses the browser's own swipe.
		if ( cfg.drag ) {
			var down = null;
			var moved = false;
			track.addEventListener( 'pointerdown', function ( e ) {
				if ( 'mouse' !== e.pointerType || 0 !== e.button ) {
					return;
				}
				down = { x: e.clientX, left: track.scrollLeft };
				moved = false;
			} );
			window.addEventListener( 'pointermove', function ( e ) {
				if ( ! down ) {
					return;
				}
				var dx = e.clientX - down.x;
				if ( Math.abs( dx ) > 4 ) {
					moved = true;
					track.classList.add( 'is-dragging' );
				}
				if ( moved ) {
					track.scrollLeft = down.left - dx;
				}
			} );
			window.addEventListener( 'pointerup', function () {
				if ( ! down ) {
					return;
				}
				down = null;
				track.classList.remove( 'is-dragging' );
				if ( moved ) {
					go( current(), true );
				}
			} );
			// A drag is not a click on the card under the mouse.
			track.addEventListener(
				'click',
				function ( e ) {
					if ( moved ) {
						e.preventDefault();
						e.stopPropagation();
						moved = false;
					}
				},
				true
			);
			track.addEventListener( 'dragstart', function ( e ) {
				e.preventDefault();
			} );
		}

		window.addEventListener( 'resize', function () {
			paint();
		} );
		w.bkSlider = {
			sync: paint,
			go: go,
		};
		paint();
		restart();
		return true;
	}

	function all( root ) {
		( root || document ).querySelectorAll( '.bk-el[data-bk-slider]' ).forEach( function ( w ) {
			setup( w );
			if ( ! window.MutationObserver || w.bkSliderWatch ) {
				return;
			}
			// Lists drawn later by the website script, or drawn again (filters, chips).
			w.bkSliderWatch = new window.MutationObserver( function () {
				window.clearTimeout( w.bkSliderWait );
				w.bkSliderWait = window.setTimeout( function () {
					setup( w );
				}, 60 );
			} );
			w.bkSliderWatch.observe( w, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'hidden' ] } );
		} );
	}

	if ( 'loading' !== document.readyState ) {
		all();
	} else {
		document.addEventListener( 'DOMContentLoaded', function () {
			all();
		} );
	}
	window.addEventListener( 'elementor/frontend/init', function () {
		if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/widget', function ( s ) {
				var el = s && s[ 0 ] ? s[ 0 ] : s;
				if ( el && el.querySelectorAll ) {
					all( el );
				}
			} );
		}
	} );
} )();
