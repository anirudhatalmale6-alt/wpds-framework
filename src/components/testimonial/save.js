/**
 * Testimonial — static save. Semantic figure/blockquote/figcaption markup.
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { quote, author, role, align, variant } = attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-testimonial wpds-testimonial--${ variant } wpds-testimonial--align-${ align }`,
	} );

	return (
		<figure { ...blockProps }>
			<RichText.Content
				tagName="blockquote"
				className="wpds-testimonial__quote"
				value={ quote }
			/>
			<figcaption className="wpds-testimonial__attribution">
				<RichText.Content
					tagName="span"
					className="wpds-testimonial__author"
					value={ author }
				/>
				<RichText.Content
					tagName="span"
					className="wpds-testimonial__role"
					value={ role }
				/>
			</figcaption>
		</figure>
	);
}
