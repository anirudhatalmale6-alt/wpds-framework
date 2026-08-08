/**
 * Service Card — editor authoring UI (React runs ONLY in the editor).
 *
 * The author edits CONTENT (title, description, icon, button) and STRUCTURE
 * (variant, alignment, layout). No DESIGN controls are exposed — design is global,
 * driven by tokens/variants. A ServerSideRender preview keeps the editor faithful
 * to the PHP frontend for this dynamic component.
 */
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls, RichText } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

export default function Edit( { attributes, setAttributes } ) {
	const { icon, title, description, buttonText, buttonUrl, variant, alignment, layout } = attributes;
	const blockProps = useBlockProps();

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Content', 'wpds' ) } initialOpen={ true }>
					<TextControl
						label={ __( 'Icon (name or emoji)', 'wpds' ) }
						value={ icon }
						onChange={ ( v ) => setAttributes( { icon: v } ) }
					/>
					<TextControl
						label={ __( 'Button text', 'wpds' ) }
						value={ buttonText }
						onChange={ ( v ) => setAttributes( { buttonText: v } ) }
					/>
					<TextControl
						label={ __( 'Button URL', 'wpds' ) }
						value={ buttonUrl }
						onChange={ ( v ) => setAttributes( { buttonUrl: v } ) }
					/>
				</PanelBody>

				<PanelBody title={ __( 'Structure', 'wpds' ) } initialOpen={ false }>
					<SelectControl
						label={ __( 'Variant', 'wpds' ) }
						value={ variant }
						options={ [
							{ label: 'Default', value: 'default' },
							{ label: 'Elevated', value: 'elevated' },
							{ label: 'Outlined', value: 'outlined' },
							{ label: 'Minimal', value: 'minimal' },
						] }
						onChange={ ( v ) => setAttributes( { variant: v } ) }
					/>
					<SelectControl
						label={ __( 'Alignment', 'wpds' ) }
						value={ alignment }
						options={ [
							{ label: 'Start', value: 'start' },
							{ label: 'Center', value: 'center' },
							{ label: 'End', value: 'end' },
						] }
						onChange={ ( v ) => setAttributes( { alignment: v } ) }
					/>
					<SelectControl
						label={ __( 'Layout', 'wpds' ) }
						value={ layout }
						options={ [
							{ label: 'Vertical', value: 'vertical' },
							{ label: 'Horizontal', value: 'horizontal' },
						] }
						onChange={ ( v ) => setAttributes( { layout: v } ) }
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				{ /* In-canvas content editing for title/description; SSR mirrors the PHP render. */ }
				<div className="wpds-service-card wpds-editor-shell">
					<span className="wpds-service-card__icon" aria-hidden="true">{ icon }</span>
					<RichText
						tagName="h3"
						className="wpds-service-card__title"
						value={ title }
						allowedFormats={ [] }
						placeholder={ __( 'Service title…', 'wpds' ) }
						onChange={ ( v ) => setAttributes( { title: v } ) }
					/>
					<RichText
						tagName="p"
						className="wpds-service-card__desc"
						value={ description }
						allowedFormats={ [] }
						placeholder={ __( 'Short description…', 'wpds' ) }
						onChange={ ( v ) => setAttributes( { description: v } ) }
					/>
					<span className="wpds-button wpds-button--primary">{ buttonText }</span>
				</div>
			</div>
		</>
	);
}
