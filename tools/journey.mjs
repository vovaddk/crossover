#!/usr/bin/env node
/**
 * Walks the whole way on a site with the test pages, with the real commands and the real admin screen:
 * convert, interrupt, go on, run twice, put live, look at the pages as a visitor, roll back, compare with the start.
 *
 *   node tools/journey.mjs <site> [--only=commands|screen]
 *
 * Pictures of the screen are written to .results/<site>/. Ends with an error when anything is not as expected.
 */
import { spawn } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { ROOT, SITES, json, phpEnv, pluginMessages, wpCli, wpFor } from './lib/php.mjs';
import { open, signIn } from './lib/browser.mjs';
import { serve } from './site.mjs';

const [ site, option ] = process.argv.slice( 2 );
const only = option?.replace( '--only=', '' );
if ( ! /^[a-z0-9-]+$/.test( site || '' ) || ( option && ! [ 'commands', 'screen' ].includes( only ) ) ) {
	console.error( 'Usage: node tools/journey.mjs <site> [--only=commands|screen]' );
	process.exit( 1 );
}

const wp = await wpFor( site );
const target = join( ROOT, '.results', site );
mkdirSync( target, { recursive: true } );
let failed = 0;

function expect( text, ok, detail = '' ) {
	failed += ok ? 0 : 1;
	console.log( `${ ok ? 'ok  ' : 'FAIL' } ${ text }${ ok || ! detail ? '' : ': ' + String( detail ).slice( 0, 600 ) }` );
}

const crossover = ( ...args ) => wp( [ 'crossover', ...args, '--user=admin' ] );
const status = () => json( crossover( 'status', '--format=json' ) );
const fingerprint = () => json( wp( [ 'eval-file', join( ROOT, 'tests', 'pages', 'fingerprint.php' ) ] ) );

/** Starts a command and kills it as soon as the first page is done, like a power cut. */
async function interrupted( args ) {
	const child = spawn( process.env.PHP_BINARY || 'php', [ await wpCli(), `--path=${ join( SITES, site ) }`, 'crossover', ...args, '--user=admin' ], { env: phpEnv(), windowsHide: true } );
	let output = '';
	await new Promise( ( done ) => {
		child.stdout.on( 'data', ( data ) => {
			output += data;
			if ( /: \d+ exact/.test( output ) ) {
				child.kill( 'SIGKILL' );
			}
		} );
		child.on( 'close', done );
	} );
	return output;
}

/** What is different between two fingerprints. */
function differences( before, after ) {
	const list = [];
	const walk = ( a, b, path ) => {
		if ( a && b && typeof a === 'object' && typeof b === 'object' ) {
			new Set( [ ...Object.keys( a ), ...Object.keys( b ) ] ).forEach( ( key ) => walk( a[ key ], b[ key ], [ ...path, key ] ) );
		} else if ( a !== b ) {
			list.push( path.join( '.' ) );
		}
	};
	walk( before, after, [] );
	return list;
}

