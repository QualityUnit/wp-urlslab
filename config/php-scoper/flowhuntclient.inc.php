<?php

declare( strict_types=1 );

use Isolated\Symfony\Component\Finder\Finder;

return array(

	/*
	 * By default when running php-scoper add-prefix, it will prefix all relevant code found in the current working
	 * directory. You can however define which files should be scoped by defining a collection of Finders in the
	 * following configuration key.
	 *
	 * For more see: https://github.com/humbug/php-scoper#finders-and-paths
	 */
	'finders' => array(
		Finder::create()->files()->in( 'vendor/guzzlehttp/guzzle' )->name( array( '*.php', 'LICENSE', 'composer.json' ) ),
		Finder::create()->files()->in( 'vendor/guzzlehttp/promises' )->name( array( '*.php', 'LICENSE', 'composer.json' ) ),
		Finder::create()->files()->in( 'vendor/guzzlehttp/psr7' )->name( array( '*.php', 'LICENSE', 'composer.json' ) ),
		// guzzle calls trigger_deprecation() function from this package
		Finder::create()->files()->in( 'vendor/symfony/deprecation-contracts' )->name( array( '*.php', 'LICENSE', 'composer.json' ) ),
		Finder::create()->files()->in( 'vendor/flowhunt/flowhunt-php-sdk' )->exclude( 'test' )->name( array( '*.php', 'LICENSE', 'composer.json' ) ),
	),

	// php-scoper does not prefix class names in list types, e.g. '\FlowHunt\Model\TaskResponse[]'
	'patchers' => array(
		static function ( string $file_path, string $prefix, string $content ): string {
			if ( false === strpos( $file_path, 'flowhunt-php-sdk' ) ) {
				return $content;
			}

			return preg_replace( '/(?<!' . $prefix . ')(?<!\\\\)(\\\\{1,2})FlowHunt(\\\\{1,2})Model/', '$1' . $prefix . '$2FlowHunt$2Model', $content );
		},
	),

);
