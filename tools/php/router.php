<?php
/**
 * Router for the PHP development server: existing files as they are, everything else through WordPress.
 */

$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$file = realpath( $_SERVER['DOCUMENT_ROOT'] . rawurldecode( $path ) );
if ( $file && is_dir( $file ) && is_file( $file . '/index.php' ) ) {
	$file .= DIRECTORY_SEPARATOR . 'index.php';
}
if ( $file && is_file( $file ) && 0 !== strpos( basename( $file ), '.' ) ) {
	if ( 'php' !== pathinfo( $file, PATHINFO_EXTENSION ) ) {
		return false;
	}
	if ( '/' === substr( $path, -1 ) ) {
		$path .= 'index.php';
	}
	$_SERVER['SCRIPT_NAME']     = $path;
	$_SERVER['PHP_SELF']        = $path;
	$_SERVER['SCRIPT_FILENAME'] = $file;
	chdir( dirname( $file ) );
	require $file;
	return true;
}
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
chdir( $_SERVER['DOCUMENT_ROOT'] );
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
