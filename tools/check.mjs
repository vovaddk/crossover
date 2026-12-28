#!/usr/bin/env node
/**
 * Checks converted pages in a real browser: opens every draft in the block editor, and compares the Elementor page
 * with the blocks at three widths.
 *
 *   node tools/check.mjs <site> [page...] [--only=editor|look]
 *
 * Build and convert the pages first. Pictures and numbers are written to .results/<site>/.
 * Ends with an error when the editor finds a broken block, when saving would change a page, or when a script of the
 * converted page fails.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import pixelmatch from 'pixelmatch';
import { PNG } from 'pngjs';
import { ROOT, json, pluginMessages, wpFor } from './lib/php.mjs';
import { askEditor, open, signIn } from './lib/browser.mjs';
import { serve } from './site.mjs';

const WIDTHS = [ 1280, 768, 390 ];
const [ site, ...rest ] = process.argv.slice( 2 );
const only = rest.find( ( arg ) => arg.startsWith( '--only=' ) )?.slice( 7 );
const wanted = rest.filter( ( arg ) => ! arg.startsWith( '--' ) );

if ( ! /^[a-z0-9-]+$/.test( site || '' ) ) {
	console.error( 'Usage: node tools/check.mjs <site> [page...] [--only=editor|look]' );
	process.exit( 1 );
}

/**
 * Hides the header and the footer of the theme. The Elementor page uses other ones than the blocks, and this
 * comparison is about the content.
 */
const CONTENT_ONLY = '#header, #footer, [role="banner"], [role="contentinfo"], header.wp-block-template-part, footer.wp-block-template-part, .skip-link, body > hr, #page > hr { display: none !important; }';

/** Texts that are not on the converted page for a known reason. Everything else that is missing is a mistake. */
const EXPECTED = {
	widgets: {
		'Rated 4.5 out of 5': 'is the label of the first star now',
		0: 'the counter starts here and counts up; the block shows the last number at once',
		'×': 'closes the alert, and the report says that this is gone',
		Github: 'WordPress writes GitHub',
	},
};

/** Its data is damaged on purpose, and Elementor itself stops with an error. There is no old look to compare. */
const NO_OLD_PAGE = [ 'rough' ];

