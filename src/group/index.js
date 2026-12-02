import { registerBlockType } from '@wordpress/blocks';
import { InnerBlocks, InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import './style.scss';

const template = [ [ 'interactive-faq/item' ] ];

function Edit( { attributes, setAttributes } ) {
	const props = useBlockProps();
	const toggles = {
		search: __( 'Live search', 'wp-interactive-faq-blocks' ),
		categories: __( 'Category filters', 'wp-interactive-faq-blocks' ),
		bulk: __( 'Group expand and collapse controls', 'wp-interactive-faq-blocks' ),
		schema: __( 'FAQPage structured data', 'wp-interactive-faq-blocks' ),
		feedback: __( 'Helpfulness feedback', 'wp-interactive-faq-blocks' ),
	};
	return (
		<div { ...props }>
			<InspectorControls>
				<PanelBody title={ __( 'FAQ settings', 'wp-interactive-faq-blocks' ) }>
					<SelectControl
						label={ __( 'Accordion mode', 'wp-interactive-faq-blocks' ) }
						value={ attributes.mode }
						options={ [
							{ label: __( 'One question at a time', 'wp-interactive-faq-blocks' ), value: 'single' },
							{ label: __( 'Multiple open questions', 'wp-interactive-faq-blocks' ), value: 'multi' },
						] }
						onChange={ ( mode ) => setAttributes( { mode } ) }
					/>
					<SelectControl
						label={ __( 'Default question heading', 'wp-interactive-faq-blocks' ) }
						value={ String( attributes.headingLevel ) }
						options={ [ '2', '3', '4' ].map( ( value ) => ( { value, label: 'H' + value } ) ) }
						onChange={ ( level ) => setAttributes( { headingLevel: Number( level ) } ) }
					/>
					{ Object.entries( toggles ).map( ( [ key, label ] ) => (
						<ToggleControl key={ key } label={ label } checked={ attributes[ key ] }
							onChange={ ( value ) => setAttributes( { [ key ]: value } ) } />
					) ) }
				</PanelBody>
			</InspectorControls>
			<InnerBlocks allowedBlocks={ metadata.allowedBlocks } template={ template } />
		</div>
	);
}

registerBlockType( metadata.name, { ...metadata, edit: Edit, save: () => <InnerBlocks.Content /> } );
