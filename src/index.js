/**
 * WPDS editor bundle — registers all first-party components in the block editor.
 *
 * One compiled bundle (build/index.js) is enqueued in the editor by PHP. Each block
 * is ALSO registered server-side (from its block.json) so attributes + dynamic render
 * work; here we supply the editor-only `edit` (and `save` for static components).
 */
import { registerBlockType } from '@wordpress/blocks';

import buttonMeta from './components/button/block.json';
import buttonEdit from './components/button/edit.js';
import buttonSave from './components/button/save.js';

import cardMeta from './components/card/block.json';
import cardEdit from './components/card/edit.js';
import cardSave from './components/card/save.js';

import serviceMeta from './components/service-card/block.json';
import serviceEdit from './components/service-card/edit.js';

const icon = 'layout';

registerBlockType( buttonMeta.name, {
	...buttonMeta,
	icon,
	edit: buttonEdit,
	save: buttonSave,
} );

registerBlockType( cardMeta.name, {
	...cardMeta,
	icon,
	edit: cardEdit,
	save: cardSave,
} );

// Service Card is DYNAMIC: the server (render.php) produces the frontend markup,
// so the block saves no markup (save returns null).
registerBlockType( serviceMeta.name, {
	...serviceMeta,
	icon,
	edit: serviceEdit,
	save: () => null,
} );
