<?php
/**
 * In-plugin help (kit 0.15.0 help_page + scoped affiliated_plugins).
 *
 * @package Wpdocs
 */

use Wpdocs\Admin\Menu;
use Wpdocs\Admin\View;
use Wpdocs\Integration\Suite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$display  = Suite::display();
$diag     = Suite::diagnostics_entry();
$diag_txt = Suite::diagnostics_copy_text( $diag );
$wp_ver   = isset( $GLOBALS['wp_version'] ) && is_scalar( $GLOBALS['wp_version'] )
	? (string) $GLOBALS['wp_version']
	: 'unknown';

View::page_head( __( '帮助', 'wpdocs' ), '' );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only telemetry save confirmation flag.
if ( isset( $_GET['saved'] ) && '1' === (string) wp_unslash( $_GET['saved'] ) && class_exists( 'Wenpai_Admin_UI', false ) ) {
	Wenpai_Admin_UI::notice( array( 'level' => 'ok', 'text' => __( '匿名使用统计设置已保存。', 'wpdocs' ) ) );
}

$quick_links = array(
	array(
		'icon'  => 'settings',
		'title' => __( '打开设置', 'wpdocs' ),
		'desc'  => __( '切换内容来源并填写文档站或 Git 连接。', 'wpdocs' ),
		'href'  => Menu::url( 'settings' ),
	),
	array(
		'icon'  => 'tools',
		'title' => __( '打开工具', 'wpdocs' ),
		'desc'  => __( '管理文章绑定、旧链跳转与手动同步。', 'wpdocs' ),
		'href'  => Menu::url( 'tools', 'bindings' ),
	),
);

if ( '' !== $display['docs_url'] ) {
	$quick_links[] = array(
		'icon'     => 'external',
		'title'    => __( '使用文档', 'wpdocs' ),
		'desc'     => __( '查看配置说明、REST 接口与多站点说明。', 'wpdocs' ),
		'href'     => $display['docs_url'],
		'target'   => '_blank',
		'official' => empty( $display['whitelabel'] ),
	);
}

$help_groups = array(
	array(
		'title'       => __( '内容从哪来（三条路径）', 'wpdocs' ),
		'icon'        => 'cloud',
		'collapsible' => true,
		'open'        => true,
		'numbered'    => false,
		'steps'       => array(
			array(
				'title' => __( '保留正文', 'wpdocs' ),
				'body'  => __( '站点自行维护文章正文。需要把已绑定的 CocoBook 页面一次性写入文章时，可在「工具 → 同步」中执行导入。', 'wpdocs' ),
			),
			array(
				'title' => __( '文档站读取', 'wpdocs' ),
				'body'  => __( '访问文章时实时读取 CocoBook / BookStack 正文，不改写本地数据库；统一评论仅在该路径下生效，可按指定文章或全部范围开启。', 'wpdocs' ),
			),
			array(
				'title' => __( 'Git 写入', 'wpdocs' ),
				'body'  => __( '从 Forgejo / Gitea、GitHub、GitLab 或本地目录拉取 Markdown 并写入文章，支持 Webhook 自动更新与「工具 → 同步」手动拉取。', 'wpdocs' ),
			),
		),
	),
	array(
		'title'       => __( '快速上手步骤', 'wpdocs' ),
		'icon'        => 'flash',
		'collapsible' => true,
		'numbered'    => true,
		'steps'       => array(
			array(
				'title'     => __( '选择路径并填写连接', 'wpdocs' ),
				'body_html' => '<p>' . esc_html__( '在「设置」中选定内容来源，并填写 CocoBook 地址与 Token，或选择 Git 平台与仓库路径。凭据也可通过 wp-config.php 常量注入。', 'wpdocs' ) . '</p>',
			),
			array(
				'title'     => __( '建立文章绑定', 'wpdocs' ),
				'body_html' => '<p>' . esc_html__( '在「工具 → 绑定」填写文章编号与书册、页面别名。文档站上的对应标签优先匹配，未命中时走已启用绑定。', 'wpdocs' ) . '</p>',
			),
			array(
				'title'     => __( '配置旧链跳转', 'wpdocs' ),
				'body_html' => '<p>' . esc_html__( '在「工具 → 跳转」登记旧路径；已匹配返回 301，已下线返回 410，未匹配保持原样不拦截。', 'wpdocs' ) . '</p>',
			),
		),
	),
	array(
		'title'       => __( '简单模式、高级模式与删除确认', 'wpdocs' ),
		'icon'        => 'equalizer',
		'collapsible' => true,
		'numbered'    => false,
		'steps'       => array(
			array(
				'title' => __( '简单与高级模式', 'wpdocs' ),
				'body'  => __( '简单模式聚焦日常必填项；高级模式提供文档页 ID、外部 ID、反查、搜索候选与旧路径试解析，未显示的字段保存时保持原值。', 'wpdocs' ),
			),
			array(
				'title' => __( '删除确认门', 'wpdocs' ),
				'body'  => __( '删除绑定行或跳转行需先勾选确认门，仅移除对应映射记录，不会修改 WordPress 文章正文，也不会写入远端文档站。', 'wpdocs' ),
			),
		),
	),
	array(
		'title'       => __( '自动刷新与接口能力', 'wpdocs' ),
		'icon'        => 'server',
		'collapsible' => true,
		'numbered'    => false,
		'steps'       => array(
			array(
				'title' => __( '推送自动刷新', 'wpdocs' ),
				'body'  => __( '在「工具 → 同步」复制回调地址，远端文档更新后自动刷新索引与缓存。', 'wpdocs' ),
			),
			array(
				'title' => __( '接口与只读诊断', 'wpdocs' ),
				'body'  => __( '提供受站点管理员权限保护的站内接口与只读诊断摘要，便于管理工具读取运行状态。', 'wpdocs' ),
			),
		),
	),
);