/** Everything that says how a page looks and what it weighs. Runs in the page. */
function measure() {
	const texts = [];
	const walker = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
	while ( walker.nextNode() ) {
		const text = walker.currentNode.textContent.replace( /[\s\uE000-\uF8FF]+/g, ' ' ).trim(); // Without the signs of icon fonts.
		const parent = walker.currentNode.parentElement;
		// A closed <details> gives its texts a size, but nobody sees them.
		if ( ! text || parent.closest( 'script, style, noscript, template, header, footer' ) || ! parent.checkVisibility() ) {
			continue;
		}
		const range = document.createRange();
		range.selectNodeContents( walker.currentNode );
		const box = range.getBoundingClientRect();
		if ( ! box.width || ! box.height ) {
			continue;
		}
		const style = getComputedStyle( parent );
		texts.push( {
			text,
			x: Math.round( box.x ),
			y: Math.round( box.y + scrollY ),
			width: Math.round( box.width ),
			look: { size: parseFloat( style.fontSize ).toFixed( 1 ), weight: style.fontWeight, color: style.color, line: style.lineHeight, font: style.fontFamily.split( ',' )[ 0 ].replace( /["']/g, '' ), case: style.textTransform },
		} );
	}
	const files = performance.getEntriesByType( 'resource' ).filter( ( file ) => file.decodedBodySize );
	const size = ( test ) => files.filter( ( file ) => test.test( new URL( file.name ).pathname ) ).reduce( ( sum, file ) => sum + file.decodedBodySize, 0 );
	const inline = ( selector ) => [ ...document.querySelectorAll( selector ) ].reduce( ( sum, node ) => sum + new Blob( [ node.textContent ] ).size, 0 );
	const content = document.querySelector( '.elementor[data-elementor-id]' ) || document.querySelector( '.entry-content' ) || document.body;
	return {
		texts,
		weight: {
			html: performance.getEntriesByType( 'navigation' )[ 0 ].decodedBodySize,
			elements: content.getElementsByTagName( '*' ).length,
			css: size( /\.css$/ ) + inline( 'style:not([data-check])' ),
			js: size( /\.js$/ ) + inline( 'script:not([src]):not([type="application/json"]):not([type="importmap"])' ),
			files: files.length,
		},
	};
}

/** Finds each text of the old page on the new one and lists differences of place and look. */
function compareTexts( before, after ) {
	const rest = [ ...after ];
	const result = { all: before.length, found: 0, same: 0, shifts: [], differences: [] };
	const top = [ before[ 0 ]?.y || 0, after[ 0 ]?.y || 0 ];
	for ( const old of before ) {
		const index = rest.findIndex( ( item ) => item.text === old.text );
		if ( index < 0 ) {
			result.differences.push( `lost: ${ old.text.slice( 0, 60 ) }` );
			continue;
		}
		const [ now ] = rest.splice( index, 1 );
		result.found++;
		result.shifts.push( Math.abs( now.x - old.x ) );
		const wrong = Object.keys( old.look ).filter( ( key ) => old.look[ key ] !== now.look[ key ] );
		if ( Math.abs( now.x - old.x ) > 4 ) {
			wrong.push( 'x' );
		}
		if ( ! wrong.length ) {
			result.same++;
			continue;
		}
		result.differences.push( `${ old.text.slice( 0, 30 ) }: ${ wrong.map( ( key ) => ( key === 'x' ? `x ${ old.x } → ${ now.x }` : `${ key } ${ old.look[ key ] } → ${ now.look[ key ] }` ) ).join( ', ' ) } (y ${ old.y - top[ 0 ] } → ${ now.y - top[ 1 ] })` );
	}
	return result;
}

/** Share of different pixels; the shorter picture is filled with white. */
function comparePictures( first, second, file ) {
	const [ a, b ] = [ PNG.sync.read( first ), PNG.sync.read( second ) ];
	const width = Math.max( a.width, b.width );
	const height = Math.max( a.height, b.height );
	const pad = ( image ) => {
		const canvas = new PNG( { width, height } );
		canvas.data.fill( 255 );
		PNG.bitblt( image, canvas, 0, 0, image.width, image.height, 0, 0 );
		return canvas;
	};
	const diff = new PNG( { width, height } );
	const count = pixelmatch( pad( a ).data, pad( b ).data, diff.data, width, height, { threshold: 0.15 } );
	writeFileSync( file, PNG.sync.write( diff ) );
	return { pixels: count / ( width * height ), heights: [ a.height, b.height ] };
}

const list = json( ( await wpFor( site ) )( [ 'eval-file', join( ROOT, 'tests', 'pages', 'list.php' ), '--user=admin' ] ) );
const names = Object.keys( list ).filter( ( name ) => ! wanted.length || wanted.includes( name ) );
const unknown = wanted.filter( ( name ) => ! list[ name ] );
if ( ! names.length || unknown.length ) {
	console.error( names.length || unknown.length ? `There is no such page: ${ unknown.join( ', ' ) }` : 'There are no pages to check.' );
	process.exit( 1 );
}
const target = join( ROOT, '.results', site );
mkdirSync( target, { recursive: true } );

const server = await serve( site );
const browser = await open();
let failed = 0;
const results = {};
try {
	const context = await signIn( browser, server.url );
	// Videos, maps and web fonts of other hosts would make the result depend on the network.
	await context.route( ( url ) => ! [ '127.0.0.1', 'localhost' ].includes( url.hostname ) && url.protocol.startsWith( 'http' ), ( route ) => route.abort() );

	for ( const name of names ) {
		const { before, after, draft } = list[ name ];
		const result = ( results[ name ] = { screens: {} } );

		if ( only !== 'look' ) {
			const answer = await askEditor( context, server.url, draft );
			const ok = ! answer.broken.length && ! answer.inEditor.length && ! answer.changed && ! answer.errors.length;
			result.editor = { ok, blocks: Object.values( answer.names ).reduce( ( sum, count ) => sum + count, 0 ), names: answer.names, broken: answer.broken, changed: answer.changed };
			failed += ok ? 0 : 1;
			console.log( `${ ok ? 'ok  ' : 'FAIL' } ${ name }: ${ result.editor.blocks } blocks, ${ answer.broken.length } broken, ${ answer.changed ? 'saving changes the page' : 'saving changes nothing' }` );
			answer.errors.forEach( ( error ) => console.log( `     editor error: ${ error }` ) );
			answer.broken.forEach( ( block ) => console.log( `     ${ block.name }: ${ block.why.slice( 0, 2 ).join( ' ' ).slice( 0, 700 ) }` ) );
			if ( answer.changed ) {
				writeFileSync( join( target, `${ name }-raw.html` ), answer.raw );
				writeFileSync( join( target, `${ name }-saved.html` ), answer.saved );
				const saved = answer.plainSaved.split( '\n' );
				const at = answer.plainRaw.split( '\n' ).findIndex( ( line, index ) => line !== saved[ index ] );
				console.log( `     ours:   ${ answer.plainRaw.split( '\n' )[ at ]?.slice( 0, 500 ) }\n     editor: ${ saved[ at ]?.slice( 0, 500 ) }` );
			}
		}
		if ( only === 'editor' || NO_OLD_PAGE.includes( name ) ) {
			continue;
		}
		for ( const width of WIDTHS ) {
			const shots = [];
			const seen = [];
			const errors = [];
			for ( const [ side, url ] of [ [ 'before', before ], [ 'after', after ] ] ) {
				const page = await context.newPage();
				page.on( 'pageerror', ( error ) => side === 'after' && errors.push( String( error ) ) );
				await page.setViewportSize( { width, height: 900 } );
				await page.emulateMedia( { reducedMotion: 'reduce' } );
				await page.goto( url, { waitUntil: 'load' } );
				// Pictures below the first screen load only when they come near.
				await page.evaluate( async () => {
					document.querySelectorAll( 'img[loading="lazy"]' ).forEach( ( image ) => ( image.loading = 'eager' ) );
					await Promise.all( [ ...document.images ].filter( ( image ) => image.src.startsWith( location.origin ) ).map( ( image ) => image.decode().catch( () => {} ) ) );
				} );
				await page.addStyleTag( { content: CONTENT_ONLY } ).then( ( style ) => style.evaluate( ( node ) => ( node.dataset.check = '1' ) ) );
				await page.waitForTimeout( 300 );
				seen.push( await page.evaluate( measure ) );
				shots.push( await page.screenshot( { fullPage: true, animations: 'disabled', path: join( target, `${ name }-${ width }-${ side }.png` ) } ) );
				await page.close();
			}
			const texts = compareTexts( seen[ 0 ].texts, seen[ 1 ].texts );
			const picture = comparePictures( shots[ 0 ], shots[ 1 ], join( target, `${ name }-${ width }-diff.png` ) );
			result.screens[ width ] = { ...picture, texts, errors };
			result.weight = result.weight || { before: seen[ 0 ].weight, after: seen[ 1 ].weight };
			const lost = texts.differences.filter( ( line ) => line.startsWith( 'lost: ' ) && ! ( line.slice( 6 ) in ( EXPECTED[ name ] || {} ) ) );
			failed += errors.length || lost.length ? 1 : 0;
			lost.forEach( ( line ) => console.log( `FAIL ${ name } ${ width }px ${ line }` ) );
			console.log( `     ${ name } ${ width }px: height ${ picture.heights.join( ' → ' ) }, ${ ( picture.pixels * 100 ).toFixed( 1 ) }% pixels differ, ${ texts.same }/${ texts.all } texts same place and look${ errors.length ? ', script errors: ' + errors.join( ' | ' ) : '' }` );
		}
		const { before: old, after: now } = result.weight;
		console.log( `     ${ name } weight: ${ Object.keys( old ).map( ( key ) => `${ key } ${ old[ key ] } → ${ now[ key ] }` ).join( ', ' ) }` );
	}
} finally {
	await browser.close();
	server.stop();
	writeFileSync( join( target, 'results.json' ), JSON.stringify( results, null, '\t' ) );
}
const messages = pluginMessages( site );
messages.forEach( ( line ) => console.log( `FAIL ${ line }` ) );
process.exitCode = failed || messages.length ? 1 : 0;
