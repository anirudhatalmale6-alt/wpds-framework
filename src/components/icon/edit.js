/**
 * Icon — editor authoring UI.
 *
 * Resolves the icon from the SAME registry the server uses (printed to the editor as
 * window.wpdsIcons), so the canvas shows what the front end will render rather than
 * the icon's name as text.
 */
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, SelectControl } from '@wordpress/components';

/**
 * Resolve an icon name to inline SVG using the server-provided registry.
 *
 * @param {string} name Icon name.
 * @return {string|null} Inline SVG, or null when the name is unknown.
 */
function iconMarkup( name ) {
	const registry =
		( typeof window !== 'undefined' && window.wpdsIcons ) || {};
	return registry[ name ] || null;
}

export default function Edit( { attributes, setAttributes } ) {
	const { name, label, size, variant } = attributes;
	const blockProps = useBlockProps( {
		className: `wpds-icon wpds-icon--${ variant } wpds-icon--${ size }`,
	} );

	const svg = iconMarkup( name );
	const available = Object.keys(
		( typeof window !== 'undefined' && window.wpdsIcons ) || {}
	).join( ', ' );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Content', 'wpds' ) }>
					<TextControl
						label={ __( 'Icon (name or emoji)', 'wpds' ) }
						value={ name }
						onChange={ ( value ) =>
							setAttributes( { name: value } )
						}
						help={
							available
								? __( 'Available: ', 'wpds' ) + available
								: undefined
						}
					/>
					<TextControl
						label={ __( 'Accessible label', 'wpds' ) }
						value={ label }
						onChange={ ( value ) =>
							setAttributes( { label: value } )
						}
						help={ __(
							'Leave empty for a decorative icon. Fill in only when the icon carries meaning on its own.',
							'wpds'
						) }
					/>
				</PanelBody>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Size', 'wpds' ) }
						value={ size }
						options={ [
							{ label: __( 'Small', 'wpds' ), value: 'sm' },
							{ label: __( 'Medium', 'wpds' ), value: 'md' },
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
							{ label: __( 'Bare', 'wpds' ), value: 'default' },
							{ label: __( 'Soft', 'wpds' ), value: 'soft' },
							{ label: __( 'Solid', 'wpds' ), value: 'solid' },
						] }
						onChange={ ( value ) =>
							setAttributes( { variant: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<span { ...blockProps }>
				{ svg ? (
					<span dangerouslySetInnerHTML={ { __html: svg } } />
				) : (
					name
				) }
			</span>
		</>
	);
}
