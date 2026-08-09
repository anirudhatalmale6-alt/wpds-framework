/**
 * Text — static save.
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { text, size, align, variant } = attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-text wpds-text--${ size } wpds-text--align-${ align } wpds-text--${ variant }`,
	} );

	return <RichText.Content { ...blockProps } tagName="p" value={ text } />;
}
