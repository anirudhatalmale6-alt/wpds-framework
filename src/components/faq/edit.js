/**
 * FAQ — editor authoring UI.
 */
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	TextareaControl,
	SelectControl,
	Button,
} from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { items, variant } = attributes;
	const rows = Array.isArray( items ) ? items : [];

	const blockProps = useBlockProps( {
		className: `wpds-faq wpds-faq--${ variant }`,
	} );

	const update = ( index, key, value ) => {
		setAttributes( {
			items: rows.map( ( row, i ) =>
				i === index ? { ...row, [ key ]: value } : row
			),
		} );
	};

	const add = () =>
		setAttributes( { items: [ ...rows, { question: '', answer: '' } ] } );

	const remove = ( index ) =>
		setAttributes( { items: rows.filter( ( _, i ) => i !== index ) } );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Content', 'wpds' ) }>
					{ rows.map( ( row, index ) => (
						<div key={ index } style={ { marginBottom: '1rem' } }>
							<TextControl
								label={ __( 'Question', 'wpds' ) }
								value={ row.question || '' }
								onChange={ ( value ) =>
									update( index, 'question', value )
								}
							/>
							<TextareaControl
								label={ __( 'Answer', 'wpds' ) }
								value={ row.answer || '' }
								onChange={ ( value ) =>
									update( index, 'answer', value )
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
						{ __( 'Add question', 'wpds' ) }
					</Button>
				</PanelBody>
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
								label: __( 'Bordered', 'wpds' ),
								value: 'bordered',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { variant: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				{ rows.length === 0 && (
					<p>
						{ __( 'Add questions in the Content panel.', 'wpds' ) }
					</p>
				) }
				{ rows.map( ( row, index ) => (
					<details key={ index } className="wpds-faq__item" open>
						<summary className="wpds-faq__question">
							<span>
								{ row.question || __( 'Question…', 'wpds' ) }
							</span>
						</summary>
						<p className="wpds-faq__answer">{ row.answer }</p>
					</details>
				) ) }
			</div>
		</>
	);
}
