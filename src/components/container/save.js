/**
 * Container — static save. Class names and inner blocks only.
 */
import { useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { width, align } = attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-container wpds-container--${ width } wpds-container--align-${ align }`,
	} );
	const innerProps = useInnerBlocksProps.save( blockProps );
	return <div { ...innerProps } />;
}
