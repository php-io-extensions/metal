<?php

declare(strict_types=1);

function computeFunction(string $body, string $arguments = 'device uint *held [[buffer(1)]]'): MTLFunction
{
    $source = "#include <metal_stdlib>\nusing namespace metal;\nkernel void run({$arguments}, uint at [[thread_position_in_grid]]) { {$body} }";
    $library = device()->newLibraryWithSourceOptionsError($source, null, $error);
    expect($library)->not->toBeNull($error['localizedDescription'] ?? '');

    return $library->newFunctionWithName('run');
}

/** The buffer's bytes, read back through a texture. */
function bufferBytes(MTLBuffer $buffer, int $length): string
{
    $texture = sharedTexture(intdiv($length, 4), 1);
    $size = new MTLSize(intdiv($length, 4), 1, 1);
    $commands = device()->newCommandQueue()->commandBuffer();
    $blit = $commands->blitCommandEncoder();
    $blit->copyFromBufferSourceOffsetSourceBytesPerRowSourceBytesPerImageSourceSizeToTextureDestinationSliceDestinationLevelDestinationOrigin($buffer, 0, $length, $length, $size, $texture, 0, 0, new MTLOrigin(0, 0, 0));
    $blit->endEncoding();
    $commands->commit();
    $commands->waitUntilCompleted();

    return textureBytes($texture, $length, new MTLRegion(new MTLOrigin(0, 0, 0), $size), 0);
}

it('makes a compute pipeline from a function and says how many threads a group holds', function (): void {
    $state = device()->newComputePipelineStateWithFunctionError(computeFunction('held[at] *= 2;'), $error);

    expect($state)->toBeInstanceOf(MTLComputePipelineState::class)
        ->and($error)->toBeNull()
        ->and($state->maxTotalThreadsPerThreadgroup())->toBeGreaterThan(0)
        ->and($state->threadExecutionWidth())->toBeGreaterThan(0)
        ->and(MTLComputePipelineState::fromPointer($state->pointer()))->toBe($state)
        ->and(MTLComputePipelineState::fromPointer(0))->toBeNull();
});

it('runs a compute pass over a buffer, with bytes given inline', function (): void {
    $state = device()->newComputePipelineStateWithFunctionError(
        computeFunction('held[at] = held[at] * 2 + add;', 'constant uint &add [[buffer(0)]], device uint *held [[buffer(1)]]'),
    );
    $held = device()->newBufferWithBytesLengthOptions(pack('V16', ...range(1, 16)), 64, MTLResourceOptions::STORAGE_MODE_SHARED);
    $commands = device()->newCommandQueue()->commandBuffer();
    $encoder = $commands->computeCommandEncoder();
    $encoder->setComputePipelineState($state);
    $encoder->setBytesLengthAtIndex(pack('V', 100), 4, 0);
    $encoder->setBufferOffsetAtIndex($held, 0, 1);
    $encoder->dispatchThreadgroupsThreadsPerThreadgroup(new MTLSize(4, 1, 1), new MTLSize(4, 1, 1));
    $encoder->endEncoding();
    $commands->commit();
    $commands->waitUntilCompleted();

    expect($commands->status())->toBe(MTLCommandBufferStatus::COMPLETED)
        ->and(array_values(unpack('V16', bufferBytes($held, 64))))->toBe(array_map(fn (int $number) => $number * 2 + 100, range(1, 16)));
});

