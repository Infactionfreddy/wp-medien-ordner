/**
 * WP Medien-Ordner: Oberflaeche fuer Mediathek (Raster + Liste), Medien-Dialog und Einstellungsseite.
 * Ohne Build-Schritt und ohne Fremdbibliotheken: jQuery, wp.media (Core) und wp.apiFetch.
 */
( function ( $, wp, RMF ) {
	'use strict';

	if ( ! RMF || ! wp || ! wp.apiFetch ) {
		return;
	}

	const T = RMF.i18n;
	const SCREEN = RMF.screen;
	const collator = new Intl.Collator( 'de', { numeric: true, sensitivity: 'base' } );
	const TILE_LIMIT = 30;

	/* ------------------------------------------------------------------ Helfer */

	function fmt( str, ...args ) {
		let i = 0;
		return String( str ).replace( /%(?:(\d)\$)?([sd])/g, ( m, pos, type ) => {
			const v = pos ? args[ pos - 1 ] : args[ i++ ];
			return 'd' === type ? String( parseInt( v, 10 ) || 0 ) : String( v );
		} );
	}

	function esc( s ) {
		return String( s ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );
	}

	const num = ( n ) => Number( n || 0 ).toLocaleString( 'de-DE' );
	const isFolderView = ( v ) => /^\d+$/.test( String( v ) );

	const store = {
		get( key, fallback ) {
			try {
				const v = window.localStorage.getItem( 'rmf-' + key );
				return null === v ? fallback : JSON.parse( v );
			} catch ( e ) {
				return fallback;
			}
		},
		set( key, value ) {
			try {
				window.localStorage.setItem( 'rmf-' + key, JSON.stringify( value ) );
			} catch ( e ) {}
		},
	};

	function api( path, data, method ) {
		const opts = { path: '/royals-media/v1/' + path, method: method || ( data ? 'POST' : 'GET' ) };
		if ( data ) {
			opts.data = data;
		}
		return wp.apiFetch( opts );
	}

	let toastTimer;
	function notify( msg, type, action ) {
		let el = document.getElementById( 'rmf-toast' );
		if ( ! el ) {
			el = document.createElement( 'div' );
			el.id = 'rmf-toast';
			el.setAttribute( 'role', 'status' );
			el.setAttribute( 'aria-live', 'polite' );
			document.body.appendChild( el );
		}
		el.replaceChildren( document.createTextNode( msg ) );
		if ( action ) {
			const button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'rmf-toast-action';
			button.textContent = action.label;
			button.addEventListener( 'click', () => { action.run(); el.classList.remove( 'is-visible' ); }, { once: true } );
			el.appendChild( button );
		}
		el.className = 'rmf-toast is-visible' + ( 'error' === type ? ' is-error' : '' );
		clearTimeout( toastTimer );
		toastTimer = setTimeout( () => el.classList.remove( 'is-visible' ), 'error' === type ? 8000 : ( action ? 15000 : 4000 ) );
	}

	const fail = ( e ) => notify( fmt( T.error, ( e && e.message ) || String( e ) ), 'error' );

	/* ------------------------------------------------------------------ Zustand */

	const S = {
		folders: new Map(),
		kids: new Map(),
		totals: null,
		counts: RMF.counts,
		view: RMF.view || 'all',
		sort: store.get( 'sort', 'name-asc' ),
		open: new Set( store.get( 'open', [] ) ),
		yearsOpen: store.get( 'years', false ),
		tiles: store.get( 'tiles', true ),
		tilesAll: false,
		query: '',
		editing: null,
		previews: new Map(),
		pending: new Set(),
		frame: null,
		userSort: null,
	};

	/** Ordner-Spalten aller Medien-Dialoge (Upload-Ziel, Neuzeichnen nach Aenderungen). */
	const panels = new Set();
	const panelByBrowser = new WeakMap();

	function setData( data ) {
		if ( data && data.folders ) {
			S.folders = new Map( data.folders.map( ( f ) => [ f.id, f ] ) );
			S.totals = null;
			buildKids();
		}
		if ( data && data.counts ) {
			S.counts = data.counts;
		}
	}

	function total( id ) {
		if ( ! S.totals ) {
			S.totals = new Map();
		}
		if ( S.totals.has( id ) ) {
			return S.totals.get( id );
		}
		const f = S.folders.get( id );
		let n = f ? f.count : 0;
		( S.kids.get( id ) || [] ).forEach( ( k ) => {
			n += total( k );
		} );
		S.totals.set( id, n );
		return n;
	}

	function manualCompare( a, b ) {
		const fa = S.folders.get( a );
		const fb = S.folders.get( b );
		return fa.order - fb.order || collator.compare( fa.name, fb.name );
	}

	function compare( a, b ) {
		const fa = S.folders.get( a );
		const fb = S.folders.get( b );
		switch ( S.sort ) {
			case 'name-desc':
				return collator.compare( fb.name, fa.name );
			case 'count':
				return total( b ) - total( a ) || collator.compare( fa.name, fb.name );
			case 'manual':
				return manualCompare( a, b );
			default:
				return collator.compare( fa.name, fb.name );
		}
	}

	function buildKids() {
		S.kids = new Map();
		S.folders.forEach( ( f ) => {
			const p = S.folders.has( f.parent ) ? f.parent : 0;
			if ( ! S.kids.has( p ) ) {
				S.kids.set( p, [] );
			}
			S.kids.get( p ).push( f.id );
		} );
		S.kids.forEach( ( list ) => list.sort( compare ) );
	}

	function ancestors( id ) {
		const out = [];
		let f = S.folders.get( id );
		let guard = 0;
		while ( f && f.parent && S.folders.has( f.parent ) && guard++ < 50 ) {
			out.unshift( f.parent );
			f = S.folders.get( f.parent );
		}
		return out;
	}

	const isInside = ( id, ancestor ) => id === ancestor || ancestors( id ).includes( ancestor );
	const pathOf = ( id ) => ancestors( id ).concat( [ id ] ).map( ( a ) => S.folders.get( a ).name ).join( ' / ' );
	const nameOf = ( id ) => ( S.folders.get( id ) ? S.folders.get( id ).name : T.none );

	function walk( parent, depth, fn ) {
		( S.kids.get( parent ) || [] ).forEach( ( id ) => {
			fn( id, depth );
			walk( id, depth + 1, fn );
		} );
	}

	function viewUrl( view ) {
		const base = 'list' === SCREEN ? RMF.urls.list : RMF.urls.grid;
		return 'all' === view ? base : base + '&rmf_view=' + encodeURIComponent( view );
	}

	/** Gehoert eine Datei in Ordner `folder` (0 = ohne) noch zur aktuellen Ansicht? */
	function stillMatches( folder ) {
		if ( isFolderView( S.view ) ) {
			return folder === +S.view;
		}
		if ( 'none' === S.view ) {
			return 0 === folder;
		}
		return true;
	}

	let refreshTimer;
	function scheduleRefresh() {
		if ( 'grid' !== SCREEN && 'list' !== SCREEN && ! panels.size ) {
			return;
		}
		clearTimeout( refreshTimer );
		refreshTimer = setTimeout( () => {
			api( 'tree' )
				.then( ( res ) => {
					setData( res );
					S.previews.clear();
					renderAll();
				} )
				.catch( () => {} );
		}, 700 );
	}

	/* ------------------------------------------------------------------ Layout */

	function mountLayout() {
		const wrap = document.querySelector( '#wpbody-content > .wrap' );
		if ( ! wrap ) {
			return false;
		}
		const layout = document.createElement( 'div' );
		layout.className = 'rmf-layout';
		wrap.parentNode.insertBefore( layout, wrap );

		const side = document.createElement( 'aside' );
		mountSidebar( side );
		layout.appendChild( side );
		mountResizer( side );

		const main = document.createElement( 'div' );
		main.className = 'rmf-main';
		layout.appendChild( main );
		main.appendChild( wrap );
		// Breite Ordner-Spalte = schmaler Inhalt: Core stapelt Suchfeld & Co. nur nach Fensterbreite, hier nach Inhaltsbreite.
		if ( window.ResizeObserver ) {
			new window.ResizeObserver( ( entries ) => {
				main.classList.toggle( 'rmf-main--narrow', entries[ 0 ].contentRect.width < 900 );
			} ).observe( main );
		}

		const browser = document.createElement( 'section' );
		browser.id = 'rmf-browser';
		browser.className = 'rmf-browser';
		browser.setAttribute( 'aria-label', T.folders );
		const anchor = wrap.querySelector( 'hr.wp-header-end' );
		if ( anchor ) {
			anchor.parentNode.insertBefore( browser, anchor.nextSibling );
		} else {
			wrap.insertBefore( browser, wrap.firstChild );
		}
		browser.addEventListener( 'click', onClick );
		// Fehlende Vorschaubilder (Datei auf dem Server weg) ausblenden statt Bruch-Symbol.
		browser.addEventListener( 'error', ( e ) => {
			if ( e.target && 'IMG' === e.target.tagName ) {
				e.target.classList.add( 'is-broken' );
			}
		}, true );
		document.body.classList.add( 'rmf-active' );
		return true;
	}

	function mountSidebar( side ) {
		side.id = 'rmf-sidebar';
		side.className = 'rmf-sidebar';
		side.setAttribute( 'aria-label', T.folders );
		const sorts = [
			[ 'name-asc', T.sortNameAsc ],
			[ 'name-desc', T.sortNameDesc ],
			[ 'count', T.sortCount ],
			[ 'manual', T.sortManual ],
		];
		side.innerHTML = `
			<div class="rmf-head">
				<h2 class="rmf-title">${ esc( T.folders ) }</h2>
				${ RMF.canManage ? `<button type="button" class="button button-small rmf-new" data-act="new"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>${ esc( T.newFolder ) }</button>` : '' }
			</div>
			<div class="rmf-tools">
				<label class="screen-reader-text" for="rmf-search">${ esc( T.search ) }</label>
				<input type="search" id="rmf-search" class="rmf-search" placeholder="${ esc( T.search ) }" autocomplete="off">
				<label class="screen-reader-text" for="rmf-sort">${ esc( T.sortFolders ) }</label>
				<select id="rmf-sort" class="rmf-sort" title="${ esc( T.sortFolders ) }">
					${ sorts.map( ( s ) => `<option value="${ s[ 0 ] }"${ s[ 0 ] === S.sort ? ' selected' : '' }>${ esc( s[ 1 ] ) }</option>` ).join( '' ) }
				</select>
			</div>
			<nav class="rmf-nav" aria-label="${ esc( T.folders ) }"></nav>
			<div class="rmf-foot">
				${ RMF.canSettings ? `<a class="rmf-settings-link" href="${ esc( RMF.urls.settings ) }"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>${ esc( T.settings ) }</a>` : '' }
			</div>`;

		side.addEventListener( 'click', onClick );
		side.querySelector( '.rmf-search' ).addEventListener( 'input', ( e ) => {
			S.query = e.target.value.trim().toLowerCase();
			renderNav();
		} );
		side.querySelector( '.rmf-sort' ).addEventListener( 'change', ( e ) => {
			S.sort = e.target.value;
			store.set( 'sort', S.sort );
			buildKids();
			renderAll();
		} );
		side.addEventListener( 'keydown', onTreeKey );
		side.addEventListener( 'focusout', ( e ) => {
			if ( e.target.classList && e.target.classList.contains( 'rmf-input' ) ) {
				commitEdit( e.target.value );
			}
		} );
	}

	/* ------------------------------------------------------------------ Seitenleiste */

	function smartItem( view, icon, label, count, extra ) {
		const cur = S.view === view;
		return `<li><a class="rmf-item rmf-smart-item${ cur ? ' is-current' : '' }" href="${ esc( viewUrl( view ) ) }" data-view="${ esc( view ) }"${ cur ? ' aria-current="page"' : '' }${ extra || '' }>
			<span class="dashicons dashicons-${ icon }" aria-hidden="true"></span><span class="rmf-name">${ esc( label ) }</span>${ undefined === count || null === count ? '' : `<span class="rmf-count">${ num( count ) }</span>` }</a></li>`;
	}

	function visibleSet() {
		return visibleFor( S.query );
	}

	function visibleFor( query ) {
		if ( ! query ) {
			return null;
		}
		const set = new Set();
		S.folders.forEach( ( f ) => {
			if ( f.name.toLowerCase().includes( query ) ) {
				set.add( f.id );
				ancestors( f.id ).forEach( ( a ) => set.add( a ) );
			}
		} );
		return set;
	}

	function editRow( level ) {
		return `<li role="none" class="rmf-node"><div class="rmf-row is-editing" style="--rmf-level:${ level - 1 }">
			<span class="rmf-caret-space"></span><span class="dashicons dashicons-category" aria-hidden="true"></span>
			<input type="text" class="rmf-input" maxlength="100" placeholder="${ esc( T.newFolder ) }" aria-label="${ esc( T.newFolder ) }">
		</div></li>`;
	}

	function treeHtml( parent, level, visible ) {
		let html = '';
		if ( S.editing && 'create' === S.editing.mode && S.editing.parent === parent ) {
			html += editRow( level );
		}
		( S.kids.get( parent ) || [] ).forEach( ( id ) => {
			if ( visible && ! visible.has( id ) ) {
				return;
			}
			const f = S.folders.get( id );
			const creatingHere = S.editing && 'create' === S.editing.mode && S.editing.parent === id;
			const hasKids = ( S.kids.get( id ) || [] ).length > 0 || creatingHere;
			const open = hasKids && ( visible || creatingHere || S.open.has( id ) );
			const cur = S.view === String( id );
			const renaming = S.editing && 'rename' === S.editing.mode && S.editing.id === id;
			const sum = total( id );
			const countTitle = sum !== f.count ? ` title="${ esc( fmt( T.countHint, f.count, sum ) ) }"` : '';
			const countText = num( sum );
			const drag = RMF.canManage && ! renaming ? ` draggable="true" data-drag-folder="${ id }"` : '';

			html += `<li role="none" class="rmf-node${ open ? ' is-open' : '' }">
				<div class="rmf-row${ cur ? ' is-current' : '' }" data-drop-folder="${ id }"${ drag } style="--rmf-level:${ level - 1 }">
					${ RMF.canManage ? `<input class="rmf-folder-select" type="checkbox" value="${ id }" aria-label="${ esc( T.delete + ': ' + f.name ) }">` : '' }
					${ hasKids ? `<button type="button" class="rmf-caret" data-act="toggle" data-id="${ id }" tabindex="-1" aria-label="${ esc( open ? T.collapse : T.expand ) }"><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>` : '<span class="rmf-caret-space"></span>' }
					${ renaming
						? `<span class="dashicons dashicons-category" aria-hidden="true"></span><input type="text" class="rmf-input" value="${ esc( f.name ) }" maxlength="100" aria-label="${ esc( T.rename ) }">`
						: `<a class="rmf-item" role="treeitem" draggable="false" href="${ esc( viewUrl( String( id ) ) ) }" data-view="${ id }" data-id="${ id }" aria-level="${ level }" aria-selected="${ cur ? 'true' : 'false' }"${ hasKids ? ` aria-expanded="${ open ? 'true' : 'false' }"` : '' }${ cur ? ' aria-current="page"' : '' }>
							<span class="dashicons dashicons-category" aria-hidden="true"></span><span class="rmf-name" title="${ esc( f.name ) }">${ esc( f.name ) }</span></a>` }
					${ RMF.canManage && ! renaming ? `<span class="rmf-acts">
						<button type="button" class="rmf-act" data-act="sub" data-id="${ id }" title="${ esc( T.newSubfolder ) }" aria-label="${ esc( T.newSubfolder + ': ' + f.name ) }"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span></button>
						<button type="button" class="rmf-act" data-act="rename" data-id="${ id }" title="${ esc( T.rename ) }" aria-label="${ esc( T.rename + ': ' + f.name ) }"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>
						<button type="button" class="rmf-act rmf-act--delete" data-act="delete" data-id="${ id }" title="${ esc( T.delete ) }" aria-label="${ esc( T.delete + ': ' + f.name ) }"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
					</span>` : '' }
					${ renaming ? '' : `<span class="rmf-count"${ countTitle }>${ countText }</span>` }
				</div>
				${ open ? `<ul role="group">${ treeHtml( id, level + 1, visible ) }</ul>` : '' }
			</li>`;
		} );
		return html;
	}

	function renderNav() {
		const nav = document.querySelector( '#rmf-sidebar .rmf-nav' );
		if ( ! nav ) {
			return;
		}
		const active = document.activeElement;
		const focusView = active && nav.contains( active ) && active.getAttribute( 'data-view' );
		const scroll = nav.scrollTop;
		const c = S.counts || {};

		let html = '<ul class="rmf-smart">';
		html += smartItem( 'all', 'admin-media', T.all, c.all, ' data-drop-root="1"' );
		html += smartItem( 'none', 'flag', T.none, c.none, ` data-drop-none="1" title="${ esc( T.noneHint ) }"` );
		html += smartItem( 'unattached', 'editor-unlink', T.unattached, c.unattached, ` title="${ esc( T.unattachedHint ) }"` );
		if ( c.years && c.years.length ) {
			html += `<li class="rmf-years${ S.yearsOpen ? ' is-open' : '' }">
				<button type="button" class="rmf-item rmf-years-toggle" data-act="years" aria-expanded="${ S.yearsOpen ? 'true' : 'false' }">
					<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><span class="rmf-name">${ esc( T.years ) }</span>
					<span class="dashicons dashicons-arrow-down-alt2 rmf-chev" aria-hidden="true"></span>
				</button>`;
			if ( S.yearsOpen ) {
				html += '<ul>' + c.years.map( ( y ) => smartItem( 'y' + y.y, 'calendar', String( y.y ), y.n ) ).join( '' ) + '</ul>';
			}
			html += '</li>';
		}
		html += '</ul>';

		const visible = visibleSet();
		const tree = treeHtml( 0, 1, visible );
		if ( RMF.canManage ) { html += `<p class="rmf-bulk-actions"><button type="button" class="button button-small" data-act="bulk-delete" aria-pressed="${ nav.classList.contains( 'rmf-selecting' ) ? 'true' : 'false' }">${ esc( T.bulkDelete ) }</button></p>`; }
		html += `<ul class="rmf-tree" role="tree" aria-label="${ esc( T.folders ) }">${ tree }</ul>`;
		html += `<p class="rmf-hint">${ esc( T.dragHint ) }</p>`;
		if ( visible && ! visible.size ) {
			html += `<p class="rmf-empty">${ esc( T.noMatch ) }</p>`;
		}
		nav.innerHTML = html;
		nav.scrollTop = scroll;
		window.requestAnimationFrame( fitSidebar );

		const input = nav.querySelector( '.rmf-input' );
		if ( input ) {
			input.focus();
			input.select();
		} else if ( focusView ) {
			const el = nav.querySelector( `[data-view="${ CSS.escape( focusView ) }"]` );
			if ( el ) {
				el.focus();
			}
		}
	}

	/* ------------------------------------------------------------------ Breite der Seitenleiste */

	const SIDE_MIN = 272;

	function sideMax() {
		return Math.max( SIDE_MIN, Math.min( 560, Math.round( window.innerWidth * 0.45 ) ) );
	}

	function setSideWidth( side, w ) {
		side.style.setProperty( '--rmf-side', Math.round( w ) + 'px' );
		const handle = side.querySelector( '.rmf-resizer' );
		if ( handle ) {
			handle.setAttribute( 'aria-valuenow', String( Math.round( w ) ) );
		}
	}

	/** Natuerliche Breite eines Textes, auch wenn er abgeschnitten dargestellt wird. */
	function textWidth( el ) {
		const range = document.createRange();
		range.selectNodeContents( el );
		return range.getBoundingClientRect().width;
	}

	/**
	 * Automatische Breite: so breit, dass der laengste sichtbare Ordnername ganz passt (SIDE_MIN bis sideMax()).
	 * Jeder Name verliert/gewinnt genau so viel Platz wie die Spalte, also: neue Breite = jetzige + groesster Fehlbetrag.
	 * Greift nicht, solange eine Breite von Hand gezogen ist.
	 */
	function fitSidebar() {
		const side = document.getElementById( 'rmf-sidebar' );
		if ( ! side || store.get( 'side-width', 0 ) || window.innerWidth <= 782 ) {
			return;
		}
		let need = -Infinity;
		side.querySelectorAll( '.rmf-nav .rmf-name' ).forEach( ( n ) => {
			if ( n.clientWidth ) {
				need = Math.max( need, textWidth( n ) - n.clientWidth );
			}
		} );
		if ( ! isFinite( need ) ) {
			return;
		}
		const cur = side.getBoundingClientRect().width;
		const target = Math.min( sideMax(), Math.max( SIDE_MIN, Math.ceil( cur + need + 2 ) ) );
		if ( Math.abs( target - cur ) > 1 ) {
			setSideWidth( side, target );
		}
	}

	/** Griff am rechten Rand: ziehen (oder Pfeiltasten) = feste Breite merken, Doppelklick/Enter = wieder automatisch. */
	function mountResizer( side ) {
		const handle = document.createElement( 'div' );
		handle.className = 'rmf-resizer';
		handle.tabIndex = 0;
		handle.setAttribute( 'role', 'separator' );
		handle.setAttribute( 'aria-orientation', 'vertical' );
		handle.setAttribute( 'aria-label', T.resizeSidebar );
		handle.title = T.resizeHint;
		side.appendChild( handle );

		const manual = ( w ) => {
			w = Math.min( Math.round( window.innerWidth * 0.7 ), Math.max( 220, w ) );
			setSideWidth( side, w );
			store.set( 'side-width', Math.round( w ) );
		};
		const auto = () => {
			store.set( 'side-width', 0 );
			setSideWidth( side, SIDE_MIN );
			window.requestAnimationFrame( fitSidebar );
		};

		const saved = +store.get( 'side-width', 0 );
		if ( saved ) {
			setSideWidth( side, Math.min( Math.round( window.innerWidth * 0.7 ), Math.max( 220, saved ) ) );
		}

		handle.addEventListener( 'pointerdown', ( e ) => {
			if ( 0 !== e.button ) {
				return;
			}
			e.preventDefault();
			handle.setPointerCapture( e.pointerId );
			document.body.classList.add( 'rmf-resizing' );
			const left = side.getBoundingClientRect().left;
			const move = ( ev ) => manual( ev.clientX - left );
			const up = () => {
				handle.removeEventListener( 'pointermove', move );
				handle.removeEventListener( 'pointerup', up );
				handle.removeEventListener( 'pointercancel', up );
				document.body.classList.remove( 'rmf-resizing' );
			};
			handle.addEventListener( 'pointermove', move );
			handle.addEventListener( 'pointerup', up );
			handle.addEventListener( 'pointercancel', up );
		} );
		handle.addEventListener( 'dblclick', auto );
		handle.addEventListener( 'keydown', ( e ) => {
			if ( 'ArrowLeft' === e.key || 'ArrowRight' === e.key ) {
				e.preventDefault();
				manual( side.getBoundingClientRect().width + ( 'ArrowRight' === e.key ? 16 : -16 ) );
			} else if ( 'Enter' === e.key ) {
				e.preventDefault();
				auto();
			}
		} );

		let timer;
		window.addEventListener( 'resize', () => {
			clearTimeout( timer );
			timer = setTimeout( fitSidebar, 150 );
		} );
	}

	/* ------------------------------------------------------------------ Pfad + Ordner-Kacheln */

	function crumb( view, label, attrs, current ) {
		if ( current ) {
			return `<span class="rmf-crumb is-current" aria-current="page"${ attrs }>${ esc( label ) }</span>`;
		}
		return `<a class="rmf-crumb" href="${ esc( viewUrl( view ) ) }" data-view="${ esc( view ) }"${ attrs }>${ esc( label ) }</a>`;
	}

	function mosaic( list ) {
		if ( undefined === list ) {
			return '<span class="rmf-mosaic-loading" aria-hidden="true"></span>';
		}
		if ( ! list || ! list.length ) {
			return '<span class="dashicons dashicons-category rmf-mosaic-empty" aria-hidden="true"></span>';
		}
		const imgs = list.slice( 0, 4 ).map( ( p ) => `<img src="${ esc( p.url ) }" alt="" loading="lazy" decoding="async" draggable="false">` ).join( '' );
		return `<span class="rmf-mosaic-grid rmf-n${ Math.min( list.length, 4 ) }">${ imgs }</span>`;
	}

	function tileHtml( id, previews ) {
		const f = S.folders.get( id );
		const sub = ( S.kids.get( id ) || [] ).length;
		const n = total( id );
		const drag = RMF.canManage ? ` draggable="true" data-drag-folder="${ id }"` : ' draggable="false"';
		return `<li><a class="rmf-tile" href="${ esc( viewUrl( String( id ) ) ) }" data-view="${ id }" data-drop-folder="${ id }"${ drag }>
			<span class="rmf-mosaic" data-tile="${ id }">${ mosaic( previews && id in previews ? previews[ id ] : undefined ) }</span>
			<span class="rmf-tile-name">${ esc( f.name ) }</span>
			<span class="rmf-tile-meta">${ num( n ) } ${ esc( 1 === n ? T.file : T.files ) }${ sub ? ` · ${ num( sub ) } ${ esc( T.subfolders ) }` : '' }</span>
		</a></li>`;
	}

	function renderBrowser() {
		const box = document.getElementById( 'rmf-browser' );
		if ( ! box ) {
			return;
		}
		const v = S.view;
		const sep = '<span class="rmf-sep" aria-hidden="true">›</span>';
		let crumbs = crumb( 'all', T.all, ' data-drop-root="1"', 'all' === v );
		if ( isFolderView( v ) && S.folders.has( +v ) ) {
			ancestors( +v ).forEach( ( a ) => {
				crumbs += sep + crumb( String( a ), nameOf( a ), ` data-drop-folder="${ a }"`, false );
			} );
			crumbs += sep + crumb( v, nameOf( +v ), ` data-drop-folder="${ v }"`, true );
		} else if ( 'none' === v ) {
			crumbs += sep + crumb( v, T.none, ' data-drop-none="1"', true );
		} else if ( 'unattached' === v ) {
			crumbs += sep + crumb( v, T.unattached, '', true );
		} else if ( /^y\d{4}$/.test( v ) ) {
			crumbs += sep + crumb( v, v.slice( 1 ), '', true );
		}

		const parent = 'all' === v ? 0 : isFolderView( v ) ? +v : null;
		const kids = null === parent ? [] : S.kids.get( parent ) || [];
		const shown = S.tilesAll ? kids : kids.slice( 0, TILE_LIMIT );
		const previews = null === parent ? null : S.previews.get( parent );
		const sideOpen = document.body.classList.contains( 'rmf-side-open' );

		box.innerHTML = `
			<div class="rmf-bar">
				<button type="button" class="button rmf-side-toggle" data-act="side" aria-controls="rmf-sidebar" aria-expanded="${ sideOpen ? 'true' : 'false' }"><span class="dashicons dashicons-category" aria-hidden="true"></span>${ esc( T.toggleSidebar ) }</button>
				<nav class="rmf-crumbs" aria-label="${ esc( T.folders ) }">${ crumbs }</nav>
				<div class="rmf-bar-acts">
					${ kids.length ? `<button type="button" class="button-link rmf-tiles-toggle" data-act="tiles" aria-expanded="${ S.tiles ? 'true' : 'false' }">${ esc( S.tiles ? T.hideTiles : T.showTiles ) } (${ num( kids.length ) })</button>` : '' }
					<button type="button" class="button" data-act="moveto"><span class="dashicons dashicons-migrate" aria-hidden="true"></span>${ esc( T.moveTo ) }</button>
				</div>
			</div>
			${ S.tiles && kids.length ? `<ul class="rmf-tiles">${ shown.map( ( id ) => tileHtml( id, previews ) ).join( '' ) }</ul>` : '' }
			${ S.tiles && kids.length > shown.length ? `<p class="rmf-tiles-more"><button type="button" class="button-link" data-act="tiles-all">${ esc( fmt( T.showAll, kids.length ) ) }</button></p>` : '' }`;

		if ( S.tiles && kids.length ) {
			loadPreviews( parent, shown );
		}
	}

	/** Vorschaubilder nur fuer die sichtbaren Kacheln laden (Server begrenzt auf 60 je Anfrage). */
	function loadPreviews( parent, ids ) {
		const have = S.previews.get( parent ) || {};
		const missing = ids.filter( ( id ) => ! ( id in have ) && ! S.pending.has( parent + ':' + id ) );
		for ( let i = 0; i < missing.length; i += 60 ) {
			const chunk = missing.slice( i, i + 60 );
			chunk.forEach( ( id ) => S.pending.add( parent + ':' + id ) );
			api( 'previews?parent=' + parent + chunk.map( ( id ) => '&ids[]=' + id ).join( '' ) )
				.then( ( res ) => {
					const map = Object.assign( {}, S.previews.get( parent ) || {} );
					chunk.forEach( ( id ) => {
						map[ id ] = ( res.previews && res.previews[ id ] ) || [];
						S.pending.delete( parent + ':' + id );
					} );
					S.previews.set( parent, map );
					document.querySelectorAll( '#rmf-browser .rmf-mosaic[data-tile]' ).forEach( ( el ) => {
						if ( chunk.includes( +el.dataset.tile ) ) {
							el.innerHTML = mosaic( map[ el.dataset.tile ] );
						}
					} );
				} )
				.catch( () => chunk.forEach( ( id ) => S.pending.delete( parent + ':' + id ) ) );
		}
	}

	function renderAll() {
		renderNav();
		renderBrowser();
		renderPanels();
	}

	function renderPanels() {
		panels.forEach( ( panel ) => {
			if ( panel.el.isConnected ) {
				panel.renderList();
			}
		} );
	}

	/* ------------------------------------------------------------------ Aktionen */

	function setView( view ) {
		view = String( view );
		if ( isFolderView( view ) && ! S.folders.has( +view ) ) {
			view = 'all';
		}
		if ( 'list' === SCREEN ) {
			window.location.href = viewUrl( view );
			return;
		}
		S.view = view;
		S.tilesAll = false;
		if ( isFolderView( view ) ) {
			ancestors( +view ).forEach( ( a ) => S.open.add( a ) );
		}
		applyGridView();
		updateUrl();
		try {
			window.sessionStorage.setItem( 'rmf-view', view );
		} catch ( e ) {}
		renderAll();
		document.body.classList.remove( 'rmf-side-open' );
	}

	function updateUrl() {
		const patch = ( href ) => {
			const u = new URL( href, window.location.href );
			if ( 'all' === S.view ) {
				u.searchParams.delete( 'rmf_view' );
			} else {
				u.searchParams.set( 'rmf_view', S.view );
			}
			return u.toString();
		};
		try {
			window.history.replaceState( window.history.state, '', patch( window.location.href ) );
			document.querySelectorAll( '.view-switch a' ).forEach( ( a ) => {
				a.href = patch( a.getAttribute( 'href' ) );
			} );
		} catch ( e ) {}
	}

	function gridLibrary() {
		const fr = S.frame;
		if ( ! fr || ! fr.state ) {
			return null;
		}
		const st = fr.state();
		return st && st.get ? st.get( 'library' ) : null;
	}

	function applyGridView() {
		const lib = gridLibrary();
		if ( ! lib ) {
			return;
		}
		const val = 'all' === S.view ? undefined : S.view;
		if ( lib.props.get( 'rmf_view' ) === val ) {
			return;
		}
		if ( undefined === val ) {
			lib.props.unset( 'rmf_view' );
		} else {
			lib.props.set( 'rmf_view', val );
		}
	}

	function toggleOpen( id ) {
		if ( S.open.has( id ) ) {
			S.open.delete( id );
		} else {
			S.open.add( id );
		}
		store.set( 'open', Array.from( S.open ) );
		renderNav();
		renderPanels();
	}

	function startCreate( parent ) {
		if ( parent ) {
			S.open.add( parent );
		}
		S.query = '';
		const search = document.getElementById( 'rmf-search' );
		if ( search ) {
			search.value = '';
		}
		S.editing = { mode: 'create', parent };
		renderNav();
	}

	function startRename( id ) {
		S.editing = { mode: 'rename', id };
		renderNav();
	}

	function commitEdit( value ) {
		const ed = S.editing;
		if ( ! ed ) {
			return;
		}
		S.editing = null;
		const name = String( value || '' ).trim();
		const f = 'rename' === ed.mode ? S.folders.get( ed.id ) : null;
		if ( ! name || ( f && name === f.name ) ) {
			renderNav();
			return;
		}
		const req = 'create' === ed.mode ? api( 'folders', { name, parent: ed.parent || 0 } ) : api( 'folders/' + ed.id, { name } );
		req.then( ( res ) => {
			setData( res );
			renderAll();
			if ( 'create' === ed.mode ) {
				notify( fmt( T.created, name ) );
			}
			const el = document.querySelector( `#rmf-sidebar .rmf-item[data-id="${ res.id }"]` );
			if ( el ) {
				el.focus();
			}
		} ).catch( ( e ) => {
			fail( e );
			renderNav();
		} );
	}

	function cancelEdit() {
		S.editing = null;
		renderNav();
	}

	function deleteFolder( id ) {
		const f = S.folders.get( id );
		if ( ! f || ! window.confirm( fmt( T.confirmDelete, f.name ) ) ) {
			return;
		}
		api( 'folders/' + id, null, 'DELETE' )
			.then( ( res ) => {
				setData( res );
				S.previews.clear();
				notify( T.deleted );
				if ( 'grid' === SCREEN && isFolderView( S.view ) && ! S.folders.has( +S.view ) ) {
					setView( f.parent ? String( f.parent ) : 'all' );
				} else if ( 'list' === SCREEN && S.view === String( id ) ) {
					setView( f.parent ? String( f.parent ) : 'all' );
				} else {
					renderAll();
				}
			} )
			.catch( fail );
	}

	function bulkDeleteFolders() {
		const ids = Array.from( document.querySelectorAll( '#rmf-sidebar .rmf-folder-select:checked' ) ).map( ( input ) => +input.value ).filter( Boolean );
		if ( ! ids.length ) { notify( T.selectFirst ); return; }
		if ( ids.length > 200 ) { notify( T.bulkLimit, 'error' ); return; }
		if ( ! window.confirm( fmt( T.bulkConfirm, ids.length ) ) ) { return; }
		api( 'folders/bulk-delete', { ids } ).then( ( res ) => {
			setData( res );
			S.previews.clear();
			if ( isFolderView( S.view ) && ! S.folders.has( +S.view ) ) { setView( 'all' ); } else { renderAll(); }
			notify( fmt( T.deleted ) );
		} ).catch( fail );
	}

	function selectedIds() {
		if ( 'grid' === SCREEN ) {
			const sel = S.frame && S.frame.state && S.frame.state().get( 'selection' );
			return sel ? sel.pluck( 'id' ) : [];
		}
		return Array.from( document.querySelectorAll( '#the-list input[name="media[]"]:checked' ) ).map( ( i ) => +i.value );
	}

	function moveSelected() {
		const ids = selectedIds();
		if ( ! ids.length ) {
			notify( T.selectFirst );
			return;
		}
		pickFolder().then( ( folder ) => {
			if ( null !== folder ) {
				moveMedia( ids, folder );
			}
		} );
	}

	function patchCompat( model, folder ) {
		const compat = model.get( 'compat' );
		if ( ! compat || ! compat.item ) {
			return;
		}
		const tpl = document.createElement( 'template' );
		tpl.innerHTML = compat.item;
		const sel = tpl.content.querySelector( 'select.rmf-field' );
		if ( ! sel ) {
			return;
		}
		const first = sel.querySelector( 'option[value="0"]' );
		sel.innerHTML = '';
		if ( first ) {
			first.removeAttribute( 'selected' );
			sel.appendChild( first );
		}
		if ( folder ) {
			const o = document.createElement( 'option' );
			o.value = String( folder );
			o.textContent = pathOf( folder );
			o.setAttribute( 'selected', 'selected' );
			sel.appendChild( o );
		}
		sel.setAttribute( 'data-current', String( folder ) );
		model.set( 'compat', Object.assign( {}, compat, { item: tpl.innerHTML } ) );
	}

	function undoAction( previous ) {
		if ( ! previous || ! Object.keys( previous ).length ) { return null; }
		const expires = Date.now() + 15000;
		return { label: T.undo, run: () => {
			if ( Date.now() > expires ) { notify( T.undoExpired, 'error' ); return; }
			const groups = new Map();
			Object.keys( previous ).forEach( ( id ) => { const folder = +previous[ id ]; groups.set( folder, ( groups.get( folder ) || [] ).concat( +id ) ); } );
			let failed = false;
			let latest = null;
			Array.from( groups ).reduce( ( request, [ folder, ids ] ) => request.then( () => api( 'assign', { ids, folder } ).then( ( result ) => { latest = result; } ).catch( () => { failed = true; } ) ), Promise.resolve() ).then( () => {
				if ( latest ) { setData( latest ); S.previews.clear(); renderAll(); }
				notify( failed ? T.undoPartial : T.undoDone, failed ? 'error' : null );
			} ).catch( fail );
		} };
	}

	function moveMedia( ids, folder, panel ) {
		ids = ids.map( Number ).filter( Boolean );
		if ( ! ids.length ) {
			return;
		}
		api( 'assign', { ids, folder } )
			.then( ( res ) => {
				setData( res );
				S.previews.clear();
				if ( panel ) {
					afterPanelMove( panel, ids, folder );
					renderAll();
					notify( ( folder ? fmt( T.moved, res.moved, nameOf( folder ) ) : fmt( T.movedNone, res.moved ) ) + ( res.skipped ? ' ' + fmt( T.skipped, res.skipped ) : '' ), null, undoAction( res.previous ) );
					return;
				}
				const leaves = ! stillMatches( folder );
				if ( 'grid' === SCREEN ) {
					const lib = gridLibrary();
					ids.forEach( ( id ) => {
						const m = lib && lib.get( id );
						if ( m ) {
							patchCompat( m, folder );
						}
					} );
					const sel = S.frame && S.frame.state().get( 'selection' );
					if ( sel && S.frame.isModeActive( 'select' ) ) {
						sel.reset();
					}
					if ( leaves ) {
						removeFromCollection( lib, ids );
					}
				} else {
					ids.forEach( ( id ) => {
						const row = document.getElementById( 'post-' + id );
						if ( ! row ) {
							return;
						}
						const cell = row.querySelector( '.rmf-col' );
						if ( cell ) {
							cell.innerHTML = folder ? `<a href="${ esc( viewUrl( String( folder ) ) ) }">${ esc( pathOf( folder ) ) }</a>` : '—';
						}
						const cb = row.querySelector( 'input[name="media[]"]' );
						if ( cb ) {
							cb.checked = false;
						}
					} );
					if ( leaves ) {
						removeRows( ids );
					}
				}
				renderAll();
				let msg = folder ? fmt( T.moved, res.moved, nameOf( folder ) ) : fmt( T.movedNone, res.moved );
				if ( res.skipped ) {
					msg += ' ' + fmt( T.skipped, res.skipped );
				}
				notify( msg, null, undoAction( res.previous ) );
			} )
			.catch( fail );
	}

	function moveFolder( id, target ) {
		const data = {};
		if ( 'root' === target.pos ) {
			data.parent = 0;
		} else if ( 'inside' === target.pos ) {
			data.parent = target.folder;
		} else {
			const t = S.folders.get( target.folder );
			const sibs = ( S.kids.get( t.parent ) || [] ).slice().sort( manualCompare ).filter( ( s ) => s !== id );
			data.parent = t.parent;
			data.index = sibs.indexOf( target.folder ) + ( 'after' === target.pos ? 1 : 0 );
		}
		api( 'folders/' + id, data )
			.then( ( res ) => {
				setData( res );
				S.previews.clear();
				if ( data.parent ) {
					S.open.add( data.parent );
				}
				renderAll();
			} )
			.catch( fail );
	}

	/**
	 * Dateien, die die aktuelle Ansicht verlassen haben, kurz ausblenden und aus Sammlung und Abfrage nehmen.
	 * Die Abfrage laedt danach "alles ausser den geladenen" nach statt Seite N – sonst wuerden Dateien, die von
	 * Seite 2 nachgerueckt sind, beim Weiterscrollen uebersprungen (siehe Query.prototype.sync in extendMedia).
	 */
	function removeFromCollection( coll, ids ) {
		if ( ! coll || ! coll.get ) {
			return;
		}
		const models = ids.map( ( id ) => coll.get( id ) ).filter( Boolean );
		if ( ! models.length ) {
			return;
		}
		models.forEach( ( m ) => {
			document.querySelectorAll( `li.attachment[data-id="${ m.id }"]` ).forEach( ( li ) => li.classList.add( 'rmf-is-leaving' ) );
		} );
		window.setTimeout( () => {
			const query = coll.mirroring;
			if ( query && query.remove ) {
				query._rmfCursor = true;
				query.remove( models );
			}
			coll.remove( models );
		}, 220 );
	}

	/** Liste: Zeilen ausblenden, Zaehler anpassen; ist die Seite leer, mit den nachgerueckten Dateien neu laden. */
	function removeRows( ids ) {
		const rows = ids.map( ( id ) => document.getElementById( 'post-' + id ) ).filter( Boolean );
		if ( ! rows.length ) {
			return;
		}
		rows.forEach( ( row ) => row.classList.add( 'rmf-is-leaving' ) );
		window.setTimeout( () => {
			rows.forEach( ( row ) => row.remove() );
			document.querySelectorAll( '.displaying-num' ).forEach( ( el ) => {
				const n = parseInt( el.textContent.replace( /\D/g, '' ), 10 );
				if ( ! isNaN( n ) ) {
					el.textContent = el.textContent.replace( /[\d.]+/, num( Math.max( 0, n - rows.length ) ) );
				}
			} );
			if ( ! document.querySelector( '#the-list tr[id^="post-"]' ) ) {
				window.location.reload();
			}
		}, 220 );
	}

	function pickFolder( opts ) {
		const current = opts && undefined !== opts.current ? +opts.current : null;
		return new Promise( ( resolve ) => {
			const dlg = document.createElement( 'dialog' );
			dlg.className = 'rmf-dialog';
			const mark = ( id ) => ( current === id ? ' is-current" aria-current="true' : '' );
			let items = `<li><button type="button" class="rmf-pick${ mark( 0 ) }" data-folder="0" data-name=""><span class="dashicons dashicons-flag" aria-hidden="true"></span><span class="rmf-name">${ esc( T.none ) }</span></button></li>`;
			walk( 0, 0, ( id, depth ) => {
				const f = S.folders.get( id );
				const parentPath = f.parent && S.folders.has( f.parent ) ? pathOf( f.parent ) : '';
				items += `<li style="--rmf-level:${ depth }"><button type="button" class="rmf-pick${ mark( id ) }" data-folder="${ id }" data-name="${ esc( f.name.toLowerCase() ) }" title="${ esc( pathOf( id ) ) }">
					<span class="dashicons dashicons-category" aria-hidden="true"></span><span class="rmf-name">${ esc( f.name ) }${ parentPath ? `<span class="rmf-pick-path">${ esc( parentPath ) }</span>` : '' }</span><span class="rmf-count">${ num( total( id ) ) }</span></button></li>`;
			} );
			dlg.innerHTML = `<form method="dialog">
				<h2>${ esc( T.pickFolder ) }</h2>
				<input type="search" class="rmf-pick-search" placeholder="${ esc( T.search ) }" aria-label="${ esc( T.search ) }">
				<ul class="rmf-pick-list">${ items }</ul>
				<p class="rmf-empty" hidden>${ esc( T.noMatch ) }</p>
				<div class="rmf-dialog-foot"><button type="submit" class="button" value="cancel">${ esc( T.cancel ) }</button></div>
			</form>`;
			document.body.appendChild( dlg );

			let result = null;
			const search = dlg.querySelector( '.rmf-pick-search' );
			search.addEventListener( 'input', () => {
				const q = search.value.trim().toLowerCase();
				dlg.classList.toggle( 'is-searching', !! q );
				let hits = 0;
				dlg.querySelectorAll( '.rmf-pick' ).forEach( ( b ) => {
					const show = ! q || ( b.dataset.name && b.dataset.name.includes( q ) );
					b.parentNode.hidden = ! show;
					hits += show ? 1 : 0;
				} );
				dlg.querySelector( '.rmf-empty' ).hidden = hits > 0;
			} );
			search.addEventListener( 'keydown', ( e ) => {
				if ( 'Enter' === e.key ) {
					e.preventDefault();
					const first = dlg.querySelector( 'li:not([hidden]) .rmf-pick' );
					if ( first ) {
						first.click();
					}
				}
			} );
			dlg.addEventListener( 'click', ( e ) => {
				const b = e.target.closest( '.rmf-pick' );
				if ( b ) {
					result = +b.dataset.folder;
					dlg.close();
				} else if ( e.target === dlg ) {
					dlg.close();
				}
			} );
			dlg.addEventListener( 'close', () => {
				dlg.remove();
				resolve( result );
			} );
			dlg.showModal();
			search.focus();
			const cur = dlg.querySelector( '.rmf-pick.is-current' );
			if ( cur ) {
				cur.scrollIntoView( { block: 'center' } );
			}
		} );
	}

	/* ------------------------------------------------------------------ Ereignisse */

	function onClick( e ) {
		const act = e.target.closest( '[data-act]' );
		if ( act ) {
			const id = act.dataset.id ? +act.dataset.id : 0;
			switch ( act.dataset.act ) {
				case 'new':
					startCreate( isFolderView( S.view ) ? +S.view : 0 );
					break;
				case 'sub':
					startCreate( id );
					break;
				case 'rename':
					startRename( id );
					break;
				case 'delete':
					deleteFolder( id );
					break;
				case 'toggle':
					toggleOpen( id );
					break;
				case 'bulk-delete':
					{
						const nav = document.querySelector( '#rmf-sidebar .rmf-nav' );
						if ( ! nav ) { break; }
						if ( nav.classList.contains( 'rmf-selecting' ) ) {
						bulkDeleteFolders();
						} else {
							nav.classList.add( 'rmf-selecting' );
							act.setAttribute( 'aria-pressed', 'true' );
						}
					}
					break;
				case 'years':
					S.yearsOpen = ! S.yearsOpen;
					store.set( 'years', S.yearsOpen );
					renderNav();
					break;
				case 'tiles':
					S.tiles = ! S.tiles;
					store.set( 'tiles', S.tiles );
					renderBrowser();
					break;
				case 'tiles-all':
					S.tilesAll = true;
					renderBrowser();
					break;
				case 'moveto':
					moveSelected();
					break;
				case 'side':
					document.body.classList.toggle( 'rmf-side-open' );
					act.setAttribute( 'aria-expanded', document.body.classList.contains( 'rmf-side-open' ) ? 'true' : 'false' );
					break;
			}
			e.preventDefault();
			return;
		}
		const link = e.target.closest( 'a[data-view]' );
		if ( link && 'grid' === SCREEN && ! e.metaKey && ! e.ctrlKey && ! e.shiftKey && 0 === e.button ) {
			e.preventDefault();
			setView( link.dataset.view );
		}
	}

	function onTreeKey( e ) {
		if ( e.target.classList.contains( 'rmf-input' ) ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				commitEdit( e.target.value );
			} else if ( 'Escape' === e.key ) {
				e.preventDefault();
				cancelEdit();
			}
			return;
		}
		const item = e.target.closest( '.rmf-nav .rmf-item' );
		if ( ! item ) {
			return;
		}
		const items = Array.from( document.querySelectorAll( '#rmf-sidebar .rmf-nav .rmf-item' ) );
		const i = items.indexOf( item );
		const id = item.dataset.id ? +item.dataset.id : 0;
		const hasKids = id && ( S.kids.get( id ) || [] ).length > 0;
		const focus = ( el ) => el && el.focus();
		switch ( e.key ) {
			case 'ArrowDown':
				focus( items[ i + 1 ] );
				break;
			case 'ArrowUp':
				focus( items[ i - 1 ] );
				break;
			case 'Home':
				focus( items[ 0 ] );
				break;
			case 'End':
				focus( items[ items.length - 1 ] );
				break;
			case 'ArrowRight':
				if ( ! hasKids ) {
					return;
				}
				if ( ! S.open.has( id ) && ! S.query ) {
					toggleOpen( id );
				} else {
					focus( items[ i + 1 ] );
				}
				break;
			case 'ArrowLeft':
				if ( hasKids && S.open.has( id ) && ! S.query ) {
					toggleOpen( id );
				} else if ( id && S.folders.get( id ).parent ) {
					focus( document.querySelector( `#rmf-sidebar .rmf-item[data-id="${ S.folders.get( id ).parent }"]` ) );
				}
				break;
			case 'F2':
				if ( id && RMF.canManage ) {
					startRename( id );
				}
				break;
			case 'Delete':
				if ( id && RMF.canManage ) {
					deleteFolder( id );
				}
				break;
			default:
				return;
		}
		e.preventDefault();
	}

	/* ------------------------------------------------------------------ Drag & Drop */

	/*
	 * Eigene Drags (Dateien, Ordner) werden in der Capture-Phase am window abgefangen, damit der
	 * Core-Uploader sie nicht als Datei-Upload missversteht. Echte Datei-Drags vom Desktop laufen
	 * unveraendert an WordPress weiter.
	 */
	let drag = null;
	let highlighted = null;
	let hoverOpen = { id: 0, timer: 0 };

	function clearHighlight() {
		if ( highlighted ) {
			highlighted.classList.remove( 'rmf-drop-inside', 'rmf-drop-before', 'rmf-drop-after' );
			highlighted = null;
		}
	}

	function endDrag() {
		drag = null;
		clearHighlight();
		clearTimeout( hoverOpen.timer );
		hoverOpen = { id: 0, timer: 0 };
		document.body.classList.remove( 'rmf-dragging' );
	}

	function gridDragIds( id ) {
		const fr = S.frame;
		const sel = fr && fr.state && fr.state().get( 'selection' );
		if ( sel && fr.isModeActive( 'select' ) && sel.get( id ) ) {
			return sel.pluck( 'id' );
		}
		return [ id ];
	}

	function listDragIds( id ) {
		const checked = Array.from( document.querySelectorAll( '#the-list input[name="media[]"]:checked' ) ).map( ( i ) => +i.value );
		return checked.includes( id ) ? checked : [ id ];
	}

	function dropTarget( e ) {
		const t = e.target instanceof Element ? e.target : e.target && e.target.parentElement;
		const el = t && t.closest( '[data-drop-folder],[data-drop-none],[data-drop-root]' );
		if ( ! el || ! drag ) {
			return null;
		}
		if ( 'media' === drag.type ) {
			if ( el.hasAttribute( 'data-drop-folder' ) ) {
				return { el, folder: +el.dataset.dropFolder, pos: 'inside' };
			}
			return el.hasAttribute( 'data-drop-none' ) ? { el, folder: 0, pos: 'inside' } : null;
		}
		const me = S.folders.get( drag.id );
		if ( el.hasAttribute( 'data-drop-root' ) ) {
			return me.parent ? { el, folder: 0, pos: 'root' } : null;
		}
		if ( ! el.hasAttribute( 'data-drop-folder' ) ) {
			return null;
		}
		const fid = +el.dataset.dropFolder;
		if ( isInside( fid, drag.id ) ) {
			return null;
		}
		let pos = 'inside';
		if ( 'manual' === S.sort && el.classList.contains( 'rmf-row' ) ) {
			const r = el.getBoundingClientRect();
			const y = e.clientY - r.top;
			if ( y < r.height * 0.3 ) {
				pos = 'before';
			} else if ( y > r.height * 0.7 ) {
				pos = 'after';
			}
		}
		if ( 'inside' === pos && me.parent === fid ) {
			return null;
		}
		return { el, folder: fid, pos };
	}

	function onDragStart( e ) {
		const t = e.target instanceof Element ? e.target : null;
		if ( ! t ) {
			return;
		}
		const folderEl = t.closest( '[data-drag-folder]' );
		const matt = t.closest( '.rmf-has-panel li.attachment[data-id]' );
		const att = t.closest( '#wp-media-grid li.attachment[data-id]' );
		const row = t.closest( '#the-list tr[id^="post-"]' );
		if ( folderEl && RMF.canManage ) {
			drag = { type: 'folder', id: +folderEl.dataset.dragFolder };
		} else if ( matt ) {
			const panel = panelByBrowser.get( matt.closest( '.attachments-browser' ) );
			const id = +matt.getAttribute( 'data-id' );
			const sel = panel && panel.controller && panel.controller.state().get( 'selection' );
			drag = { type: 'media', ids: sel && sel.get( id ) && sel.length > 1 ? sel.pluck( 'id' ) : [ id ], panel };
		} else if ( att && 'grid' === SCREEN ) {
			drag = { type: 'media', ids: gridDragIds( +att.getAttribute( 'data-id' ) ) };
		} else if ( row && 'list' === SCREEN ) {
			drag = { type: 'media', ids: listDragIds( +row.id.slice( 5 ) ) };
		} else {
			return;
		}
		e.dataTransfer.effectAllowed = 'move';
		e.dataTransfer.setData( 'text/plain', 'rmf' );
		const ghost = document.createElement( 'div' );
		ghost.className = 'rmf-ghost';
		if ( 'media' === drag.type ) {
			ghost.textContent = num( drag.ids.length ) + ' ' + ( 1 === drag.ids.length ? T.file : T.files );
		} else {
			ghost.textContent = nameOf( drag.id );
		}
		document.body.appendChild( ghost );
		e.dataTransfer.setDragImage( ghost, 14, 14 );
		setTimeout( () => ghost.remove(), 0 );
		document.body.classList.add( 'rmf-dragging' );
	}

	function onDragOver( e ) {
		if ( ! drag ) {
			return;
		}
		e.stopPropagation();
		const target = dropTarget( e );
		if ( ! target ) {
			clearHighlight();
			e.dataTransfer.dropEffect = 'none';
			return;
		}
		e.preventDefault();
		e.dataTransfer.dropEffect = 'move';
		if ( highlighted !== target.el ) {
			clearHighlight();
			highlighted = target.el;
		}
		highlighted.classList.remove( 'rmf-drop-inside', 'rmf-drop-before', 'rmf-drop-after' );
		highlighted.classList.add( 'rmf-drop-' + ( 'root' === target.pos ? 'inside' : target.pos ) );

		// Zugeklappte Ordner beim Drueberhalten aufklappen.
		const fid = target.folder;
		if ( fid && 'inside' === target.pos && target.el.classList.contains( 'rmf-row' ) && ( S.kids.get( fid ) || [] ).length && ! S.open.has( fid ) ) {
			if ( hoverOpen.id !== fid ) {
				clearTimeout( hoverOpen.timer );
				hoverOpen = {
					id: fid,
					timer: setTimeout( () => {
						if ( drag ) {
							toggleOpen( fid );
						}
					}, 800 ),
				};
			}
		} else if ( hoverOpen.id && hoverOpen.id !== fid ) {
			clearTimeout( hoverOpen.timer );
			hoverOpen = { id: 0, timer: 0 };
		}
	}

	function onDrop( e ) {
		if ( ! drag ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		const target = dropTarget( e );
		const d = drag;
		endDrag();
		if ( ! target ) {
			return;
		}
		if ( 'media' === d.type ) {
			moveMedia( d.ids, target.folder, d.panel );
		} else {
			moveFolder( d.id, target );
		}
	}

	let dndBound = false;
	function bindDnD() {
		if ( dndBound ) {
			return;
		}
		dndBound = true;
		document.addEventListener( 'dragstart', onDragStart );
		window.addEventListener( 'dragenter', onDragOver, true );
		window.addEventListener( 'dragover', onDragOver, true );
		window.addEventListener( 'dragleave', ( e ) => {
			if ( drag ) {
				e.stopPropagation();
			}
		}, true );
		window.addEventListener( 'drop', onDrop, true );
		document.addEventListener( 'dragend', endDrag );
	}

	/** Medien-Dialog: Dateien ziehbar machen (auf die Ordner-Spalte). */
	function watchModal() {
		let queued = false;
		const apply = () => {
			queued = false;
			document.querySelectorAll( '.rmf-has-panel li.attachment[data-id]:not([draggable="true"])' ).forEach( ( li ) => li.setAttribute( 'draggable', 'true' ) );
		};
		new window.MutationObserver( () => {
			if ( ! queued ) {
				queued = true;
				window.requestAnimationFrame( apply );
			}
		} ).observe( document.body, { childList: true, subtree: true } );
	}

	/** Zaehler (Alle/Ohne Ordner) im Dialog erst laden, wenn eine Ordner-Spalte gezeigt wird. */
	let countsLoading = false;
	function ensureCounts() {
		if ( S.counts || countsLoading ) {
			return;
		}
		countsLoading = true;
		api( 'tree' )
			.then( ( res ) => {
				setData( res );
				renderPanels();
			} )
			.catch( () => {} )
			.finally( () => {
				countsLoading = false;
			} );
	}

	/** Raster: Kacheln ziehbar machen und verschobene markieren, auch nach jedem Nachladen. */
	function watchGrid() {
		const root = document.getElementById( 'wp-media-grid' );
		if ( ! root ) {
			return;
		}
		let queued = false;
		const apply = () => {
			queued = false;
			root.querySelectorAll( 'li.attachment[data-id]:not([draggable="true"])' ).forEach( ( li ) => li.setAttribute( 'draggable', 'true' ) );
		};
		new window.MutationObserver( () => {
			if ( ! queued ) {
				queued = true;
				window.requestAnimationFrame( apply );
			}
		} ).observe( root, { childList: true, subtree: true } );
		apply();
	}

	/* ------------------------------------------------------------------ Feld "Ordner" in den Dateidetails */

	function fillFolderField( sel ) {
		if ( ! sel || sel.dataset.filled ) {
			return;
		}
		sel.dataset.filled = '1';
		const current = String( sel.dataset.current || sel.value || '0' );
		const first = sel.querySelector( 'option[value="0"]' );
		sel.innerHTML = '';
		if ( first ) {
			sel.appendChild( first );
		}
		walk( 0, 0, ( id, depth ) => {
			const o = document.createElement( 'option' );
			o.value = String( id );
			o.textContent = '\u2014 '.repeat( depth ) + S.folders.get( id ).name;
			sel.appendChild( o );
		} );
		sel.value = S.folders.has( +current ) ? current : '0';
	}

	function fieldLabel( folder ) {
		return folder && S.folders.has( folder ) ? pathOf( folder ) : T.none;
	}

	/** Natives Select bleibt (Formular/Speichern), bedient wird es ueber einen Knopf mit Ordnerauswahl + Suche. */
	function enhanceField( sel ) {
		if ( sel.dataset.enhanced ) {
			return;
		}
		sel.dataset.enhanced = '1';
		sel.classList.add( 'rmf-field--native' );
		sel.setAttribute( 'tabindex', '-1' );
		sel.setAttribute( 'aria-hidden', 'true' );
		const btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'button rmf-field-btn';
		const label = document.querySelector( 'label[for="' + CSS.escape( sel.id ) + '"]' );
		const paint = () => {
			const folder = +( sel.value || sel.dataset.current || 0 );
			btn.innerHTML = `<span class="dashicons dashicons-${ folder ? 'category' : 'flag' }" aria-hidden="true"></span><span class="rmf-field-name">${ esc( fieldLabel( folder ) ) }</span><span class="dashicons dashicons-arrow-down-alt2 rmf-field-chev" aria-hidden="true"></span>`;
			btn.setAttribute( 'aria-label', ( label ? label.textContent.trim() + ': ' : '' ) + fieldLabel( folder ) + ' – ' + T.changeFolder );
		};
		paint();
		btn.addEventListener( 'click', () => {
			pickFolder( { current: +( sel.value || 0 ) } ).then( ( folder ) => {
				if ( null === folder || folder === +( sel.value || 0 ) ) {
					return;
				}
				fillFolderField( sel );
				sel.value = String( folder );
				paint();
				$( sel ).trigger( 'change' );
				scheduleRefresh();
				renderPanels();
			} );
		} );
		sel.insertAdjacentElement( 'afterend', btn );
	}

	function bindFolderField() {
		[ 'focusin', 'mousedown', 'pointerdown' ].forEach( ( type ) => {
			document.addEventListener( type, ( e ) => {
				if ( e.target && e.target.matches && e.target.matches( 'select.rmf-field' ) ) {
					fillFolderField( e.target );
				}
			}, true );
		} );
		const scan = () => document.querySelectorAll( 'select.rmf-field:not([data-enhanced])' ).forEach( enhanceField );
		let queued = false;
		new window.MutationObserver( () => {
			if ( ! queued ) {
				queued = true;
				window.requestAnimationFrame( () => {
					queued = false;
					scan();
				} );
			}
		} ).observe( document.body, { childList: true, subtree: true } );
		scan();
	}

	/* ------------------------------------------------------------------ Medien-Dialog: Ordner-Spalte */

	function panelTree( parent, level, cur, visible ) {
		let html = '';
		( S.kids.get( parent ) || [] ).forEach( ( id ) => {
			if ( visible && ! visible.has( id ) ) {
				return;
			}
			const f = S.folders.get( id );
			const hasKids = ( S.kids.get( id ) || [] ).length > 0;
			const open = hasKids && ( !! visible || S.open.has( id ) );
			const isCur = cur === String( id );
			html += `<li class="rmf-node${ open ? ' is-open' : '' }">
				<div class="rmf-row${ isCur ? ' is-current' : '' }" data-drop-folder="${ id }" style="--rmf-level:${ level }">
					${ hasKids ? `<button type="button" class="rmf-caret" data-act="mp-toggle" data-id="${ id }" tabindex="-1" aria-label="${ esc( open ? T.collapse : T.expand ) }"><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>` : '<span class="rmf-caret-space"></span>' }
					<button type="button" class="rmf-item" data-view="${ id }" data-id="${ id }" title="${ esc( pathOf( id ) ) }"${ isCur ? ' aria-current="true"' : '' }${ hasKids ? ` aria-expanded="${ open ? 'true' : 'false' }"` : '' }>
						<span class="dashicons dashicons-category" aria-hidden="true"></span><span class="rmf-name">${ esc( f.name ) }</span><span class="rmf-count">${ num( total( id ) ) }</span>
					</button>
				</div>
				${ open ? `<ul>${ panelTree( id, level + 1, cur, visible ) }</ul>` : '' }
			</li>`;
		} );
		return html;
	}

	let PanelView = null;
	function getPanelView() {
		if ( PanelView ) {
			return PanelView;
		}
		PanelView = wp.media.View.extend( {
			tagName: 'nav',
			className: 'rmf-mp',
			events: {
				'click [data-view]': 'pick',
				'click [data-act]': 'act',
				'input .rmf-mp-search': 'search',
				'keydown .rmf-input': 'editKey',
				'focusout .rmf-input': 'editBlur',
				'keydown .rmf-item': 'navKey',
			},
			initialize() {
				this.props = this.options.props;
				this.query = '';
				this.creating = false;
				this.listenTo( this.props, 'change:rmf_view', this.renderList );
				panels.add( this );
				ensureCounts();
			},
			remove() {
				panels.delete( this );
				return wp.media.View.prototype.remove.apply( this, arguments );
			},
			current() {
				const v = this.props.get( 'rmf_view' );
				return v ? String( v ) : 'all';
			},
			render() {
				this.el.setAttribute( 'aria-label', T.folders );
				this.el.innerHTML = `
					<div class="rmf-mp-head">
						<span class="rmf-mp-title">${ esc( T.folders ) }</span>
						${ RMF.canManage ? `<button type="button" class="button button-small rmf-mp-new" data-act="mp-new"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>${ esc( T.newFolderShort ) }</button>` : '' }
					</div>
					<input type="search" class="rmf-mp-search" placeholder="${ esc( T.search ) }" aria-label="${ esc( T.search ) }" autocomplete="off">
					<div class="rmf-mp-list"></div>
					<div class="rmf-mp-foot"></div>`;
				// Filter "Eigenschaften" immer hier (die Filterleiste des Dialogs ist mit Typ/Datum/Sortierung voll).
				// Schmale Dialoge: Sortierung ebenfalls hier statt in der Filterleiste (gleiche Props, bleibt synchron).
				const foot = this.el.querySelector( '.rmf-mp-foot' );
				[ [ this.options.propView, T.propLabel, 'rmf-mp-propbox' ], [ this.options.sortView, T.sortMedia, 'rmf-mp-sortbox' ] ].forEach( ( [ view, text, cls ] ) => {
					if ( ! view ) {
						return;
					}
					const box = document.createElement( 'div' );
					box.className = cls;
					const label = document.createElement( 'label' );
					label.className = 'rmf-mp-sort-label';
					label.htmlFor = view.el.id;
					label.textContent = text;
					box.appendChild( label );
					box.appendChild( view.render().el );
					foot.appendChild( box );
				} );
				this.renderList();
				return this;
			},
			renderList() {
				const box = this.el.querySelector( '.rmf-mp-list' );
				if ( ! box ) {
					return;
				}
				const cur = this.current();
				const c = S.counts || {};
				const visible = visibleFor( this.query );
				const scroll = box.scrollTop;
				const smart = ( view, icon, label, count, extra ) => `<li><div class="rmf-row${ cur === view ? ' is-current' : '' }"${ extra || '' }>
					<button type="button" class="rmf-item" data-view="${ view }"${ cur === view ? ' aria-current="true"' : '' }><span class="dashicons dashicons-${ icon }" aria-hidden="true"></span><span class="rmf-name">${ esc( label ) }</span>${ undefined === count || null === count ? '' : `<span class="rmf-count">${ num( count ) }</span>` }</button>
				</div></li>`;
				let html = '<ul class="rmf-smart">';
				html += smart( 'all', 'admin-media', T.all, c.all );
				html += smart( 'none', 'flag', T.none, c.none, ` data-drop-none="1" title="${ esc( T.noneHint ) }"` );
				html += '</ul>';
				if ( this.creating ) {
					const parent = isFolderView( cur ) ? nameOf( +cur ) : '';
					html += `<div class="rmf-row is-editing"><span class="dashicons dashicons-category" aria-hidden="true"></span>
						<input type="text" class="rmf-input" maxlength="100" placeholder="${ esc( parent ? fmt( T.newFolderIn, parent ) : T.newFolder ) }" aria-label="${ esc( T.newFolder ) }"></div>`;
				}
				html += `<ul class="rmf-tree">${ panelTree( 0, 0, cur, visible ) }</ul>`;
				if ( visible && ! visible.size ) {
					html += `<p class="rmf-empty">${ esc( T.noMatch ) }</p>`;
				} else if ( ! S.folders.size && ! this.creating ) {
					html += `<p class="rmf-empty">${ esc( T.noFoldersYet ) }</p>`;
				}
				box.innerHTML = html;
				box.scrollTop = scroll;
				const input = box.querySelector( '.rmf-input' );
				if ( input ) {
					input.focus();
				} else if ( ! this.scrolled ) {
					this.scrolled = true;
					const el = box.querySelector( '.rmf-row.is-current' );
					if ( el && el.scrollIntoView ) {
						el.scrollIntoView( { block: 'nearest' } );
					}
				}
			},
			setView( view ) {
				if ( 'all' === view ) {
					this.props.unset( 'rmf_view' );
				} else {
					this.props.set( 'rmf_view', view );
				}
				store.set( 'modal-view', view );
				if ( isFolderView( view ) ) {
					ancestors( +view ).forEach( ( a ) => S.open.add( a ) );
				}
				this.renderList();
			},
			pick( e ) {
				e.preventDefault();
				this.setView( e.currentTarget.dataset.view );
			},
			act( e ) {
				e.preventDefault();
				const el = e.currentTarget;
				if ( 'mp-toggle' === el.dataset.act ) {
					const id = +el.dataset.id;
					if ( S.open.has( id ) ) {
						S.open.delete( id );
					} else {
						S.open.add( id );
					}
					store.set( 'open', Array.from( S.open ) );
					this.renderList();
				} else if ( 'mp-new' === el.dataset.act ) {
					this.creating = true;
					this.renderList();
				}
			},
			search( e ) {
				this.query = e.target.value.trim().toLowerCase();
				this.renderList();
			},
			editKey( e ) {
				if ( 'Enter' === e.key ) {
					e.preventDefault();
					this.commit( e.target.value );
				} else if ( 'Escape' === e.key ) {
					e.preventDefault();
					e.stopPropagation();
					this.creating = false;
					this.renderList();
				}
			},
			editBlur( e ) {
				this.commit( e.target.value );
			},
			commit( value ) {
				if ( ! this.creating ) {
					return;
				}
				this.creating = false;
				const name = String( value || '' ).trim();
				if ( ! name ) {
					this.renderList();
					return;
				}
				const cur = this.current();
				api( 'folders', { name, parent: isFolderView( cur ) ? +cur : 0 } )
					.then( ( res ) => {
						setData( res );
						renderAll();
						this.setView( String( res.id ) );
						notify( fmt( T.created, name ) );
					} )
					.catch( ( err ) => {
						fail( err );
						this.renderList();
					} );
			},
			navKey( e ) {
				const items = Array.from( this.el.querySelectorAll( '.rmf-mp-list .rmf-item' ) );
				const i = items.indexOf( e.currentTarget );
				const id = e.currentTarget.dataset.id ? +e.currentTarget.dataset.id : 0;
				const hasKids = id && ( S.kids.get( id ) || [] ).length > 0;
				if ( 'ArrowDown' === e.key && items[ i + 1 ] ) {
					items[ i + 1 ].focus();
				} else if ( 'ArrowUp' === e.key && items[ i - 1 ] ) {
					items[ i - 1 ].focus();
				} else if ( 'ArrowRight' === e.key && hasKids && ! S.open.has( id ) ) {
					S.open.add( id );
					this.renderList();
					this.el.querySelector( `.rmf-item[data-id="${ id }"]` ).focus();
				} else if ( 'ArrowLeft' === e.key && hasKids && S.open.has( id ) ) {
					S.open.delete( id );
					this.renderList();
					this.el.querySelector( `.rmf-item[data-id="${ id }"]` ).focus();
				} else {
					return;
				}
				e.preventDefault();
			},
		} );
		return PanelView;
	}

	/** Nach dem Verschieben im Dialog: Feld "Ordner" der Dateien aktualisieren, Ansicht neu laden wenn noetig. */
	function afterPanelMove( panel, ids, folder ) {
		const coll = panel.options.collection;
		const sel = panel.controller && panel.controller.state && panel.controller.state().get( 'selection' );
		ids.forEach( ( id ) => {
			[ coll, sel ].forEach( ( c ) => {
				const m = c && c.get && c.get( id );
				if ( m ) {
					patchCompat( m, folder );
				}
			} );
		} );
		const cur = panel.current();
		const leaves = ( isFolderView( cur ) && +cur !== folder ) || ( 'none' === cur && 0 !== folder );
		if ( leaves ) {
			if ( sel ) {
				sel.remove( ids.map( ( id ) => sel.get( id ) ).filter( Boolean ) );
			}
			removeFromCollection( coll, ids );
		}
	}

	/* ------------------------------------------------------------------ wp.media: Filter, Sortierung, Uploads */

	/** Upload-Ziel: im Raster der offene Ordner, im Dialog der Ordner-Filter des gerade sichtbaren Dialogs. */
	function uploadFolder() {
		if ( 'grid' === SCREEN ) {
			return isFolderView( S.view ) ? +S.view : 0;
		}
		let folder = 0;
		panels.forEach( ( panel ) => {
			if ( panel.el.isConnected && panel.el.offsetParent ) {
				const v = panel.current();
				folder = isFolderView( v ) ? +v : 0;
			}
		} );
		return folder;
	}

	/* ------------------------------------------------------------------ Verwendet in (Dateidetails) */

	function loadUsage() {
		document.querySelectorAll( '.rmf-usage[data-id]:not([data-done])' ).forEach( ( el ) => {
			el.setAttribute( 'data-done', '1' );
			wp.apiFetch( { path: '/royals-media/v1/usage?id=' + encodeURIComponent( el.getAttribute( 'data-id' ) ) } )
				.then( ( r ) => {
					el.innerHTML = r && r.html ? r.html : ''; // Vom Server escaped.
				} )
				.catch( () => {
					el.textContent = '–';
				} );
		} );
	}

	function watchUsage() {
		if ( ! window.MutationObserver || ! wp.apiFetch ) {
			return;
		}
		let queued = false;
		new MutationObserver( () => {
			if ( queued ) {
				return;
			}
			queued = true;
			window.requestAnimationFrame( () => {
				queued = false;
				loadUsage();
			} );
		} ).observe( document.body, { childList: true, subtree: true } );
		loadUsage();
	}

	function extendMedia() {
		if ( ! wp.media || ! wp.media.view || ! wp.media.view.AttachmentFilters || ! wp.media.view.AttachmentsBrowser ) {
			return;
		}
		const Filters = wp.media.view.AttachmentFilters;

		const SortFilter = Filters.extend( {
			className: 'attachment-filters rmf-sort-filter',
			createFilters() {
				this.filters = {
					all: { text: esc( T.newest ), props: { orderby: 'date', order: 'DESC', rmf_sort: null }, priority: 1 },
					oldest: { text: esc( T.oldest ), props: { orderby: 'date', order: 'ASC', rmf_sort: null }, priority: 2 },
					titleAsc: { text: esc( T.titleAsc ), props: { orderby: 'title', order: 'ASC', rmf_sort: null }, priority: 3 },
					titleDesc: { text: esc( T.titleDesc ), props: { orderby: 'title', order: 'DESC', rmf_sort: null }, priority: 4 },
					modified: { text: esc( T.modified ), props: { orderby: 'modified', order: 'DESC', rmf_sort: null }, priority: 5 },
					menuOrder: { text: esc( T.menuOrder ), props: { orderby: 'menuOrder', order: 'ASC', rmf_sort: null }, priority: 6 },
					// Server sortiert (rmf_sort); orderby "post__in" schaltet die Nachsortierung im Browser ab.
					bytes: { text: esc( T.sortBytes ), props: { orderby: 'post__in', order: 'DESC', rmf_sort: 'bytes' }, priority: 7 },
					long: { text: esc( T.sortLong ), props: { orderby: 'post__in', order: 'DESC', rmf_sort: 'long' }, priority: 8 },
					filename: { text: esc( T.sortFilename ), props: { orderby: 'post__in', order: 'ASC', rmf_sort: 'filename' }, priority: 9 },
				};
			},
			change() {
				const filter = this.filters[ this.el.value ];
				S.userSort = filter && 'all' !== this.el.value ? filter.props : null;
				Filters.prototype.change.apply( this, arguments );
			},
		} );

		// Filter "Eigenschaften" (Format, Groesse, Alt-Text) – serverseitig ueber rmf_prop.
		const PropFilter = Filters.extend( {
			className: 'attachment-filters rmf-prop-filter',
			createFilters() {
				this.filters = { all: { text: esc( T.propAll ), props: { rmf_prop: null }, priority: 1 } }; // 0 waere fuer Core "keine Prioritaet" (= 50).
				let i = 2;
				Object.keys( RMF.props || {} ).forEach( ( key ) => {
					this.filters[ key ] = { text: esc( RMF.props[ key ] ), props: { rmf_prop: key }, priority: i++ };
				} );
			},
		} );

		// Core-Filter (Typ, "Nicht angehaengt", "Zu diesem Beitrag hochgeladen") setzen orderby/order mit.
		// Damit sich Typ-Filter und Sortierung nicht gegenseitig zuruecksetzen bzw. falsch anzeigen:
		// beim Abgleich orderby/order ignorieren und eine gewaehlte Sortierung nach dem Filterwechsel wieder setzen.
		[ Filters.All, Filters.Uploaded ].forEach( ( View ) => {
			if ( ! View || ! View.prototype ) {
				return;
			}
			const origChange = View.prototype.change;
			View.prototype.select = function () {
				const props = this.model.toJSON();
				let value = 'all';
				_.find( this.filters, ( filter, id ) => {
					const equal = _.all( filter.props, ( prop, key ) => 'orderby' === key || 'order' === key || prop === ( _.isUndefined( props[ key ] ) ? null : props[ key ] ) );
					if ( equal ) {
						value = id;
					}
					return equal;
				} );
				this.$el.val( value );
			};
			View.prototype.change = function () {
				origChange.apply( this, arguments );
				if ( S.userSort ) {
					this.model.set( S.userSort );
				}
			};
		} );

		const Query = wp.media.model && wp.media.model.Query;

		// Nach dem Entfernen verschobener Dateien (removeFromCollection) "alles ausser den geladenen" nachladen statt
		// Seite N: Core rechnet die Seite aus der Anzahl geladener Dateien, nachgerueckte Dateien fehlten sonst.
		if ( Query && Query.prototype && ! Query.prototype._rmfSync ) {
			const origSync = Query.prototype.sync;
			Query.prototype._rmfSync = true;
			Query.prototype.sync = function ( method, model, options ) {
				if ( 'read' !== method || ! this._rmfCursor || ! this.length || -1 === this.args.posts_per_page ) {
					return origSync.apply( this, arguments );
				}
				options = options || {};
				options.context = this;
				options.data = _.extend( options.data || {}, {
					action: 'query-attachments',
					post_id: wp.media.model.settings.post.id,
					query: _.extend( {}, this.args, { paged: 1, post__not_in: this.pluck( 'id' ) } ),
				} );
				return wp.media.ajax( options );
			};
		}

		// Abfragen mit Ordner-Ansicht nehmen neue Uploads sofort auf (Core beobachtet die Upload-Warteschlange
		// nur bei Abfragen ohne unbekannte Parameter).
		if ( Query && Query.prototype && wp.Uploader ) {
			const origQueryInit = Query.prototype.initialize;
			const allowed = [ 's', 'order', 'orderby', 'posts_per_page', 'post_mime_type', 'post_parent', 'author', 'rmf_view' ];
			Query.prototype.initialize = function () {
				origQueryInit.apply( this, arguments );
				const args = this.args || {};
				if ( args.rmf_view && 'none' !== args.rmf_view && isFolderView( args.rmf_view ) && _.isEmpty( _.difference( _.keys( args ), allowed ) ) ) {
					this.observe( wp.Uploader.queue );
				}
			};
		}

		const proto = wp.media.view.AttachmentsBrowser.prototype;
		const origToolbar = proto.createToolbar;
		proto.createToolbar = function () {
			origToolbar.apply( this, arguments );
			try {
				const props = this.collection && this.collection.props;
				if ( ! props || ! props.get( 'query' ) ) {
					return;
				}
				const Label = wp.media.view.Label;
				const grid = this.controller.isModeActive && this.controller.isModeActive( 'grid' );
				const uid = _.uniqueId( 'rmf-' );
				this.toolbar.set( 'rmfSortLabel', new Label( { value: T.sortMedia, className: 'rmf-sort-label', attributes: { for: uid + '-sort' }, priority: -74 } ).render() );
				this.toolbar.set( 'rmfSort', new SortFilter( { id: uid + '-sort', controller: this.controller, model: props, priority: -74 } ).render() );
				const propView = new PropFilter( { id: uid + '-prop', controller: this.controller, model: props, priority: -73 } );
				if ( grid ) {
					this.toolbar.set( 'rmfPropLabel', new Label( { value: T.propLabel, className: 'rmf-prop-label', attributes: { for: uid + '-prop' }, priority: -73 } ).render() );
					this.toolbar.set( 'rmfProp', propView.render() );
				}
				if ( ! grid ) {
					// Zuletzt im Dialog gewaehlten Ordner wieder oeffnen (vor der ersten Abfrage, kein Doppel-Request).
					const last = store.get( 'modal-view', 'all' );
					if ( ! props.get( 'rmf_view' ) && last && 'all' !== last && ( ! isFolderView( last ) || S.folders.has( +last ) ) ) {
						props.set( 'rmf_view', String( last ) );
					}
					const Panel = getPanelView();
					const sortView = new SortFilter( { id: uid + '-sort-mp', controller: this.controller, model: props } );
					const panel = new Panel( { controller: this.controller, props, collection: this.collection, sortView, propView } );
					this.views.add( panel );
					this.$el.addClass( 'rmf-has-panel' );
					panelByBrowser.set( this.el, panel );
				}
			} catch ( err ) {
				if ( window.console ) {
					window.console.warn( 'WP Medien-Ordner:', err );
				}
			}
		};

		// Uploads in den aktiven Ordner legen.
		if ( wp.Uploader && wp.Uploader.prototype ) {
			const origInit = wp.Uploader.prototype.init;
			wp.Uploader.prototype.init = function () {
				const r = origInit.apply( this, arguments );
				try {
					this.uploader.bind( 'BeforeUpload', ( up ) => {
						up.settings.multipart_params.rmf_folder = uploadFolder();
					} );
					this.uploader.bind( 'UploadComplete', scheduleRefresh );
				} catch ( err ) {}
				return r;
			};
		}

		// Ordner im Dateidetail-Feld geaendert: Zaehler aktualisieren.
		$( document ).on( 'ajaxComplete', ( e, xhr, settings ) => {
			const data = settings && 'string' === typeof settings.data ? settings.data : '';
			if ( data.indexOf( 'action=save-attachment-compat' ) !== -1 && data.indexOf( 'rmf_folder' ) !== -1 ) {
				scheduleRefresh();
			}
		} );
	}

	/* ------------------------------------------------------------------ Einstellungsseite */

	function initSettings() {
		const planBtn = document.getElementById( 'rmf-plan' );
		const runBtn = document.getElementById( 'rmf-run' );
		const resetBtn = document.getElementById( 'rmf-reset' );
		const out = document.getElementById( 'rmf-result' );
		const progress = document.getElementById( 'rmf-progress' );
		if ( ! planBtn || ! runBtn || ! out ) {
			return;
		}
		let plan = null;
		const scheme = () => {
			const r = document.querySelector( 'input[name="rmf_scheme"]:checked' );
			return r ? r.value : 'date';
		};
		const setStats = ( res ) => {
			if ( ! res ) {
				return;
			}
			if ( res.counts ) {
				document.querySelectorAll( '[data-rmf-stat="none"]' ).forEach( ( el ) => {
					el.textContent = num( res.counts.none );
				} );
			}
			if ( res.folders ) {
				document.querySelectorAll( '[data-rmf-stat="folders"]' ).forEach( ( el ) => {
					el.textContent = num( res.folders.length );
				} );
			}
		};
		const busy = ( on ) => {
			planBtn.disabled = on;
			runBtn.disabled = on || ! plan || ! plan.files;
			document.querySelectorAll( 'input[name="rmf_scheme"]' ).forEach( ( r ) => {
				r.disabled = on;
			} );
		};

		document.querySelectorAll( 'input[name="rmf_scheme"]' ).forEach( ( r ) => {
			r.addEventListener( 'change', () => {
				plan = null;
				runBtn.disabled = true;
				out.innerHTML = '';
			} );
		} );

		planBtn.addEventListener( 'click', () => {
			busy( true );
			out.innerHTML = '<p><span class="spinner is-active rmf-inline-spinner"></span></p>';
			api( 'autosort', { scheme: scheme(), dry_run: true } )
				.then( ( res ) => {
					plan = res.plan;
					if ( ! plan.files ) {
						out.innerHTML = `<p>${ esc( T.planNothing ) }</p>`;
					} else {
						const rows = plan.top.map( ( r ) => `<tr><td>${ esc( r.path ) }</td><td class="num">${ num( r.n ) }</td></tr>` ).join( '' );
						const groups = plan.groups.map( ( g ) => `${ esc( g.name ) } (${ num( g.n ) })` ).join( ' · ' );
						out.innerHTML = `<h3>${ esc( T.planTitle ) }</h3>
							<p><strong>${ esc( fmt( T.planFiles, plan.files, plan.folders_total, plan.folders_new ) ) }</strong></p>
							<p>${ esc( T.planGroups ) } ${ groups }</p>
							<table class="widefat striped rmf-plan"><thead><tr><th>${ esc( T.planTop ) }</th><th class="num">${ esc( T.files ) }</th></tr></thead><tbody>${ rows }</tbody></table>`;
					}
				} )
				.catch( ( e ) => {
					out.innerHTML = '';
					fail( e );
				} )
				.finally( () => busy( false ) );
		} );

		runBtn.addEventListener( 'click', () => {
			if ( ! plan || ! plan.files || ! window.confirm( fmt( T.confirmRun, plan.files ) ) ) {
				return;
			}
			const s = scheme();
			const all = plan.files;
			const bar = progress.querySelector( '.rmf-progress__bar' );
			let cursor = 0;
			let done = 0;
			let errors = 0;
			busy( true );
			progress.hidden = false;
			const step = () => {
				out.innerHTML = `<p>${ esc( fmt( T.running, done, all ) ) }</p>`;
				bar.style.width = Math.min( 100, Math.round( ( done / Math.max( 1, all ) ) * 100 ) ) + '%';
				api( 'autosort', { scheme: s, dry_run: false, cursor } )
					.then( ( res ) => {
						done += res.moved + res.errors;
						errors += res.errors;
						cursor = res.cursor;
						if ( ! res.done ) {
							step();
							return;
						}
						bar.style.width = '100%';
						setStats( res );
						plan = null;
						out.innerHTML = `<p class="rmf-ok">${ esc( fmt( T.done, done - errors ) ) }${ errors ? ' ' + esc( fmt( T.doneErrors, errors ) ) : '' }</p>
							<p><a class="button" href="${ esc( RMF.urls.grid ) }">${ esc( T.all ) } →</a></p>`;
						busy( false );
					} )
					.catch( ( e ) => {
						fail( e );
						busy( false );
					} );
			};
			step();
		} );

		if ( resetBtn ) {
			resetBtn.addEventListener( 'click', () => {
				const answer = window.prompt( T.confirmReset );
				if ( 'RESET' !== answer ) {
					return;
				}
				api( 'reset', { confirm: 'RESET' } )
					.then( ( res ) => {
						setStats( res );
						plan = null;
						runBtn.disabled = true;
						out.innerHTML = '';
						notify( fmt( T.resetDone, res.deleted ) );
					} )
					.catch( fail );
			} );
		}
	}

	/* ------------------------------------------------------------------ Start */

	function init() {
		setData( { folders: RMF.folders, counts: RMF.counts } );

		if ( 'settings' === SCREEN ) {
			$( initSettings );
			return;
		}

		extendMedia();
		bindFolderField();
		$( watchUsage );

		if ( 'grid' !== SCREEN && 'list' !== SCREEN ) {
			bindDnD();
			watchModal();
			return;
		}
		if ( isFolderView( S.view ) && ! S.folders.has( +S.view ) ) {
			S.view = 'all';
		}
		if ( isFolderView( S.view ) ) {
			ancestors( +S.view ).forEach( ( a ) => S.open.add( a ) );
		}
		if ( /^y\d{4}$/.test( S.view ) ) {
			S.yearsOpen = true;
		}

		if ( 'grid' === SCREEN ) {
			// Startansicht direkt in die erste Abfrage geben (kein doppelter Request).
			if ( 'all' === S.view && ! /[?&]rmf_view=/.test( window.location.search ) ) {
				try {
					const last = window.sessionStorage.getItem( 'rmf-view' );
					if ( last && ( ! isFolderView( last ) || S.folders.has( +last ) ) ) {
						S.view = last;
						if ( isFolderView( last ) ) {
							ancestors( +last ).forEach( ( a ) => S.open.add( a ) );
						}
					}
				} catch ( e ) {}
			}
			const qv = window._wpMediaGridSettings && window._wpMediaGridSettings.queryVars;
			if ( qv ) {
				if ( 'all' === S.view ) {
					delete qv.rmf_view;
				} else {
					qv.rmf_view = S.view;
				}
			}
			$( '#wp-media-grid' ).on( 'wp-media-grid-ready', ( e, frame ) => {
				S.frame = frame;
				applyGridView();
				watchGrid();
				updateUrl();
			} );
		}

		if ( ! mountLayout() ) {
			return;
		}
		bindDnD();
		renderAll();

		if ( 'list' === SCREEN ) {
			document.querySelectorAll( '#the-list tr[id^="post-"]' ).forEach( ( tr ) => tr.setAttribute( 'draggable', 'true' ) );
		}
	}

	init();
}( window.jQuery, window.wp, window.RMF ) );
