/**
 * Button — editor authoring UI. Static component: save.js writes the frontend markup.
 * Author edits CONTENT (text, url) + STRUCTURE (variant, size). No design controls.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { text, url, variant, size } = attributes;
	const blockProps = useBlockProps( {
		className: `wpds-button wpds-button--${ variant } wpds-button--${ size }`,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Content', 'wpds' ) }>
					<TextControl
						label={ __( 'URL', 'wpds' ) }
						value={ url }
						onChange={ ( v ) => setAttributes( { url: v } ) }
					/>
				</PanelBody>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Variant', 'wpds' ) }
						value={ variant }
						options={ [
							{ label: 'Primary', value: 'primary' },
							{ label: 'Secondary', value: 'secondary' },
							{ label: 'Outline', value: 'outline' },
							{ label: 'Ghost', value: 'ghost' },
						] }
						onChange={ ( v ) => setAttributes( { variant: v } ) }
					/>
					<SelectControl
						label={ __( 'Size', 'wpds' ) }
						value={ size }
						options={ [
							{ label: 'Small', value: 'sm' },
							{ label: 'Medium', value: 'md' },
							{ label: 'Large', value: 'lg' },
						] }
						onChange={ ( v ) => setAttributes( { size: v } ) }
					/>
				</PanelBody>
			</InspectorControls>

			<RichText
				{ ...blockProps }
				tagName="span"
				value={ text }
				allowedFormats={ [] }
				placeholder={ __( 'Button…', 'wpds' ) }
				onChange={ ( v ) => setAttributes( { text: v } ) }
			/>
		</>
	);
}
