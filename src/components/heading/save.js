/**
 * Heading — static save. The tag comes from the level; the look comes from classes.
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { text, level, size, align, variant } = attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-heading wpds-heading--${ size } wpds-heading--align-${ align } wpds-heading--${ variant }`,
	} );

	return (
		<RichText.Content { ...blockProps } tagName={ level } value={ text } />
	);
}
