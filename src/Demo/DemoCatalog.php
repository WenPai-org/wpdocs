<?php
/**
 * Synthetic Chinese-station demo state catalog for WPDocs (DEMO-STD-2026-21).
 *
 * Strictly zero PII, zero real tokens/credentials, zero external HTTP.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Demo;

use Wpdocs\Settings;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

final class DemoCatalog {

	public const STATE_EMPTY     = 'empty';
	public const STATE_DEMO      = 'demo';
	public const STATE_ERROR     = 'error';
	public const STATE_MULTISITE = 'multisite';

	/**
	 * Valid synthetic demo preset names.
	 *
	 * @return array<int, string>
	 */
	public static function states(): array {
		return array(
			self::STATE_EMPTY,
			self::STATE_DEMO,
			self::STATE_ERROR,
			self::STATE_MULTISITE,
		);
	}

	/**
	 * Build deterministic option & fixture payload for the given state.
	 *
	 * @param string   $statePreset Target preset (`empty`|`demo`|`error`|`multisite`).
	 * @param int|null $now         Optional reference timestamp.
	 * @return array<string, mixed>
	 */
	public static function payload( string $statePreset, ?int $now = null ): array {
		$ts       = null !== $now && $now > 0 ? $now : time();
		$defaults = Settings::defaults();

		if ( self::STATE_EMPTY === $statePreset ) {
			return array(
				'options'   => array(
					'wpdocs_settings'   => array_merge(
						$defaults,
						array(
							'base_url'     => '',
							'token_id'     => '',
							'token_secret' => '',
							'content_mode' => Settings::CONTENT_KEEP,
							'mode'         => Settings::MODE_OFF,
							'redirects'    => false,
						)
					),
					'wpdocs_state'      => array(),
					'wpdocs_health'     => array(),
					'wpdocs_metrics_v1' => array(),
					'wpdocs_log'        => array(),
				),
				'bindings'  => array(),
				'redirects' => array(),
			);
		}

		if ( self::STATE_ERROR === $statePreset ) {
			return array(
				'options'   => array(
					'wpdocs_settings'   => array_merge(
						$defaults,
						array(
							'base_url'       => 'https://example.test/kb-offline',
							'token_id'       => 'demo_tok_expired_01',
							'token_secret'   => 'demo_secret_synthetic_expired_key',
							'site_tag'       => 'wenpai-docs',
							'books'          => array( 101 ),
							'content_mode'   => Settings::CONTENT_COCOBOOK,
							'mode'           => Settings::MODE_PILOT,
							'pilot_post_ids' => array( 12, 18 ),
							'redirects'      => true,
						)
					),
					'wpdocs_state'      => array(
						'fingerprint' => array(),
						'checked'     => $ts - 300,
						'changed'     => $ts - 86400,
						'result'      => 'error',
					),
					'wpdocs_health'     => array(
						'down'      => true,
						'fails'     => 4,
						'last_fail' => $ts - 180,
						'error'     => 'HTTP 502 Bad Gateway (synthetic demo fixture)',
					),
					'wpdocs_metrics_v1' => array(
						'bindings_total'  => 2,
						'bindings_active' => 2,
						'unmatched_404'   => 5,
						'probe_ok'        => false,
						'recorded_at'     => $ts - 300,
					),
					'wpdocs_log'        => array(
						array(
							't' => $ts - 900,
							'l' => 'warn',
							'm' => '远端知识库目录索引响应超时（演示故障样例，不发起真实网络请求）。',
						),
						array(
							't' => $ts - 180,
							'l' => 'error',
							'm' => '每日变更巡检失败：HTTP 502，前台继续回退展示本地缓存副本。',
						),
					),
				),
				'bindings'  => self::sample_bindings(),
				'redirects' => self::sample_redirects(),
			);
		}

		if ( self::STATE_MULTISITE === $statePreset ) {
			return array(
				'options'   => array(
					'wpdocs_settings'   => array_merge(
						$defaults,
						array(
							'base_url'           => '',
							'content_mode'       => Settings::CONTENT_GIT,
							'mode'               => Settings::MODE_OFF,
							'git_provider'       => 'forgejo',
							'git_host_url'       => 'https://example.test/git',
							'git_token'          => 'demo_git_pat_synthetic_placeholder',
							'git_webhook_secret' => 'demo_git_hook_synthetic_placeholder',
							'git_repositories'   => array(
								1 => array(
									'username'    => 'wenpai-demo',
									'repository'  => 'subsite-handbook',
									'folder'      => 'docs',
									'branch'      => 'main',
									'post_type'   => 'post',
									'post_author' => 1,
								),
							),
							'redirects'          => true,
						)
					),
					'wpdocs_state'      => array(
						'fingerprint' => array(),
						'checked'     => $ts - 600,
						'changed'     => $ts - 3600,
						'result'      => 'unchanged',
					),
					'wpdocs_health'     => array(
						'down'  => false,
						'fails' => 0,
					),
					'wpdocs_metrics_v1' => array(
						'bindings_total'  => 3,
						'bindings_active' => 3,
						'unmatched_404'   => 0,
						'probe_ok'        => true,
						'recorded_at'     => $ts - 600,
					),
					'wpdocs_log'        => array(
						array(
							't' => $ts - 600,
							'l' => 'info',
							'm' => '文派多站点子站 Git 仓库 wenpai-demo/subsite-handbook 同步完成（12 篇 Markdown）。',
						),
					),
				),
				'bindings'  => self::sample_bindings(),
				'redirects' => self::sample_redirects(),
			);
		}

		// Default: `demo` (healthy Chinese knowledge-base portal).
		return array(
			'options'   => array(
				'wpdocs_settings'   => array_merge(
					$defaults,
					array(
						'base_url'        => 'https://wpcy.com/document',
						'token_id'        => 'demo_tok_wpdocs_01',
						'token_secret'    => 'demo_secret_synthetic_placeholder_01',
						'refresh_secret'  => 'demo_refresh_hook_synthetic_01',
						'site_tag'        => 'wenpai-docs',
						'books'           => array( 101, 102, 105 ),
						'bff_url'         => 'https://example.test/comments',
						'content_mode'    => Settings::CONTENT_COCOBOOK,
						'mode'            => Settings::MODE_ALL,
						'post_types'      => array( 'post', 'page' ),
						'new_page_prefix' => '/document/',
						'comments'        => true,
						'redirects'       => true,
					)
				),
				'wpdocs_state'      => array(
					'fingerprint' => array(
						'books'    => array( 'total' => 3, 'updated' => '2026-12-20 09:30:00' ),
						'chapters' => array( 'total' => 14, 'updated' => '2026-12-21 15:10:00' ),
						'pages'    => array( 'total' => 68, 'updated' => '2026-12-22 10:05:00' ),
					),
					'checked'     => $ts - 900,
					'changed'     => $ts - 7200,
					'result'      => 'unchanged',
				),
				'wpdocs_health'     => array(
					'down'  => false,
					'fails' => 0,
				),
				'wpdocs_metrics_v1' => array(
					'bindings_total'  => 3,
					'bindings_active' => 3,
					'unmatched_404'   => 1,
					'probe_ok'        => true,
					'recorded_at'     => $ts - 900,
				),
				'wpdocs_log'        => array(
					array(
						't' => $ts - 7200,
						'l' => 'info',
						'm' => '目录索引重建完成：3 册书目、68 篇文档页已建立本地映射。',
					),
					array(
						't' => $ts - 900,
						'l' => 'info',
						'm' => '每日变更巡检：远端指纹未变化，3 篇核心绑定校验通过。',
					),
				),
			),
			'bindings'  => self::sample_bindings(),
			'redirects' => self::sample_redirects(),
		);
	}

	/**
	 * Synthetic post-to-doc bindings rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function sample_bindings(): array {
		return array(
			array(
				'wp_post_id'     => 101,
				'wp_post_type'   => 'page',
				'docs_page_id'   => 2101,
				'docs_book_slug' => 'quickstart',
				'docs_page_slug' => 'install-guide',
				'external_id'    => 'wpcy:page:101',
				'source'         => 'manual',
				'status'         => 'active',
			),
			array(
				'wp_post_id'     => 102,
				'wp_post_type'   => 'post',
				'docs_page_id'   => 2108,
				'docs_book_slug' => 'multisite-manual',
				'docs_page_slug' => 'subsite-isolation',
				'external_id'    => 'wpcy:post:102',
				'source'         => 'slug',
				'status'         => 'active',
			),
			array(
				'wp_post_id'     => 105,
				'wp_post_type'   => 'post',
				'docs_page_id'   => 2115,
				'docs_book_slug' => 'git-workflow',
				'docs_page_slug' => 'webhook-sync',
				'external_id'    => 'wpcy:post:105',
				'source'         => 'import',
				'status'         => 'active',
			),
		);
	}

	/**
	 * Synthetic legacy URL redirect rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function sample_redirects(): array {
		return array(
			array(
				'wp_path'  => '/docs/v1/getting-started',
				'page_id'  => 2101,
				'status'   => 'matched',
				'source'   => 'manual',
				'wp_title' => '快速上手与环境要求',
			),
			array(
				'wp_path'  => '/wiki/multisite-cache',
				'page_id'  => 2108,
				'status'   => 'matched',
				'source'   => 'manual',
				'wp_title' => '文派多站点子站缓存隔离说明',
			),
			array(
				'wp_path'  => '/legacy/deprecated-xmlrpc-sync',
				'page_id'  => 0,
				'status'   => 'gone',
				'source'   => 'manual',
				'wp_title' => '已下线的旧版同步接口说明',
			),
		);
	}
}
