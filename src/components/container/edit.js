/**
 * Container — editor authoring UI. A layout wrapper around inner blocks.
 *
 * The author edits STRUCTURE only (width, alignment); the content is whatever
 * blocks they put inside it.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	useInnerBlocksProps,
	InspectorControls,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { width, align } = attributes;
	const blockProps = useBlockProps( {
		className: `wpds-container wpds-container--${ width } wpds-container--align-${ align }`,
	} );
	const innerProps = useInnerBlocksProps( blockProps, {
		template: [
			[ 'wpds/heading', {} ],
			[ 'wpds/text', {} ],
		],
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Width', 'wpds' ) }
						value={ width }
						options={ [
							{
								label: __( 'Content', 'wpds' ),
								value: 'content',
							},
							{ label: __( 'Wide', 'wpds' ), value: 'wide' },
							{ label: __( 'Full', 'wpds' ), value: 'full' },
						] }
						onChange={ ( value ) =>
							setAttributes( { width: value } )
						}
					/>
					<SelectControl
						label={ __( 'Align', 'wpds' ) }
						value={ align }
						options={ [
							{ label: __( 'Start', 'wpds' ), value: 'start' },
							{ label: __( 'Center', 'wpds' ), value: 'center' },
							{ label: __( 'End', 'wpds' ), value: 'end' },
						] }
						onChange={ ( value ) =>
							setAttributes( { align: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...innerProps } />
		</>
	);
}
