---
type: Runbook
title: Build, install, test
description: install-macos.sh into php84 and zhp, then the Pest suite.
resource: install-macos.sh
tags: [build, macos, pest]
status: draft
generated: { by: grok/4.7, at: 2026-10-04T22:46:00-04:00 }
sources:
  - id: installer
    resource: install-macos.sh
    title: install-macos.sh
  - id: config
    resource: config.m4
    title: config.m4
---

# Overview

`bash install-macos.sh` builds in a temp copy (the checkout stays clean) for Homebrew php@8.4 (NTS, `php84`) and php@8.4-zts (`zhp`). It installs `metal.so` into each `extension_dir`, ad-hoc signs it, and writes `30-metal.ini`. Other PHPs: pass the binaries as arguments.[^installer]

`config.m4` writes each `.m` rule itself (`-x objective-c -fno-objc-arc -fobjc-exceptions`) because `PHP_ADD_SOURCES` only knows `.c`/`.s`/`.S`/`.cpp`. It links Foundation, CoreFoundation, CoreGraphics (a `CGColorSpaceRef` address is checked by CF type ID), Metal, QuartzCore, and objc, and no other PHP extension.[^config]

```bash
php84 --ri metal && zhp --ri metal
php84 "$(command -v composer)" install
php84 -d memory_limit=128M vendor/bin/pest
zhp -d memory_limit=128M vendor/bin/pest
rm -rf vendor composer.lock .phpunit.cache
```

Both Pest 5 suites must exit 0. Load ext-posi for GPU pixel readback and ext-appkit for offscreen layer and color space tests. Both extensions are required for testing. The tap installs matching bottles from `require-dev` for each PHP. A test that needs a Metal device fails, by name, where there is none. The default suite excludes crash probes. Run `vendor/bin/pest tests/Probes` explicitly on a separate probe build; a probe's child process loads the `.so` env `METAL_PROBE_EXT` names, else the one in the PHP's `extension_dir`.

CI (`.github/workflows/ci.yml`, `.github/scripts/cells.sh`) is one job per macOS on the runner its `RUNNER_MACOS_15`, `RUNNER_MACOS_26` or `RUNNER_MACOS_27` variable names: Sequoia builds and tests all six PHPs, Tahoe and Golden Gate one each. Each job checks the module loads with no other extension, installs ext-appkit and ext-posi from the tap, and runs `tests/Probes` on a probe build of its first PHP.

Pushing a `v*` tag dispatches a build to `php-io-extensions/homebrew-tap` using `BREW_DISPATCH_TOKEN`. `extra.venusian.system.brew.bottles` is `per-release` in `composer.json`, so the tap builds and tests bottles on each macOS release it lists, for PHP 8.4, 8.5 and 8.6, both NTS and ZTS.

The gate test draws a stencil-then-cover triangle into a 4× target, resolves it, blits through a buffer, and reads the pixels back.

[^installer]: install-macos.sh
[^config]: config.m4
