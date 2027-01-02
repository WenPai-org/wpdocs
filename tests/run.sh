#!/usr/bin/env bash
# Local Redirect checks (no WordPress bootstrap).
#   bash tests/run.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

echo "== php -l =="
fail=0
while IFS= read -r f; do
	if ! php -l "$f"; then
		fail=1
	fi
done < <(find . -name '*.php' -not -path './lib/wenpai-admin-ui/*' -not -path './vendor/*' | sort)
if [[ "$fail" -ne 0 ]]; then
	echo "php -l failed" >&2
	exit 1
fi

echo "== Redirect unit tests (no WP) =="
php tests/RedirectPathTest.php

echo "== Admin canonical URL tests (no WP) =="
php tests/AdminUrlTest.php

echo "== Bind resolve-batch unit tests (no WP) =="
php tests/BindResolveDraftTest.php

echo "== Publish probe unit tests (no WP) =="
php tests/PublishProbeTest.php

echo "== HttpSource safe HTTP unit tests (no WP) =="
php tests/HttpSourceTest.php

echo "== BookStack client unit tests (no WP) =="
php tests/BookStackClientTest.php

echo "== Bind suggest unit tests (no WP) =="
php tests/BindSuggestTest.php

echo "== Bind remote meta unit tests (no WP) =="
php tests/BindRemoteMetaTest.php

echo "== Catalog index TTL unit tests (no WP) =="
php tests/CatalogIndexTtlTest.php

echo "== Bind drift check unit tests (no WP) =="
php tests/BindDriftCheckTest.php

echo "== Metrics unit tests (no WP) =="
php tests/MetricsTest.php

echo "== BookStack fixture (VCR) tests (no WP) =="
php tests/BookStackFixturesTest.php

echo "== Multi-provider Git unit tests (no WP) =="
php tests/GitProviderTest.php

echo "== WPMind integration unit tests (no WP) =="
php tests/WPMindIntegrationTest.php

echo "== Multisite cache isolation & wpdocs/status Ability tests (no WP) =="
php tests/unit-wpdocs-multisite-cache.php

echo "== WenPai L0 suite contracts & v0.15.0 help tests (no WP) =="
php tests/SuiteL0ContractsTest.php

echo "== PluginCore updater & EcoServiceGuard tests (no WP) =="
php tests/PluginCoreAdoptionTest.php

echo "== Wave 2 release hygiene, PHP 8.0 lock, i18n & Cron cleanup tests (no WP) =="
php tests/Wave2ReleaseHygieneTest.php

echo "== Bundled symfony/yaml security & GIW parser tests (no WP) =="
php tests/YamlSecurityTest.php

echo "== Golden Template v0.16.2 Multisite M2, Telemetry, Demo & Tushuo tests (no WP) =="
php tests/unit-golden-template-v0162.php

echo "== Admin zero-sync-HTTP performance & UI hygiene tests (no WP) =="
php tests/AdminZeroSyncHttpTest.php

echo "== Wave 7 declarative S2 unlock gate tests (no WP) =="
php tests/Wave7UnlockGateTest.php

echo "== Bisheng v1.0 declarative slots, comments block & JS syntax checks (no WP) =="
node --check assets/comments-block.js
php tests/BishengContractTest.php

echo "== Release audit fixes (PHP 8.0 guard, WD-01 XSS+slash, WD-02 safe HTTP, WD-03 multisite) =="
php tests/ReleaseAudit20270102Test.php

echo "== dry-run must not persist =="
# Listener::dry_run body (until the next method) must not call hit() or log_unmatched().
dry_body="$(awk '
	/function dry_run\(/ {grab=1}
	grab {print}
	grab && /^	public static function / && !/function dry_run\(/ {exit}
' src/Redirect/Listener.php)"
if echo "$dry_body" | grep -E 'Repository::(hit|log_unmatched)\('; then
	echo "dry-run writes hits or unmatched rows" >&2
	exit 1
fi
echo "ok dry-run has no hit/log_unmatched"

echo "== resolve-batch plan must not persist =="
if grep -E '^[^/*]*Repository::(upsert|apply_slug_drafts)\(' src/Bind/ResolveDraft.php src/Bind/Slug.php; then
	echo "ResolveDraft/Slug writes bindings" >&2
	exit 1
fi
echo "ok ResolveDraft/Slug have no upsert"

echo "== resolve-batch REST writes only when apply =="
batch_body="$(awk '
	/function resolve_batch\(/ {grab=1}
	grab {print}
	grab && /^	(public|private) static function / && !/function resolve_batch\(/ {exit}
' src/Rest/Controller.php)"
if ! echo "$batch_body" | grep -q 'BindRepo::apply_slug_drafts'; then
	echo "resolve_batch missing apply_slug_drafts" >&2
	exit 1
fi
if ! echo "$batch_body" | grep -q 'if ( \$apply )'; then
	echo "resolve_batch missing apply gate" >&2
	exit 1
fi
# apply_slug_drafts must sit inside the apply branch (between if ($apply) and its closing brace).
apply_block="$(echo "$batch_body" | awk '
	/if \( \$apply \) \{/ {grab=1}
	grab {print; depth += gsub(/\{/,"{") - gsub(/\}/,"}") ; if (grab && depth==0) exit}
')"
if ! echo "$apply_block" | grep -q 'BindRepo::apply_slug_drafts'; then
	echo "apply_slug_drafts is not inside if ( \$apply )" >&2
	exit 1
fi
echo "ok resolve_batch upserts only when apply"

echo "== publish probes must not persist body =="
if grep -E 'update_option|add_option|delete_option|wp_remote_retrieve_body|wp_remote_get\(' src/Publish/*.php; then
	echo "Publish wrote options or fetched a GET body" >&2
	exit 1
fi
if ! grep -q '/cocobook/sitemap.xml' src/Publish/Probe.php; then
	echo "sitemap path /cocobook/sitemap.xml missing" >&2
	exit 1
fi
if ! grep -q 'wp_remote_head' src/Publish/HttpSource.php; then
	echo "HttpSource missing wp_remote_head" >&2
	exit 1
fi
status_body="$(awk '
	/function status\(/ {grab=1}
	grab {print}
	grab && /^	public static function / && !/function status\(/ {exit}
' src/Rest/Controller.php)"
if ! echo "$status_body" | grep -q 'HttpSource::status'; then
	echo "GET /status missing HttpSource::status" >&2
	exit 1
fi
if ! echo "$status_body" | grep -q 'Probe::failed_status'; then
	echo "GET /status missing Probe::failed_status fallback" >&2
	exit 1
fi
if ! echo "$status_body" | grep -q 'catch ( Throwable'; then
	echo "GET /status missing Throwable catch" >&2
	exit 1
fi
if ! echo "$status_body" | grep -q 'Metrics::snapshot'; then
	echo "GET /status missing Metrics::snapshot" >&2
	exit 1
fi
echo "ok publish HEAD-only, no option writes"

echo "== Prototype generator freshness check =="
php prototypes/wpdocs/build.php --check

echo "ALL PASS"
