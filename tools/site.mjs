#!/usr/bin/env node
/**
 * Creates and removes throw-away WordPress sites for development and tests.
 *
 *   node tools/site.mjs create <name> [--wp=7.2] [--elementor=4.4.4] [--theme=twentytwentyfive] [--port=8901] [--db=sqlite|mysql]
 *   node tools/site.mjs wp <name> <wp-cli arguments>
 *   node tools/site.mjs test <name> <phpunit arguments>
 *   node tools/site.mjs serve <name>
 *   node tools/site.mjs remove <name>
 *
 * MySQL is configured with WP_DB_HOST, WP_DB_USER, WP_DB_PASSWORD; the database is called crossover_<name>.
 */
import { copyFileSync, existsSync, mkdirSync, readFileSync, rmSync, symlinkSync, writeFileSync, lstatSync, unlinkSync } from 'node:fs';
import { createServer } from 'node:net';
import { join } from 'node:path';
import { CACHE, ROOT, SITES, download, php, phpServer, wpFor } from './lib/php.mjs';

const SQLITE_VERSION = '3.2.1';
const DEFAULTS = { wp: '7.2', elementor: '4.4.4', theme: 'twentytwentyfive', port: '8901', db: 'sqlite' };

const [ , , command, name, ...rest ] = process.argv;

function options( args ) {
	return Object.fromEntries(
		args.map( ( arg ) => {
			const match = /^--([a-z]+)=(.*)$/.exec( arg );
			if ( ! match || ! ( match[ 1 ] in DEFAULTS ) ) {
				throw new Error( `Unknown option: ${ arg }` );
			}
			return [ match[ 1 ], match[ 2 ] ];
		} )
	);
}

function unzip( file, target ) {
	mkdirSync( target, { recursive: true } );
	const code = '$z = new ZipArchive; if ( true !== $z->open( $argv[1] ) || ! $z->extractTo( $argv[2] ) ) { exit( 1 ); }';
	const result = php( [ '-r', code, '--', file, target ] );
	if ( result.status !== 0 ) {
		throw new Error( `Could not extract ${ file }: ${ result.stderr }` );
	}
}

/** Takes the link away before the folder, so that removing a site can never reach the plugin source. */
function unlinkPlugin( path ) {
	const link = join( path, 'wp-content', 'plugins', 'crossover' );
	try {
		if ( lstatSync( link ).isSymbolicLink() ) {
			unlinkSync( link );
		}
	} catch ( error ) {
		if ( error.code !== 'ENOENT' ) {
			throw error;
		}
	}
}

export function remove( site ) {
	const path = join( SITES, site );
	if ( existsSync( path ) ) {
		unlinkPlugin( path );
		rmSync( path, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 } );
	}
}

async function create( site, args ) {
	const config = { ...DEFAULTS, ...options( args ) };
	const path = join( SITES, site );
	remove( site );

	const zip = await download( `https://wordpress.org/wordpress-${ config.wp }.zip`, `wordpress-${ config.wp }.zip` );
	unzip( zip, path + '.tmp' );
	const { renameSync } = await import( 'node:fs' );
	renameSync( join( path + '.tmp', 'wordpress' ), path );
	rmSync( path + '.tmp', { recursive: true, force: true } );

	const plugins = join( path, 'wp-content', 'plugins' );
	for ( const bundled of [ 'akismet', 'hello.php' ] ) {
		rmSync( join( plugins, bundled ), { recursive: true, force: true } );
	}
	if ( config.db === 'sqlite' ) {
		const file = `sqlite-database-integration.${ SQLITE_VERSION }.zip`;
		unzip( await download( `https://downloads.wordpress.org/plugin/${ file }`, file ), plugins );
		copyFileSync( join( plugins, 'sqlite-database-integration', 'db.copy' ), join( path, 'wp-content', 'db.php' ) );
	}
	if ( config.elementor !== 'none' ) {
		const file = `elementor.${ config.elementor }.zip`;
		unzip( await download( `https://downloads.wordpress.org/plugin/${ file }`, file ), plugins );
	}
	symlinkSync( join( ROOT, 'plugin' ), join( plugins, 'crossover' ), process.platform === 'win32' ? 'junction' : 'dir' );

	const mysql = config.db === 'mysql';
	const wp = await wpFor( site );
	wp( [
		'config', 'create', '--skip-check', '--force',
		`--dbname=${ mysql ? 'crossover_' + site.replace( /\W/g, '_' ) : 'wordpress' }`,
		`--dbuser=${ mysql ? process.env.WP_DB_USER || 'root' : 'unused' }`,
		`--dbpass=${ mysql ? process.env.WP_DB_PASSWORD || '' : 'unused' }`,
		`--dbhost=${ mysql ? process.env.WP_DB_HOST || '127.0.0.1' : 'unused' }`,
	] );
	for ( const [ constant, value ] of [
		[ 'WP_DEBUG', 'true' ],
		[ 'WP_DEBUG_LOG', 'true' ],
		[ 'WP_DEBUG_DISPLAY', 'false' ],
		[ 'DISABLE_WP_CRON', 'true' ],
		[ 'AUTOMATIC_UPDATER_DISABLED', 'true' ],
		// Nothing in the tests may depend on the network.
		[ 'WP_HTTP_BLOCK_EXTERNAL', 'true' ],
		[ 'WP_ACCESSIBLE_HOSTS', "'localhost,127.0.0.1'" ],
	] ) {
		wp( [ 'config', 'set', constant, value, '--raw', '--quiet' ] );
	}
	if ( mysql ) {
		wp( [ 'db', 'create' ], { allowFailure: true } );
	}
	const url = `http://127.0.0.1:${ config.port }`;
	wp( [
		'core', 'install', `--url=${ url }`, '--title=Lanternfish Studio', '--admin_user=admin',
		'--admin_password=password', '--admin_email=admin@example.com', '--skip-email',
	] );
	wp( [ 'rewrite', 'structure', '/%postname%/' ], { allowFailure: true } );
	// Pictures of people come from another host.
	wp( [ 'option', 'update', 'show_avatars', '0' ] );
	wp( [ 'theme', 'activate', config.theme ] );
	if ( config.elementor !== 'none' ) {
		wp( [ 'plugin', 'activate', 'elementor' ] );
		wp( [ 'option', 'update', 'elementor_onboarded', '1' ] );
		wp( [ 'option', 'update', 'elementor_tracker_notice', '1' ] );
	}
	wp( [ 'plugin', 'activate', 'crossover' ] );
	writeFileSync( join( path, 'site.json' ), JSON.stringify( { ...config, url }, null, '\t' ) );
	console.log( `${ site }: WordPress ${ config.wp }, Elementor ${ config.elementor }, ${ config.theme }, ${ config.db }, ${ url }` );
}

