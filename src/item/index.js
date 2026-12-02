import { registerBlockType } from '@wordpress/blocks';
import { InnerBlocks, InspectorControls, RichText, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl, ToggleControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import { needsItemId, makeItemId } from './identity';

const template = [ [ 'core/paragraph' ] ];

function Edit( { attributes, setAttributes, clientId, context } ) {
	const props = useBlockProps( { className: 'ifaq-editor-item' } );
	const { itemId, question, categoryLabel, anchor, headingLevel, defaultOpen } = attributes;
	const needsId = useSelect( ( select ) => {
		const editor = select( 'core/block-editor' );
		return needsItemId(
			itemId,
			clientId,
			editor.getBlocksByName( metadata.name ).map( ( id ) => ( {
				clientId: id,
				itemId: editor.getBlockAttributes( id )?.itemId,
			} ) )
		);
	}, [ clientId, itemId ] );

	useEffect( () => {
		if ( needsId ) {
			setAttributes( { itemId: makeItemId() } );
		}
	}, [ needsId, setAttributes ] );

	return (
		<div { ...props }>
			<InspectorControls>
				<PanelBody title={ __( 'Question settings', 'wp-interactive-faq-blocks' ) }>
					<TextControl label={ __( 'Category', 'wp-interactive-faq-blocks' ) } value={ categoryLabel }
						onChange={ ( value ) => setAttributes( { categoryLabel: value } ) } maxLength={ 80 } />
					<TextControl label={ __( 'Question link anchor', 'wp-interactive-faq-blocks' ) } value={ anchor }
						onChange={ ( value ) => setAttributes( { anchor: value } ) }
						help={ __( 'Leave blank to keep a stable automatic link.', 'wp-interactive-faq-blocks' ) } />
					<SelectControl label={ __( 'Heading level', 'wp-interactive-faq-blocks' ) } value={ String( headingLevel ) }
						options={ [
							{ value: '0', label: __( 'Use group heading level', 'wp-interactive-faq-blocks' ) },
							...[ '2', '3', '4' ].map( ( value ) => ( { value, label: 'H' + value } ) ),
						] }
						onChange={ ( value ) => setAttributes( { headingLevel: Number( value ) } ) } />
					<ToggleControl label={ __( 'Open by default', 'wp-interactive-faq-blocks' ) } checked={ defaultOpen }
						onChange={ ( value ) => setAttributes( { defaultOpen: value } ) } />
				</PanelBody>
			</InspectorControls>
			<RichText tagName={ 'h' + ( headingLevel || context[ 'interactive-faq/headingLevel' ] || 3 ) }
				identifier="question" aria-label={ __( 'Question', 'wp-interactive-faq-blocks' ) }
				placeholder={ __( 'Write a question…', 'wp-interactive-faq-blocks' ) }
				value={ question } allowedFormats={ [ 'core/bold', 'core/italic', 'core/code' ] }
				onChange={ ( value ) => setAttributes( { question: value } ) } />
			<InnerBlocks allowedBlocks={ metadata.allowedBlocks } template={ template } />
		</div>
	);
}

registerBlockType( metadata.name, { ...metadata, edit: Edit, save: () => <InnerBlocks.Content /> } );
