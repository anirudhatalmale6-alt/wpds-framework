/**
 * Card — static save. Saves a container with class names + inner blocks content only.
 * No design values baked in, so token changes restyle every card via CSS.
 */
import { useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { variant, alignment } = attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-card wpds-card--${ variant } wpds-card--align-${ alignment }`,
	} );
	const innerProps = useInnerBlocksProps.save( blockProps );
	return <div { ...innerProps } />;
}
