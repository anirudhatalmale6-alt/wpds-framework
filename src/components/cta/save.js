/**
 * CTA — static save. Class names and content only.
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { heading, text, buttonText, buttonUrl, align, layout, variant } =
		attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-cta wpds-cta--${ variant } wpds-cta--align-${ align } wpds-cta--${ layout }`,
	} );

	return (
		<div { ...blockProps }>
			<div className="wpds-cta__copy">
				<RichText.Content
					tagName="h2"
					className="wpds-heading wpds-heading--heading wpds-heading--align-start wpds-heading--default"
					value={ heading }
				/>
				<RichText.Content
					tagName="p"
					className="wpds-text wpds-text--body wpds-text--align-start wpds-text--default"
					value={ text }
				/>
			</div>
			{ buttonText && (
				<a
					className="wpds-button wpds-button--primary wpds-button--md"
					href={ buttonUrl || '#' }
				>
					{ buttonText }
				</a>
			) }
		</div>
	);
}
