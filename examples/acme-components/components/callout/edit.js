/**
 * Callout — editor authoring UI.
 *
 * Renders: wpds/button — declared in component.json "uses",
 * so the framework loads their CSS whenever this component is on the page.
 *
 * The inspector offers Content and Structure only. Design is global: it comes from
 * tokens and variants, never from a per-instance control.
 *
 * Keep the canvas visually identical to the rendered output — a canvas that differs
 * from the front end is a defect, not a convenience.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { text, variant } = attributes;
	const blockProps = useBlockProps( {
		className: `acme-callout acme-callout--${ variant }`,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Variant', 'wpds' ) }
						value={ variant }
						options={ [ { label: 'Default', value: 'default' } ] }
						onChange={ ( value ) =>
							setAttributes( { variant: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<RichText
					tagName="p"
					value={ text }
					onChange={ ( value ) => setAttributes( { text: value } ) }
					placeholder={ __( 'Text…', 'wpds' ) }
				/>
			</div>
		</>
	);
}