$help_args = array(
	'slug'        => 'wpdocs',
	'whitelabel'  => ! empty( $display['whitelabel'] ),
	'quick_links' => $quick_links,
	'groups'      => $help_groups,
	'diagnostics' => array(
		'title'      => __( '环境与支持信息', 'wpdocs' ),
		'desc'       => __( '仅包含脱敏后的运行状态与版本摘要，不含任何 API Token、Webhook Secret 或私有凭据。', 'wpdocs' ),
		'meta'       => sprintf( 'WP %1$s · PHP %2$s · %3$s %4$s', $wp_ver, PHP_VERSION, $display['plugin_name'], WPDOCS_VERSION ),
		'icon'       => 'info',
		'items'      => $diag['items'],
		'copy_text'  => $diag_txt,
		'copy_label' => __( '复制环境信息', 'wpdocs' ),
	),
);

if ( '' !== $display['feedback_url'] ) {
	$help_args['feedback'] = array(
		'url'   => $display['feedback_url'],
		'label' => __( '问题反馈', 'wpdocs' ),
	);
}

if ( ! class_exists( \Wpdocs\Telemetry::class, false ) && is_readable( WPDOCS_DIR . 'src/Telemetry.php' ) ) {
	require_once WPDOCS_DIR . 'src/Telemetry.php';
}
if ( class_exists( \Wpdocs\Telemetry::class ) ) {
	$help_args['telemetry_opt_in'] = \Wpdocs\Telemetry::help_page_config( $display );
}

Wenpai_Admin_UI::help_page( $help_args );

if ( method_exists( 'Wenpai_Admin_UI', 'affiliated_plugins' ) ) {
	Wenpai_Admin_UI::affiliated_plugins(
		array(
			'current_slug' => 'wpdocs',
			'whitelabel'   => ! empty( $display['whitelabel'] ),
			'only'         => array( 'wp-china-yes', 'wpmind', 'bisheng' ),
			'synergies'    => array(
				'wp-china-yes' => __( '统一菜单收纳、全站环境诊断汇总与服务状态卡片联动。', 'wpdocs' ),
				'wpmind'       => __( '将已绑定与同步的文档自动提供给站内 AI 检索与摘要。', 'wpdocs' ),
				'bisheng'      => __( '在笔笙可视化页面中搭配文档中心与帮助入口呈现站点内容。', 'wpdocs' ),
			),
		)
	);
}