it('reads a texture and a sampler in a compute pass', function (): void {
    $texture = sharedTexture(4, 1);
    $texture->replaceRegionMipmapLevelWithBytesBytesPerRow(new MTLRegion(new MTLOrigin(0, 0, 0), new MTLSize(4, 1, 1)), 0, "\x0A\0\0\0\x14\0\0\0\x1E\0\0\0\x28\0\0\0", 16);
    $state = device()->newComputePipelineStateWithFunctionError(computeFunction(
        'held[at] = uint(round(picture.sample(how, float2((at + 0.5) / 4.0, 0.5)).r * 255.0));',
        'device uint *held [[buffer(1)]], texture2d<float> picture [[texture(2)]], sampler how [[sampler(2)]]',
    ));
    $held = device()->newBufferWithLengthOptions(16, MTLResourceOptions::STORAGE_MODE_SHARED);
    $commands = device()->newCommandQueue()->commandBuffer();
    $encoder = $commands->computeCommandEncoder();
    $encoder->setComputePipelineState($state);
    $encoder->setBufferOffsetAtIndex($held, 0, 1);
    $encoder->setTextureAtIndex($texture, 2);
    $encoder->setSamplerStateAtIndex(device()->newSamplerStateWithDescriptor(MTLSamplerDescriptor::new()), 2);
    $encoder->dispatchThreadgroupsThreadsPerThreadgroup(new MTLSize(4, 1, 1), new MTLSize(1, 1, 1));
    $encoder->endEncoding();
    $commands->commit();
    $commands->waitUntilCompleted();

    expect(array_values(unpack('V4', bufferBytes($held, 16))))->toBe([10, 20, 30, 40]);
});

it('reads a buffer in the fragment stage of a draw', function (): void {
    $source = <<<'MSL'
        #include <metal_stdlib>
        using namespace metal;
        vertex float4 cover(uint at [[vertex_id]]) { return float4(float(at & 1) * 4.0 - 1.0, float(at >> 1) * 4.0 - 1.0, 0.0, 1.0); }
        fragment float4 shade(float4 at [[position]], device const uint *held [[buffer(1)]]) { return float4(float(held[uint(at.x)]) / 255.0, 0.0, 0.0, 1.0); }
        MSL;
    $library = device()->newLibraryWithSourceOptionsError($source, null);
    $descriptor = MTLRenderPipelineDescriptor::new();
    $descriptor->setVertexFunction($library->newFunctionWithName('cover'));
    $descriptor->setFragmentFunction($library->newFunctionWithName('shade'));
    $descriptor->colorAttachments()->objectAtIndexedSubscript(0)->setPixelFormat(MTLPixelFormat::RGBA8_UNORM);
    $texture = sharedTexture(4, 1);
    $pass = MTLRenderPassDescriptor::renderPassDescriptor();
    $color = $pass->colorAttachments()->objectAtIndexedSubscript(0);
    $color->setTexture($texture);
    $color->setLoadAction(MTLLoadAction::CLEAR);
    $color->setStoreAction(MTLStoreAction::STORE);
    $commands = device()->newCommandQueue()->commandBuffer();
    $encoder = $commands->renderCommandEncoderWithDescriptor($pass);
    $encoder->setRenderPipelineState(device()->newRenderPipelineStateWithDescriptorError($descriptor));
    $encoder->setFragmentBufferOffsetAtIndex(device()->newBufferWithBytesLengthOptions(pack('V5', 0, 10, 20, 30, 40), 20, MTLResourceOptions::STORAGE_MODE_SHARED), 4, 1);
    $encoder->drawPrimitivesVertexStartVertexCount(MTLPrimitiveType::TRIANGLE, 0, 3);
    $encoder->endEncoding();
    $commands->commit();
    $commands->waitUntilCompleted();

    expect(bin2hex(textureBytes($texture, 16, new MTLRegion(new MTLOrigin(0, 0, 0), new MTLSize(4, 1, 1)), 0)))
        ->toBe('0a0000ff140000ff1e0000ff280000ff');
});

it('refuses inline bytes shorter than their length, or at an index below zero', function (): void {
    $encoder = device()->newCommandQueue()->commandBuffer()->computeCommandEncoder();

    try {
        expect(fn () => $encoder->setBytesLengthAtIndex('abc', 8, 0))->toThrow(ValueError::class, 'must hold')
            ->and(fn () => $encoder->setBytesLengthAtIndex('abcd', 4, -1))->toThrow(ValueError::class, 'greater than or equal to 0');
    } finally {
        $encoder->endEncoding();
    }
});

it('hands compute objects out only from Metal', function (string $class): void {
    expect(fn () => new $class())->toThrow(Error::class);
})->with([MTLComputePipelineState::class, MTLComputeCommandEncoder::class]);
