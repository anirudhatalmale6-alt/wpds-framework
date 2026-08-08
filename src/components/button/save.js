/**
 * Button — static save. Writes minimal semantic markup: an anchor with class names
 * + content only. NO design values are saved, so a future token change still restyles
 * every existing button purely through CSS (the recommended static pattern, §3).
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { text, url, variant, size } = attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-button wpds-button--${ variant } wpds-button--${ size }`,
	} );

	return (
		<a { ...blockProps } href={ url || '#' }>
			<RichText.Content value={ text } />
		</a>
	);
}
