/**
 * Choosing a page by its name, saying at once where visitors arrive, and trying the redirects.
 * Without this script the same forms take a name or an address.
 */
( () => {
	const { ajax, nonce, home, base, words } = window.openplugForward;
	const make = ( tag, options = {}, ...children ) => {
		const element = Object.assign( document.createElement( tag ), options );
		element.append( ...children );
		return element;
	};
	// Puts texts in the places of a sentence: what comes from the site is never read as HTML.
	const fill = ( sentence, ...parts ) => {
		const box = document.createDocumentFragment();
		let next = 0;
		sentence.split( /(%(?:\d\$)?s)/ ).forEach( ( piece ) => {
			const place = piece.match( /^%(?:(\d)\$)?s$/ );
			box.append( place ? parts[ place[ 1 ] ? place[ 1 ] - 1 : next++ ] : piece );
		} );
		return box;
	};
	const code = ( text ) => make( 'code', { textContent: text } );
	const isAddress = ( text ) => /^(?:\/|https?:\/\/|www\.|\$|\?)|^\S*[/*]\S*$/i.test( text );

	// On a site in a folder, such as example.com/shop, /old means /shop/old. As in with_base() and old_address().
	const isInside = ( path ) => ! base || ( path.toLowerCase().startsWith( base.toLowerCase() ) && [ '', '/', '?', '#', '*' ].includes( path.charAt( base.length ) ) );
	const withBase = ( text ) => {
		if ( ! base || ! text || /^(?:https?:)?\/\/|^www\.|^\$/i.test( text ) ) {
			return text;
		}
		const path = `/${ text.replace( /^\/+/, '' ) }`;
		return isInside( path ) ? path : base + path;
	};
	const oldAddress = ( text ) => {
		const domain = text.match( /^(?:(?:https?:)?\/\/|(?![^/]+\.(?:html?|php\d?|aspx?|jsp|cgi)\/)(?=[^/\s]+\.[a-z]{2,}\/))([^/?#]*)/i );
		if ( ! domain ) {
			return withBase( text ).replace( /^(?!\/)(?=.)/, '/' );
		}
		const path = text.slice( domain[ 0 ].length ).replace( /^(?!\/)/, '/' );
		const plain = ( name ) => name.toLowerCase().replace( /^www\.|:\d+$/g, '' );
		return plain( domain[ 1 ] ) === plain( new URL( home ).host ) ? path : withBase( path );
	};

	const ask = async ( data, signal ) => {
		const response = await fetch( ajax, { method: 'POST', credentials: 'same-origin', signal, body: new URLSearchParams( { action: 'openplug_forward_pages', _ajax_nonce: nonce, ...data } ) } );
		const answer = await response.json();
		if ( ! answer.success ) {
			throw new Error();
		}
		return answer.data;
	};

	// An address of this site, asked for as a visitor. Null when the browser can't tell: another site, or no connection.
	const visit = async ( address, signal ) => {
		let full;
		try {
			full = new URL( address, home );
		} catch ( error ) {
			return null;
		}
		if ( full.origin !== location.origin || new URL( home ).origin !== location.origin ) {
			return null;
		}
		try {
			const response = await fetch( full, { credentials: 'omit', cache: 'no-store', redirect: 'follow', signal, headers: { 'X-Openplug-Trial': '1' } } );
			return { status: response.status, moved: response.redirected, url: response.url };
		} catch ( error ) {
			return null;
		}
	};
	const same = ( one, two ) => {
		const plain = ( address ) => {
			const url = new URL( address, home );
			let path = url.pathname;
			try {
				path = decodeURIComponent( path );
			} catch ( error ) {} // Broken codes: compared as they are.
			return ( url.host + path.replace( /\/+$/, '' ) ).toLowerCase() + ( path.replace( /\//g, '' ) ? '' : url.search );
		};
		return plain( one ) === plain( two );
	};

	/* The field where a page is chosen */
	let count = 0;
	document.querySelectorAll( '[data-openplug-forward-picker]' ).forEach( ( box ) => {
		const [ field, chosen, was ] = box.querySelectorAll( 'input' );
		const id = `openplug-forward-list-${ ++count }`;
		const list = make( 'ul', { id, hidden: true, className: 'openplug-forward-options' } );
		const said = make( 'span', { className: 'screen-reader-text' } );
		let timer;
		let wait;
		let active = -1;
		list.setAttribute( 'role', 'listbox' );
		said.setAttribute( 'role', 'status' );
		list.setAttribute( 'aria-label', words.suggested );
		Object.entries( { role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': id } ).forEach( ( [ name, value ] ) => field.setAttribute( name, value ) );
		box.append( list, said );
		const tell = () => field.dispatchEvent( new CustomEvent( 'openplug-forward-page', { bubbles: true } ) );
		const old = () => {
			const from = box.dataset.address;
			return from.startsWith( '#' ) ? oldAddress( document.querySelector( from ).value.trim() ) : from;
		};

		// What is saved is the address: the name is what people read. Untouched, the address goes back as it was.
		box.page = { path: field.defaultValue, name: box.dataset.name };
		if ( box.dataset.name ) {
			was.value = field.defaultValue;
			field.value = box.dataset.name;
		}

		const close = () => {
			list.hidden = true;
			active = -1;
			field.setAttribute( 'aria-expanded', 'false' );
			field.removeAttribute( 'aria-activedescendant' );
		};
		const choose = ( page ) => {
			box.page = page;
			field.value = page.name;
			chosen.value = page.mark;
			was.value = '';
			close();
			tell();
		};
		const show = ( pages, empty ) => {
			list.replaceChildren( ...pages.map( ( page, place ) => {
				const option = make( 'li', { id: `${ id }-${ place }` }, make( 'strong', { textContent: page.name } ), ' ', make( 'span', { textContent: [ page.kind, page.path ].filter( Boolean ).join( ' · ' ) } ) );
				option.setAttribute( 'role', 'option' );
				option.setAttribute( 'aria-selected', 'false' );
				option.addEventListener( 'mousedown', ( event ) => event.preventDefault() ); // The focus stays in the field.
				option.addEventListener( 'click', () => choose( page ) );
				option.page = page;
				return option;
			} ) );
			said.textContent = pages.length ? words.found.replace( '%s', pages.length ) : empty;
			if ( ! pages.length && empty ) {
				const note = make( 'li', { className: 'is-note', textContent: empty } );
				note.setAttribute( 'role', 'option' );
				note.setAttribute( 'aria-disabled', 'true' );
				list.append( note );
			}
			active = -1;
			field.removeAttribute( 'aria-activedescendant' );
			list.hidden = ! list.children.length;
			field.setAttribute( 'aria-expanded', String( ! list.hidden ) );
		};
		const search = async () => {
			wait?.abort();
			wait = new AbortController();
			const text = field.value.trim();
			if ( isAddress( text ) || ( ! text && ! old() ) ) {
				return close();
			}
			try {
				const { pages } = await ask( { words: text, address: old() }, wait.signal );
				if ( document.activeElement === field ) {
					show( pages, text ? words.none : '' );
				}
			} catch ( error ) {
				if ( error.name !== 'AbortError' ) {
					show( [], words.failed );
				}
			}
		};
		field.addEventListener( 'input', () => {
			chosen.value = '';
			was.value = '';
			field.removeAttribute( 'aria-invalid' );
			box.page = { path: isAddress( field.value.trim() ) ? withBase( field.value.trim() ) : '', name: '' };
			clearTimeout( timer );
			timer = setTimeout( search, 200 );
			tell();
		} );
		field.addEventListener( 'focus', () => {
			if ( ! field.value ) {
				search();
			} else {
				field.select();
			}
		} );
		field.addEventListener( 'blur', () => {
			clearTimeout( timer );
			wait?.abort();
			close();
		} );
		field.addEventListener( 'keydown', ( event ) => {
			const options = [ ...list.querySelectorAll( '[role="option"]:not(.is-note)' ) ];
			if ( [ 'ArrowDown', 'ArrowUp' ].includes( event.key ) ) {
				event.preventDefault();
				if ( list.hidden || ! options.length ) {
					return search();
				}
				active = ( active + ( event.key === 'ArrowDown' ? 1 : -1 ) + options.length + ( active < 0 && event.key === 'ArrowUp' ? 1 : 0 ) ) % options.length;
				options.forEach( ( option, place ) => option.setAttribute( 'aria-selected', String( place === active ) ) );
				options[ active ].scrollIntoView( { block: 'nearest' } );
				field.setAttribute( 'aria-activedescendant', options[ active ].id );
			} else if ( event.key === 'Enter' && ! list.hidden && active >= 0 ) {
				event.preventDefault();
				choose( options[ active ].page );
			} else if ( event.key === 'Escape' && ! list.hidden ) {
				event.preventDefault();
				close();
			}
		} );
	} );

	document.querySelector( '[data-openplug-forward-picker] [aria-invalid]' )?.focus();

	/* What the redirect will do, said while it is written */
	const says = document.querySelector( '[data-openplug-forward-says]' );
	if ( says ) {
		const source = document.getElementById( 'openplug-source' );
		const box = document.querySelector( '[data-openplug-forward-target] [data-openplug-forward-picker]' );
		const type = document.getElementById( 'openplug-code' );
		const kind = document.getElementById( 'openplug-kind' );
		const days = [ 'openplug-starts', 'openplug-ends' ].map( ( id ) => document.getElementById( id ) );
		const row = document.querySelector( '[data-openplug-forward-target]' );
		const editing = says.closest( 'form' ).elements.id.value > 0;
		let timer;
		let wait;
		const write = ( ...lines ) => says.replaceChildren( ...lines.map( ( [ text, state ] ) => {
			const line = make( 'p', {}, text );
			if ( state ) {
				line.className = `openplug-mood openplug-${ state }`;
			}
			return line;
		} ) );
		const refresh = async ( event ) => {
			const gone = Number( type.value ) >= 400;
			row.hidden = gone;
			wait?.abort();
			wait = new AbortController();
			const { signal } = wait;
			// Another domain may be written: only what follows counts, as when it is saved. What is saved already stays as it is.
			const from = editing && source.value === source.defaultValue ? source.value : oldAddress( source.value.trim() );
			const { path, name } = box.page;
			if ( ! from || kind.value !== 'exact' || ( ! gone && ! path ) ) {
				return write();
			}
			if ( ! isInside( from ) ) {
				return write( [ fill( words.outside, code( from ) ), 'bad' ] );
			}
			const sentence = ( target ) => gone ? fill( words.gone, code( from ) ) : fill( words.arrives, code( from ), target );
			write( [ sentence( name ? make( 'strong', { textContent: name } ) : code( path ) ) ] );
			const [ there, here ] = await Promise.all( [ gone ? null : visit( path, signal ), visit( from, signal ) ] );
			if ( signal.aborted ) {
				return;
			}
			const lines = [];
			if ( there && [ 404, 410 ].includes( there.status ) ) {
				lines.push( [ fill( words.missing, code( path ) ), 'bad' ] );
			} else {
				let title = name;
				if ( ! gone && ! title && there ) {
					title = ( await ask( { words: path }, signal ).catch( () => ( {} ) ) ).name;
				}
				if ( signal.aborted ) {
					return;
				}
				lines.push( [ sentence( title ? make( 'strong', { textContent: title } ) : code( path ) ) ] );
			}
			if ( here && here.status === 200 && same( here.url, from ) && ! editing && document.querySelector( '[name="from"]' ).value === '' ) {
				const some = days.some( ( day ) => day.value );
				lines.push( [ fill( some ? words.hidesdays : words.hides, code( from ) ), some ? '' : 'warning' ] );
			}
			write( ...lines );
		};
		const later = ( event ) => {
			clearTimeout( timer );
			timer = setTimeout( () => refresh( event ), 400 );
		};
		[ source, type, kind, ...days ].forEach( ( field ) => field.addEventListener( 'input', later ) );
		box.addEventListener( 'openplug-forward-page', later );
		row.hidden = Number( type.value ) >= 400;
		document.querySelectorAll( '[data-openplug-forward-open]' ).forEach( ( table ) => table.closest( 'details' )?.setAttribute( 'open', '' ) );
		if ( source.value && box.page.path ) {
			refresh();
		} else if ( ! source.value ) {
			source.focus();
		} else {
			box.querySelector( 'input' ).focus();
		}
	}

	/* The redirects just made, tried one after the other */
	const attempt = async ( place ) => {
		const link = place.querySelector( 'a' );
		const { openplugForwardTry: from, to, code: wanted } = place.dataset;
		const outcome = make( 'span', { textContent: words.trying, className: 'openplug-forward-outcome' } );
		outcome.setAttribute( 'role', 'status' );
		if ( new URL( to || from, home ).origin !== location.origin ) {
			return; // Another site: the link is there to look.
		}
		place.replaceChildren( outcome );
		const got = await visit( from );
		const say = ( text, state, ...more ) => {
			outcome.replaceChildren( text, ...more );
			outcome.classList.add( `is-${ state }` );
		};
		if ( ! got ) {
			place.replaceChildren( link );
		} else if ( Number( wanted ) >= 400 ? got.status === Number( wanted ) : got.moved && got.status < 400 && same( got.url, to ) ) {
			say( words.works, 'good' );
		} else if ( Number( wanted ) < 400 && got.moved && [ 404, 410 ].includes( got.status ) ) {
			say( words.lost, 'bad' );
		} else if ( Number( wanted ) < 400 && got.moved && got.status < 400 ) {
			say( fill( words.elsewhere, code( new URL( got.url ).pathname ) ), 'good' );
		} else {
			say( words.notyet, 'bad', ' ', make( 'button', { type: 'button', className: 'button-link', textContent: words.again, onclick: () => attempt( place ) } ), '.' );
			place.append( outcome );
		}
	};
	( async () => {
		for ( const place of [ ...document.querySelectorAll( '[data-openplug-forward-try]' ) ].slice( 0, 50 ) ) {
			await attempt( place );
		}
	} )();
} )();
