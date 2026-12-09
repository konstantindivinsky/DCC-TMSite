# DCC-TMSite

Toxic Masculinity storefront, Hestia-first. This branch is a **private acceptance preview**, not a production commerce system; source repository is public. No real orders, payments, customer data, or email delivery are enabled.

## Preview
PHP 8.3+; no runtime Node process or external service. Run `php -S 127.0.0.1:8080 -t public` and browse locally. See [Hestia instructions](docs/HESTIA.md). Actual product photography, prices, sample size and policies require approval. Illustrated bottles are development placeholders.

## Development
OpenSpec change: `openspec/changes/build-storefront`. Use OpenSpec proposal/spec/design/tasks before changes; run `openspec validate build-storefront --strict`. Unslop Anything project chart: `.unslop-anything/chart.md`. CI invokes pinned OpenSpec 2.3.0 and Unslop Anything 3.4.0 on the dedicated local runner via npm exec with lifecycle scripts disabled and temporary local cache. Node 22.20+ is required on the CI runner only. No global installation or Node service on Hestia. Review running pages on desktop and mobile, not only the detector. Run `bash tests/smoke.sh`.

Only dedicated locally hosted runners labeled `dcc-tmsite`. No GitHub-hosted jobs, artifact upload, SARIF upload, caches or deployment jobs. No raw research reports, renderings, screenshots, credentials, customer data or build outputs in Git. GitHub receives normal source commits and CI status/logs only. Public fork code must never run on a local runner.

## Experimental framework
The isolated `framework/` foundation targets Laravel 13 / PHP 8.3+. It is disabled by default. The candidate dependency set passed isolated boot tests and is now committed as composer.lock; repeat locked-install CI is required. Continue using the existing `public/` preview. See [framework foundation](docs/FRAMEWORK-FOUNDATION.md).
