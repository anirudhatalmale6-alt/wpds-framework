/**
 * WPDS build configuration.
 *
 * Starts from the @wordpress/scripts default and removes one thing: the copy step
 * that duplicates every `block.json` / `render.php` into `build/components/`.
 *
 * Those copies exist because wp-scripts assumes blocks are registered from `build/`.
 * WPDS registers from `src/components/` — the Component Registry reads the manifest
 * there and compiles the block from it — so the copies are never loaded. Shipping
 * two versions of the same `render.php` in a plugin is a genuine hazard: someone
 * eventually edits the wrong one and cannot work out why nothing changes.
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	plugins: defaultConfig.plugins.filter(
		( plugin ) => plugin.constructor.name !== 'CopyPlugin'
	),
};
