/**
 * Badge — editor authoring UI.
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
		className: `wpds-badge wpds-badge--${ variant }`,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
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
								label: __( 'Success', 'wpds' ),
								value: 'success',
							},
							{
								label: __( 'Warning', 'wpds' ),
								value: 'warning',
							},
							{ label: __( 'Danger', 'wpds' ), value: 'danger' },
						] }
						onChange={ ( value ) =>
							setAttributes( { variant: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<RichText
				{ ...blockProps }
				tagName="span"
				value={ text }
				onChange={ ( value ) => setAttributes( { text: value } ) }
				placeholder={ __( 'Badge…', 'wpds' ) }
			/>
		</>
	);
}