async function commands( server ) {
	const start = fingerprint();
	const pages = Object.values( start.pages );
	expect( 'there are test pages', pages.length > 0 );
	expect( 'nothing of ours is left from before', start.ours === 0, `${ start.ours } presets` );

	const output = await interrupted( [ 'convert', '--all' ] );
	const partly = status().filter( ( row ) => row.state === 'draft' ).length;
	expect( `a killed command leaves finished drafts (${ partly } of ${ pages.length })`, partly > 0 && partly < pages.length, output );
	// Nobody could release the locks of the killed process. They end after five minutes; the clock is moved instead.
	wp( [ 'eval', 'global $wpdb; $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_value = %s WHERE option_name LIKE %s", time() - 301, "crossover%.lock" ) );' ] );
	const resumed = crossover( 'convert', '--resume' );
	const drafts = status();
	expect( 'going on finishes the list', drafts.every( ( row ) => row.state === 'draft' ), resumed );
	expect( 'the Elementor pages are untouched', ! differences( start.pages, fingerprint().pages ).filter( ( path ) => ! path.includes( '._crossover' ) ).length );

	const count = fingerprint().posts;
	crossover( 'convert', '--all' );
	expect( 'running twice makes no second draft', fingerprint().posts === count && JSON.stringify( status().map( ( row ) => row.draft ) ) === JSON.stringify( drafts.map( ( row ) => row.draft ) ) );
	expect( 'the report can be read', /Widgets: \d+ exact, \d+ approximate, \d+ not converted/.test( crossover( 'report', String( pages[ 0 ].id ) ) ) );

	const refused = wp( [ 'crossover', 'convert', '--all' ], { allowFailure: true } );
	expect( 'without a user the command refuses', refused.status !== 0 );

	crossover( 'apply', '--all' );
	const live = fingerprint();
	for ( const [ name, page ] of Object.entries( live.pages ) ) {
		const response = await fetch( page.url );
		const html = await response.text();
		const left = html.match( /elementor-(?:element|widget|section)[\w-]*|plugins\/elementor\/[\w./-]+/ );
		expect( `${ name } is live as blocks, same address`, response.status === 200 && ! left && /wp-block-/.test( html ) && page.url === start.pages[ name ].url && page.id === start.pages[ name ].id, left ? left[ 0 ] : response.status );
	}

	crossover( 'rollback', '--all' );
	const left = differences( start, fingerprint() );
	expect( 'the rollback brings everything back', ! left.length, left.join( ', ' ) );

	// A site without a trash: work of a person may not vanish there either.
	const [ page ] = pages;
	crossover( 'convert', String( page.id ) );
	const draft = status().find( ( row ) => Number( row.ID ) === page.id ).draft;
	wp( [ 'post', 'update', String( draft ), '--post_title=Edited by hand', '--user=admin' ] );
	crossover( 'rollback', String( page.id ), "--exec=define( 'EMPTY_TRASH_DAYS', 0 );" );
	const kept = wp( [ 'post', 'get', String( draft ), '--fields=post_status,post_title', '--format=csv' ], { allowFailure: true } );
	expect( 'an edited draft stays on a site without a trash', /draft/.test( kept.stdout ) && /Edited by hand \(kept/.test( kept.stdout ), kept.stdout + kept.stderr );
	wp( [ 'post', 'delete', String( draft ), '--force' ] );

	// Older versions of Elementor stop with an error on the damaged page, with and without this plugin.
	const html = await ( await fetch( start.pages.studio.url ) ).text();
	expect( 'visitors see the Elementor page again', /elementor-element/.test( html ) );
}

async function screen( server ) {
	const start = fingerprint();
	const browser = await open();
	try {
		const context = await signIn( browser, server.url );
		await context.route( ( url ) => ! [ '127.0.0.1', 'localhost' ].includes( url.hostname ) && url.protocol.startsWith( 'http' ), ( route ) => route.abort() );
		const page = await context.newPage();
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( String( error ) ) );
		page.on( 'dialog', ( dialog ) => {
			errors.push( `dialog: ${ dialog.message() }` );
			dialog.dismiss();
		} );
		const picture = ( name ) => page.screenshot( { path: join( target, `screen-${ name }.png` ), fullPage: true, animations: 'disabled' } );

		await page.goto( `${ server.url }/wp-admin/tools.php?page=crossover` );
		await page.locator( '.crossover-table tbody tr' ).first().waitFor();
		await page.addStyleTag( { content: '.e-notice, .wp-pointer { display: none !important; }' } );
		const rows = await page.locator( '.crossover-table tbody tr' ).count();
		expect( `the screen lists the pages (${ rows })`, rows === Object.keys( start.pages ).length );

		await page.getByRole( 'button', { name: 'Convert', exact: true } ).click();
		await page.waitForFunction( () => ! [ ...document.querySelectorAll( '.crossover-state' ) ].some( ( node ) => node.classList.contains( 'is-none' ) ), undefined, { timeout: 180000 } );
		expect( 'converting without marks takes every page', true );
		await page.getByRole( 'button', { name: 'Close', exact: true } ).click();
		await page.locator( '.crossover-queue' ).waitFor( { state: 'detached' } );
		await picture( 'list' );

		await page.getByRole( 'button', { name: 'Lanternfish Studio', exact: true } ).click();
		await page.locator( '.crossover-weight' ).waitFor( { timeout: 60000 } );
		const weights = await page.locator( '.crossover-weight tbody tr' ).allInnerTexts();
		expect( 'both pages are weighed', weights.length >= 8 && weights.every( ( row ) => /\d/.test( row ) ), weights.join( ' | ' ) );
		console.log( weights.map( ( row ) => '     ' + row.replace( /\s+/g, ' ' ) ).join( '\n' ) );
		await picture( 'page' );
		await page.setViewportSize( { width: 390, height: 844 } );
		const wide = await page.evaluate( () => document.documentElement.scrollWidth - innerWidth );
		expect( 'the screen fits on a phone', wide <= 0, `${ wide }px too wide` );
		await picture( 'phone' );
		await page.setViewportSize( { width: 1280, height: 900 } );

		await page.getByRole( 'button', { name: 'Put live', exact: true } ).click();
		await page.getByRole( 'button', { name: 'Bring Elementor back' } ).waitFor();
		expect( 'one page goes live', /wp-block-/.test( await ( await fetch( start.pages.studio.url ) ).text() ) );
		await page.getByRole( 'button', { name: 'Bring Elementor back' } ).click();
		await page.getByRole( 'button', { name: 'Convert', exact: true } ).waitFor();
		expect( 'one click brings Elementor back', /elementor-element/.test( await ( await fetch( start.pages.studio.url ) ).text() ) );

		await page.getByRole( 'button', { name: '← All pages' } ).click();
		await page.locator( '.crossover-table tbody tr' ).first().waitFor();
		for ( const box of await page.locator( '.crossover-table tbody input[type=checkbox]' ).all() ) {
			await box.check();
		}
		await page.getByRole( 'button', { name: 'Roll back', exact: true } ).click();
		await page.waitForFunction( () => ! document.querySelector( '.crossover-state.is-draft, .crossover-state.is-applied' ), undefined, { timeout: 120000 } );
		const end = fingerprint();
		// Before this part a kept draft was deleted, and its presets may have stayed until now.
		const left = differences( { ...start, styles: 0, ours: 0 }, { ...end, styles: 0 } );
		expect( 'the rollback brings everything back', ! left.length, left.join( ', ' ) );
		expect( 'no script errors', ! errors.length, errors.join( ' | ' ) );
	} finally {
		await browser.close();
	}
}

crossover( 'rollback', '--all' );
const server = await serve( site );
try {
	if ( only !== 'screen' ) {
		await commands( server );
	}
	if ( only !== 'commands' ) {
		await screen( server );
	}
} finally {
	server.stop();
}
const messages = pluginMessages( site );
expect( 'PHP has nothing to say about the plugin', ! messages.length, messages.join( ' | ' ) );
console.log( failed ? `${ failed } failed` : 'All as expected.' );
process.exitCode = failed ? 1 : 0;
