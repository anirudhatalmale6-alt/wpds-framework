/**
 * Acme Components — editor UI.
 *
 * Plain JavaScript against wp.element.createElement, so this plugin needs no build
 * step at all. WPDS's own components use JSX and @wordpress/scripts; either is fine,
 * and the framework does not care which.
 *
 * WPDS has already registered both blocks server-side from their component.json,
 * including every attribute and the design lock. What is registered here is only the
 * editor UI. The edit function must produce the same classes the front end does — a
 * canvas that differs from the rendered page is a defect, not a convenience.
 *
 * @param {Object} blocks      wp.blocks
 * @param {Object} element     wp.element
 * @param {Object} blockEditor wp.blockEditor
 * @param {Object} components  wp.components
 * @param {Object} i18n        wp.i18n
 */
( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	const el = element.createElement;
	const Fragment = element.Fragment;
	const __ = i18n.__;
	const useBlockProps = blockEditor.useBlockProps;
	const RichText = blockEditor.RichText;
	const InspectorControls = blockEditor.InspectorControls;
	const PanelBody = components.PanelBody;
	const SelectControl = components.SelectControl;
	const TextControl = components.TextControl;

	/**
	 * A labelled select bound to one attribute.
	 *
	 * @param {string}   label    Field label.
	 * @param {string}   value    Current value.
	 * @param {Array}    options  Select options.
	 * @param {Function} onChange Change handler.
	 * @return {Object} Element.
	 */
	function choice( label, value, options, onChange ) {
		return el( SelectControl, {
			label,
			value,
			options,
			onChange,
		} );
	}

	/**
	 * Resolve an icon name using the registry WPDS hands to the editor.
	 *
	 * A third-party component gets this for free: an icon anyone adds through the
	 * `wpds/icons` filter appears here with no registration of its own.
	 *
	 * @param {string} name Icon name.
	 * @return {string|null} Inline SVG, or null.
	 */
	function iconMarkup( name ) {
		const registry =
			( typeof window !== 'undefined' && window.wpdsIcons ) || {};
		return registry[ name ] || null;
	}

	/* ------------------------------------------------------------- Stat --- */

	/**
	 * Stat — editor UI.
	 *
	 * @param {Object} props Block props.
	 * @return {Object} Element.
	 */
	function StatEdit( props ) {
		const a = props.attributes;
		const set = props.setAttributes;

		const blockProps = useBlockProps( {
			className:
				'acme-stat acme-stat--' +
				a.variant +
				' acme-stat--align-' +
				a.align,
		} );

		return el(
			Fragment,
			null,
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Structure', 'acme-components' ) },
					choice(
						__( 'Variant', 'acme-components' ),
						a.variant,
						[
							{
								label: __( 'Default', 'acme-components' ),
								value: 'default',
							},
							{
								label: __( 'Primary', 'acme-components' ),
								value: 'primary',
							},
							{
								label: __( 'Success', 'acme-components' ),
								value: 'success',
							},
						],
						function ( value ) {
							set( { variant: value } );
						}
					),
					choice(
						__( 'Align', 'acme-components' ),
						a.align,
						[
							{
								label: __( 'Start', 'acme-components' ),
								value: 'start',
							},
							{
								label: __( 'Center', 'acme-components' ),
								value: 'center',
							},
						],
						function ( value ) {
							set( { align: value } );
						}
					)
				)
			),
			el(
				'div',
				blockProps,
				el( RichText, {
					tagName: 'span',
					className: 'acme-stat__value',
					value: a.value,
					onChange( value ) {
						set( { value } );
					},
					placeholder: __( '99%', 'acme-components' ),
				} ),
				el( RichText, {
					tagName: 'span',
					className: 'acme-stat__label',
					value: a.label,
					onChange( value ) {
						set( { label: value } );
					},
					placeholder: __( 'What it measures', 'acme-components' ),
				} )
			)
		);
	}

	/**
	 * Stat — saved markup. Class names and content only; no design values.
	 *
	 * @param {Object} props Block props.
	 * @return {Object} Element.
	 */
	function StatSave( props ) {
		const a = props.attributes;
		const blockProps = useBlockProps.save( {
			className:
				'acme-stat acme-stat--' +
				a.variant +
				' acme-stat--align-' +
				a.align,
		} );

		return el(
			'div',
			blockProps,
			el( RichText.Content, {
				tagName: 'span',
				className: 'acme-stat__value',
				value: a.value,
			} ),
			el( RichText.Content, {
				tagName: 'span',
				className: 'acme-stat__label',
				value: a.label,
			} )
		);
	}

	blocks.registerBlockType( 'acme/stat', {
		title: __( 'Stat', 'acme-components' ),
		category: 'acme-blocks',
		icon: 'chart-bar',
		edit: StatEdit,
		save: StatSave,
	} );

	/* ---------------------------------------------------------- Callout --- */

	/**
	 * Callout — editor UI.
	 *
	 * @param {Object} props Block props.
	 * @return {Object} Element.
	 */
	function CalloutEdit( props ) {
		const a = props.attributes;
		const set = props.setAttributes;

		const blockProps = useBlockProps( {
			className: 'acme-callout acme-callout--' + a.variant,
		} );

		const svg = iconMarkup( a.icon );
		const available = Object.keys(
			( typeof window !== 'undefined' && window.wpdsIcons ) || {}
		).join( ', ' );

		return el(
			Fragment,
			null,
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Content', 'acme-components' ) },
					el( TextControl, {
						label: __( 'Icon', 'acme-components' ),
						value: a.icon,
						help: available
							? __( 'Available: ', 'acme-components' ) + available
							: undefined,
						onChange( value ) {
							set( { icon: value } );
						},
					} ),
					el( TextControl, {
						label: __( 'Button text', 'acme-components' ),
						help: __(
							'Leave empty for no button.',
							'acme-components'
						),
						value: a.buttonText,
						onChange( value ) {
							set( { buttonText: value } );
						},
					} ),
					el( TextControl, {
						label: __( 'Button URL', 'acme-components' ),
						value: a.buttonUrl,
						onChange( value ) {
							set( { buttonUrl: value } );
						},
					} )
				),
				el(
					PanelBody,
					{ title: __( 'Structure', 'acme-components' ) },
					choice(
						__( 'Variant', 'acme-components' ),
						a.variant,
						[
							{
								label: __( 'Default', 'acme-components' ),
								value: 'default',
							},
							{
								label: __( 'Warning', 'acme-components' ),
								value: 'warning',
							},
							{
								label: __( 'Danger', 'acme-components' ),
								value: 'danger',
							},
						],
						function ( value ) {
							set( { variant: value } );
						}
					)
				)
			),
			el(
				'div',
				blockProps,
				el(
					'span',
					{ className: 'acme-callout__icon', 'aria-hidden': 'true' },
					svg
						? el( 'span', {
								dangerouslySetInnerHTML: { __html: svg },
						  } )
						: a.icon
				),
				el(
					'div',
					{ className: 'acme-callout__body' },
					el( RichText, {
						tagName: 'p',
						className: 'acme-callout__heading',
						value: a.heading,
						onChange( value ) {
							set( { heading: value } );
						},
						placeholder: __(
							'Callout heading…',
							'acme-components'
						),
					} ),
					el( RichText, {
						tagName: 'p',
						className: 'acme-callout__text',
						value: a.text,
						onChange( value ) {
							set( { text: value } );
						},
						placeholder: __(
							'Supporting text…',
							'acme-components'
						),
					} ),
					a.buttonText
						? el(
								'a',
								{
									className:
										'wpds-button wpds-button--primary wpds-button--sm',
									href: a.buttonUrl,
								},
								a.buttonText
						  )
						: null
				)
			)
		);
	}

	blocks.registerBlockType( 'acme/callout', {
		title: __( 'Callout', 'acme-components' ),
		category: 'acme-blocks',
		icon: 'megaphone',
		edit: CalloutEdit,

		// Callout is DYNAMIC: WPDS renders it from render.php, so the block saves
		// attributes only.
		save() {
			return null;
		},
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n
);
