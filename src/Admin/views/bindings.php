<?php
/**
 * Bindings page (档 A).
 *
 * Simple: post id + type + book/page slug.
 * Advanced: page id, external id, source, status, resolve.
 *
 * @package Wpdocs
 * @var array<int,object> $items
 */

use Wpdocs\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$embed = ! empty( $wpdocs_embed );
$adv = View::is_advanced();
ob_start();
View::mode_toggle( 'wpdocs-tools' );
$mode_html = ob_get_clean();

if ( ! $embed ) {
	View::page_head( __( '绑定', 'wpdocs' ), __( '把 WordPress 文章对到 CocoBook 的一页。不改 CocoBook 内容。', 'wpdocs' ), $mode_html );
	View::saved_notice();
	View::error_notice();
} else {
	echo $mode_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
?>

<section class="card">
	<h2 class="section-title"><?php esc_html_e( '手工绑定', 'wpdocs' ); ?></h2>
	<p class="section-desc"><?php esc_html_e( '一篇文章对应一页文档。简单模式用书册/页面别名；高级可填文档页 ID 与外部 ID。', 'wpdocs' ); ?></p>
	<form method="post" id="wpdocs-bind-form">
		<?php wp_nonce_field( 'wpdocs_bind', 'wpdocs_bind_nonce' ); ?>
		<?php if ( $adv ) : ?>
			<input type="hidden" name="wpdocs_mode" value="advanced" />
		<?php endif; ?>
		<?php
		View::field(
			array(
				'for'     => 'wp_post_id',
				'label'   => __( '文章 ID', 'wpdocs' ),
				'bad'     => __( '请填写有效的文章 ID。', 'wpdocs' ),
				'help'    => __( 'WordPress 文章或页面的数字 ID。', 'wpdocs' ),
				'control' => '<input id="wp_post_id" type="number" name="wp_post_id" required min="1" />',
			)
		);
		View::field(
			array(
				'for'     => 'wp_post_type',
				'label'   => __( '文章类型', 'wpdocs' ),
				'control' => '<select id="wp_post_type" name="wp_post_type">'
					. '<option value="post" selected>' . esc_html__( '文章', 'wpdocs' ) . '</option>'
					. '<option value="page">' . esc_html__( '页面', 'wpdocs' ) . '</option>'
					. '</select>',
			)
		);
		View::field(
			array(
				'for'     => 'docs_book_slug',
				'label'   => __( '书册别名', 'wpdocs' ),
				'help'    => __( '远端文档书册别名，与下方页面别名一起定位一页。', 'wpdocs' ),
				'control' => '<input id="docs_book_slug" type="text" name="docs_book_slug" autocomplete="off" />',
			)
		);
		View::field(
			array(
				'for'     => 'docs_page_slug',
				'label'   => __( '页面别名', 'wpdocs' ),
				'control' => '<input id="docs_page_slug" type="text" name="docs_page_slug" autocomplete="off" />',
			)
		);
		View::field(
			array(
				'for'      => 'docs_page_id',
				'label'    => __( '文档页 ID', 'wpdocs' ),
				'help'     => __( '有数字 ID 时可填；没有可留 0，靠别名定位。', 'wpdocs' ),
				'advanced' => true,
				'control'  => '<input id="docs_page_id" type="number" name="docs_page_id" min="0" value="0" />',
			)
		);
		$suggest_ctl  = '<div class="wenpai-suggest">';
		$suggest_ctl .= '<div class="field-ctl-row">';
		$suggest_ctl .= '<input id="wpdocs-suggest-q" type="search" placeholder="' . esc_attr__( '关键词或别名', 'wpdocs' ) . '" autocomplete="off" />';
		$suggest_ctl .= '<button type="button" class="btn btn-ghost" data-wpdocs-suggest>' . View::icon( 'eye' ) . esc_html__( '搜索', 'wpdocs' ) . '</button>';
		$suggest_ctl .= '</div>';
		$suggest_ctl .= Wenpai_Admin_UI::suggest_out_html(
			array(
				'hidden' => true,
				'attrs'  => array( 'data-suggest-out' => '' ),
			)
		);
		$suggest_ctl .= Wenpai_Admin_UI::preview_html(
			array(
				'variant' => 'line',
				'attrs'   => array(
					'hidden'        => true,
					'data-suggest-msg' => '',
				),
			)
		);
		$suggest_ctl .= '</div>';
		View::field(
			array(
				'for'      => 'wpdocs-suggest-q',
				'label'    => __( '搜索文档页', 'wpdocs' ),
				'help'     => __( '需已配置 CocoBook Token。点候选填入上方别名与文档页 ID。', 'wpdocs' ),
				'advanced' => true,
				'control'  => $suggest_ctl,
			)
		);
		View::field(
			array(
				'for'      => 'external_id',
				'label'    => __( '外部 ID', 'wpdocs' ),
				'help'     => __( '可选。用于外部评论关联标识，例如 site:doc:42，切勿填写密钥或邮箱。', 'wpdocs' ),
				'advanced' => true,
				'control'  => '<input id="external_id" type="text" name="external_id" placeholder="site:doc:42" autocomplete="off" />',
			)
		);
		View::field(
			array(
				'for'      => 'bind_source',
				'label'    => __( '来源', 'wpdocs' ),
				'help'     => __( '别名匹配可按文章别名对照文档页别名。', 'wpdocs' ),
				'advanced' => true,
				'control'  => '<select id="bind_source" name="source">'
					. '<option value="manual" selected>' . esc_html__( '手工', 'wpdocs' ) . '</option>'
					. '<option value="slug">' . esc_html__( '别名匹配', 'wpdocs' ) . '</option>'
					. '<option value="import">' . esc_html__( '导入', 'wpdocs' ) . '</option>'
					. '</select>',
			)
		);
		View::field(
			array(
				'for'      => 'bind_status',
				'label'    => __( '状态', 'wpdocs' ),
				'advanced' => true,
				'control'  => '<select id="bind_status" name="status">'
					. '<option value="active" selected>' . esc_html__( '已启用', 'wpdocs' ) . '</option>'
					. '<option value="disabled">' . esc_html__( '已停用', 'wpdocs' ) . '</option>'
					. '</select>',
			)
		);
		$resolve_ctl  = '<div class="field-ctl-row">';
		$resolve_ctl .= '<input id="resolve-post" type="number" min="1" placeholder="' . esc_attr__( '文章 ID 或文档页 ID', 'wpdocs' ) . '" autocomplete="off" />';
		$resolve_ctl .= '<button type="button" class="btn btn-ghost" data-wpdocs-resolve>' . View::icon( 'eye' ) . esc_html__( '反查', 'wpdocs' ) . '</button>';
		$resolve_ctl .= '</div><p class="hint d">' . esc_html__( '按文章 ID 或文档页 ID 查已有绑定。不写命中、不改表。', 'wpdocs' ) . '</p>';
		$resolve_ctl .= Wenpai_Admin_UI::preview_html(
			array(
				'variant' => 'line',
				'attrs'   => array(
					'hidden'          => true,
					'data-resolve-out' => '',
				),
			)
		);
		View::field(
			array(
				'for'      => 'resolve-post',
				'label'    => __( '按 ID 反查', 'wpdocs' ),
				'advanced' => true,
				'control'  => $resolve_ctl,
			)
		);
		?>
		<?php if ( $adv ) : ?>
			<div class="field is-note">
				<div class="field-label"><?php esc_html_e( '文章列表', 'wpdocs' ); ?></div>
				<div class="field-ctl"><p class="hint"><?php esc_html_e( '文章列表会显示「文档绑定」列，方便核对书册与页面别名。', 'wpdocs' ); ?></p></div>
			</div>
		<?php endif; ?>
		<div class="wenpai-actions"><button type="submit" class="btn btn-primary"><?php esc_html_e( '保存绑定', 'wpdocs' ); ?></button></div>
	</form>
</section>

<section class="card">
	<h2 class="section-title"><?php esc_html_e( '已有绑定', 'wpdocs' ); ?></h2>
	<p class="section-desc"><?php esc_html_e( '点「编辑」回填上方表单。删除前先勾确认门。', 'wpdocs' ); ?></p>
	<?php if ( isset( $bind_total ) && $bind_total > count( $items ) ) : ?>
		<p class="hint"><?php echo esc_html( sprintf( __( '共 %d 条绑定，表格显示最近 %d 条。', 'wpdocs' ), (int) $bind_total, count( $items ) ) ); ?></p>
	<?php endif; ?>
	<?php if ( array() === $items ) : ?>
		<?php echo Wenpai_Admin_UI::empty_state_html( array( 'text' => __( '还没有文章绑定到文档页。保存上方表单后会出现在这里。', 'wpdocs' ) ) ); ?>
	<?php else : ?>
		<?php
echo Wenpai_Admin_UI::gate_html( array( 'label' => __( '我确认要删除下方绑定行。', 'wpdocs' ) ) );
?>
		<div class="wenpai-table-wrap">
		<table class="tbl">
			<thead>
				<tr>
					<th><?php esc_html_e( '文章', 'wpdocs' ); ?></th>
					<th><?php esc_html_e( '文档页', 'wpdocs' ); ?></th>
					<th><?php esc_html_e( '远端', 'wpdocs' ); ?></th>
					<?php if ( $adv ) : ?>
						<th><?php esc_html_e( '外部 ID', 'wpdocs' ); ?></th>
						<th><?php esc_html_e( '来源', 'wpdocs' ); ?></th>
					<?php endif; ?>
					<th><?php esc_html_e( '状态', 'wpdocs' ); ?></th>
					<th><?php esc_html_e( '操作', 'wpdocs' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $items as $row ) : ?>
				<?php
				$pill = View::bind_status_pill( (string) ( $row->status ?? 'active' ) );
				$ext  = (string) ( $row->external_id ?? '' );
				$type = (string) ( $row->wp_post_type ?? 'post' );
				$type_label = 'page' === $type ? __( '页面', 'wpdocs' ) : __( '文章', 'wpdocs' );
				$page_id = (int) ( $row->docs_page_id ?? 0 );
				$rmeta   = ( isset( $remote ) && is_array( $remote ) && isset( $remote[ $page_id ] ) && is_array( $remote[ $page_id ] ) )
					? $remote[ $page_id ]
					: array( 'state' => 'skipped', 'title' => '' );
				$rpill = View::bind_remote_pill( $rmeta );
				$fill = wp_json_encode(
					array(
						'wp_post_id'     => (int) $row->wp_post_id,
						'wp_post_type'   => $type,
						'docs_page_id'   => $page_id,
						'docs_book_slug' => (string) $row->docs_book_slug,
						'docs_page_slug' => (string) $row->docs_page_slug,
						'external_id'    => $ext,
						'source'         => (string) ( $row->source ?? 'manual' ),
						'status'         => (string) ( $row->status ?? 'active' ),
					)
				);
				$row_id = (int) $row->id;
				?>
				<tr>
					<td><?php echo (int) $row->wp_post_id; ?> <code><?php echo esc_html( $type_label ); ?></code></td>
					<td>
						<?php echo esc_html( $row->docs_book_slug . '/' . $row->docs_page_slug ); ?>
						<?php if ( $adv ) : ?>
							<code>#<?php echo $page_id; ?></code>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( '' !== (string) ( $rmeta['title'] ?? '' ) ) : ?>
							<div class="t"><?php echo esc_html( (string) $rmeta['title'] ); ?></div>
						<?php endif; ?>
						<?php echo Wenpai_Admin_UI::pill_html( array( 'state' => $rpill['class'], 'text' => $rpill['label'] ) ); ?>
						<?php if ( $adv && (int) ( $rmeta['attachments'] ?? 0 ) > 0 ) : ?>
							<p class="hint"><?php echo esc_html( sprintf(
								/* translators: %d: attachment count */
								__( '附件 %d', 'wpdocs' ),
								(int) $rmeta['attachments']
							) ); ?></p>
						<?php endif; ?>
					</td>
					<?php if ( $adv ) : ?>
						<td><?php echo '' !== $ext ? '<code>' . esc_html( $ext ) . '</code>' : '—'; ?></td>
						<td><?php echo esc_html( View::bind_source_label( (string) $row->source ) ); ?></td>
					<?php endif; ?>
					<td><?php echo Wenpai_Admin_UI::pill_html( array( 'state' => $pill['class'], 'text' => $pill['label'] ) ); ?></td>
					<td>
						<?php
						$bind_row_form = static function ( $action, $label ) use ( $row_id, $adv ) {
							ob_start();
							wp_nonce_field( 'wpdocs_bind_row', 'wpdocs_bind_row_nonce' );
							?>
							<input type="hidden" name="wpdocs_bind_row_id" value="<?php echo (int) $row_id; ?>" />
							<input type="hidden" name="wpdocs_bind_row_action" value="<?php echo esc_attr( $action ); ?>" />
							<?php if ( $adv ) : ?><input type="hidden" name="wpdocs_mode" value="advanced" /><?php endif; ?>
							<button type="submit" class="btn btn-ghost"<?php echo 'delete' === $action ? ' data-wenpai-need-apply disabled' : ''; ?>><?php echo esc_html( $label ); ?></button>
							<?php
							return '<form method="post" class="wpdocs-inline-form">' . (string) ob_get_clean() . '</form>';
						};
						$bind_actions    = array(
							array(
								'html' => '<button type="button" class="btn btn-ghost" data-wpdocs-fill="' . esc_attr( (string) $fill ) . '">' . esc_html__( '编辑', 'wpdocs' ) . '</button>',
							),
							array( 'html' => $bind_row_form( 'disabled' === (string) ( $row->status ?? '' ) ? 'enable' : 'disable', 'disabled' === (string) ( $row->status ?? '' ) ? __( '启用', 'wpdocs' ) : __( '停用', 'wpdocs' ) ) ),
							array( 'html' => $bind_row_form( 'delete', __( '删除', 'wpdocs' ) ) ),
						);
						echo Wenpai_Admin_UI::row_actions_html( array( 'items' => $bind_actions ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit-escaped.
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'pagination_html' ) ) {
			echo Wenpai_Admin_UI::pagination_html( array(
				'page'     => isset( $paged ) ? (int) $paged : 1,
				'total'    => isset( $bind_total ) ? (int) $bind_total : count( $items ),
				'per_page' => isset( $per_page ) ? (int) $per_page : 20,
				'base_url' => \Wpdocs\Admin\Menu::url( 'tools', 'bindings' ),
			) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit-escaped.
		}
		?>
	<?php endif; ?>
</section>
