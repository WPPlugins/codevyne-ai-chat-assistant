/**
 * Codevyne AI Chat Assistant: chat widget.
 * Plain JavaScript, no dependencies. All server text is inserted as text or
 * through the small Markdown renderer below, which escapes HTML first.
 */
( function () {
	'use strict';

	var cfg = window.CODEVYNEWP_AI_CONFIG;
	var root = document.getElementById( 'codevynewp-ai-chat' );
	if ( ! cfg || ! root ) {
		return;
	}
	var t = cfg.i18n || {};
	var STORE_TOKEN = 'codevynewp_ai_token';
	var STORE_LOG = 'codevynewp_ai_log';
	var STORE_CHATS = 'codevynewp_ai_chats';
	var STORE_SIDE = 'codevynewp_ai_side_closed';

	var state = {
		token: '',
		nonce: '',
		ready: true,
		busy: false,
		log: [],
		done: false,
		chatId: '',
		stale: false
	};

	/* ---------- Small helpers ---------- */

	function el( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( text !== undefined && text !== null ) {
			node.textContent = text;
		}
		return node;
	}

	function store( key, value ) {
		try {
			if ( value === null ) {
				window.sessionStorage.removeItem( key );
			} else {
				window.sessionStorage.setItem( key, JSON.stringify( value ) );
			}
		} catch ( e ) {}
	}

	function load( key ) {
		try {
			var raw = window.sessionStorage.getItem( key );
			return raw ? JSON.parse( raw ) : null;
		} catch ( e ) {
			return null;
		}
	}

	// The full-screen page keeps a short chat history in the visitor's own browser (localStorage).
	function lstore( key, value ) {
		try {
			if ( value === null ) {
				window.localStorage.removeItem( key );
			} else {
				window.localStorage.setItem( key, JSON.stringify( value ) );
			}
		} catch ( e ) {}
	}

	function lload( key ) {
		try {
			var raw = window.localStorage.getItem( key );
			return raw ? JSON.parse( raw ) : null;
		} catch ( e ) {
			return null;
		}
	}

	function makeId() {
		return Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 );
	}

	function dayWord() {
		var hour = new Date().getHours();
		return ( hour < 12 ? t.morning : ( hour < 17 ? t.afternoon : t.evening ) ) || 'Hello';
	}

	function escapeHtml( text ) {
		return String( text )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	function safeUrl( url ) {
		// url is already HTML-escaped; only http(s) links are allowed.
		return /^https?:\/\//i.test( url ) ? url : '';
	}

	function inline( text ) {
		var html = escapeHtml( text );
		html = html.replace( /\[([^\]]+)\]\(([^)\s]+)\)/g, function ( m, label, url ) {
			var href = safeUrl( url );
			if ( ! href ) {
				return label;
			}
			return '<a href="' + href + '" target="_blank" rel="noopener">' + label + '</a>';
		} );
		html = html.replace( /\*\*([^*]+)\*\*/g, '<strong>$1</strong>' );
		html = html.replace( /`([^`]+)`/g, '<code>$1</code>' );
		return html;
	}

	/** Renders the small Markdown subset the assistant uses: paragraphs, lists, bold, links. */
	function markdown( text ) {
		var lines = String( text ).replace( /\r/g, '' ).split( '\n' );
		var out = [];
		var list = null;
		var para = [];

		function flushPara() {
			if ( para.length ) {
				out.push( '<p>' + para.join( '<br>' ) + '</p>' );
				para = [];
			}
		}
		function flushList() {
			if ( list ) {
				out.push( '<' + list.tag + '>' + list.items.join( '' ) + '</' + list.tag + '>' );
				list = null;
			}
		}

		lines.forEach( function ( line ) {
			var bullet = line.match( /^\s*[-*•]\s+(.*)$/ );
			var number = line.match( /^\s*\d+[.)]\s+(.*)$/ );
			var heading = line.match( /^\s*#{1,6}\s+(.*)$/ );
			if ( bullet || number ) {
				flushPara();
				var tag = bullet ? 'ul' : 'ol';
				if ( ! list || list.tag !== tag ) {
					flushList();
					list = { tag: tag, items: [] };
				}
				list.items.push( '<li>' + inline( ( bullet || number )[ 1 ] ) + '</li>' );
			} else if ( '' === line.trim() ) {
				flushPara();
				flushList();
			} else if ( heading ) {
				flushPara();
				flushList();
				out.push( '<p><strong>' + inline( heading[ 1 ] ) + '</strong></p>' );
			} else {
				flushList();
				para.push( inline( line ) );
			}
		} );
		flushPara();
		flushList();
		return out.join( '' );
	}

	function initials( name ) {
		var parts = String( name || 'AI' ).trim().split( /\s+/ ).filter( Boolean );
		var text = parts.length > 1 ? parts[ 0 ].charAt( 0 ) + parts[ 1 ].charAt( 0 ) : String( parts[ 0 ] || 'AI' ).slice( 0, 2 );
		return text.toUpperCase();
	}

	function greetingText() {
		var hour = new Date().getHours();
		var word = hour < 12 ? t.morning : ( hour < 17 ? t.afternoon : t.evening );
		return String( cfg.greeting || '' ).replace( /\{greeting\}/g, word || 'Hello' );
	}

	var POPUP = 'popup' === cfg.mode;
	var APP = 'app' === cfg.mode;
	var ICON_SIDEBAR = '<svg class="codevynewp-ai-svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><rect x="3.5" y="4.5" width="17" height="15" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9.5 4.5v15" stroke="currentColor" stroke-width="1.8"/></svg>';
	var ICON_CHAT = '<svg class="codevynewp-ai-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" d="M4.5 5.5h15v10h-9l-4 3.5v-3.5h-2z"/></svg>';
	var ICON_SEND = '<svg class="codevynewp-ai-svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M12 19V5M5.5 11.5 12 5l6.5 6.5"/></svg>';
	var ICON_NEW = '<svg class="codevynewp-ai-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>';
	var ICON_CLOSE = '<svg class="codevynewp-ai-svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>';
	var ICON_WA = '<svg class="codevynewp-ai-svg" viewBox="0 0 32 32" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16.04 3C8.86 3 3.03 8.82 3.03 16c0 2.3.6 4.54 1.75 6.52L3 29l6.65-1.74A12.95 12.95 0 0 0 16.04 29C23.2 29 29 23.18 29 16S23.2 3 16.04 3Zm0 23.64c-1.95 0-3.86-.52-5.53-1.52l-.4-.24-3.95 1.03 1.05-3.85-.26-.4a10.6 10.6 0 0 1-1.63-5.66c0-5.87 4.79-10.65 10.7-10.65 5.88 0 10.66 4.78 10.66 10.65 0 5.87-4.78 10.64-10.64 10.64Zm5.84-7.97c-.32-.16-1.89-.93-2.18-1.04-.3-.1-.5-.16-.72.16-.21.32-.82 1.04-1 1.25-.19.21-.37.24-.69.08-.32-.16-1.35-.5-2.57-1.59-.95-.85-1.59-1.9-1.78-2.22-.18-.32-.02-.49.14-.65.15-.14.32-.37.48-.56.16-.19.21-.32.32-.53.1-.21.05-.4-.03-.56-.08-.16-.72-1.73-.98-2.37-.26-.62-.52-.54-.72-.55h-.61c-.21 0-.56.08-.85.4-.29.32-1.12 1.09-1.12 2.66s1.15 3.09 1.31 3.3c.16.21 2.26 3.45 5.48 4.84.77.33 1.37.53 1.83.68.77.24 1.47.21 2.02.13.62-.09 1.89-.77 2.16-1.52.27-.75.27-1.39.19-1.52-.08-.13-.29-.21-.61-.37Z"/></svg>';

	function boot() {
		/* ---------- Layout ---------- */

		root.innerHTML = '';
		var header = el( 'div', 'codevynewp-ai-chat__header' );
		var who = el( 'div', 'codevynewp-ai-chat__who' );
		var avatar = el( 'div', 'codevynewp-ai-chat__avatar' );
		if ( cfg.icon ) {
			var img = el( 'img' );
			img.src = cfg.icon;
			img.alt = '';
			avatar.appendChild( img );
		} else {
			avatar.textContent = initials( cfg.assistantName );
		}
		var names = el( 'div', 'codevynewp-ai-chat__names' );
		names.appendChild( el( 'div', 'codevynewp-ai-chat__name', cfg.assistantName ) );
		var sub = el( 'div', 'codevynewp-ai-chat__sub' );
		sub.appendChild( el( 'span', 'codevynewp-ai-chat__dot' ) );
		sub.appendChild( document.createTextNode( 'AI · ' + ( cfg.siteName || '' ) ) );
		names.appendChild( sub );
		who.appendChild( avatar );
		who.appendChild( names );
		header.appendChild( who );

		var actions = el( 'div', 'codevynewp-ai-chat__actions' );
		var newBtn = el( 'button', 'codevynewp-ai-btn codevynewp-ai-btn--ghost codevynewp-ai-btn--new' );
		newBtn.type = 'button';
		newBtn.title = t.newChat;
		newBtn.innerHTML = ICON_NEW;
		newBtn.appendChild( el( 'span', 'codevynewp-ai-btn__label', t.newChat ) );
		actions.appendChild( newBtn );
		if ( cfg.whatsappUrl ) {
			var wa = el( 'a', 'codevynewp-ai-btn codevynewp-ai-btn--wa' );
			wa.href = cfg.whatsappUrl;
			wa.target = '_blank';
			wa.rel = 'noopener';
			wa.title = t.whatsapp;
			wa.innerHTML = ICON_WA;
			wa.appendChild( el( 'span', 'codevynewp-ai-btn__label', t.whatsapp ) );
			actions.appendChild( wa );
		}
		if ( POPUP ) {
			var closeBtn = el( 'button', 'codevynewp-ai-icon-btn codevynewp-ai-chat__close' );
			closeBtn.type = 'button';
			closeBtn.setAttribute( 'aria-label', t.close );
			closeBtn.title = t.close;
			closeBtn.innerHTML = ICON_CLOSE;
			closeBtn.addEventListener( 'click', closePopup );
			actions.appendChild( closeBtn );
		}
		header.appendChild( actions );

		var list = el( 'div', 'codevynewp-ai-chat__messages' );
		list.setAttribute( 'role', 'log' );
		list.setAttribute( 'aria-live', 'polite' );

		var chips = el( 'div', 'codevynewp-ai-chat__chips' );

		var form = el( 'form', 'codevynewp-ai-chat__composer' );
		var input = el( 'textarea', 'codevynewp-ai-chat__input' );
		input.rows = 1;
		input.maxLength = cfg.maxLength || 1000;
		input.placeholder = t.placeholder;
		input.setAttribute( 'aria-label', t.placeholder );
		var send = el( 'button', 'codevynewp-ai-chat__send' );
		send.type = 'submit';
		send.setAttribute( 'aria-label', t.send );
		send.innerHTML = ICON_SEND;
		form.appendChild( input );
		form.appendChild( send );

		var foot = el( 'div', 'codevynewp-ai-chat__foot' );
		var disclaimer = el( 'p', 'codevynewp-ai-chat__disclaimer', cfg.disclaimer || '' );
		disclaimer.hidden = ! cfg.disclaimer;
		// In the popup and on phones the disclaimer is cut to two lines; a tap or Enter shows all of it.
		disclaimer.tabIndex = 0;
		disclaimer.setAttribute( 'aria-expanded', 'false' );
		function toggleDisclaimer() {
			var open = foot.classList.toggle( 'is-open' );
			disclaimer.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}
		disclaimer.addEventListener( 'click', toggleDisclaimer );
		disclaimer.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key || ' ' === e.key ) {
				e.preventDefault();
				toggleDisclaimer();
			}
		} );
		foot.appendChild( disclaimer );
		var footLinks = el( 'p', 'codevynewp-ai-chat__footlinks' );
		footLinks.appendChild( el( 'span', '', t.noSensitive ) );
		if ( cfg.leadCapture ) {
			var cb = el( 'button', 'codevynewp-ai-link', t.callback );
			cb.type = 'button';
			cb.addEventListener( 'click', function () {
				showLeadForm();
			} );
			footLinks.appendChild( document.createTextNode( ' ' ) );
			footLinks.appendChild( cb );
		}
		foot.appendChild( footLinks );

		var histList = null;
		var welcomeKicker = null;
		var menuBtn = null;
		var mobileQuery = window.matchMedia ? window.matchMedia( '(max-width: 860px)' ) : null;

		if ( APP ) {
			/* Full-screen app: sidebar (home link, New chat, history) and a main area. */
			var side = el( 'aside', 'codevynewp-ai-side' );
			side.id = 'codevynewp-ai-side';
			side.setAttribute( 'aria-label', t.history );
			var sideTop = el( 'div', 'codevynewp-ai-side__top' );
			var home = el( 'a', 'codevynewp-ai-side__home' );
			home.href = cfg.homeUrl || '/';
			home.title = t.home;
			var logo = avatar.cloneNode( true );
			logo.className = 'codevynewp-ai-side__logo';
			logo.setAttribute( 'aria-hidden', 'true' );
			home.appendChild( logo );
			home.appendChild( el( 'span', 'codevynewp-ai-side__site', cfg.siteName ) );
			sideTop.appendChild( home );
			var hideBtn = el( 'button', 'codevynewp-ai-icon-btn codevynewp-ai-side__toggle' );
			hideBtn.type = 'button';
			hideBtn.setAttribute( 'aria-label', t.hideMenu );
			hideBtn.setAttribute( 'aria-controls', 'codevynewp-ai-side' );
			hideBtn.title = t.hideMenu;
			hideBtn.innerHTML = ICON_SIDEBAR;
			sideTop.appendChild( hideBtn );
			side.appendChild( sideTop );

			var sideNew = el( 'button', 'codevynewp-ai-btn codevynewp-ai-side__new' );
			sideNew.type = 'button';
			sideNew.innerHTML = ICON_NEW;
			sideNew.appendChild( el( 'span', '', t.newChat ) );
			side.appendChild( sideNew );
			side.appendChild( el( 'div', 'codevynewp-ai-side__label', t.history ) );
			histList = el( 'ul', 'codevynewp-ai-side__list' );
			side.appendChild( histList );
			var sideFoot = el( 'div', 'codevynewp-ai-side__foot' );
			var clearBtn = el( 'button', 'codevynewp-ai-link codevynewp-ai-side__clear', t.clearHistory );
			clearBtn.type = 'button';
			sideFoot.appendChild( clearBtn );
			side.appendChild( sideFoot );

			var main = el( 'div', 'codevynewp-ai-main' );
			var bar = el( 'div', 'codevynewp-ai-main__bar' );
			menuBtn = el( 'button', 'codevynewp-ai-icon-btn codevynewp-ai-main__menu' );
			menuBtn.type = 'button';
			menuBtn.setAttribute( 'aria-label', t.menu );
			menuBtn.setAttribute( 'aria-controls', 'codevynewp-ai-side' );
			menuBtn.title = t.menu;
			menuBtn.innerHTML = ICON_SIDEBAR;
			bar.appendChild( menuBtn );
			var title = el( 'div', 'codevynewp-ai-main__title' );
			title.appendChild( avatar );
			title.appendChild( el( 'span', 'codevynewp-ai-main__name', cfg.assistantName ) );
			bar.appendChild( title );
			bar.appendChild( el( 'span', 'codevynewp-ai-main__spacer' ) );
			if ( cfg.whatsappUrl ) {
				var waRound = el( 'a', 'codevynewp-ai-main__wa' );
				waRound.href = cfg.whatsappUrl;
				waRound.target = '_blank';
				waRound.rel = 'noopener';
				waRound.title = t.whatsapp;
				waRound.setAttribute( 'aria-label', t.whatsapp );
				waRound.innerHTML = ICON_WA;
				bar.appendChild( waRound );
			}
			main.appendChild( bar );

			var welcome = el( 'div', 'codevynewp-ai-welcome' );
			var bigAvatar = avatar.cloneNode( true );
			bigAvatar.className = 'codevynewp-ai-welcome__avatar';
			bigAvatar.setAttribute( 'aria-hidden', 'true' );
			welcome.appendChild( bigAvatar );
			welcomeKicker = el( 'p', 'codevynewp-ai-welcome__kicker' );
			welcome.appendChild( welcomeKicker );
			var headline = el( 'h2', 'codevynewp-ai-welcome__title' );
			var words = String( cfg.headline || '' ).trim().split( /\s+/ );
			var tail = words.length > 2 ? words.splice( words.length - 2, 2 ) : [];
			headline.appendChild( document.createTextNode( words.join( ' ' ) + ( tail.length ? ' ' : '' ) ) );
			if ( tail.length ) {
				headline.appendChild( el( 'span', 'codevynewp-ai-welcome__grad', tail.join( ' ' ) ) );
			}
			welcome.appendChild( headline );
			welcome.appendChild( chips );
			main.appendChild( welcome );
			main.appendChild( list );
			var dock = el( 'div', 'codevynewp-ai-main__dock' );
			dock.appendChild( form );
			dock.appendChild( foot );
			main.appendChild( dock );

			var scrim = el( 'div', 'codevynewp-ai-scrim' );
			root.appendChild( side );
			root.appendChild( scrim );
			root.appendChild( main );

			var isMobile = function () {
				return !! ( mobileQuery && mobileQuery.matches );
			};
			var setSide = function ( open ) {
				if ( isMobile() ) {
					root.classList.toggle( 'is-side-open', open );
				} else {
					root.classList.toggle( 'is-side-closed', ! open );
					lstore( STORE_SIDE, open ? null : 1 );
				}
				menuBtn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				if ( open && isMobile() ) {
					sideNew.focus();
				}
			};
			var closeSideOnPhone = function () {
				if ( isMobile() && root.classList.contains( 'is-side-open' ) ) {
					setSide( false );
				}
			};
			if ( lload( STORE_SIDE ) ) {
				root.classList.add( 'is-side-closed' );
			}
			menuBtn.setAttribute( 'aria-expanded', 'false' );
			menuBtn.addEventListener( 'click', function () {
				setSide( true );
			} );
			hideBtn.addEventListener( 'click', function () {
				setSide( false );
				menuBtn.focus();
			} );
			scrim.addEventListener( 'click', function () {
				setSide( false );
			} );
			document.addEventListener( 'keydown', function ( e ) {
				if ( 'Escape' === e.key ) {
					closeSideOnPhone();
				}
			} );
			sideNew.addEventListener( 'click', function () {
				newChat();
				closeSideOnPhone();
				input.focus();
			} );
			clearBtn.addEventListener( 'click', function () {
				lstore( STORE_CHATS, null );
				renderHistory();
			} );
		} else {
			root.appendChild( header );
			root.appendChild( list );
			root.appendChild( chips );
			root.appendChild( form );
			root.appendChild( foot );
		}

		/* ---------- Chat history (full-screen page only) ---------- */

		function loadChats() {
			var chats = lload( STORE_CHATS );
			return Array.isArray( chats ) ? chats : [];
		}

		function renderHistory() {
			if ( ! histList ) {
				return;
			}
			histList.innerHTML = '';
			var chats = loadChats();
			clearBtn.hidden = ! chats.length;
			if ( ! chats.length ) {
				histList.appendChild( el( 'li', 'codevynewp-ai-side__empty', t.noHistory ) );
				return;
			}
			chats.forEach( function ( c ) {
				var li = el( 'li' );
				var b = el( 'button', 'codevynewp-ai-side__item' + ( c.id === state.chatId ? ' is-active' : '' ) );
				b.type = 'button';
				b.innerHTML = ICON_CHAT;
				b.appendChild( el( 'span', 'codevynewp-ai-side__itemtext', c.title ) );
				if ( c.id === state.chatId ) {
					b.setAttribute( 'aria-current', 'true' );
				}
				b.addEventListener( 'click', function () {
					openChat( c.id );
				} );
				li.appendChild( b );
				histList.appendChild( li );
			} );
		}

		function saveHistory() {
			if ( ! APP ) {
				return;
			}
			var first = state.log.filter( function ( item ) {
				return 'user' === item.role;
			} )[ 0 ];
			if ( ! first ) {
				return;
			}
			var chats = loadChats().filter( function ( c ) {
				return c.id !== state.chatId;
			} );
			chats.unshift( {
				id: state.chatId,
				title: String( first.text ).slice( 0, 60 ),
				at: Date.now(),
				token: state.token,
				log: state.log.slice( -40 ),
				done: state.done
			} );
			lstore( STORE_CHATS, chats.slice( 0, 20 ) );
			renderHistory();
		}

		function openChat( id ) {
			if ( state.busy ) {
				return;
			}
			var c = loadChats().filter( function ( x ) {
				return x.id === id;
			} )[ 0 ];
			if ( root.classList.contains( 'is-side-open' ) ) {
				root.classList.remove( 'is-side-open' );
				menuBtn.setAttribute( 'aria-expanded', 'false' );
			}
			if ( ! c || c.id === state.chatId ) {
				return;
			}
			state.chatId = c.id;
			state.token = c.token || '';
			state.log = Array.isArray( c.log ) ? c.log : [];
			state.done = !! c.done;
			store( STORE_TOKEN, state.token );
			store( STORE_LOG, { token: state.token, chatId: state.chatId, log: state.log, done: state.done } );
			renderAll();
			renderHistory();
			setBusy( true );
			startSession().then( function () {
				if ( state.stale ) {
					notice( t.oldChat );
				}
			} ).catch( function ( e ) {
				notice( ( e && e.message ) || t.error );
			} ).then( function () {
				setBusy( false );
			} );
		}

		/* ---------- Rendering ---------- */

		function miniAvatar() {
			var a = avatar.cloneNode( true );
			a.className = 'codevynewp-ai-msg__avatar';
			a.setAttribute( 'aria-hidden', 'true' );
			return a;
		}

		function scrollDown() {
			list.scrollTop = list.scrollHeight;
		}

		function bubble( role, text ) {
			var row = el( 'div', 'codevynewp-ai-msg codevynewp-ai-msg--' + role );
			var b = el( 'div', 'codevynewp-ai-msg__bubble' );
			if ( 'assistant' === role ) {
				row.appendChild( miniAvatar() );
				b.innerHTML = markdown( text );
			} else {
				b.textContent = text;
			}
			row.appendChild( b );
			list.appendChild( row );
			return row;
		}

		function productCard( card ) {
			if ( ! /^https?:\/\//i.test( card.url || '' ) ) {
				return null;
			}
			var a = el( 'a', 'codevynewp-ai-card codevynewp-ai-card--product' );
			a.href = card.url;
			a.target = '_blank';
			a.rel = 'noopener';
			if ( card.image && /^https?:\/\//i.test( card.image ) ) {
				var img = el( 'img', 'codevynewp-ai-card__thumb' );
				img.src = card.image;
				img.alt = '';
				img.loading = 'lazy';
				a.appendChild( img );
			}
			var body = el( 'div', 'codevynewp-ai-card__body' );
			body.appendChild( el( 'div', 'codevynewp-ai-card__title', card.title ) );
			var meta = el( 'div', 'codevynewp-ai-card__meta' );
			if ( card.price ) {
				meta.appendChild( el( 'span', 'codevynewp-ai-card__price', card.price ) );
			}
			if ( card.on_sale ) {
				meta.appendChild( el( 'span', 'codevynewp-ai-card__badge', t.onSale ) );
			}
			if ( false === card.in_stock ) {
				meta.appendChild( el( 'span', 'codevynewp-ai-card__badge codevynewp-ai-card__badge--out', t.outOfStock ) );
			}
			if ( meta.childNodes.length ) {
				body.appendChild( meta );
			}
			body.appendChild( el( 'div', 'codevynewp-ai-card__more', t.viewProduct + ' →' ) );
			a.appendChild( body );
			return a;
		}

		function linkCard( card ) {
			var a = el( 'a', 'codevynewp-ai-card codevynewp-ai-card--article' );
			if ( ! /^https?:\/\//i.test( card.url || '' ) ) {
				return null;
			}
			a.href = card.url;
			a.target = '_blank';
			a.rel = 'noopener';
			if ( card.image && /^https?:\/\//i.test( card.image ) ) {
				var img = el( 'img', 'codevynewp-ai-card__thumb' );
				img.src = card.image;
				img.alt = '';
				img.loading = 'lazy';
				a.appendChild( img );
			}
			var body = el( 'div', 'codevynewp-ai-card__body' );
			body.appendChild( el( 'div', 'codevynewp-ai-card__title', card.title ) );
			if ( card.excerpt ) {
				body.appendChild( el( 'div', 'codevynewp-ai-card__excerpt', card.excerpt ) );
			}
			body.appendChild( el( 'div', 'codevynewp-ai-card__more', t.openPage + ' →' ) );
			a.appendChild( body );
			return a;
		}

		function cards( items ) {
			if ( ! items || ! items.length ) {
				return;
			}
			var wrap = el( 'div', 'codevynewp-ai-cards' );
			items.forEach( function ( card ) {
				var node = null;
				if ( 'product' === card.type ) {
					node = productCard( card );
				} else if ( 'link' === card.type ) {
					node = linkCard( card );
				} else if ( 'lead_saved' === card.type ) {
					node = el( 'div', 'codevynewp-ai-card codevynewp-ai-card--ok', '✓ ' + t.leadSaved );
				}
				if ( node ) {
					wrap.appendChild( node );
				}
			} );
			if ( wrap.childNodes.length ) {
				list.appendChild( wrap );
			}
		}

		function renderChips() {
			chips.innerHTML = '';
			if ( state.log.length || ! cfg.suggestions || ! cfg.suggestions.length ) {
				chips.hidden = true;
				return;
			}
			chips.hidden = false;
			cfg.suggestions.forEach( function ( q ) {
				var c = el( 'button', 'codevynewp-ai-chip', q );
				c.type = 'button';
				c.addEventListener( 'click', function () {
					ask( q );
				} );
				chips.appendChild( c );
			} );
		}

		function renderAll() {
			list.innerHTML = '';
			if ( APP ) {
				welcomeKicker.textContent = dayWord() + '!';
				root.classList.toggle( 'is-empty', ! state.log.length );
			} else {
				bubble( 'assistant', greetingText() );
			}
			state.log.forEach( function ( item ) {
				bubble( item.role, item.text );
				cards( item.cards );
			} );
			renderChips();
			setDone( state.done );
			scrollDown();
		}

		function notice( text ) {
			var row = el( 'div', 'codevynewp-ai-notice', text );
			list.appendChild( row );
			scrollDown();
		}

		function typing() {
			var row = el( 'div', 'codevynewp-ai-msg codevynewp-ai-msg--assistant codevynewp-ai-msg--typing' );
			row.appendChild( miniAvatar() );
			var b = el( 'div', 'codevynewp-ai-msg__bubble' );
			b.appendChild( el( 'span', 'codevynewp-ai-typing__text', t.thinking ) );
			var dots = el( 'span', 'codevynewp-ai-typing' );
			dots.innerHTML = '<i></i><i></i><i></i>';
			b.appendChild( dots );
			row.appendChild( b );
			list.appendChild( row );
			scrollDown();
			return row;
		}

		function setBusy( busy ) {
			state.busy = busy;
			send.disabled = busy || state.done;
			input.disabled = state.done;
			root.classList.toggle( 'is-busy', busy );
		}

		function setDone( done ) {
			state.done = done;
			input.disabled = done;
			send.disabled = done || state.busy;
			input.placeholder = done ? t.limitReached : t.placeholder;
		}

		function save() {
			store( STORE_TOKEN, state.token );
			store( STORE_LOG, { token: state.token, chatId: state.chatId, log: state.log.slice( -40 ), done: state.done } );
			saveHistory();
		}

		/* ---------- Server calls ---------- */

		function api( path, options ) {
			options = options || {};
			var headers = { Accept: 'application/json' };
			if ( options.body ) {
				headers[ 'Content-Type' ] = 'application/json';
			}
			if ( state.nonce ) {
				headers[ 'X-CODEVYNEWP-AI-Nonce' ] = state.nonce;
			}
			return window.fetch( cfg.restUrl + path, {
				method: options.method || 'GET',
				headers: headers,
				body: options.body ? JSON.stringify( options.body ) : undefined,
				credentials: 'same-origin',
				cache: 'no-store'
			} ).then( function ( res ) {
				return res.json().catch( function () {
					return {};
				} ).then( function ( data ) {
					return { ok: res.ok, status: res.status, data: data || {} };
				} );
			} );
		}

		function startSession() {
			var q = state.token ? '?token=' + encodeURIComponent( state.token ) : '';
			return api( 'session' + q ).then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( ( r.data && r.data.message ) || t.error );
				}
				state.stale = false;
				if ( r.data.token !== state.token ) {
					if ( APP && state.log.length ) {
						// An old chat from the history: keep showing it, but the server has forgotten it.
						state.stale = true;
					} else {
						state.log = [];
					}
					state.done = false;
				}
				state.token = r.data.token;
				state.nonce = r.data.nonce;
				state.ready = !! r.data.ready;
				save();
			} );
		}

		function postChat( text, retried ) {
			return api( 'chat', {
				method: 'POST',
				body: { token: state.token, message: text, page_url: window.location.href }
			} ).then( function ( r ) {
				var code = r.data && r.data.code;
				if ( ! retried && ( 'codevynewp_ai_bad_nonce' === code || 'rest_cookie_invalid_nonce' === code || 'codevynewp_ai_bad_token' === code ) ) {
					if ( 'codevynewp_ai_bad_token' === code ) {
						state.token = '';
					}
					return startSession().then( function () {
						return postChat( text, true );
					} );
				}
				return r;
			} );
		}

		function ask( text ) {
			text = String( text || '' ).trim();
			if ( ! text || state.busy || state.done ) {
				return;
			}
			if ( text.length > ( cfg.maxLength || 1000 ) ) {
				notice( t.tooLong );
				return;
			}
			if ( ! state.ready ) {
				notice( t.notReady );
				return;
			}
			state.log.push( { role: 'user', text: text } );
			root.classList.remove( 'is-empty' );
			save();
			bubble( 'user', text );
			renderChips();
			input.value = '';
			autosize();
			scrollDown();

			setBusy( true );
			var dots = typing();

			postChat( text, false ).then( function ( r ) {
				dots.remove();
				if ( ! r.ok ) {
					notice( ( r.data && r.data.message ) || t.error );
					return;
				}
				var d = r.data;
				if ( d.reset ) {
					state.log = [];
				}
				var entry = { role: 'assistant', text: d.reply || '', cards: d.cards || [] };
				state.log.push( entry );
				bubble( 'assistant', entry.text );
				cards( entry.cards );
				if ( 0 === d.turns_left && ! d.reset ) {
					setDone( true );
					notice( t.limitReached );
				}
				save();
				scrollDown();
			} ).catch( function () {
				dots.remove();
				notice( window.navigator.onLine === false ? t.offline : t.error );
			} ).then( function () {
				setBusy( false );
				if ( ! state.done ) {
					input.focus();
				}
			} );
		}

		function newChat() {
			if ( state.busy ) {
				return;
			}
			var old = state.token;
			state.log = [];
			state.done = false;
			state.chatId = makeId();
			renderAll();
			renderHistory();
			api( 'reset', { method: 'POST', body: { token: old } } ).then( function ( r ) {
				if ( r.ok && r.data.token ) {
					state.token = r.data.token;
				} else {
					state.token = '';
					return startSession();
				}
			} ).catch( function () {} ).then( save );
		}

		/* ---------- Call-back form ---------- */

		function field( name, label, type, required ) {
			var wrap = el( 'label', 'codevynewp-ai-form__field' );
			wrap.appendChild( el( 'span', '', label ) );
			var inp = el( 'textarea' === type ? 'textarea' : 'input' );
			inp.name = name;
			if ( 'textarea' !== type ) {
				inp.type = type;
			} else {
				inp.rows = 2;
			}
			if ( required ) {
				inp.required = true;
			}
			inp.maxLength = 'textarea' === type ? 500 : 100;
			wrap.appendChild( inp );
			return wrap;
		}

		function showLeadForm() {
			if ( root.querySelector( '.codevynewp-ai-form' ) ) {
				root.querySelector( '.codevynewp-ai-form input' ).focus();
				return;
			}
			var f = el( 'form', 'codevynewp-ai-card codevynewp-ai-form' );
			f.appendChild( el( 'div', 'codevynewp-ai-card__kicker', t.callback ) );
			f.appendChild( el( 'p', 'codevynewp-ai-form__intro', t.callbackIntro ) );
			var need = cfg.leadContact || 'phone_or_email';
			var nameField = field( 'name', t.name, 'text', true );
			nameField.querySelector( 'input' ).setAttribute( 'autocomplete', 'name' );
			f.appendChild( nameField );
			var phone = field( 'phone', 'email' === need ? t.phoneOptional : t.phone, 'tel', 'phone' === need || 'both' === need );
			phone.querySelector( 'input' ).setAttribute( 'inputmode', 'tel' );
			phone.querySelector( 'input' ).setAttribute( 'autocomplete', 'tel' );
			f.appendChild( phone );
			var email = field( 'email', 'phone' === need ? t.emailOptional : t.email, 'email', 'email' === need || 'both' === need );
			email.querySelector( 'input' ).setAttribute( 'autocomplete', 'email' );
			email.querySelector( 'input' ).maxLength = 190;
			f.appendChild( email );
			if ( 'phone_or_email' === need ) {
				f.appendChild( el( 'p', 'codevynewp-ai-form__hint', t.eitherContact ) );
			}
			if ( cfg.leadCity ) {
				f.appendChild( field( 'city', t.city, 'text', false ) );
			}
			f.appendChild( field( 'topic', t.topic, 'textarea', true ) );
			var hp = el( 'input', 'codevynewp-ai-hp' );
			hp.name = 'website';
			hp.tabIndex = -1;
			hp.autocomplete = 'off';
			hp.setAttribute( 'aria-hidden', 'true' );
			f.appendChild( hp );
			var consent = el( 'label', 'codevynewp-ai-form__consent' );
			var box = el( 'input' );
			box.type = 'checkbox';
			box.name = 'consent';
			box.required = true;
			consent.appendChild( box );
			consent.appendChild( document.createTextNode( ' ' + ( cfg.consentText || t.consent ) ) );
			f.appendChild( consent );
			var err = el( 'p', 'codevynewp-ai-form__error' );
			err.setAttribute( 'role', 'alert' );
			f.appendChild( err );
			var buttons = el( 'div', 'codevynewp-ai-form__buttons' );
			var submit = el( 'button', 'codevynewp-ai-btn codevynewp-ai-btn--primary', t.submit );
			submit.type = 'submit';
			var cancel = el( 'button', 'codevynewp-ai-btn codevynewp-ai-btn--ghost', t.cancel );
			cancel.type = 'button';
			cancel.addEventListener( 'click', function () {
				f.remove();
			} );
			buttons.appendChild( submit );
			buttons.appendChild( cancel );
			f.appendChild( buttons );

			f.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				err.textContent = '';
				submit.disabled = true;
				var body = {
					token: state.token,
					page_url: window.location.href,
					name: f.elements.name.value,
					phone: f.elements.phone.value,
					email: f.elements.email.value,
					city: f.elements.city ? f.elements.city.value : '',
					topic: f.elements.topic.value,
					message: '',
					consent: box.checked,
					website: hp.value
				};
				api( 'lead', { method: 'POST', body: body } ).then( function ( r ) {
					if ( r.ok ) {
						f.replaceWith( el( 'div', 'codevynewp-ai-card codevynewp-ai-card--ok', '✓ ' + t.leadSaved ) );
						return;
					}
					err.textContent = ( r.data && r.data.message ) || t.error;
					submit.disabled = false;
				} ).catch( function () {
					err.textContent = t.error;
					submit.disabled = false;
				} );
			} );

			list.appendChild( f );
			scrollDown();
			f.querySelector( 'input' ).focus();
		}

		/* ---------- Events ---------- */

		// One line to start, grows to about four lines, then scrolls. The height goes through a CSS
		// variable with !important in chat.css, so a theme's textarea height can't override it.
		var INPUT_MIN = 46;
		var INPUT_MAX = 106;
		function autosize() {
			root.style.setProperty( '--codevynewp-ai-input-h', INPUT_MIN + 'px' );
			var needed = input.value ? input.scrollHeight + 2 : INPUT_MIN;
			root.style.setProperty( '--codevynewp-ai-input-h', Math.max( INPUT_MIN, Math.min( needed, INPUT_MAX ) ) + 'px' );
			input.classList.toggle( 'is-scroll', needed > INPUT_MAX );
			form.classList.toggle( 'has-text', '' !== input.value.trim() );
		}

		input.addEventListener( 'input', autosize );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key && ! e.shiftKey && ! e.isComposing ) {
				e.preventDefault();
				ask( input.value );
			}
		} );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			ask( input.value );
		} );
		newBtn.addEventListener( 'click', newChat );

		/* ---------- Start ---------- */

		var saved = load( STORE_LOG );
		state.token = load( STORE_TOKEN ) || '';
		if ( saved && saved.token === state.token && Array.isArray( saved.log ) ) {
			state.log = saved.log;
			state.done = !! saved.done;
			state.chatId = saved.chatId || '';
		}
		if ( ! state.chatId ) {
			state.chatId = makeId();
		}
		renderAll();
		renderHistory();
		setBusy( true );
		startSession().then( function () {
			renderAll();
			if ( state.stale ) {
				notice( t.oldChat );
			}
			if ( ! state.ready ) {
				notice( t.notReady );
			}
		} ).catch( function ( e ) {
			notice( ( e && e.message ) || t.error );
		} ).then( function () {
			setBusy( false );
		} );
	}

	/* ---------- Popup ---------- */

	var popup = document.getElementById( 'codevynewp-ai-popup' );
	var launcher = document.getElementById( 'codevynewp-ai-launcher' );
	var booted = false;

	function openPopup() {
		if ( ! popup ) {
			return;
		}
		popup.hidden = false;
		document.documentElement.classList.add( 'codevynewp-ai-popup-open' );
		if ( launcher ) {
			launcher.setAttribute( 'aria-expanded', 'true' );
		}
		if ( ! booted ) {
			booted = true;
			boot();
		}
		window.setTimeout( function () {
			var box = root.querySelector( '.codevynewp-ai-chat__input' );
			if ( box && ! box.disabled ) {
				box.focus();
			}
		}, 60 );
	}

	function closePopup() {
		if ( ! popup || popup.hidden ) {
			return;
		}
		popup.hidden = true;
		document.documentElement.classList.remove( 'codevynewp-ai-popup-open' );
		if ( launcher ) {
			launcher.setAttribute( 'aria-expanded', 'false' );
			launcher.focus();
		}
	}

	if ( POPUP ) {
		if ( launcher ) {
			launcher.addEventListener( 'click', function () {
				if ( popup && popup.hidden ) {
					openPopup();
				} else {
					closePopup();
				}
			} );
		}
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				closePopup();
			}
		} );
		// Other links on the page can open the chat with href="#codevynewp-ai-open".
		document.addEventListener( 'click', function ( e ) {
			var link = e.target && e.target.closest ? e.target.closest( 'a[href="#codevynewp-ai-open"]' ) : null;
			if ( link ) {
				e.preventDefault();
				openPopup();
			}
		} );
	} else {
		boot();
	}
}() );
