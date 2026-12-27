const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );
const fs = require( 'fs' );

// Define available blocks here, block name represents folder name too
const availableBlocks = [
	'related-articles',
	'screenshot',
	'tableofcontents',
	'youtubedata',
	'ai-content',
	'faqs',
];

const entry = {
	components: path.join( __dirname, `src/components/components.scss` ),
};

availableBlocks.forEach( ( block ) => {
	if ( fs.existsSync( path.join( __dirname, `src/blocks/${ block }/index.js` ) ) ) {
		entry[ block ] = path.join( __dirname, `src/blocks/${ block }/index.js` );
		entry[ `${ block }-editor` ] = path.join( __dirname, `src/blocks/${ block }/editor.scss` );
	}
} );

// keep all entries in one config, every config cleans the output directory and would remove files of the others
module.exports = {
	...defaultConfig,
	entry,
};
