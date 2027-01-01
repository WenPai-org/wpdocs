/**
 * 文派文档评论区块（无需构建）。服务端渲染，见 src/Embed.php。
 */
( function ( wp ) {
	if ( ! wp || ! wp.blocks || ! wp.blockEditor ) {
		return;
	}
	var el = wp.element.createElement;
	var be = wp.blockEditor;
	var c = wp.components;
	var dict = window.WpdocsCommentsCopy || {};

	function copy( key, fallback, tokens ) {
		var tpl = typeof dict[ key ] === 'string' && dict[ key ] !== '' ? dict[ key ] : fallback;
		if ( ! tokens ) {
			return tpl;
		}
		return tpl.replace( /\{([a-zA-Z0-9_]{1,32})\}/g, function ( match, name ) {
			return Object.prototype.hasOwnProperty.call( tokens, name ) ? String( tokens[ name ] ) : match;
		} );
	}

	var blockTitle = copy( 'js.block_title', '文派文档评论' );

	wp.blocks.registerBlockType( 'cocobook-docs/comments', {
		apiVersion: 2,
		title: blockTitle,
		description: copy( 'js.block_description', '嵌入关联至指定青册文档页的社区讨论区。' ),
		category: 'widgets',
		icon: 'admin-comments',
		keywords: [ 'cocobook', 'wpdocs', 'comments', '评论', '讨论' ],
		supports: { html: false, multiple: false },
		attributes: { page: { type: 'string', default: '' } },
		edit: function ( props ) {
			var page = props.attributes.page || '';
			var instructions = page
				? copy( 'js.block_instructions_bound', '已关联：{page}。前台将显示该文档页的讨论区。', { page: page } )
				: copy( 'js.block_instructions_empty', '填写文档页 ID 或页面链接；留空则自动关联当前文章对应的文档页。' );
			return el(
				'div',
				be.useBlockProps(),
				el(
					c.Placeholder,
					{
						icon: 'admin-comments',
						label: blockTitle,
						instructions: instructions,
					},
					el( c.TextControl, {
						label: copy( 'js.block_field_label', '页面 ID 或链接' ),
						value: page,
						placeholder: copy( 'js.block_field_example', '例如 123，或 https://docs.cocobook.com/books/guide/page/intro' ),
						onChange: function ( v ) {
							props.setAttributes( { page: v } );
						},
						__nextHasNoMarginBottom: true,
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
