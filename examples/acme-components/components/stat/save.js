/**
 * Stat — static save.
 *
 * Fully determined by its saved attributes, so it is static under the WPDS decision
 * rule. Class names and content only; no design values.
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { value, label, align, variant } = attributes;
	const blockProps = useBlockProps.save( {
		className: `acme-stat acme-stat--${ variant } acme-stat--align-${ align }`,
	} );

	return (
		<div { ...blockProps }>
			<RichText.Content
				tagName="span"
				className="acme-stat__value"
				value={ value }
			/>
			<RichText.Content
				tagName="span"
				className="acme-stat__label"
				value={ label }
			/>
		</div>
	);
}
