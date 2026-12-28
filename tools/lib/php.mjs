/**
 * Runs PHP and WP-CLI for the development sites.
 */
import { spawn, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { delimiter, dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = resolve( dirname( fileURLToPath( import.meta.url ) ), '..', '..' );
export const CACHE = join( ROOT, '.cache' );
export const SITES = join( ROOT, '.sites' );

const WP_CLI_VERSION = '3.0.1';

/** Environment for PHP. On Windows the needed extensions are switched on for this process only. */
export function phpEnv( extra = {} ) {
	const env = { ...process.env, ...extra };
	if ( process.platform === 'win32' ) {
		env.PHP_INI_SCAN_DIR = [ process.env.PHP_INI_SCAN_DIR, join( ROOT, 'tools', 'php' ) ]
			.filter( Boolean )
			.join( delimiter );
	}
	return env;
}

export function php( args, options = {} ) {
	const result = spawnSync( process.env.PHP_BINARY || 'php', args, {
		encoding: 'utf8',
		maxBuffer: 256 * 1024 * 1024,
		windowsHide: true,
		...options,
		env: phpEnv( options.env ),
	} );
	if ( result.error ) {
		throw result.error;
	}
	return result;
}

export function phpServer( args, options = {} ) {
	return spawn( process.env.PHP_BINARY || 'php', args, {
		stdio: 'ignore',
		windowsHide: true,
		...options,
		env: phpEnv( options.env ),
	} );
}

/** Downloads a file once and checks it when a digest is known. */
export async function download( url, file, { algorithm, digest } = {} ) {
	const target = join( CACHE, file );
	if ( ! existsSync( target ) ) {
		mkdirSync( dirname( target ), { recursive: true } );
		const response = await fetch( url );
		if ( ! response.ok ) {
			throw new Error( `${ url } answered ${ response.status }` );
		}
		writeFileSync( target, Buffer.from( await response.arrayBuffer() ) );
	}
	if ( digest ) {
		const actual = createHash( algorithm ).update( readFileSync( target ) ).digest( 'hex' );
		if ( actual !== digest ) {
			throw new Error( `${ file } does not match its published ${ algorithm } checksum` );
		}
	}
	return target;
}

async function text( url ) {
	const response = await fetch( url );
	if ( ! response.ok ) {
		throw new Error( `${ url } answered ${ response.status }` );
	}
	return ( await response.text() ).trim();
}

export async function wpCli() {
	const name = `wp-cli-${ WP_CLI_VERSION }.phar`;
	const file = join( CACHE, name );
	if ( existsSync( file ) ) {
		return file;
	}
	const base = `https://github.com/wp-cli/wp-cli/releases/download/v${ WP_CLI_VERSION }/${ name }`;
	const digest = ( await text( `${ base }.sha512` ) ).split( /\s+/ )[ 0 ];
	return download( base, name, { algorithm: 'sha512', digest } );
}

/** The JSON in the output of a command. Old versions of Elementor print notices of new PHP versions around it. */
export function json( output ) {
	for ( const line of output.trim().split( '\n' ).reverse() ) {
		try {
			const data = JSON.parse( line );
			if ( data && typeof data === 'object' ) {
				return data;
			}
		} catch {
			// Not this line.
		}
	}
	throw new Error( `No JSON in: ${ output.slice( 0, 2000 ) }` );
}

/** PHP messages of a site that come from the code of the plugin; there should be none. */
export function pluginMessages( name ) {
	const log = join( SITES, name, 'wp-content', 'debug.log' );
	const lines = existsSync( log ) ? readFileSync( log, 'utf8' ).split( '\n' ) : [];
	return [ ...new Set( lines.map( ( line ) => line.replace( /^\[[^\]]*\] /, '' ) ).filter( ( line ) => /^PHP .* in .*[\\/]plugin[\\/](src[\\/]|crossover\.php|uninstall\.php)/.test( line ) ) ) ];
}

/** Returns a function that runs WP-CLI against one site and gives back its trimmed output. */
export async function wpFor( name ) {
	const phar = await wpCli();
	const path = join( SITES, name );
	return ( args, { allowFailure = false, env, input } = {} ) => {
		const result = php( [ phar, `--path=${ path }`, ...args ], { env, input } );
		if ( result.status !== 0 && ! allowFailure ) {
			throw new Error( `wp ${ args.join( ' ' ) }\n${ result.stdout }\n${ result.stderr }` );
		}
		return allowFailure ? result : result.stdout.trim();
	};
}
