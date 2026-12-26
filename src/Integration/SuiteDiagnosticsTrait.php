<?php
/**
 * Secret-free status snapshot and diagnostics helpers for Suite L0 contracts.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Integration;

use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Cache;
use Wpdocs\Client;
use Wpdocs\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait SuiteDiagnosticsTrait {

	/**
	 * Build secret-free diagnostics entry shared by `wenpai_site_diagnostics` and Help page.
	 *
	 * Strictly omits all Git tokens, BookStack tokens, webhook secrets, and private URLs.
	 *
	 * @return array{
	 *     slug: string,
	 *     name: string,
	 *     label: string,
	 *     plugin_name: string,
	 *     version: string,
	 *     status: string,
	 *     summary: string,
	 *     items: array<int, array{label: string, value: string, tone?: string}>
	 * }
	 */
	public static function diagnostics_entry(): array {
		$display  = self::display();
		$snapshot = self::status_snapshot();
		$version  = defined( 'WPDOCS_VERSION' ) ? (string) WPDOCS_VERSION : '0.3.0';
		$wp_ver   = isset( $GLOBALS['wp_version'] ) && is_scalar( $GLOBALS['wp_version'] )
			? (string) $GLOBALS['wp_version']
			: 'unknown';

		$source_value = $snapshot['mode_label'];
		if ( Settings::CONTENT_COCOBOOK === $snapshot['content_mode'] ) {
			$source_value = sprintf(
				'%1$s（%2$s）',
				$snapshot['mode_label'],
				$snapshot['rollout_label']
			);
		}

		if ( Settings::CONTENT_GIT === $snapshot['content_mode'] ) {
			if ( $snapshot['git_local_configured'] ) {
				$git_value = sprintf(
					/* translators: %s: git provider label */
					__( '%s · 已启用本地目录同步', 'wpdocs' ),
					$snapshot['git_provider_label']
				);
			} elseif ( $snapshot['git_repo_count'] > 0 ) {
				$git_value = sprintf(
					/* translators: 1: git provider label, 2: repository count */
					__( '%1$s · 已配置 %2$d 个仓库', 'wpdocs' ),
					$snapshot['git_provider_label'],
					$snapshot['git_repo_count']
				);
			} else {
				$git_value = sprintf(
					/* translators: %s: git provider label */
					__( '%s · 待配置仓库', 'wpdocs' ),
					$snapshot['git_provider_label']
				);
			}
		} else {
			$git_value = $snapshot['git_provider_label'];
		}

		$bindings_value = sprintf(
			/* translators: 1: active bindings, 2: total bindings */
			__( '已启用 %1$d 篇 / 共 %2$d 篇', 'wpdocs' ),
			$snapshot['bindings_active'],
			$snapshot['bindings_total']
		);

		$geo_value = $snapshot['wpmind_active']
			? __( '已接入文派心思 GEO（llms.txt / Markdown Feed）', 'wpdocs' )
			: __( '已就绪（启用文派心思后自动导出）', 'wpdocs' );

		$cache_value = $snapshot['multisite_isolated']
			? sprintf(
				/* translators: %s: multisite cache scope key */
				__( '已按子站隔离（%s）', 'wpdocs' ),
				$snapshot['cache_scope']
			)
			: __( '单站点独立缓存目录', 'wpdocs' );

		$env_value = sprintf(
			'WordPress %1$s · PHP %2$s · %3$s %4$s',
			$wp_ver,
			PHP_VERSION,
			$display['plugin_name'],
			$version
		);

		$items = array(
			array(
				'label' => __( '文档源模式', 'wpdocs' ),
				'value' => $source_value,
				'tone'  => 'bad' === $snapshot['state'] ? 'bad' : ( 'ok' === $snapshot['state'] ? 'ok' : 'warn' ),
			),
			array(
				'label' => __( 'Git 平台类型', 'wpdocs' ),
				'value' => $git_value,
			),
			array(
				'label' => __( '已绑定文档', 'wpdocs' ),
				'value' => $bindings_value,
			),
			array(
				'label' => __( 'WPMind GEO 导出', 'wpdocs' ),
				'value' => $geo_value,
				'tone'  => $snapshot['wpmind_active'] ? 'ok' : '',
			),
			array(
				'label' => __( '多站点缓存隔离', 'wpdocs' ),
				'value' => $cache_value,
				'tone'  => 'ok',
			),
			array(
				'label' => __( '运行环境', 'wpdocs' ),
				'value' => $env_value,
			),
		);

		return array(
			'slug'        => 'wpdocs',
			'name'        => $display['brand'],
			'label'       => $display['brand'],
			'plugin_name' => $display['plugin_name'],
			'version'     => $version,
			'status'      => $snapshot['state'],
			'summary'     => $snapshot['summary'],
			'items'       => $items,
		);
	}

	/**
	 * Format secret-free diagnostics entry as plain text for 1-click copy.
	 *
	 * @param array<string,mixed>|null $entry Optional entry from `diagnostics_entry()`.
	 */
	public static function diagnostics_copy_text( ?array $entry = null ): string {
		$entry = is_array( $entry ) ? $entry : self::diagnostics_entry();
		$lines = array(
			sprintf( '%s %s', (string) ( $entry['plugin_name'] ?? 'WPDocs' ), (string) ( $entry['version'] ?? '' ) ),
			sprintf( '%s: %s', __( '状态摘要', 'wpdocs' ), (string) ( $entry['summary'] ?? '' ) ),
		);
		$items = isset( $entry['items'] ) && is_array( $entry['items'] ) ? $entry['items'] : array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$label = trim( (string) ( $item['label'] ?? '' ) );
			$value = trim( (string) ( $item['value'] ?? '' ) );
			if ( '' !== $label && '' !== $value ) {
				$lines[] = $label . ': ' . $value;
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Collect secret-free runtime status snapshot for diagnostics and WPCY service hub.
	 *
	 * @return array<string,mixed>
	 */
	public static function status_snapshot(): array {
		$content_mode = Settings::content_mode();
		$rollout_mode = Settings::mode();
		$git_provider = Settings::git_provider();

		$mode_labels    = array(
			Settings::CONTENT_COCOBOOK => __( '文档站读取', 'wpdocs' ),
			Settings::CONTENT_GIT      => __( 'Git 写入', 'wpdocs' ),
			Settings::CONTENT_KEEP     => __( '保留正文', 'wpdocs' ),
		);
		$rollout_labels = array(
			Settings::MODE_PILOT => __( '指定文章', 'wpdocs' ),
			Settings::MODE_ALL   => __( '全部', 'wpdocs' ),
			Settings::MODE_OFF   => __( '关闭', 'wpdocs' ),
		);
		$git_labels     = array(
			'forgejo' => 'Forgejo / Gitea',
			'github'  => 'GitHub',
			'gitlab'  => 'GitLab',
		);

		$mode_label         = $mode_labels[ $content_mode ] ?? $content_mode;
		$rollout_label      = $rollout_labels[ $rollout_mode ] ?? $rollout_mode;
		$git_provider_label = $git_labels[ $git_provider ] ?? $git_provider;

		$coco_configured = Settings::is_configured();
		$coco_failing    = $coco_configured && class_exists( Client::class ) && Client::failing();

		$git_repo_count = 0;
		foreach ( Settings::git_repositories() as $repo ) {
			if ( is_array( $repo ) && '' !== trim( (string) ( $repo['username'] ?? '' ) ) && '' !== trim( (string) ( $repo['repository'] ?? '' ) ) ) {
				++$git_repo_count;
			}
		}
		$git_local_configured = '' !== trim( (string) Settings::get( 'git_base_directory' ) );
		$git_configured       = $git_repo_count > 0 || $git_local_configured;

		$bindings_total  = 0;
		$bindings_active = 0;
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && class_exists( BindRepo::class ) ) {
			try {
				$bindings_total  = max( 0, (int) BindRepo::count() );
				$bindings_active = max( 0, (int) BindRepo::count( 'active' ) );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		$wpmind_active      = self::is_wpmind_active();
		$multisite_isolated = class_exists( Cache::class ) && Cache::is_multisite();
		$cache_scope        = class_exists( Cache::class ) ? Cache::scope_key() : 'single';

		$configured = false;
		$active     = false;
		$state      = 'warn';
		$pill       = __( '待配置', 'wpdocs' );
		$summary    = '';

		if ( Settings::CONTENT_COCOBOOK === $content_mode ) {
			$configured = $coco_configured;
			$active     = $coco_configured && Settings::MODE_OFF !== $rollout_mode;
			if ( $coco_failing ) {
				$state   = 'bad';
				$pill    = __( '连接异常', 'wpdocs' );
				$summary = __( '文档站读取 · 远端文档站暂时无法连接', 'wpdocs' );
			} elseif ( $active ) {
				$state   = 'ok';
				$pill    = __( '运行中', 'wpdocs' );
				$summary = sprintf(
					/* translators: 1: rollout label, 2: active bindings count */
					__( '文档站读取（%1$s） · 已绑定 %2$d 篇', 'wpdocs' ),
					$rollout_label,
					$bindings_active
				);
			} else {
				$state   = 'warn';
				$pill    = __( '待配置', 'wpdocs' );
				$summary = __( '文档站读取 · 待填写地址与 API Token', 'wpdocs' );
			}
		} elseif ( Settings::CONTENT_GIT === $content_mode ) {
			$configured = $git_configured;
			$active     = $git_configured;
			if ( $git_configured ) {
				$state   = 'ok';
				$pill    = __( '运行中', 'wpdocs' );
				$summary = $git_local_configured
					? sprintf(
						/* translators: %s: git provider label */
						__( 'Git 写入（%s） · 本地目录模式', 'wpdocs' ),
						$git_provider_label
					)
					: sprintf(
						/* translators: 1: git provider label, 2: repository count */
						__( 'Git 写入（%1$s） · %2$d 个仓库', 'wpdocs' ),
						$git_provider_label,
						$git_repo_count
					);
			} else {
				$state   = 'warn';
				$pill    = __( '待配置', 'wpdocs' );
				$summary = sprintf(
					/* translators: %s: git provider label */
					__( 'Git 写入（%s） · 待配置仓库或本地目录', 'wpdocs' ),
					$git_provider_label
				);
			}
		} else {
			$configured = true;
			$active     = true;
			$state      = 'ok';
			$pill       = __( '保留正文', 'wpdocs' );
			$summary    = sprintf(
				/* translators: %d: active bindings count */
				__( '保留正文 · 已绑定 %d 篇文档', 'wpdocs' ),
				$bindings_active
			);
		}

		return array(
			'content_mode'         => $content_mode,
			'mode_label'           => $mode_label,
			'rollout_mode'         => $rollout_mode,
			'rollout_label'        => $rollout_label,
			'git_provider'         => $git_provider,
			'git_provider_label'   => $git_provider_label,
			'git_repo_count'       => $git_repo_count,
			'git_local_configured' => $git_local_configured,
			'cocobook_configured'  => $coco_configured,
			'cocobook_failing'     => $coco_failing,
			'bindings_total'       => $bindings_total,
			'bindings_active'      => $bindings_active,
			'wpmind_active'        => $wpmind_active,
			'multisite_isolated'   => $multisite_isolated,
			'cache_scope'          => $cache_scope,
			'configured'           => $configured,
			'active'               => $active,
			'state'                => $state,
			'pill'                 => $pill,
			'summary'              => $summary,
		);
	}
}
