/**
 * Pricing Card — editor authoring UI.
 *
 * Composes Badge, Feature List, Icon and Button — the example from the brief, built
 * for real. All four are declared in "uses", so their CSS follows this component
 * onto any page.
 */
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
} from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	SelectControl,
	Button as WPButton,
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
	const {
		planName,
		price,
		period,
		badgeText,
		features,
		buttonText,
		buttonUrl,
		align,
		variant,
	} = attributes;

	const rows = Array.isArray( features ) ? features : [];

	const blockProps = useBlockProps( {
		className: `wpds-pricing-card wpds-pricing-card--${ variant } wpds-pricing-card--align-${ align }`,
	} );

	const update = ( index, key, value ) => {
		setAttributes( {
			features: rows.map( ( row, i ) =>
				i === index ? { ...row, [ key ]: value } : row
			),
		} );
	};

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Content', 'wpds' ) }>
					<TextControl
						label={ __( 'Period', 'wpds' ) }
						value={ period }
						onChange={ ( value ) =>
							setAttributes( { period: value } )
						}
						help={ __( 'For example: per month', 'wpds' ) }
					/>
					<TextControl
						label={ __( 'Badge', 'wpds' ) }
						value={ badgeText }
						onChange={ ( value ) =>
							setAttributes( { badgeText: value } )
						}
						help={ __( 'Leave empty for no badge.', 'wpds' ) }
					/>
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
				<PanelBody title={ __( 'Features', 'wpds' ) }>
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
								label={ __( 'Feature', 'wpds' ) }
								value={ row.text || '' }
								onChange={ ( value ) =>
									update( index, 'text', value )
								}
							/>
							<WPButton
								isDestructive
								variant="link"
								onClick={ () =>
									setAttributes( {
										features: rows.filter(
											( _, i ) => i !== index
										),
									} )
								}
							>
								{ __( 'Remove', 'wpds' ) }
							</WPButton>
						</div>
					) ) }
					<WPButton
						variant="secondary"
						onClick={ () =>
							setAttributes( {
								features: [
									...rows,
									{ icon: 'check', text: '' },
								],
							} )
						}
					>
						{ __( 'Add feature', 'wpds' ) }
					</WPButton>
				</PanelBody>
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
								label: __( 'Featured', 'wpds' ),
								value: 'featured',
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

			<article { ...blockProps }>
				<div className="wpds-pricing-card__header">
					<RichText
						tagName="h3"
						className="wpds-pricing-card__plan"
						value={ planName }
						onChange={ ( value ) =>
							setAttributes( { planName: value } )
						}
						placeholder={ __( 'Plan name…', 'wpds' ) }
					/>
					{ badgeText && (
						<span className="wpds-badge wpds-badge--primary">
							{ badgeText }
						</span>
					) }
				</div>

				<p className="wpds-pricing-card__price">
					<RichText
						tagName="span"
						className="wpds-pricing-card__amount"
						value={ price }
						onChange={ ( value ) =>
							setAttributes( { price: value } )
						}
						placeholder={ __( 'Price…', 'wpds' ) }
					/>
					{ period && (
						<span className="wpds-pricing-card__period">
							{ period }
						</span>
					) }
				</p>

				{ rows.length > 0 && (
					<ul className="wpds-feature-list wpds-feature-list--1">
						{ rows.map( ( row, index ) => {
							const svg = iconMarkup( row.icon );
							return (
								<li
									key={ index }
									className="wpds-feature-list__item"
								>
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
				) }

				{ buttonText && (
					<a
						className="wpds-button wpds-button--primary wpds-button--md"
						href={ buttonUrl }
					>
						{ buttonText }
					</a>
				) }
			</article>
		</>
	);
}
