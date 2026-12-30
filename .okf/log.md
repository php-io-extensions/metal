# Log

## 2026-12-30

* **0.12.3**: Metal's compute. `MTLDevice::newComputePipelineStateWithFunctionError`, `MTLComputePipelineState`, `MTLCommandBuffer::computeCommandEncoder` and `MTLComputeCommandEncoder` with its pipeline, bytes, buffers, textures, samplers, dispatch and end. `MTLRenderCommandEncoder::setFragmentBufferOffsetAtIndex` too. 78 passed on Homebrew PHP 8.4 ZTS.
* **Measured on "Apple M6"**: an index below 0 given to the compute encoder's `setBufferOffsetAtIndex`, `setTextureAtIndex` or `setSamplerStateAtIndex` ends PHP with SIGSEGV, as the render encoder's did. No refusal is written for them: each needs a site in `bindings.json`.

## 2026-12-26

* Metal 0.12.2: `PHP_METAL_VERSION`, no API or behaviour change. Homebrew bottles are built on each macOS release (`extra.venusian.system.brew.bottles` is `per-release`).
* Tests: a test that needs a Metal device fails where there is none; it skipped before. A probe's child process loads the module env `METAL_PROBE_EXT` names, so `tests/Probes` runs against a build that is not installed.
* Probes and virtual machines: nine probes show a crash that happens only on a physical Apple GPU; a guest's "Apple Paravirtual device" returns from the same calls. Those probes skip in a guest (`requireHardwareGpu()`), and `tests/CommandTest.php` asserts the nine refusals on every Mac ([errors](/architecture/errors.md)). On an M1 Pro: 71 passed, 16 probes passed. In a macOS 15.7.7 guest: 71 passed on all six PHPs, 7 probes passed and 9 skipped.
* CI: one job per macOS on the `RUNNER_MACOS_*` runners, every PHP of a job built and tested inside it, modules cached by their sources, a five-minute limit on the suite, and `tests/Probes` on a probe build ([build](/runbooks/build.md)). 62 passed and 16 probe tests passed on Homebrew PHP 8.4 NTS; 62 passed on the other five.

## 2026-12-22

* Metal 0.12.1 drops `php-64bit` from `require`. PIE's platform repository offers `php`, `ext-*` and `lib-*` packages only, so PIE could not install 0.12.0. The compile-time width checks in `src/runtime.h` enforce 64-bit PHP.
* CI runs on macOS 26 only. A push to `main` reuses the `0.12.x` result for the same commit, and tag pushes start no tests.

## 2026-12-20

* Layer integration now verifies shared state through AppKit and Metal offscreen. The suite no longer waits for window visibility or presentation timestamps. Crash probes run only when selected explicitly.

* The render test checks all 64 pixels and allows partial coverage along the diagonal for different 4× sample positions. Pipeline tests check the error domain, description and exception type without depending on English messages.

* Metal 0.12.0 uses standard `offsetof` for PHP 8.6 and checks the widths of PHP integers, pointers and Metal sizes at compile time. A descriptor test round-trips a width above 32 bits.
* Pest 5 requires AppKit 0.12.x and POSI. The tap installs their test bottles per PHP series and thread mode. CI covers Sequoia and Tahoe. Version tags dispatch the [Homebrew build](runbooks/build.md).

## 2026-12-17

* **Coverage list current**: SUPPORT.md and the README badge regenerated, 194 / 1738. The instanced draws, the vertex-stage texture and sampler setters and the buffer-to-buffer blit, bound since 2026-11-06, are now ticked. No binding changed.

## 2026-12-13

* **No extension dependency**: `ZEND_MOD_REQUIRED("appkit")` and the MINIT lookups of ext-appkit's classes are gone; metal loads alone. An `NSException` is `MetalException` (the PHP `NSException` class is gone). An `NSError**` is `?array &$error` and `MTLCommandBuffer::error()` is `?array`, both `['domain', 'code', 'localizedDescription']`. `drawableSize()` / `setDrawableSize()` are `[width, height]`; any other array is a `ValueError`. `colorspace()` / `setColorspace()` are a `CGColorSpaceRef` address, `0` for none; a non-zero address of another CF type is a `TypeError`. `config.m4` links CoreFoundation and CoreGraphics for that check. ext-appkit (the layer tests' `CGColorSpace`, `CGPath` and window) and ext-posi (memory the texture tests read pixels into, replacing ext-fb) are `require-dev`; CI loads metal with no other extension. NTS and ZTS: 62 tests across 11 files, all pass but `LayerTest`'s on-screen present, which fails on both because this Mac session puts no window on screen (an ext-appkit window alone fails the same way). Probe build, ZTS: 16 probes pass. [errors](architecture/errors.md) [bindings](api/bindings.md)

## 2026-12-03

