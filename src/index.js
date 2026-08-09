/**
 * WPDS editor bundle — registers every component's editor UI.
 *
 * Components are DISCOVERED, not listed. Adding a component means adding a folder;
 * this file never changes. That is the same property the PHP side already has
 * (`Registry::register_directory()`), and it is half of what makes adding the 50th
 * component the same work as adding the 4th — a hand-maintained import list is
 * exactly the kind of thing that silently goes stale.
 *
 * Each component folder contributes:
 *   block.json  — the block descriptor (required)
 *   edit.js     — the editor UI (required)
 *   save.js     — saved markup for STATIC components; absent for dynamic ones,
 *                 which save attributes only and render through render.php
 */
import { registerBlockType } from '@wordpress/blocks';

const metadata = require.context( './components', true, /\/block\.json$/ );
const edits = require.context( './components', true, /\/edit\.js$/ );
const saves = require.context( './components', true, /\/save\.js$/ );

const icon = 'layout';

/**
 * The folder a matched module lives in, e.g. './button/block.json' → 'button'.
 *
 * @param {string} key require.context key.
 * @return {string} Folder name.
 */
function folderOf( key ) {
	return key.split( '/' )[ 1 ];
}

const saveByFolder = saves.keys().reduce( ( map, key ) => {
	map[ folderOf( key ) ] = saves( key ).default;
	return map;
}, {} );

const editByFolder = edits.keys().reduce( ( map, key ) => {
	map[ folderOf( key ) ] = edits( key ).default;
	return map;
}, {} );

metadata.keys().forEach( ( key ) => {
	const folder = folderOf( key );
	const edit = editByFolder[ folder ];

	if ( ! edit ) {
		// Loud in development, harmless in production: a component with no editor
		// UI would otherwise register and then render an empty box in the canvas.
		// eslint-disable-next-line no-console
		console.error(
			`WPDS: ${ folder } has a block.json but no edit.js; skipping.`
		);
		return;
	}

	const block = metadata( key );

	registerBlockType( block.name, {
		...block,
		icon,
		edit,
		// A dynamic component ships no save.js: the server renders it, so the block
		// saves attributes only.
		save: saveByFolder[ folder ] || ( () => null ),
	} );
} );
