<?php

declare(strict_types=1);

// Site metal-buffer-copy-range (outcome 1): a buffer-to-buffer copy whose size runs a page past either buffer's end
// makes IOGPU add a resource entry past its list's capacity, and it asserts (SIGABRT). A copy inside both buffers
// completes.

beforeEach(function (): void {
    requireProbeBuild();
    requireHardwareGpu();
});

it('refuses a buffer copy that does not fit in both buffers, which aborts the process (SIGABRT) without the refusal', function (): void {
    $code = <<<'PHP'
    $source = $device->newBufferWithLengthOptions(16, MTLResourceOptions::STORAGE_MODE_SHARED);
    $destination = $device->newBufferWithLengthOptions(16, MTLResourceOptions::STORAGE_MODE_SHARED);
    $commands = $device->newCommandQueue()->commandBuffer();
    $blit = $commands->blitCommandEncoder();
    try {
        $blit->copyFromBufferSourceOffsetToBufferDestinationOffsetSize($source, 0, $destination, 0, 4096);
    } finally {
        $blit->endEncoding();
        $commands->commit();
        $commands->waitUntilCompleted();
    }
    PHP;

    $kept = metalProbe($code, null);
    $off = metalProbe($code, 'metal-buffer-copy-range');

    expect($kept['signal'])->toBeNull()
        ->and($kept['stdout'])->toContain('REFUSED ValueError: MTLBlitCommandEncoder::copyFromBufferSourceOffsetToBufferDestinationOffsetSize(): Argument #5 ($size) must fit in both buffers from their offsets')
        ->and($off['signal'])->toBe(PROBE_SIGABRT);
});
