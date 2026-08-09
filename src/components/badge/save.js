/**
 * Badge — static save.
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { text, variant } = attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-badge wpds-badge--${ variant }`,
	} );

	return <RichText.Content { ...blockProps } tagName="span" value={ text } />;
}
