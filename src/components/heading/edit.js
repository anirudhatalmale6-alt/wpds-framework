/**
 * Heading — editor authoring UI.
 *
 * Level and size are offered separately so an author can keep a correct document
 * outline without being forced into a particular visual weight.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { text, level, size, align, variant } = attributes;
	const blockProps = useBlockProps( {
		className: `wpds-heading wpds-heading--${ size } wpds-heading--align-${ align } wpds-heading--${ variant }`,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Level', 'wpds' ) }
						help={ __(
							'Document outline. Choose for meaning, not for size.',
							'wpds'
						) }
						value={ level }
						options={ [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ].map(
							( v ) => ( {
								label: v.toUpperCase(),
								value: v,
							} )
						) }
						onChange={ ( value ) =>
							setAttributes( { level: value } )
						}
					/>
					<SelectControl
						label={ __( 'Size', 'wpds' ) }
						value={ size }
						options={ [
							{
								label: __( 'Display', 'wpds' ),
								value: 'display',
							},
							{
								label: __( 'Heading', 'wpds' ),
								value: 'heading',
							},
							{
								label: __( 'Subheading', 'wpds' ),
								value: 'subheading',
							},
							{ label: __( 'Title', 'wpds' ), value: 'title' },
						] }
						onChange={ ( value ) =>
							setAttributes( { size: value } )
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
							{ label: __( 'Muted', 'wpds' ), value: 'muted' },
							{ label: __( 'Accent', 'wpds' ), value: 'accent' },
						] }
						onChange={ ( value ) =>
							setAttributes( { variant: value } )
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

			<RichText
				{ ...blockProps }
				tagName={ level }
				value={ text }
				onChange={ ( value ) => setAttributes( { text: value } ) }
				placeholder={ __( 'Heading…', 'wpds' ) }
			/>
		</>
	);
}
