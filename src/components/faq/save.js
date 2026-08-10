/**
 * FAQ — static save.
 *
 * Every question and answer is a saved attribute and the disclosure marker is drawn
 * in CSS, so the output is fully determined by what the post stores. Under the
 * decision rule that makes this component static.
 */
import { useBlockProps } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { items, variant } = attributes;
	const rows = Array.isArray( items ) ? items : [];

	const blockProps = useBlockProps.save( {
		className: `wpds-faq wpds-faq--${ variant }`,
	} );

	return (
		<div { ...blockProps }>
			{ rows
				.filter( ( row ) => row && row.question )
				.map( ( row, index ) => (
					<details key={ index } className="wpds-faq__item">
						<summary className="wpds-faq__question">
							<span>{ row.question }</span>
						</summary>
						<p className="wpds-faq__answer">{ row.answer }</p>
					</details>
				) ) }
		</div>
	);
}
