/**
 * Tools → Crossover.
 *
 * Every text that comes from the site is written with textContent, never as HTML.
 */
( function ( wp, settings ) {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const SCREENS = [ 1280, 768, 390 ];
	const STATUS = {
		exact: __( 'Exact', 'crossover' ),
		approximate: __( 'Approximate', 'crossover' ),
		none: __( 'Not converted', 'crossover' ),
	};
	const STATES = {
		none: __( 'Elementor', 'crossover' ),
		draft: __( 'Draft ready', 'crossover' ),
		applied: __( 'Blocks are live', 'crossover' ),
	};
	const app = document.getElementById( 'crossover-app' );
	const view = { page: 1, search: '', chosen: new Set() };
	let running = false;
	let working = false;

	/**
	 * Creates an element.
	 *
	 * @param {string}                    name     Tag.
	 * @param {Object}                    props    Properties; names with a dash become attributes.
	 * @param {...(Node|string|null|false)} children Children.
	 * @return {HTMLElement} Element.
	 */
	function el( name, props = {}, ...children ) {
		const node = document.createElement( name );
		Object.entries( props ).forEach( ( [ key, value ] ) => {
			if ( value === null || value === undefined ) {
				return;
			}
			if ( key.includes( '-' ) || key === 'role' || key === 'for' ) {
				node.setAttribute( key, value );
			} else {
				node[ key ] = value;
			}
		} );
		node.append( ...children.flat().filter( ( child ) => child !== null && child !== false && child !== undefined ) );
		return node;
	}

	const button = ( label, onclick, kind = '' ) => el( 'button', { type: 'button', className: 'button ' + kind, onclick }, label );
	const request = ( path, method = 'GET', data ) => wp.apiFetch( { path: settings.root + path, method, data } );

	/**
	 * Shows a message above the content and reads it to screen reader users.
	 *
	 * @param {string} text Message.
	 * @param {string} kind success, warning or error.
	 */
	function tell( text, kind = 'success' ) {
		document.querySelectorAll( '.crossover-message' ).forEach( ( node ) => node.remove() );
		app.before( el( 'div', { className: `notice notice-${ kind } crossover-message` }, el( 'p', {}, text ) ) );
		wp.a11y.speak( text, kind === 'error' ? 'assertive' : 'polite' );
	}

	/**
	 * Runs something and shows its error, with the button blocked meanwhile.
	 *
	 * @param {Function} work Work.
	 * @return {Function} Click handler.
	 */
	const guarded = ( work ) => async ( event ) => {
		const target = event.currentTarget;
		target.disabled = true;
		target.setAttribute( 'aria-busy', 'true' );
		try {
			await work();
		} catch ( error ) {
			tell( error.message || __( 'Something went wrong.', 'crossover' ), 'error' );
		} finally {
			target.disabled = false;
			target.removeAttribute( 'aria-busy' );
		}
	};

	/**
	 * Bar with the shares of exact, approximate and lost widgets.
	 *
	 * @param {Object|null} totals Totals of a report.
	 * @return {HTMLElement} Bar.
	 */
	function bar( totals ) {
		if ( ! totals ) {
			return el( 'span', { className: 'crossover-quiet' }, '—' );
		}
		const counts = totals.widget;
		const names = Object.keys( STATUS );
		const text = names.map( ( name ) => `${ STATUS[ name ] }: ${ counts[ name ] }` ).join( ', ' );
		const parts = names.filter( ( name ) => counts[ name ] ).map( ( name ) => {
			const part = el( 'span', { className: 'is-' + name }, String( counts[ name ] ) );
			part.style.flexGrow = counts[ name ];
			return part;
		} );
		return el( 'span', { className: 'crossover-bar', role: 'img', 'aria-label': text, title: text }, parts );
	}

	/* ---------- List ---------- */

	async function showList() {
		window.location.hash = '';
		const query = new URLSearchParams( { page: view.page, search: view.search } );
		const [ data, queue ] = await Promise.all( [ request( '/pages?' + query ), request( '/queue' ) ] );
		view.chosen.clear();

		const search = el( 'input', { type: 'search', id: 'crossover-search', value: view.search } );
		const form = el(
			'form',
			{
				className: 'crossover-search',
				onsubmit: ( event ) => {
					event.preventDefault();
					view.search = search.value;
					view.page = 1;
					load( showList );
				},
			},
			el( 'label', { for: 'crossover-search', className: 'screen-reader-text' }, __( 'Search pages', 'crossover' ) ),
			search,
			el( 'button', { className: 'button' }, __( 'Search pages', 'crossover' ) )
		);

		const run = ( action ) => guarded( () => startQueue( action ) );
		const tools = el(
			'div',
			{ className: 'crossover-tools' },
			button( __( 'Convert', 'crossover' ), run( 'convert' ), 'button-primary' ),
			button( __( 'Put live', 'crossover' ), run( 'apply' ) ),
			button( __( 'Roll back', 'crossover' ), run( 'rollback' ) ),
			el( 'span', { className: 'crossover-quiet' }, __( 'Works on the marked pages. Convert without marks takes all pages.', 'crossover' ) ),
			form
		);

		const rows = data.pages.map( ( page ) => {
			const box = el( 'input', { type: 'checkbox', id: 'crossover-page-' + page.id } );
			box.onchange = () => ( box.checked ? view.chosen.add( page.id ) : view.chosen.delete( page.id ) );
			return el(
				'tr',
				{},
				el( 'th', { scope: 'row', className: 'check-column' }, box, el( 'label', { for: box.id, className: 'screen-reader-text' }, sprintf( /* translators: %s: page title. */ __( 'Mark %s', 'crossover' ), page.title ) ) ),
				el( 'td', { 'data-label': __( 'Page', 'crossover' ) }, el( 'button', { type: 'button', className: 'button-link crossover-title', onclick: () => load( () => showPage( page.id ) ) }, page.title ) ),
				el( 'td', { 'data-label': __( 'State', 'crossover' ) }, el( 'span', { className: 'crossover-state is-' + page.state }, STATES[ page.state ] ), page.edited && page.state === 'draft' ? el( 'span', { className: 'crossover-quiet' }, ' ' + __( 'edited by hand', 'crossover' ) ) : null ),
				el( 'td', { 'data-label': __( 'Widgets', 'crossover' ) }, bar( page.totals ) )
			);
		} );
		const table = el(
			'table',
			{ className: 'wp-list-table widefat striped crossover-table' },
			el(
				'thead',
				{},
				el( 'tr', {}, el( 'td', { className: 'check-column' } ), ...[ __( 'Page', 'crossover' ), __( 'State', 'crossover' ), __( 'Widgets', 'crossover' ) ].map( ( text ) => el( 'th', { scope: 'col' }, text ) ) )
			),
			el( 'tbody', {}, rows.length ? rows : el( 'tr', {}, el( 'td', { colSpan: 4 }, __( 'No Elementor pages found.', 'crossover' ) ) ) )
		);

		const turn = ( step, label ) => {
			const next = button( label, () => {
				view.page += step;
				load( showList );
			} );
			next.disabled = view.page + step < 1 || view.page + step > data.last;
			return next;
		};
		const pager = data.last > 1 && el( 'div', { className: 'crossover-pager' }, turn( -1, __( 'Previous', 'crossover' ) ), el( 'span', {}, sprintf( /* translators: 1: current page, 2: number of pages. */ __( '%1$d of %2$d', 'crossover' ), view.page, data.last ) ), turn( 1, __( 'Next', 'crossover' ) ) );

		app.replaceChildren( ...[ queuePanel( queue ), tools, table, pager, settings.look && lookPanel() ].filter( Boolean ) );
		if ( running ) {
			workQueue();
		}
	}

	/**
	 * Button for the look of the whole site.
	 *
	 * @return {HTMLElement} Panel.
	 */
	function lookPanel() {
		const adopted = settings.adopted;
		return el(
			'div',
			{ className: 'crossover-look' },
			el( 'h2', {}, __( 'Look of the whole site', 'crossover' ) ),
			el( 'p', {}, __( 'Elementor keeps fonts and colours of the text, links and headings in its site settings. They can be copied into the styles of WordPress. This changes every page of the site.', 'crossover' ) ),
			button(
				adopted ? __( 'Take the copied look back', 'crossover' ) : __( 'Copy the look', 'crossover' ),
				guarded( async () => {
					const result = await request( '/site-look', adopted ? 'DELETE' : 'POST' );
					settings.adopted = result.adopted;
					tell( adopted ? __( 'The old styles are back.', 'crossover' ) : sprintf( /* translators: %d: number of values. */ __( 'Copied values: %d.', 'crossover' ), result.values ) );
					load( showList );
				} )
			)
		);
	}

	/* ---------- Queue ---------- */

	async function startQueue( action ) {
		const ids = [ ...view.chosen ];
		if ( ! ids.length && action !== 'convert' ) {
			tell( __( 'Mark the pages first.', 'crossover' ), 'warning' );
			return;
		}
		await request( '/queue', 'POST', { action, ids } );
		running = true;
		await showList();
	}

	async function workQueue() {
		// The list is drawn again while it runs, but only one loop may work on it.
		if ( working ) {
			return;
		}
		working = true;
		try {
			await steps();
		} finally {
			working = false;
		}
	}

	async function steps() {
		let failures = 0;
		let last = -1;
		while ( running ) {
			try {
				const queue = await request( '/queue/step', 'POST' );
				failures = 0;
				if ( queue.next === last ) {
					// Somebody else is working on the site; asking again at once would only load the server.
					await new Promise( ( resolve ) => setTimeout( resolve, 2000 ) );
				}
				last = queue.next;
				document.querySelector( '.crossover-queue' )?.replaceWith( queuePanel( queue ) );
				if ( queue.finished || ! queue.active ) {
					running = false;
					wp.a11y.speak( __( 'All pages are done.', 'crossover' ) );
					await showList();
				}
			} catch ( error ) {
				// The server may have been killed by one heavy page: the next request goes on after it.
				failures++;
				if ( failures > 3 ) {
					running = false;
					tell( error.message || __( 'The server does not answer. The list is saved, go on later.', 'crossover' ), 'error' );
					await showList();
					return;
				}
				await new Promise( ( resolve ) => setTimeout( resolve, 2000 * failures ) );
			}
		}
	}

	/**
	 * Progress of the list of pages.
	 *
	 * @param {Object} queue Queue.
	 * @return {HTMLElement|null} Panel.
	 */
	function queuePanel( queue ) {
		if ( ! queue.active ) {
			return null;
		}
		const failed = queue.failed.length;
		return el(
			'div',
			{ className: 'crossover-queue' },
			el( 'label', { for: 'crossover-progress' }, sprintf( /* translators: 1: finished pages, 2: all pages. */ __( '%1$d of %2$d pages', 'crossover' ), queue.next, queue.total ) ),
			el( 'progress', { id: 'crossover-progress', max: Math.max( 1, queue.total ), value: queue.next } ),
			failed ? el( 'details', {}, el( 'summary', {}, sprintf( /* translators: %d: number of pages. */ _n( '%d page was skipped', '%d pages were skipped', failed, 'crossover' ), failed ) ), el( 'ul', {}, queue.failed.map( ( item ) => el( 'li', {}, `${ item.title }: ${ item.message }` ) ) ) ) : null,
			queue.finished || running
				? null
				: button( __( 'Go on', 'crossover' ), () => {
						running = true;
						workQueue();
				  }, 'button-primary' ),
			button(
				running && ! queue.finished ? __( 'Pause', 'crossover' ) : __( 'Close', 'crossover' ),
				guarded( async () => {
					if ( running && ! queue.finished ) {
						running = false;
					} else {
						await request( '/queue', 'DELETE' );
					}
					await showList();
				} )
			)
		);
	}

	/* ---------- One page ---------- */

	async function showPage( id, given ) {
		window.location.hash = 'page-' + id;
		const page = given || ( await request( '/pages/' + id ) );
		const act = ( action ) => guarded( async () => showPage( id, await request( `/pages/${ id }/${ action }`, 'POST' ) ) );
		// Some errors only ask whether the user is sure; then the same is sent once more with `force`.
		const careful = ( action, code, question ) => guarded( async () => {
			try {
				await showPage( id, await request( `/pages/${ id }/${ action }`, 'POST' ) );
			} catch ( error ) {
				// eslint-disable-next-line no-alert -- A native question is enough here.
				if ( error.code !== code || ! window.confirm( question ) ) {
					throw error;
				}
				await showPage( id, await request( `/pages/${ id }/${ action }`, 'POST', { force: true } ) );
			}
		} );
		const convert = careful( 'convert', 'crossover_edited', __( 'Somebody has edited the draft. Replace it?', 'crossover' ) );
		const apply = careful( 'apply', 'crossover_stale', __( 'The page was changed in Elementor after the conversion, and those changes are not in the draft. Put the draft live anyway?', 'crossover' ) );
		const link = ( href, text ) => el( 'a', { href, className: 'button' }, text );

		app.replaceChildren(
			el( 'p', {}, button( __( '← All pages', 'crossover' ), () => load( showList ), 'button-link' ) ),
			el( 'div', { className: 'crossover-head' }, el( 'h2', { tabIndex: -1 }, page.title ), el( 'span', { className: 'crossover-state is-' + page.state }, STATES[ page.state ] ) ),
			el(
				'div',
				{ className: 'crossover-tools' },
				page.state !== 'applied' && button( page.state === 'draft' ? __( 'Convert again', 'crossover' ) : __( 'Convert', 'crossover' ), convert, page.state === 'none' ? 'button-primary' : '' ),
				page.edit && link( page.edit, __( 'Open in the editor', 'crossover' ) ),
				page.state === 'draft' && button( __( 'Put live', 'crossover' ), apply, 'button-primary' ),
				page.state !== 'none' && button( page.state === 'applied' ? __( 'Bring Elementor back', 'crossover' ) : __( 'Delete the draft', 'crossover' ), act( 'rollback' ) )
			),
			...( page.report ? [ summary( page.report ), page.before && page.after ? compare( page ) : '', reportTable( page.report ) ] : [ el( 'p', {}, __( 'This page has not been converted yet.', 'crossover' ) ) ] )
		);
		app.querySelector( 'h2' ).focus();
	}

	/**
	 * Numbers and everything visitors would miss.
	 *
	 * @param {Object} report Report.
	 * @return {HTMLElement} Section.
	 */
	function summary( report ) {
		const content = report.content;
		const labels = {
			text: __( 'Text', 'crossover' ),
			links: __( 'Links', 'crossover' ),
			headings: __( 'Headings', 'crossover' ),
			images: __( 'Pictures', 'crossover' ),
			alts: __( 'Alternative texts', 'crossover' ),
			fields: __( 'Form fields', 'crossover' ),
			anchors: __( 'Links that jump nowhere', 'crossover' ),
		};
		const missing = content ? Object.entries( content.missing ).filter( ( entry ) => entry[ 1 ].length ) : [];
		let words = __( 'The texts were not compared, because Elementor could not print the page.', 'crossover' );
		if ( content ) {
			words = sprintf( /* translators: 1: words found again, 2: all words. */ __( 'Words found again: %1$d of %2$d', 'crossover' ), content.words[ 1 ], content.words[ 0 ] );
		}
		return el(
			'section',
			{ className: 'crossover-summary' },
			bar( report.totals ),
			el( 'p', { className: 'crossover-words' }, words ),
			content && ! missing.length ? el( 'p', {}, __( 'Every link, heading, picture and form field is there too.', 'crossover' ) ) : null,
			missing.length ? el( 'h3', {}, __( 'Only on the Elementor page', 'crossover' ) ) : null,
			missing.length ? el( 'dl', {}, missing.map( ( [ kind, items ] ) => [ el( 'dt', {}, labels[ kind ] ), ...items.map( ( item ) => el( 'dd', {}, item ) ), content.more[ kind ] ? el( 'dd', {}, sprintf( /* translators: %d: number of items. */ __( 'and %d more', 'crossover' ), content.more[ kind ] ) ) : null ] ).flat() ) : null,
			report.page.length ? el( 'ul', { className: 'crossover-notes' }, report.page.map( ( note ) => el( 'li', {}, note ) ) ) : null
		);
	}

	/**
	 * Table with the result of each element.
	 *
	 * @param {Object} report Report.
	 * @return {HTMLElement} Section.
	 */
	function reportTable( report ) {
		const body = el( 'tbody' );
		const fill = ( status ) => {
			const found = report.elements.filter( ( item ) => ( status === 'all' ? true : status === 'changed' ? item.status !== 'exact' : item.status === status ) );
			body.replaceChildren(
				...( found.length
					? found.map( ( item ) => el( 'tr', {}, el( 'td', { 'data-label': __( 'Element', 'crossover' ) }, el( 'strong', {}, item.type ), item.title && item.title !== item.type ? el( 'div', { className: 'crossover-quiet' }, item.title ) : null ), el( 'td', { 'data-label': __( 'Result', 'crossover' ) }, el( 'span', { className: 'crossover-result is-' + item.status }, STATUS[ item.status ] ) ), el( 'td', { 'data-label': __( 'Why', 'crossover' ) }, item.notes.map( ( note ) => el( 'div', {}, note ) ) ) ) )
					: [ el( 'tr', {}, el( 'td', { colSpan: 3 }, __( 'Nothing here.', 'crossover' ) ) ) ] )
			);
		};
		const choice = el(
			'select',
			{ id: 'crossover-filter', onchange: () => fill( choice.value ) },
			[ [ 'changed', __( 'Not exact', 'crossover' ) ], [ 'approximate', STATUS.approximate ], [ 'none', STATUS.none ], [ 'exact', STATUS.exact ], [ 'all', __( 'Everything', 'crossover' ) ] ].map( ( [ value, text ] ) => el( 'option', { value }, text ) )
		);
		fill( 'changed' );
		return el(
			'section',
			{},
			el( 'h3', {}, __( 'Elements', 'crossover' ) ),
			el( 'p', {}, el( 'label', { for: 'crossover-filter' }, __( 'Show', 'crossover' ) + ' ' ), choice ),
			el( 'table', { className: 'widefat striped crossover-table' }, el( 'thead', {}, el( 'tr', {}, [ __( 'Element', 'crossover' ), __( 'Result', 'crossover' ), __( 'Why', 'crossover' ) ].map( ( text ) => el( 'th', { scope: 'col' }, text ) ) ) ), body )
		);
	}

	/* ---------- Comparison ---------- */

	/**
	 * Both pages next to each other at three widths, with their weight.
	 *
	 * @param {Object} page Page.
	 * @return {HTMLElement} Section.
	 */
	function compare( page ) {
		const numbers = el( 'div', { className: 'crossover-numbers' } );
		const frames = [ [ __( 'Elementor', 'crossover' ), page.before ], [ __( 'Blocks', 'crossover' ), page.after ] ].map( ( [ title, src ] ) => {
			const frame = el( 'iframe', { title, src } );
			return { title, frame, box: el( 'div', { className: 'crossover-frame' }, frame ), heights: {} };
		} );
		let width = SCREENS[ 0 ];
		const resize = () => frames.forEach( ( { frame, box } ) => {
			const scale = Math.min( 1, box.clientWidth / width );
			frame.style.width = width + 'px';
			frame.style.height = box.clientHeight / scale + 'px';
			frame.style.transform = `scale(${ scale })`;
		} );
		const buttons = SCREENS.map( ( size ) => {
			const choice = button( size + ' px', () => {
				width = size;
				buttons.forEach( ( other ) => other.setAttribute( 'aria-pressed', String( other === choice ) ) );
				resize();
			} );
			choice.setAttribute( 'aria-pressed', String( size === width ) );
			return choice;
		} );

		let waiting = frames.length;
		frames.forEach( ( item, index ) => {
			item.frame.addEventListener( 'load', () => {
				let inner;
				try {
					inner = item.frame.contentWindow;
					inner.document.documentElement.scrollTop;
				} catch ( error ) {
					numbers.textContent = __( 'The pages are on another address than the admin, so they cannot be measured here.', 'crossover' );
					return;
				}
				inner.addEventListener( 'scroll', () => {
					const other = frames[ 1 - index ].frame.contentWindow;
					if ( ! item.frame.matches( ':hover' ) || ! other ) {
						return;
					}
					const share = inner.scrollY / Math.max( 1, inner.document.documentElement.scrollHeight - inner.innerHeight );
					other.scrollTo( 0, share * ( other.document.documentElement.scrollHeight - other.innerHeight ) );
				} );
				waiting--;
				if ( waiting === 0 ) {
					// Late scripts add their own files, so the numbers are taken a moment after both pages are ready.
					setTimeout( async () => numbers.replaceChildren( await weigh( frames, () => width, resize ) ), 1500 );
				}
			}, { once: true } );
		} );
		new ResizeObserver( resize ).observe( frames[ 0 ].box );
		numbers.textContent = __( 'Measuring…', 'crossover' );
		return el(
			'section',
			{},
			el( 'h3', {}, __( 'Before and after', 'crossover' ) ),
			el( 'div', { className: 'crossover-tools', role: 'group', 'aria-label': __( 'Screen width', 'crossover' ) }, buttons ),
			el( 'div', { className: 'crossover-frames' }, frames.map( ( { title, box } ) => el( 'figure', {}, el( 'figcaption', {}, title ), box ) ) ),
			numbers
		);
	}

	/**
	 * Table with sizes. Sizes are those of the unpacked files, so they do not depend on the cache of the browser.
	 *
	 * @param {Array}    frames Frames.
	 * @param {Function} width  Current width.
	 * @param {Function} resize Puts the frames back.
	 * @return {Promise<HTMLElement>} Table.
	 */
	async function weigh( frames, width, resize ) {
		const results = await Promise.all( frames.map( async ( { frame } ) => {
			const { document: inner, performance: timing } = frame.contentWindow;
			const files = timing.getEntriesByType( 'resource' );
			const size = ( test ) => files.filter( ( file ) => test.test( new URL( file.name ).pathname ) ).reduce( ( sum, file ) => sum + file.decodedBodySize, 0 );
			const inline = ( selector ) => [ ...inner.querySelectorAll( selector ) ].reduce( ( sum, node ) => sum + new Blob( [ node.textContent ] ).size, 0 );
			// The theme may put another header and footer around the blocks, so the content is also counted alone.
			const content = inner.querySelector( '.elementor[data-elementor-id]' ) || inner.querySelector( '.entry-content' ) || inner.body;
			const result = {
				html: timing.getEntriesByType( 'navigation' )[ 0 ]?.decodedBodySize || 0,
				own: content.getElementsByTagName( '*' ).length,
				elements: inner.body.getElementsByTagName( '*' ).length,
				css: size( /\.css$/ ) + inline( 'style' ),
				js: size( /\.js$/ ) + inline( 'script:not([src]):not([type="application/json"]):not([type="importmap"])' ),
				requests: files.length,
				heights: [],
			};
			for ( const screen of SCREENS ) {
				frame.style.width = screen + 'px';
				await new Promise( ( resolve ) => setTimeout( resolve, 250 ) );
				result.heights.push( Math.round( content.getBoundingClientRect().height ) );
			}
			return result;
		} ) );
		resize();
		const kilobytes = ( value ) => sprintf( /* translators: %s: number of kilobytes. */ __( '%s KB', 'crossover' ), ( value / 1024 ).toFixed( 1 ) );
		const rows = [
			[ __( 'HTML', 'crossover' ), 'html', kilobytes ],
			[ __( 'Elements in the content', 'crossover' ), 'own', String ],
			[ __( 'Elements with header and footer', 'crossover' ), 'elements', String ],
			[ __( 'CSS', 'crossover' ), 'css', kilobytes ],
			[ __( 'JavaScript', 'crossover' ), 'js', kilobytes ],
			[ __( 'Files', 'crossover' ), 'requests', String ],
		].map( ( [ label, key, format ] ) => [ label, ...results.map( ( result ) => format( result[ key ] ) ) ] );
		SCREENS.forEach( ( screen, index ) => rows.push( [ sprintf( /* translators: %d: width in pixels. */ __( 'Height of the content at %d px', 'crossover' ), screen ), ...results.map( ( result ) => result.heights[ index ] + ' px' ) ] ) );
		return el(
			'table',
			{ className: 'widefat striped crossover-weight' },
			el( 'thead', {}, el( 'tr', {}, el( 'td' ), frames.map( ( { title } ) => el( 'th', { scope: 'col' }, title ) ) ) ),
			el( 'tbody', {}, rows.map( ( [ label, ...values ] ) => el( 'tr', {}, el( 'th', { scope: 'row' }, label ), values.map( ( value ) => el( 'td', {}, value ) ) ) ) )
		);
	}

	/**
	 * Shows a view, or its error.
	 *
	 * @param {Function} show View.
	 */
	async function load( show ) {
		app.setAttribute( 'aria-busy', 'true' );
		try {
			await show();
		} catch ( error ) {
			tell( error.message || __( 'Something went wrong.', 'crossover' ), 'error' );
		}
		app.removeAttribute( 'aria-busy' );
	}

	wp.domReady( () => {
		const match = window.location.hash.match( /^#page-(\d+)$/ );
		load( match ? () => showPage( Number( match[ 1 ] ) ) : showList );
	} );
} )( window.wp, window.crossover );
