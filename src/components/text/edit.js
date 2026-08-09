/**
 * Text — editor authoring UI.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { text, size, align, variant } = attributes;
	const blockProps = useBlockProps( {
		className: `wpds-text wpds-text--${ size } wpds-text--align-${ align } wpds-text--${ variant }`,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Size', 'wpds' ) }
						value={ size }
						options={ [
							{ label: __( 'Small', 'wpds' ), value: 'sm' },
							{ label: __( 'Body', 'wpds' ), value: 'body' },
							{ label: __( 'Large', 'wpds' ), value: 'lg' },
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
							{ label: __( 'Lead', 'wpds' ), value: 'lead' },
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
				tagName="p"
				value={ text }
				onChange={ ( value ) => setAttributes( { text: value } ) }
				placeholder={ __( 'Text…', 'wpds' ) }
			/>
		</>
	);
}
