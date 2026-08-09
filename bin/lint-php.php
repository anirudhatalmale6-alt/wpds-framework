<?php
/**
 * Syntax-check every PHP file the plugin ships.
 *
 * `php -l` over a find(1) pipeline is easy to get wrong in CI (a non-zero exit can
 * be swallowed by the pipe), so the walk lives here where the exit code is explicit.
 *
 * Run: php bin/lint-php.php
 *
 * @package WPDS
 */

$root    = dirname( __DIR__ );
$skip    = array( 'node_modules', 'vendor', '.git', 'build' );
$failed  = array();
$checked = 0;

$iterator = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		function ( $file ) use ( $skip ) {
			return ! ( $file->isDir() && in_array( $file->getFilename(), $skip, true ) );
		}
	)
);

foreach ( $iterator as $file ) {
	if ( 'php' !== strtolower( $file->getExtension() ) ) {
		continue;
	}
	++$checked;
	exec( sprintf( 'php -l %s 2>&1', escapeshellarg( $file->getPathname() ) ), $output, $status );
	if ( 0 !== $status ) {
		$failed[] = implode( "\n", $output );
	}
	$output = array();
}

if ( $failed ) {
	printf( "PHP lint: %d file(s) failed of %d\n\n", count( $failed ), $checked );
	echo implode( "\n", $failed ) . "\n";
	exit( 1 );
}

printf( "PHP lint: OK (%d files)\n", $checked );
