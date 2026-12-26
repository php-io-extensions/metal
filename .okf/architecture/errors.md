---
type: Module
title: Errors
description: An NSError comes back by reference as an array of its domain, code and description; an NSException becomes MetalException. The kept refusals, each with a probe, are ValueError.
resource: src/runtime.m
tags: [metal, errors]
status: draft
generated: { by: claude/fable-5.2, at: 2026-12-26T16:00:00Z }
sources:
  - id: runtime
    resource: src/runtime.m
    title: metal_nserror_new and METAL_BEGIN
  - id: module
    resource: src/metal.m
    title: METAL_ERROR_MODE
---

# Overview

An `NSError**` is a by-reference `?array &$error` parameter in native position. The error Metal reports goes there as `['domain' => string, 'code' => int, 'localizedDescription' => string]`, also beside a non-nil result (a compiler warning). No error is `null`. `MTLCommandBuffer::error()` is `?array` of the same shape. The error is copied, not handed out by address: Metal's errors are autoreleased, so an address would outlive the object. metal uses no other extension's `NSError` class. Throwing on an `NSError` is the caller's choice.[^runtime]

`METAL_BEGIN` / `METAL_END` wrap every binding body in an autorelease pool and a `@try`. An `NSException` becomes `MetalException` (final, extends `Exception`) with message `"<name>: <reason>"`. A pipeline descriptor without a vertex function is one: Metal raises it, under `METAL_ERROR_MODE=1`, instead of returning an `NSError`.

Metal aborts the process for some descriptor mistakes (`vertexFunction must not be nil`) unless `METAL_ERROR_MODE=1`, which reports them as `NSException`. MINIT sets that variable when the process has not set it.[^module]

# Kept refusals

A refusal is kept only where a probe build shows the native call crash without it. Each site reads `if (!METAL_PROBE_OFF("<id>") && (<check>))` and carries `/* binding:<id> */` on its throw line. A build configured with `--enable-metal-probes` (`METAL_CONFIGURE` in `install-macos.sh`) defines the constant `METAL_PROBES`, and env `METAL_PROBE_OFF=<id>` turns that one site off. `tests/Probes` runs each call in a child PHP with the site on and off. Never ship a probe build.

| Site | Call | Without the check |
|---|---|---|
| `metal-null-address` | `string\|int` bytes given as address `0` (`newBufferWithBytesLengthOptions`, `replaceRegionMipmapLevelWithBytesBytesPerRow`) | SIGSEGV: Metal reads NULL |
| `metal-destination-null-address` | `getBytesBytesPerRowFromRegionMipmapLevel` destination `0` | SIGSEGV: Metal writes NULL |
| `metal-bytes-length` | a `string\|int` byte string shorter than the call's byte count | SIGSEGV under libgmalloc: Metal reads past the string |
| `metal-shader-bytes-length` | `setVertexBytes` / `setFragmentBytes` string shorter than `$length` | SIGSEGV under libgmalloc |
| `metal-vertex-buffer-index` | `setVertexBufferOffsetAtIndex` index below 0 | SIGSEGV: the encoder writes its binding table at NSUIntegerMax |
| `metal-shader-bytes-index` | `setVertexBytes` / `setFragmentBytes` index below 0 | SIGSEGV |
| `metal-vertex-texture-index` | `setVertexTextureAtIndex` index below 0 | SIGSEGV |
| `metal-vertex-sampler-index` | `setVertexSamplerStateAtIndex` index below 0 | SIGSEGV |
| `metal-fragment-texture-index` | `setFragmentTextureAtIndex` index below 0 | SIGSEGV |
| `metal-fragment-sampler-index` | `setFragmentSamplerStateAtIndex` index below 0 | SIGSEGV |
| `metal-depth-stencil-null` | `setDepthStencilState` given `null` | SIGSEGV: Apple's G13X render context reads through nil (`EXC_BAD_ACCESS` at `0x48` in `-[AGXG13XFamilyRenderContext setDepthStencilState:]`) |
| `metal-buffer-copy-range` | `copyFromBufferSourceOffsetToBufferDestinationOffsetSize` whose offset plus size passes either buffer's length | SIGABRT: IOGPU asserts in `_ioGPUResourceListAddResourceEntry` once the size runs a page past the end |

The eight sites from `metal-vertex-buffer-index` to `metal-buffer-copy-range` crash in Metal's code for a physical Apple GPU (measured on "Apple M1 Pro", 2026-12-26). In a virtual machine's guest the device is "Apple Paravirtual device", and the same nine calls return with the check off (measured in a macOS 15.7.7 guest). Their probes (`BufferCopyRangeTest`, `EncoderIndexTest`, `NullObjectTest`) call `requireHardwareGpu()`, which skips them where `sysctl kern.hv_vmm_present` is 1; the refusals themselves are asserted on every Mac in `tests/CommandTest.php`. The other sites fault in Metal's CPU-side copy on either device, and their probes run everywhere.

Any other address is trusted. Every other integer reaches Metal as `(NSUInteger)`, negative ones included: Metal takes the value, or raises an `NSException` (under `METAL_ERROR_MODE=1`) that becomes `MetalException`. A positive index past Metal's limit (1000) does not crash the encoder; only the wrapped negative one does. `setColorspace(0)` is a NULL `CGColorSpaceRef`, which Core Animation takes.

Two checks are argument types, not kept refusals, and carry no site: they take the place of the class checks the parameters had when they were ext-appkit objects. `setColorspace()` reads the CF type ID at a non-zero address and throws `TypeError` unless it is a `CGColorSpace` (`metal_cf_from_address`), so a `CGColor` or `CGPath` address is not handed to Core Animation as a colour space; an address that holds no CF object at all is trusted, as every address is. `setDrawableSize()` throws `ValueError` unless it is given exactly `[width, height]`, both numbers (`metal_cgsize_from`).

`metal_region_span` sizes the bytes `replaceRegion…` reads from a string. A region height below 0, or a `$bytesPerRow` times height past `SIZE_MAX`, throws `ValueError`: the size would wrap, and the length check would pass a short string. `getBytes…` writes to an address only, trusted to have room.

[^runtime]: metal_nserror_new and METAL_BEGIN
[^module]: METAL_ERROR_MODE
