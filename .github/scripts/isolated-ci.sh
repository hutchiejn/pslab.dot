#!/usr/bin/env bash
# Run from Application on a fresh GitHub-hosted runner. No application process
# inherits the runner environment, network interface, or GitHub credentials.
set -euo pipefail
mode="${1:-}"
case "$mode" in isolation|trading|form|homepage|phpunit|browser|baseline|baseline-comparison) ;; *) echo 'Unknown CI suite' >&2; exit 2;; esac
test "${GITHUB_ACTIONS:-}" = true
test "${RUNNER_ENVIRONMENT:-}" = github-hosted
test "$(pwd -P)" = "$(realpath "$GITHUB_WORKSPACE/Application")"
test ! -e .env
test ! -e .env.testing
test ! -e bootstrap/cache/config.php

run_id="$(openssl rand -hex 16)"
printf '%s' "$run_id" > "$GITHUB_WORKSPACE/.pslab-ci-run-id"
scratch="$(mktemp -d "$RUNNER_TEMP/pslab-ci-XXXXXXXX")"
trap 'rm -f "$GITHUB_WORKSPACE/.pslab-ci-run-id"; rm -rf "$scratch"' EXIT
php_path="$(command -v php)"

# A real negative must be rejected by the guard, not a missing PHP binary.
expect_refusal() {
  local result code=0
  result="$("$@" 2>&1)" || code=$?
  [[ "$code" = 1 && "$result" = *'requires the approved Windows Sandbox runner or isolated GitHub-hosted Actions runner'* ]]
}
expect_refusal env -i PATH="$PATH" GITHUB_ACTIONS=true RUNNER_ENVIRONMENT=github-hosted GITHUB_WORKSPACE="$GITHUB_WORKSPACE" PSLAB_ISOLATED_RUN="$run_id" APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: "$php_path" tests/Isolation/preflight.php
echo 'PASS ordinary runner network rejected before application bootstrap'

sudo unshare --net -- bash -euc '
  ip link set lo up
  test "$(ip -o link show | wc -l)" -eq 1
  test -z "$(ip route show default)"
  test -z "$(ip -6 route show default)"
  exec runuser -u "$1" -- setpriv --no-new-privs env -i PATH="$2" HOME="$3" TMPDIR="$6" GITHUB_ACTIONS=true RUNNER_ENVIRONMENT=github-hosted GITHUB_WORKSPACE="$4" PSLAB_ISOLATED_RUN="$5" APP_ENV=testing APP_DEBUG=false VR_COMPLETE=true APP_KEY=base64:AQIDBAUGBwgJCgsMDQ4PEBESExQVFhcYGRobHB0eHyA= DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array SESSION_DRIVER=array LOG_CHANNEL=stderr bash -euc '"'"'
    expect_refusal() {
      local result code=0
      result="$("$@" 2>&1)" || code=$?
      [[ "$code" = 1 && "$result" = *"requires the approved Windows Sandbox runner or isolated GitHub-hosted Actions runner"* ]]
    }
    expect_refusal env PSLAB_ISOLATED_RUN=invalid php tests/Isolation/preflight.php
    expect_refusal env DB_HOST=synthetic.invalid php tests/Isolation/preflight.php
    expect_refusal env DB_DATABASE=synthetic-unsafe.sqlite php tests/Isolation/preflight.php
    php tests/Isolation/preflight.php
    echo "PASS missing authorization and unsafe database configuration rejected"
    case "$1" in
      isolation)
        php vendor/bin/phpunit --do-not-cache-result tests/Isolation/BoundaryProbeTest.php tests/Isolation/DatabaseBoundaryProbeTest.php tests/Isolation/ExternalBoundaryProbeTest.php tests/Isolation/PrivateResourcesProbeTest.php
        ;;
      trading)
        php vendor/bin/phpunit --do-not-cache-result --filter test_reuses_existing_terminal_event_for_duplicate_alert_id
        ;;
      baseline)
        php vendor/bin/phpunit --do-not-cache-result
        ;;
      baseline-comparison)
        failed=0
        php vendor/bin/phpunit --do-not-cache-result tests/Isolation/QueueBoundaryProbeTest.php tests/Isolation/Laravel11CompatibilityTest.php tests/Isolation/UpgradeCompatibilityTest.php || failed=1
        npm run build
        for script in Phase13MultiTargetReviewTest BotDetailsSidebarTest BotListMetricsTest DashboardTradingTest TradingExecutionTest; do
          echo "::group::$script"
          node "tests/Browser/$script.mjs" || failed=1
          echo "::endgroup::"
        done
        exit "$failed"
        ;;
      phpunit)
        failed=0
        php vendor/bin/phpunit --do-not-cache-result --filter "ImpersonationRouteSecurityTest|PublicBotCopierPrivacyTest|UserExchangeAccountControllerTest" || failed=1
        php vendor/bin/phpunit --do-not-cache-result tests/Isolation/QueueBoundaryProbeTest.php tests/Isolation/Laravel11CompatibilityTest.php tests/Isolation/UpgradeCompatibilityTest.php || failed=1
        php vendor/bin/phpunit --do-not-cache-result || failed=1
        exit "$failed"
        ;;
      form)
        npm run build
        node tests/Browser/AdminPlanVisibilityTest.mjs --ci --plan-crud
        ;;
      homepage)
        php vendor/bin/phpunit --do-not-cache-result --filter "MarketplaceAvailabilityControlTest::test_navigation_markup_follows_authoritative_availability_result"
        node tests/Browser/AdminPlanVisibilityTest.mjs --ci
        ;;
      browser)
        npm run build
        failed=0
        # Standalone scripts, not a Playwright Test runner suite.
        for script in BotRiskConsentModalTest GatewayCredentialVisibilityTest MetaPixelFunnelTest PurchaseSuccessTrackingTest ThemePreferenceTest BlogArticleEditorTest Phase13ExecutionTargetCompatibilityTest Phase13MultiTargetReviewTest BotDetailsSidebarTest BotListMetricsTest DashboardTradingTest TradingExecutionTest; do
          echo "::group::$script"
          node "tests/Browser/$script.mjs" || failed=1
          echo "::endgroup::"
        done
        exit "$failed"
        ;;
    esac
  '"'"' _ "$7"
' _ "$(id -un)" "$PATH" "$HOME" "$GITHUB_WORKSPACE" "$run_id" "$scratch" "$mode"
