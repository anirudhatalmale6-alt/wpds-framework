/**
 * CTA — editor authoring UI.
 *
 * Renders Heading, Text and Button classes, all declared in component.json "uses",
 * so their stylesheets load on any page containing a CTA — even one with no Heading,
 * Text or Button block of its own.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
} from '@wordpress/block-editor';
import { PanelBody, TextControl, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { heading, text, buttonText, buttonUrl, align, layout, variant } =
		attributes;
	const blockProps = useBlockProps( {
		className: `wpds-cta wpds-cta--${ variant } wpds-cta--align-${ align } wpds-cta--${ layout }`,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Content', 'wpds' ) }>
					<TextControl
						label={ __( 'Button text', 'wpds' ) }
						value={ buttonText }
						onChange={ ( value ) =>
							setAttributes( { buttonText: value } )
						}
					/>
					<TextControl
						label={ __( 'Button URL', 'wpds' ) }
						value={ buttonUrl }
						onChange={ ( value ) =>
							setAttributes( { buttonUrl: value } )
						}
					/>
				</PanelBody>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Layout', 'wpds' ) }
						value={ layout }
						options={ [
							{
								label: __( 'Stacked', 'wpds' ),
								value: 'stacked',
							},
							{ label: __( 'Inline', 'wpds' ), value: 'inline' },
						] }
						onChange={ ( value ) =>
							setAttributes( { layout: value } )
						}
					/>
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
								label: __( 'Primary', 'wpds' ),
								value: 'primary',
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

			<div { ...blockProps }>
				<div className="wpds-cta__copy">
					<RichText
						tagName="h2"
						className="wpds-heading wpds-heading--heading wpds-heading--align-start wpds-heading--default"
						value={ heading }
						onChange={ ( value ) =>
							setAttributes( { heading: value } )
						}
						placeholder={ __( 'Heading…', 'wpds' ) }
					/>
					<RichText
						tagName="p"
						className="wpds-text wpds-text--body wpds-text--align-start wpds-text--default"
						value={ text }
						onChange={ ( value ) =>
							setAttributes( { text: value } )
						}
						placeholder={ __( 'Supporting text…', 'wpds' ) }
					/>
				</div>
				<a
					className="wpds-button wpds-button--primary wpds-button--md"
					href={ buttonUrl }
				>
					{ buttonText }
				</a>
			</div>
		</>
	);
}
