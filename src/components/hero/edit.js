/**
 * Hero — editor authoring UI.
 *
 * Composes Container, Heading, Text and Button — the exact chain from the brief.
 * All four are declared in "uses", so their stylesheets load on any page with a Hero
 * on it, even when none of those blocks appears on the page itself.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
} from '@wordpress/block-editor';
import { PanelBody, TextControl, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const {
		heading,
		subheading,
		buttonText,
		buttonUrl,
		width,
		align,
		variant,
	} = attributes;
	const blockProps = useBlockProps( {
		className: `wpds-hero wpds-hero--${ variant } wpds-hero--align-${ align }`,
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
								label: __( 'Surface', 'wpds' ),
								value: 'surface',
							},
							{
								label: __( 'Contrast', 'wpds' ),
								value: 'contrast',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { variant: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<section { ...blockProps }>
				<div
					className={ `wpds-container wpds-container--${ width } wpds-container--align-${ align }` }
				>
					<RichText
						tagName="h1"
						className={ `wpds-heading wpds-heading--display wpds-heading--align-${ align } wpds-heading--default` }
						value={ heading }
						onChange={ ( value ) =>
							setAttributes( { heading: value } )
						}
						placeholder={ __( 'Hero heading…', 'wpds' ) }
					/>
					<RichText
						tagName="p"
						className={ `wpds-text wpds-text--lg wpds-text--align-${ align } wpds-text--default` }
						value={ subheading }
						onChange={ ( value ) =>
							setAttributes( { subheading: value } )
						}
						placeholder={ __( 'Supporting sentence…', 'wpds' ) }
					/>
					<div className="wpds-hero__actions">
						<a
							className="wpds-button wpds-button--primary wpds-button--lg"
							href={ buttonUrl }
						>
							{ buttonText }
						</a>
					</div>
				</div>
			</section>
		</>
	);
}
