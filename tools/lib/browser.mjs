/**
 * Headless browser that is signed in to a development site.
 */
import { chromium } from 'playwright';

export async function open() {
	return chromium.launch( { headless: true } );
}

/** Signs in as the administrator that `site.mjs create` makes. */
export async function signIn( browser, url, user = 'admin', password = 'password' ) {
	const context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	const page = await context.newPage();
	await page.goto( `${ url }/wp-login.php`, { waitUntil: 'domcontentloaded' } );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', password );
	await Promise.all( [ page.waitForURL( /wp-admin/, { waitUntil: 'commit' } ), page.click( '#wp-submit' ) ] );
	await page.close();
	return context;
}

/**
 * Opens a post in the block editor and asks the editor itself about every block.
 *
 * `broken` lists blocks for which the editor would show "This block contains unexpected or invalid content".
 * `changed` tells whether saving the post without touching it would alter the content.
 */
export async function askEditor( context, url, id ) {
	const page = await context.newPage();
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( String( error ) ) );
	try {
		await page.goto( `${ url }/wp-admin/post.php?post=${ id }&action=edit`, { waitUntil: 'domcontentloaded' } );
		await page.waitForFunction(
			() => window.wp?.data?.select( 'core/editor' )?.getCurrentPostId?.() && window.wp.data.select( 'core/block-editor' ).getBlockCount() > 0,
			undefined,
			{ timeout: 60000 }
		);
		return await page.evaluate( ( seen ) => {
			const { parse, serialize } = window.wp.blocks;
			const content = window.wp.data.select( 'core/editor' ).getCurrentPost().content;
			const raw = typeof content === 'string' ? content : content.raw;
			const broken = [];
			const names = {};
			const walk = ( blocks ) => {
				for ( const block of blocks ) {
					names[ block.name ] = ( names[ block.name ] || 0 ) + 1;
					if ( ! block.isValid || block.name === 'core/missing' ) {
						broken.push( {
							name: block.name,
							html: block.originalContent,
							why: ( block.validationIssues || [] ).map( ( issue ) => issue.args.map( ( arg ) => ( typeof arg === 'string' ? arg : JSON.stringify( arg ) ) ).join( ' | ' ) ),
						} );
					}
					walk( block.innerBlocks );
				}
			};
			walk( parse( raw ) );
			const inEditor = [];
			const check = ( blocks ) => blocks.forEach( ( block ) => {
				if ( ! block.isValid ) {
					inEditor.push( block.name );
				}
				check( block.innerBlocks );
			} );
			check( window.wp.data.select( 'core/block-editor' ).getBlocks() );
			// The order of keys in a block comment means nothing, so it is put in one order on both sides.
			const sorted = ( value ) => ( value && typeof value === 'object' && ! Array.isArray( value ) ? Object.fromEntries( Object.keys( value ).sort().map( ( key ) => [ key, sorted( value[ key ] ) ] ) ) : value );
			// Neither does the order of attributes, classes and different CSS properties. It changes between versions of WordPress.
			const tidy = ( html ) => html.replace( /<([a-z][\w-]*)((?:\s+[\w:-]+(?:="[^"]*")?)+)(\s*\/?>)/g, ( all, tag, attributes, end ) => {
				const parts = [ ...attributes.matchAll( /([\w:-]+)(?:="([^"]*)")?/g ) ].map( ( [ , name, value = '' ] ) => {
					const split = { class: ' ', style: ';' }[ name ];
					return `${ name }="${ split ? value.split( split ).filter( Boolean ).sort().join( split ) : value }"`;
				} );
				return `<${ tag } ${ parts.sort().join( ' ' ) }${ end }`;
			} );
			const plain = ( html ) => tidy( html.trim() ).replace( /(<!-- wp:[\w/-]+ )(\{.*?\})( \/?-->)/gs, ( all, start, json, end ) => start + JSON.stringify( sorted( JSON.parse( json ) ) ) + end );
			const saved = serialize( parse( raw ) );
			return { broken, inEditor, names, changed: plain( saved ) !== plain( raw ), plainRaw: plain( raw ), plainSaved: plain( saved ), saved, raw, errors: seen };
		}, errors );
	} finally {
		await page.close();
	}
}
