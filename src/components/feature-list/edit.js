/**
 * Feature List — editor authoring UI.
 *
 * The rows live in one `items` array attribute rather than as inner blocks. That
 * keeps the whole list a single unit of content, which is what an author edits, and
 * lets the renderer resolve every icon in one pass.
 */
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	SelectControl,
	Button,
} from '@wordpress/components';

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
	const { items, columns, variant } = attributes;
	const rows = Array.isArray( items ) ? items : [];

	const blockProps = useBlockProps( {
		className: `wpds-feature-list wpds-feature-list--${ variant } wpds-feature-list--${ columns }`,
	} );

	const update = ( index, key, value ) => {
		const next = rows.map( ( row, i ) =>
			i === index ? { ...row, [ key ]: value } : row
		);
		setAttributes( { items: next } );
	};

	const add = () =>
		setAttributes( { items: [ ...rows, { icon: 'check', text: '' } ] } );

	const remove = ( index ) =>
		setAttributes( { items: rows.filter( ( _, i ) => i !== index ) } );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Content', 'wpds' ) }>
					{ rows.map( ( row, index ) => (
						<div key={ index } style={ { marginBottom: '1rem' } }>
							<TextControl
								label={ __( 'Icon', 'wpds' ) }
								value={ row.icon || '' }
								onChange={ ( value ) =>
									update( index, 'icon', value )
								}
							/>
							<TextControl
								label={ __( 'Text', 'wpds' ) }
								value={ row.text || '' }
								onChange={ ( value ) =>
									update( index, 'text', value )
								}
							/>
							<Button
								isDestructive
								variant="link"
								onClick={ () => remove( index ) }
							>
								{ __( 'Remove', 'wpds' ) }
							</Button>
						</div>
					) ) }
					<Button variant="secondary" onClick={ add }>
						{ __( 'Add feature', 'wpds' ) }
					</Button>
				</PanelBody>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Columns', 'wpds' ) }
						value={ columns }
						options={ [
							{ label: '1', value: '1' },
							{ label: '2', value: '2' },
							{ label: '3', value: '3' },
						] }
						onChange={ ( value ) =>
							setAttributes( { columns: value } )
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
								label: __( 'Compact', 'wpds' ),
								value: 'compact',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { variant: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<ul { ...blockProps }>
				{ rows.length === 0 && (
					<li className="wpds-feature-list__item">
						{ __( 'Add features in the Content panel.', 'wpds' ) }
					</li>
				) }
				{ rows.map( ( row, index ) => {
					const svg = iconMarkup( row.icon );
					return (
						<li key={ index } className="wpds-feature-list__item">
							<span
								className="wpds-icon wpds-icon--soft wpds-icon--sm"
								aria-hidden="true"
							>
								{ svg ? (
									<span
										dangerouslySetInnerHTML={ {
											__html: svg,
										} }
									/>
								) : (
									row.icon
								) }
							</span>
							<span className="wpds-feature-list__text">
								{ row.text }
							</span>
						</li>
					);
				} ) }
			</ul>
		</>
	);
}