* `MTLRenderCommandEncoder::setDepthStencilState` refuses `null` (site `metal-depth-stencil-null`): Apple's G13X render context reads through nil and the process dies (SIGSEGV), though the header and the stub take an optional state. Probe build: `tests/Probes/NullObjectTest.php` 1 passed; release build, zhp: `tests/GateTest.php` 1 passed. [errors](architecture/errors.md)
* `MTLBlitCommandEncoder::copyFromBufferSourceOffsetToBufferDestinationOffsetSize` binds `copyFromBuffer:sourceOffset:toBuffer:destinationOffset:size:`, beside the three copies already bound. A copy whose offset plus size passes either buffer's length is refused (site `metal-buffer-copy-range`): a size of 4096 or more from 16-byte buffers aborts the process in IOGPU without it, while sizes to 32 and offsets past the end complete. `MTLRenderCommandEncoder::drawIndexedPrimitivesIndexCountIndexTypeIndexBufferIndexBufferOffsetInstanceCount` binds `drawIndexedPrimitives:indexCount:indexType:indexBuffer:indexBufferOffset:instanceCount:`. Probed with negative and large counts, offsets and instance counts, none crashes, so it keeps no site, as its uninstanced sibling. `tests/CommandTest.php` copies bytes between buffers at their offsets; `tests/InstancedDrawTest.php` draws through an index buffer with zero and one instance. Probe build: `tests/Probes/BufferCopyRangeTest.php` 1 passed; release build, zhp: 8 passed. [errors](architecture/errors.md)

## 2026-12-02

* `MTLRenderCommandEncoder::setVertexTextureAtIndex` and `setVertexSamplerStateAtIndex` bind `setVertexTexture:atIndex:` and `setVertexSamplerState:atIndex:`, as their fragment twins are bound. A negative index is refused, as the fragment setters' is: sites `metal-vertex-texture-index` and `metal-vertex-sampler-index`, each with its row in `tests/Probes/EncoderIndexTest.php` (refused with the site kept, SIGSEGV with it off, on a probe build). `tests/VertexTextureTest.php` clears a texture to green on the card, samples it in a vertex function and reads green where it drew. NTS and ZTS: 57 passed, 14 probes skipped; probe build: 7 passed. [bindings](api/bindings.md) [errors](architecture/errors.md)

## 2026-11-19

* `MTLRenderCommandEncoder::drawPrimitivesVertexStartVertexCountInstanceCount` binds `drawPrimitives:vertexStart:vertexCount:instanceCount:`. Zero instances leave the clear; one instance draws the triangle. NTS and ZTS: 55 passed, 12 probes skipped. The on-screen layer present was not run. [bindings](api/bindings.md)

## 2026-11-06 (1:1 pass)

* **API**: under ext-guard's audit (0 findings). `NSError**` is `?NSError &$error` (ext-appkit's `NSError`), nil is `null`; `MTLCommandBuffer::error()` is `?NSError`. An `NSException` is the PHP `NSException`; `MetalException` moved to jovian/venusian-metal. `drawableSize` is ext-appkit's `NSSize` (metal's `CGSize` is gone); `colorspace` is `?CGColorSpace`. `isBlendingEnabled()` / `isDepthWriteEnabled()`. `getBytes…(int $pixelBytes, …): void`, the string mode moved to jovian. `fromPointer()` is `?static` with no class check. `ZEND_MOD_REQUIRED("appkit")`. NTS and ZTS: 48 passed, 12 probes skipped; probe build: 12 probes pass. `LayerTest` (GUI) not run.

## 2026-11-06

* **Refusals**: a build with every check off showed which calls crash. Kept, each with a probe in `tests/Probes` and a `METAL_PROBE_OFF` site: address 0 as bytes and as the `getBytes` destination, a byte string shorter than the length, and a negative render-encoder binding index (vertex buffer, vertex/fragment bytes, fragment texture, fragment sampler). Dropped: every other non-negative check (`metal_nonnegative` is gone) and `setColorspace(0)`. `--enable-metal-probes` builds the switch. Probe build on PHP 8.4 NTS: 12 probes pass. Release build, NTS and ZTS: 41 passed, 12 skipped across Probes, Resource, Command, Device, Pipeline and Types. `LayerTest` (GUI) not run.

## 2026-10-28

* **Version**: 0.11.0 in `PHP_METAL_VERSION` (`php_metal.h`), `AGENTS.md`, README and the index; `branch-alias` `dev-main` is `0.11.x-dev`. Promoted with the Venusian 0.11 ecosystem. No API or behaviour change. Built and loaded on Homebrew PHP 8.4 NTS and ZTS: 49 passed on each.
* **Coverage**: `scripts/support.php` writes `SUPPORT.md` and the README's API badge from clang's AST dump of the macOS SDK (15.4, the floor): every method and property accessor of Metal.framework's classes, categories and protocols (Metal's objects are protocols, so protocol methods count, unlike AppKit's), of QuartzCore's CAMetalLayer, CAMetalDrawable, CAEDRMetadata and CAMetalDisplayLink, and Metal's MTL C functions, not deprecated or unavailable on macOS. Bound when a stub declares the method the selector gives (parts joined), found up the superclass and adopted-protocol graph; a renamed getter (`isDepthWriteEnabled`) also binds under its property's name. `--check` exits 1 when the list or badge is stale. 189 / 1738 (10.9%).

## 2026-10-08

Staged-window presentation and HDR: drawable timeout, transaction presents, EDR, colorspace, `CAEDRMetadata`, drawable `presentedTime` / `drawableID`, timed and paced presents. Suite 49 on Homebrew PHP 8.4 NTS and ZTS.

## 2026-10-04

Created the bundle for 0.10.0. The extension binds Metal and CAMetalLayer 1:1. The suite is 46 tests, 455 assertions, green on Homebrew PHP 8.4 NTS and ZTS. On this M1 a private buffer's `contents` pointer is not nil, and the gate's hypotenuse resolves along the main diagonal at two of four samples.
