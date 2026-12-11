/**
 * Boostify Docs - front-end behaviour.
 *
 * Sidebar toggles, listing toggles, quick-search modal (Ctrl/⌘ + K),
 * helpful voting, "How can we help?" contact modal, print, heading anchors.
 */
( function ( $ ) {
	'use strict';

	var vars = window.bdocsVars || {};

	function escapeHtml( str ) {
		return String( str == null ? '' : str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	function truncate( title, length ) {
		length = length || 190;
		title = title || '';
		return title.length > length ? title.substr( 0, length ) + '...' : title;
	}

	var BDocs = {
		docs: null,
		docsRequest: null,

		init: function () {
			$( 'a.boostifydoc-print-article' ).on( 'click', this.printArticle );

			this.initSingle();
			this.initListing();
			this.initSearchModal();
			this.initAnchors();
			this.initLightbox();
		},

		/* ------------------------------------------------------------------
		 * Modern single layout: sidebar, outline (scroll-spy), feedback
		 * ---------------------------------------------------------------- */

		/**
		 * Keep the sidebar and the outline sticky on desktop whatever the theme does:
		 * - overflow:hidden/auto on a wrapper silently disables position:sticky,
		 *   so switch those wrappers to overflow:clip (same look, sticky works);
		 * - a fixed/sticky site header would cover them, so stick below it.
		 */
		initSticky: function ( root ) {
			var supportsClip = window.CSS && CSS.supports && CSS.supports( 'overflow', 'clip' );
			var headerSel = '#wpadminbar, header, #masthead, .site-header, .elementor-location-header, .elementor-sticky--active, [data-elementor-type="header"]';
			var lastTop = -1;
			var ticking = false;

			function unclipAncestors() {
				if ( ! supportsClip ) {
					return;
				}
				for ( var el = root.parentElement; el; el = el.parentElement ) {
					var cs = window.getComputedStyle( el );
					[ 'overflowX', 'overflowY' ].forEach( function ( prop ) {
						if ( 'hidden' === cs[ prop ] || ( el !== document.documentElement && el !== document.body && ( 'auto' === cs[ prop ] || 'scroll' === cs[ prop ] ) && el.scrollHeight <= el.clientHeight + 1 ) ) {
							el.style[ prop ] = 'clip';
						}
					} );
				}
			}

			function headerBottom() {
				var bottom = 0;
				document.querySelectorAll( headerSel ).forEach( function ( el ) {
					if ( root.contains( el ) || el.contains( root ) ) {
						return;
					}
					var cs = window.getComputedStyle( el );
					if ( ( 'fixed' !== cs.position && 'sticky' !== cs.position ) || 'none' === cs.display || 'hidden' === cs.visibility ) {
						return;
					}
					var r = el.getBoundingClientRect();
					if ( r.top <= 1 && r.bottom > 0 && r.height < window.innerHeight / 3 ) {
						bottom = Math.max( bottom, r.bottom );
					}
				} );
				return Math.round( bottom );
			}

			function update() {
				ticking = false;
				if ( window.innerWidth <= 860 ) {
					return;
				}
				var top = Math.max( 32, headerBottom() + 16 );
				if ( top !== lastTop ) {
					lastTop = top;
					root.style.setProperty( '--bdocs-sticky-top', top + 'px' );
				}
			}

			function queue() {
				if ( ! ticking ) {
					ticking = true;
					window.requestAnimationFrame( update );
				}
			}

			unclipAncestors();
			update();
			$( window ).on( 'scroll resize', queue ).on( 'load', function () {
				unclipAncestors();
				queue();
			} );
		},

		initSingle: function () {
			var root = $( '.bdocs-single' );
			if ( ! root.length ) {
				return;
			}

			this.initSticky( root[ 0 ] );

			// Sidebar section toggles.
			root.on( 'click', '.bdocs-nav-toggle', function () {
				var btn = $( this );
				var open = btn.attr( 'aria-expanded' ) === 'true';
				btn.attr( 'aria-expanded', open ? 'false' : 'true' );
				$( '#' + btn.attr( 'aria-controls' ) ).prop( 'hidden', open );
				btn.closest( '.bdocs-nav-section' ).toggleClass( 'is-open', ! open );
			} );

			// Mobile: show/hide the sidebar.
			root.on( 'click', '.bdocs-mobile-nav-toggle', function () {
				var btn = $( this );
				var open = btn.attr( 'aria-expanded' ) === 'true';
				btn.attr( 'aria-expanded', open ? 'false' : 'true' );
				$( '#bdocs-sidebar' ).toggleClass( 'is-open', ! open );
			} );

			// Keep the current article visible in a long sidebar.
			var current = root.find( '.bdocs-nav-sub li.is-current, .bdocs-nav-section.is-current' ).first();
			var scroller = root.find( '.bdocs-nav' );
			if ( current.length && scroller.length && scroller[ 0 ].scrollHeight > scroller[ 0 ].clientHeight ) {
				var top = current.offset().top - scroller.offset().top + scroller.scrollTop();
				scroller.scrollTop( Math.max( 0, top - scroller.height() / 3 ) );
			}

			// Feedback.
			root.on( 'click', '.bdocs-vote', function () {
				var btn = $( this );
				var box = btn.closest( '.bdocs-feedback' );
				box.find( '.bdocs-vote' ).prop( 'disabled', true );
				$.post( vars.ajaxurl, {
					action: 'bdocs_feedback',
					post_id: box.data( 'id' ),
					type: btn.data( 'type' )
				} ).always( function () {
					box.html( '<p class="bdocs-feedback-done">' + escapeHtml( vars.thanksMsg ) + '</p>' );
				} );
			} );

			this.initOutline( root );
		},

		initOutline: function ( root ) {
			var links = root.find( '.bdocs-toc-list a[data-target]' );
			if ( ! links.length ) {
				return;
			}

			var headings = [];
			root.find( '.bdocs-toc a[data-target]' ).each( function () {
				var el = document.getElementById( $( this ).data( 'target' ) );
				if ( el ) {
					headings.push( el );
				}
			} );

			var offset = function () {
				var top = parseInt( getComputedStyle( root[ 0 ] ).getPropertyValue( '--bdocs-sticky-top' ), 10 );
				return ( isNaN( top ) ? 32 : top ) + 24;
			};

			// Smooth scroll + keep the URL hash.
			links.on( 'click', function ( e ) {
				var id = $( this ).data( 'target' );
				var el = document.getElementById( id );
				if ( ! el ) {
					return;
				}
				e.preventDefault();
				var y = el.getBoundingClientRect().top + window.pageYOffset - offset();
				window.scrollTo( { top: y, behavior: 'smooth' } );
				if ( history.replaceState ) {
					history.replaceState( null, '', '#' + id );
				}
				$( this ).closest( 'details' ).prop( 'open', false );
			} );

			var setActive = function ( id ) {
				links.removeClass( 'is-active' );
				if ( id ) {
					links.filter( '[data-target="' + id + '"]' ).addClass( 'is-active' );
				}
			};

			var ticking = false;
			var spy = function () {
				ticking = false;
				var limit = offset() + 40;
				var active = null;
				for ( var i = 0; i < headings.length; i++ ) {
					if ( headings[ i ].getBoundingClientRect().top <= limit ) {
						active = headings[ i ].id;
					} else {
						break;
					}
				}
				// At the very bottom, highlight the last heading.
				if ( window.innerHeight + window.pageYOffset >= document.documentElement.scrollHeight - 4 && headings.length ) {
					active = headings[ headings.length - 1 ].id;
				}
				setActive( active || ( headings[ 0 ] && headings[ 0 ].id ) );
			};

			$( window ).on( 'scroll resize', function () {
				if ( ! ticking ) {
					ticking = true;
					window.requestAnimationFrame( spy );
				}
			} );
			spy();
		},

		/* ------------------------------------------------------------------
		 * Grid listing: section toggles + live search with theme filter
		 * ---------------------------------------------------------------- */

		initListing: function () {
			$( document ).on( 'click', '.bdocs-card-toggle', function () {
				var btn = $( this );
				var open = btn.attr( 'aria-expanded' ) === 'true';
				btn.attr( 'aria-expanded', open ? 'false' : 'true' );
				$( '#' + btn.attr( 'aria-controls' ) ).prop( 'hidden', open );
			} );

			$( '.bdocs-search' ).each( function () {
				BDocs.liveSearch( $( this ) );
			} );
		},

		liveSearch: function ( form ) {
			var input = form.find( '.bdocs-search-input' );
			var select = form.find( '.bdocs-search-theme' );
			var clear = form.find( '.bdocs-search-clear' );
			var box = form.find( '.bdocs-search-results' );
			var timer = null;
			var xhr = null;
			var cache = {};
			var active = -1;

			function highlight( text, q ) {
				var safe = escapeHtml( text );
				var words = q.split( /\s+/ ).filter( function ( w ) {
					return w.length > 1;
				} ).map( function ( w ) {
					return escapeHtml( w ).replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
				} );
				if ( ! words.length ) {
					return safe;
				}
				return safe.replace( new RegExp( '(' + words.join( '|' ) + ')', 'gi' ), '<mark>$1</mark>' );
			}

			function show( html ) {
				box.html( html ).prop( 'hidden', false );
				input.attr( 'aria-expanded', 'true' );
				active = -1;
			}

			function hide() {
				box.prop( 'hidden', true );
				input.attr( 'aria-expanded', 'false' );
				active = -1;
			}

			function render( data, q ) {
				if ( ! data.items || ! data.items.length ) {
					show( '<div class="bdocs-search-state">' + escapeHtml( vars.noResults ) + '</div>' );
					return;
				}
				var html = '<ul>';
				data.items.forEach( function ( item, i ) {
					var path = ( item.path || [] ).map( function ( p ) {
						return '<span>' + escapeHtml( p ) + '</span>';
					} ).join( '' );
					html += '<li role="option" id="' + box.attr( 'id' ) + '-o' + i + '">' +
						'<a class="bdocs-hit" href="' + escapeHtml( item.url ) + '">' +
							'<span class="bdocs-hit-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg></span>' +
							'<span class="bdocs-hit-body">' +
								'<span class="bdocs-hit-title">' + highlight( item.title, q ) + '</span>' +
								( path ? '<span class="bdocs-hit-path">' + path + '</span>' : '' ) +
								( item.snippet ? '<span class="bdocs-hit-snippet">' + highlight( item.snippet, q ) + '</span>' : '' ) +
							'</span>' +
						'</a></li>';
				} );
				html += '</ul>';
				if ( data.more ) {
					html += '<a class="bdocs-search-all" href="' + escapeHtml( data.more ) + '">' + escapeHtml( vars.viewAll ) + ' &rarr;</a>';
				}
				show( html );
			}

			function run() {
				var q = $.trim( input.val() );
				var theme = select.length ? select.val() : '';
				clear.prop( 'hidden', ! q );

				if ( q.length < 2 ) {
					hide();
					return;
				}

				var key = theme + '|' + q.toLowerCase();
				if ( cache[ key ] ) {
					render( cache[ key ], q );
					return;
				}
				if ( xhr ) {
					xhr.abort();
				}
				show( '<div class="bdocs-search-state">' + escapeHtml( vars.searching ) + '</div>' );

				xhr = $.ajax( {
					url: vars.ajaxurl,
					type: 'GET',
					dataType: 'json',
					data: { action: 'bdocs_search', q: q, theme: theme }
				} ).done( function ( resp ) {
					if ( resp && resp.success ) {
						cache[ key ] = resp.data;
						if ( $.trim( input.val() ) === q ) {
							render( resp.data, q );
						}
					}
				} ).fail( function ( jq, status ) {
					if ( status !== 'abort' ) {
						show( '<div class="bdocs-search-state">' + escapeHtml( vars.genericError ) + '</div>' );
					}
				} );
			}

			function schedule() {
				clearTimeout( timer );
				timer = setTimeout( run, 250 );
			}

			input.on( 'input', schedule );
			input.on( 'focus', function () {
				if ( $.trim( input.val() ).length >= 2 ) {
					run();
				}
			} );
			select.on( 'change', function () {
				if ( $.trim( input.val() ).length >= 2 ) {
					run();
					input.trigger( 'focus' );
				}
			} );
			clear.on( 'click', function () {
				input.val( '' ).trigger( 'focus' );
				clear.prop( 'hidden', true );
				hide();
			} );

			// Keyboard: ↑ ↓ to move, Enter to open, Esc to close.
			input.on( 'keydown', function ( e ) {
				var links = box.find( 'a.bdocs-hit' );
				if ( e.key === 'Escape' ) {
					hide();
					return;
				}
				if ( box.prop( 'hidden' ) || ! links.length ) {
					return;
				}
				if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
					e.preventDefault();
					active = e.key === 'ArrowDown' ? Math.min( active + 1, links.length - 1 ) : Math.max( active - 1, -1 );
					links.removeClass( 'is-active' );
					if ( active >= 0 ) {
						var el = links.eq( active ).addClass( 'is-active' );
						input.attr( 'aria-activedescendant', el.parent().attr( 'id' ) );
						el[ 0 ].scrollIntoView( { block: 'nearest' } );
					} else {
						input.removeAttr( 'aria-activedescendant' );
					}
				} else if ( e.key === 'Enter' && active >= 0 ) {
					e.preventDefault();
					window.location.href = links.eq( active ).attr( 'href' );
				}
			} );

			// Do not submit an empty search.
			form.on( 'submit', function ( e ) {
				if ( ! $.trim( input.val() ) ) {
					e.preventDefault();
					input.trigger( 'focus' );
				}
			} );

			$( document ).on( 'click', function ( e ) {
				if ( ! $( e.target ).closest( form ).length ) {
					hide();
				}
			} );
		},

		/* ------------------------------------------------------------------
		 * Feedback
		 * ---------------------------------------------------------------- */

		printArticle: function ( e ) {
			e.preventDefault();

			var article = $( this ).closest( 'article' );
			if ( ! article.length ) {
				article = $( '.boostifydoc-single-content article' );
			}
			if ( ! article.length ) {
				window.print();
				return;
			}

			var win = window.open( '', 'bdocs_print', 'height=600,width=800' );
			if ( ! win ) {
				window.print();
				return;
			}

			win.document.write( '<html><head><title>' + escapeHtml( document.title ) + '</title>' );
			win.document.write( '<link rel="stylesheet" href="' + escapeHtml( vars.style ) + '" type="text/css" media="all" />' );
			win.document.write( '</head><body>' );
			win.document.write( article.html() );
			win.document.write( '<div class="powered-by">' + ( vars.powered || '' ) + '</div>' );
			win.document.write( '</body></html>' );
			win.document.close();
			win.focus();

			var done = false;
			var finish = function () {
				if ( done ) {
					return;
				}
				done = true;
				win.close();
			};
			win.addEventListener( 'load', function () {
				win.addEventListener( 'afterprint', finish );
				setTimeout( finish, 30000 );
				win.print();
			} );
		},

		/* ------------------------------------------------------------------
		 * Quick search modal
		 * ---------------------------------------------------------------- */

		initSearchModal: function () {
			if ( ! vars.isSingleDoc || ! vars.searchModal ) {
				return;
			}

			var self = this;
			var mount = document.createElement( 'div' );
			mount.id = 'bdocs-quick-search';
			mount.className = 'bdocs-qs';
			mount.hidden = true;
			mount.innerHTML = vars.searchModal;
			if ( vars.colors && vars.colors.primary ) {
				mount.style.setProperty( '--bdocs-accent', vars.colors.primary );
			}
			document.body.appendChild( mount );

			var modal = this.qs = $( mount );
			var input = modal.find( '.bdocs-qs-input' );

			// Show the right shortcut for the platform.
			var isMac = /Mac|iPhone|iPad/.test( navigator.platform || navigator.userAgent );
			$( '.bdocs-kbd' ).each( function () {
				this.textContent = $( this ).data( isMac ? 'mac' : 'other' );
			} );

			$( document ).on( 'click', '.bdocs-sidebar-search', function () {
				self.openSearch();
			} );

			modal.on( 'mousedown', function ( e ) {
				if ( e.target === mount ) {
					self.closeSearch();
				}
			} );
			modal.on( 'click', '.bdocs-qs-esc', function () {
				self.closeSearch();
			} );
			modal.on( 'click', '.bdocs-qs-clear', function () {
				input.val( '' ).trigger( 'focus' );
				self.search( '' );
			} );
			input.on( 'input', function () {
				self.search( this.value );
			} );
			modal.on( 'mousemove', '.bdocs-qs-hit', function () {
				self.qsSelect( $( this ).index() );
			} );

			input.on( 'keydown', function ( e ) {
				var hits = modal.find( '.bdocs-qs-hit' );
				if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
					if ( ! hits.length ) {
						return;
					}
					e.preventDefault();
					var cur = hits.index( hits.filter( '.is-selected' ) );
					var next = e.key === 'ArrowDown' ? cur + 1 : cur - 1;
					if ( next < 0 ) {
						next = hits.length - 1;
					}
					if ( next >= hits.length ) {
						next = 0;
					}
					self.qsSelect( next, true );
				} else if ( e.key === 'Enter' ) {
					var sel = hits.filter( '.is-selected' ).find( 'a' );
					if ( sel.length ) {
						e.preventDefault();
						window.location.href = sel.attr( 'href' );
					}
				}
			} );

			document.addEventListener( 'keydown', function ( event ) {
				if ( ( event.ctrlKey || event.metaKey ) && ( event.key === 'k' || event.key === 'K' ) ) {
					event.preventDefault();
					self.openSearch();
				} else if ( event.key === 'Escape' && ! mount.hidden ) {
					self.closeSearch();
				}
			} );
		},

		openSearch: function () {
			if ( ! this.qs ) {
				return;
			}
			var input = this.qs.find( '.bdocs-qs-input' );
			if ( vars.themeName ) {
				input.attr( 'placeholder', vars.searchInLabel + ' ' + vars.themeName );
			}
			this.qs.prop( 'hidden', false );
			document.documentElement.classList.add( 'bdocs-qs-open' );
			input.trigger( 'focus' ).trigger( 'select' );
		},

		closeSearch: function () {
			if ( ! this.qs ) {
				return;
			}
			this.qs.prop( 'hidden', true );
			document.documentElement.classList.remove( 'bdocs-qs-open' );
		},

		qsSelect: function ( index, scroll ) {
			var hits = this.qs.find( '.bdocs-qs-hit' );
			hits.removeClass( 'is-selected' ).attr( 'aria-selected', 'false' );
			var el = hits.eq( index ).addClass( 'is-selected' ).attr( 'aria-selected', 'true' );
			if ( scroll && el.length ) {
				el[ 0 ].scrollIntoView( { block: 'nearest' } );
			}
		},

		/**
		 * Server-side search (title + content), limited to the theme the
		 * visitor is reading (vars.themeId).
		 */
		search: function ( value ) {
			var self = this;
			var q = $.trim( value || '' );

			this.qs.find( '.bdocs-qs-clear' ).prop( 'hidden', ! q );
			clearTimeout( this.searchTimer );

			if ( q.length < 2 ) {
				if ( this.searchXhr ) {
					this.searchXhr.abort();
				}
				this.renderHits( q, null );
				return;
			}

			this.searchCache = this.searchCache || {};
			if ( this.searchCache[ q.toLowerCase() ] ) {
				this.renderHits( q, this.searchCache[ q.toLowerCase() ] );
				return;
			}

			this.searchTimer = setTimeout( function () {
				if ( self.searchXhr ) {
					self.searchXhr.abort();
				}
				self.qs.addClass( 'is-loading' );

				self.searchXhr = $.ajax( {
					url: vars.ajaxurl,
					type: 'GET',
					dataType: 'json',
					data: { action: 'bdocs_search', q: q, theme: vars.themeId || '' }
				} ).done( function ( resp ) {
					if ( resp && resp.success ) {
						self.searchCache[ q.toLowerCase() ] = resp.data;
						if ( $.trim( self.qs.find( '.bdocs-qs-input' ).val() ) === q ) {
							self.renderHits( q, resp.data );
						}
					}
				} ).always( function ( a, status ) {
					if ( status !== 'abort' ) {
						self.qs.removeClass( 'is-loading' );
					}
				} );
			}, 250 );
		},

		renderHits: function ( value, data ) {
			var hits = this.qs.find( '.bdocs-qs-hits' );

			if ( ! value || value.length < 2 ) {
				hits.html( '<p class="bdocs-qs-empty">' + escapeHtml( vars.searchBlankMsg ) + '</p>' );
				return;
			}
			if ( ! data ) {
				return;
			}
			if ( ! data.items || ! data.items.length ) {
				hits.html( '<p class="bdocs-qs-empty">' + escapeHtml( vars.searchEmptyMsg ) + '</p>' );
				return;
			}

			var words = value.split( /\s+/ ).filter( Boolean ).map( function ( w ) {
				return w.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
			} );
			var re = words.length ? new RegExp( '(' + words.join( '|' ) + ')', 'gi' ) : null;
			var mark = function ( text ) {
				var safe = escapeHtml( text );
				return re ? safe.replace( re, '<mark>$1</mark>' ) : safe;
			};

			var html = '<ul class="bdocs-qs-list" id="bdocs-qs-list" role="listbox">';
			data.items.forEach( function ( item, index ) {
				// Path without the theme itself (we already search inside it).
				var path = ( item.path || [] ).slice( vars.themeId ? 1 : 0 );
				html +=
					'<li class="bdocs-qs-hit' + ( index === 0 ? ' is-selected' : '' ) + '" role="option" aria-selected="' + ( index === 0 ? 'true' : 'false' ) + '">' +
						'<a href="' + escapeHtml( item.url ) + '">' +
							'<span class="bdocs-qs-hit-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg></span>' +
							'<span class="bdocs-qs-hit-body">' +
								'<span class="bdocs-qs-hit-title">' + mark( item.title ) + '</span>' +
								( item.snippet ? '<span class="bdocs-qs-hit-snippet">' + mark( item.snippet ) + '</span>' : '' ) +
								( path.length ? '<span class="bdocs-qs-hit-path"><span class="bdocs-qs-hit-label">' + escapeHtml( vars.sectionNavLabel ) + '</span><span class="bdocs-qs-hit-badge">' + escapeHtml( truncate( path.join( ' › ' ), 60 ) ) + '</span></span>' : '' ) +
							'</span>' +
							'<span class="bdocs-qs-hit-enter" aria-hidden="true">↵</span>' +
						'</a>' +
					'</li>';
			} );
			html += '</ul>';

			hits.html( html );
			hits.scrollTop( 0 );
		},

		/* ------------------------------------------------------------------
		 * Heading anchors (#) for h2/h3 inside the article
		 * ---------------------------------------------------------------- */

		/* ------------------------------------------------------------------
		 * Image lightbox: click an image in the article to see it full size
		 * ---------------------------------------------------------------- */

		lightboxSource: function ( img ) {
			var isImageUrl = function ( url ) {
				return /\.(jpe?g|png|gif|webp|avif|svg|bmp)(\?.*)?$/i.test( url || '' );
			};

			// 1. Linked to the image file ("Link to: Media File").
			var link = img.closest( 'a' );
			if ( link && isImageUrl( link.getAttribute( 'href' ) ) ) {
				return link.href;
			}

			// 2. Largest candidate in srcset (WordPress lists the original there).
			var set = img.getAttribute( 'srcset' ) || img.getAttribute( 'data-srcset' ) || img.getAttribute( 'data-lazy-srcset' ) || '';
			var best = null;
			var bestW = 0;
			set.split( ',' ).forEach( function ( part ) {
				var bits = part.trim().split( /\s+/ );
				var w = parseInt( bits[ 1 ], 10 ) || 0;
				if ( bits[ 0 ] && w >= bestW && bits[ 0 ].indexOf( 'data:' ) !== 0 ) {
					best = bits[ 0 ];
					bestW = w;
				}
			} );
			if ( best ) {
				return best;
			}

			// 3. Lazy-load attributes, then whatever is showing.
			var src = img.getAttribute( 'data-src' ) || img.getAttribute( 'data-lazy-src' ) || img.currentSrc || img.src;
			return src && src.indexOf( 'data:' ) !== 0 ? src : '';
		},

		initLightbox: function () {
			if ( ! vars.lightbox ) {
				return;
			}
			var content = document.querySelector( '.bdocs-content' );
			if ( ! content ) {
				return;
			}

			var self = this;
			var items = [];
			var index = 0;
			var box = null;
			var lastFocus = null;

			var collect = function () {
				items = [];
				content.querySelectorAll( 'img' ).forEach( function ( img ) {
					// Skip emoji, icons and images linked to another page.
					if ( img.classList.contains( 'emoji' ) || img.closest( '.bdocs-no-lightbox' ) ) {
						return;
					}
					var w = parseInt( img.getAttribute( 'width' ), 10 ) || img.naturalWidth || img.width;
					if ( w && w < 80 ) {
						return;
					}
					var link = img.closest( 'a' );
					if ( link && ! /\.(jpe?g|png|gif|webp|avif|svg|bmp)(\?.*)?$/i.test( link.getAttribute( 'href' ) || '' ) ) {
						return;
					}
					var fig = img.closest( 'figure' );
					var cap = fig && fig.querySelector( 'figcaption' );
					img.classList.add( 'bdocs-zoomable' );
					items.push( {
						img: img,
						caption: cap ? cap.textContent.trim() : ( img.getAttribute( 'alt' ) || '' ).trim()
					} );
				} );
			};

			var build = function () {
				box = document.createElement( 'div' );
				box.className = 'bdocs-lightbox';
				box.hidden = true;
				box.setAttribute( 'role', 'dialog' );
				box.setAttribute( 'aria-modal', 'true' );
				box.setAttribute( 'aria-label', vars.lightboxLabel || 'Image viewer' );
				box.innerHTML =
					'<div class="bdocs-lb-toolbar">' +
						'<span class="bdocs-lb-counter"></span>' +
						'<a class="bdocs-lb-btn bdocs-lb-open" target="_blank" rel="noopener" aria-label="' + escapeHtml( vars.lightboxOpen || 'Open original' ) + '"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M20 4l-8 8M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg></a>' +
						'<button type="button" class="bdocs-lb-btn bdocs-lb-close" aria-label="' + escapeHtml( vars.lightboxClose || 'Close' ) + '"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></button>' +
					'</div>' +
					'<button type="button" class="bdocs-lb-btn bdocs-lb-nav bdocs-lb-prev" aria-label="' + escapeHtml( vars.lightboxPrev || 'Previous image' ) + '"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>' +
					'<figure class="bdocs-lb-stage"><span class="bdocs-lb-spinner"></span><img class="bdocs-lb-img" alt="" /><figcaption class="bdocs-lb-caption"></figcaption></figure>' +
					'<button type="button" class="bdocs-lb-btn bdocs-lb-nav bdocs-lb-next" aria-label="' + escapeHtml( vars.lightboxNext || 'Next image' ) + '"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></button>';
				document.body.appendChild( box );

				box.addEventListener( 'click', function ( e ) {
					var t = e.target;
					if ( t.closest( '.bdocs-lb-close' ) ) {
						close();
					} else if ( t.closest( '.bdocs-lb-prev' ) ) {
						show( index - 1 );
					} else if ( t.closest( '.bdocs-lb-next' ) ) {
						show( index + 1 );
					} else if ( ! t.closest( '.bdocs-lb-img, .bdocs-lb-toolbar, .bdocs-lb-caption' ) ) {
						close(); // Backdrop.
					}
				} );

				// Swipe left / right on touch screens.
				var startX = null;
				box.addEventListener( 'touchstart', function ( e ) {
					startX = e.touches.length === 1 ? e.touches[ 0 ].clientX : null;
				}, { passive: true } );
				box.addEventListener( 'touchend', function ( e ) {
					if ( startX === null ) {
						return;
					}
					var dx = e.changedTouches[ 0 ].clientX - startX;
					if ( Math.abs( dx ) > 50 ) {
						show( index + ( dx < 0 ? 1 : -1 ) );
					}
					startX = null;
				} );
			};

			var show = function ( i ) {
				if ( ! items.length ) {
					return;
				}
				index = ( i + items.length ) % items.length;
				var item = items[ index ];
				var src = self.lightboxSource( item.img );
				var fallback = item.img.currentSrc || item.img.src;
				var big = box.querySelector( '.bdocs-lb-img' );

				box.classList.add( 'is-loading' );
				big.onload = function () {
					box.classList.remove( 'is-loading' );
				};
				big.onerror = function () {
					if ( fallback && big.src !== fallback && fallback.indexOf( 'data:' ) !== 0 ) {
						big.src = fallback;
					} else {
						box.classList.remove( 'is-loading' );
					}
				};
				big.src = src;
				big.alt = item.img.getAttribute( 'alt' ) || '';

				box.querySelector( '.bdocs-lb-open' ).href = src;
				var cap = box.querySelector( '.bdocs-lb-caption' );
				cap.textContent = item.caption;
				cap.hidden = ! item.caption;

				var many = items.length > 1;
				box.classList.toggle( 'is-single', ! many );
				box.querySelector( '.bdocs-lb-counter' ).textContent = many ? ( index + 1 ) + ' / ' + items.length : '';

				// Warm up the neighbours.
				if ( many ) {
					[ index + 1, index - 1 ].forEach( function ( n ) {
						var it = items[ ( n + items.length ) % items.length ];
						( new Image() ).src = self.lightboxSource( it.img );
					} );
				}
			};

			var open = function ( i ) {
				if ( ! box ) {
					build();
				}
				lastFocus = document.activeElement;
				show( i );
				box.hidden = false;
				document.documentElement.classList.add( 'bdocs-lb-open-html' );
				box.querySelector( '.bdocs-lb-close' ).focus( { preventScroll: true } );
			};

			var close = function () {
				if ( ! box || box.hidden ) {
					return;
				}
				box.hidden = true;
				box.querySelector( '.bdocs-lb-img' ).removeAttribute( 'src' );
				document.documentElement.classList.remove( 'bdocs-lb-open-html' );
				if ( lastFocus && lastFocus.focus ) {
					lastFocus.focus( { preventScroll: true } );
				}
			};

			collect();

			content.addEventListener( 'click', function ( e ) {
				var img = e.target.closest( 'img.bdocs-zoomable' );
				if ( ! img ) {
					return;
				}
				// Images can be added late (lazy loaders); refresh the list.
				collect();
				var i = items.findIndex( function ( it ) {
					return it.img === img;
				} );
				if ( i < 0 ) {
					return;
				}
				e.preventDefault();
				open( i );
			} );

			document.addEventListener( 'keydown', function ( e ) {
				if ( ! box || box.hidden ) {
					return;
				}
				if ( e.key === 'Escape' ) {
					close();
				} else if ( e.key === 'ArrowRight' ) {
					show( index + 1 );
				} else if ( e.key === 'ArrowLeft' ) {
					show( index - 1 );
				}
			} );
		},

		initAnchors: function () {
			if ( ! vars.anchors ) {
				return;
			}
			var used = {};
			$( '[id]' ).each( function () {
				used[ this.id ] = true;
			} );

			$( '.boostifydoc-single-content .entry-content > h2, .boostifydoc-single-content .entry-content > h3, .bdocs-content > h2, .bdocs-content > h3' ).each( function () {
				var h = this;
				if ( ! h.id ) {
					var base = ( h.textContent || '' ).trim().toLowerCase()
						.replace( /['"]/g, '' )
						.replace( /[^\wÀ-ɏḀ-ỿ]+/g, '-' )
						.replace( /^-+|-+$/g, '' ) || 'section';
					var id = base;
					var i = 1;
					while ( used[ id ] ) {
						id = base + '-' + i++;
					}
					used[ id ] = true;
					h.id = id;
				}
				var a = document.createElement( 'a' );
				a.className = 'anchorjs-link';
				a.href = '#' + h.id;
				a.setAttribute( 'aria-label', 'Anchor' );
				a.textContent = '#';
				h.appendChild( a );
			} );
		}
	};

	$( function () {
		BDocs.init();
	} );
}( jQuery ) );
