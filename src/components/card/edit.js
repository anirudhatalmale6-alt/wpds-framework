/**
 * Card — editor authoring UI. Static container using InnerBlocks.
 * Author edits STRUCTURE (variant, alignment); content is whatever inner blocks they add.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	useInnerBlocksProps,
	InspectorControls,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { variant, alignment } = attributes;
	const blockProps = useBlockProps( {
		className: `wpds-card wpds-card--${ variant } wpds-card--align-${ alignment }`,
	} );
	const innerProps = useInnerBlocksProps( blockProps, {
		template: [
			[ 'core/heading', { level: 3, placeholder: 'Card title…' } ],
			[ 'core/paragraph', { placeholder: 'Card body…' } ],
		],
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Variant', 'wpds' ) }
						value={ variant }
						options={ [
							{ label: 'Default', value: 'default' },
							{ label: 'Elevated', value: 'elevated' },
							{ label: 'Outlined', value: 'outlined' },
							{ label: 'Minimal', value: 'minimal' },
						] }
						onChange={ ( v ) => setAttributes( { variant: v } ) }
					/>
					<SelectControl
						label={ __( 'Alignment', 'wpds' ) }
						value={ alignment }
						options={ [
							{ label: 'Start', value: 'start' },
							{ label: 'Center', value: 'center' },
							{ label: 'End', value: 'end' },
						] }
						onChange={ ( v ) => setAttributes( { alignment: v } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...innerProps } />
		</>
	);
}
