/**
 * Hero — static save. Class names and content only.
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const {
		heading,
		subheading,
		buttonText,
		buttonUrl,
		width,
		align,
		variant,
	} = attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-hero wpds-hero--${ variant } wpds-hero--align-${ align }`,
	} );

	return (
		<section { ...blockProps }>
			<div
				className={ `wpds-container wpds-container--${ width } wpds-container--align-${ align }` }
			>
				<RichText.Content
					tagName="h1"
					className={ `wpds-heading wpds-heading--display wpds-heading--align-${ align } wpds-heading--default` }
					value={ heading }
				/>
				<RichText.Content
					tagName="p"
					className={ `wpds-text wpds-text--lg wpds-text--align-${ align } wpds-text--default` }
					value={ subheading }
				/>
				{ buttonText && (
					<div className="wpds-hero__actions">
						<a
							className="wpds-button wpds-button--primary wpds-button--lg"
							href={ buttonUrl || '#' }
						>
							{ buttonText }
						</a>
					</div>
				) }
			</div>
		</section>
	);
}
