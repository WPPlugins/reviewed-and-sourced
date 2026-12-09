/**
 * Registers the Review box block (rendered on the server).
 *
 * @package ReviewedAndSourced
 */

( function ( blocks, element, serverSideRender, blockEditor ) {
	var el = element.createElement;
	blocks.registerBlockType(
		'reviewed-and-sourced/review-box',
		{
			edit: function () {
				var props = blockEditor.useBlockProps();
				return el(
					'div',
					props,
					el( serverSideRender, { block: 'reviewed-and-sourced/review-box' } )
				);
			},
			save: function () {
				return null;
			}
		}
	);
} )( window.wp.blocks, window.wp.element, window.wp.serverSideRender, window.wp.blockEditor );
