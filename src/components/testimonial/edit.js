/**
 * Testimonial — editor authoring UI.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { quote, author, role, align, variant } = attributes;
	const blockProps = useBlockProps( {
		className: `wpds-testimonial wpds-testimonial--${ variant } wpds-testimonial--align-${ align }`,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Align', 'wpds' ) }
						value={ align }
						options={ [
							{ label: __( 'Start', 'wpds' ), value: 'start' },
							{ label: __( 'Center', 'wpds' ), value: 'center' },
						] }
						onChange={ ( value ) =>
							setAttributes( { align: value } )
						}
					/>
					<SelectControl
						label={ __( 'Variant', 'wpds' ) }
						value={ variant }
						options={ [
							{
								label: __( 'Default', 'wpds' ),
								value: 'default',
							},
							{
								label: __( 'Elevated', 'wpds' ),
								value: 'elevated',
							},
							{
								label: __( 'Minimal', 'wpds' ),
								value: 'minimal',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { variant: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<figure { ...blockProps }>
				<RichText
					tagName="blockquote"
					className="wpds-testimonial__quote"
					value={ quote }
					onChange={ ( value ) => setAttributes( { quote: value } ) }
					placeholder={ __( 'What they said…', 'wpds' ) }
				/>
				<figcaption className="wpds-testimonial__attribution">
					<RichText
						tagName="span"
						className="wpds-testimonial__author"
						value={ author }
						onChange={ ( value ) =>
							setAttributes( { author: value } )
						}
						placeholder={ __( 'Name', 'wpds' ) }
					/>
					<RichText
						tagName="span"
						className="wpds-testimonial__role"
						value={ role }
						onChange={ ( value ) =>
							setAttributes( { role: value } )
						}
						placeholder={ __( 'Role, Company', 'wpds' ) }
					/>
				</figcaption>
			</figure>
		</>
	);
}