function free( port ) {
	return new Promise( ( done ) => {
		const probe = createServer();
		probe.once( 'error', () => done( false ) );
		probe.once( 'listening', () => probe.close( () => done( true ) ) );
		probe.listen( port, '127.0.0.1' );
	} );
}

/** Starts the PHP web server of a site and resolves when it answers. */
export async function serve( site ) {
	const path = join( SITES, site );
	const config = JSON.parse( readFileSync( join( path, 'site.json' ), 'utf8' ) );
	if ( ! ( await free( config.port ) ) ) {
		throw new Error( `Port ${ config.port } is in use. Create the site again with another --port.` );
	}
	const child = phpServer( [ '-S', `127.0.0.1:${ config.port }`, '-t', path, join( ROOT, 'tools', 'php', 'router.php' ) ], {
		env: process.platform === 'win32' ? {} : { PHP_CLI_SERVER_WORKERS: '4' },
	} );
	for ( let attempt = 0; attempt < 60; attempt++ ) {
		try {
			await fetch( `${ config.url }/wp-login.php` );
			return { ...config, path, stop: () => child.kill() };
		} catch {
			await new Promise( ( done ) => setTimeout( done, 500 ) );
		}
	}
	child.kill();
	throw new Error( `The site ${ site } did not start` );
}

async function main() {
	mkdirSync( CACHE, { recursive: true } );
	mkdirSync( SITES, { recursive: true } );
	if ( ! command || ! /^[a-z0-9-]+$/.test( name || '' ) ) {
		throw new Error( 'Usage: node tools/site.mjs create|wp|test|serve|remove <name> [options]' );
	}
	switch ( command ) {
		case 'create':
			return create( name, rest );
		case 'remove':
			return remove( name );
		case 'wp': {
			const result = ( await wpFor( name ) )( rest, { allowFailure: true } );
			process.stdout.write( result.stdout );
			process.stderr.write( result.stderr );
			process.exitCode = result.status;
			return;
		}
		case 'test': {
			const result = php( [ join( ROOT, 'vendor', 'phpunit', 'phpunit', 'phpunit' ), ...rest ], { cwd: ROOT, stdio: 'inherit', env: { CROSSOVER_SITE: name } } );
			process.exitCode = result.status ?? 1;
			return;
		}
		case 'serve': {
			const running = await serve( name );
			console.log( `${ running.url }  admin / password  (Ctrl+C stops it)` );
			process.on( 'SIGINT', () => {
				running.stop();
				process.exit();
			} );
			return;
		}
		default:
			throw new Error( `Unknown command: ${ command }` );
	}
}

if ( process.argv[ 1 ] && import.meta.filename === process.argv[ 1 ] ) {
	main().catch( ( error ) => {
		console.error( error.message );
		process.exitCode = 1;
	} );
}
