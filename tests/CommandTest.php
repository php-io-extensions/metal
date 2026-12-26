<?php

declare(strict_types=1);

it('clears a texture in a render pass and reads the pixel back', function (): void {
    $texture = sharedTexture(2, 2);
    $pass = MTLRenderPassDescriptor::renderPassDescriptor();
    $color = $pass->colorAttachments()->objectAtIndexedSubscript(0);
    $color->setTexture($texture);
    $color->setLoadAction(MTLLoadAction::CLEAR);
    $color->setClearColor(new MTLClearColor(0.0, 1.0, 0.0, 1.0));
    $color->setStoreAction(MTLStoreAction::STORE);

    $commands = device()->newCommandQueue()->commandBuffer();
    $commands->renderCommandEncoderWithDescriptor($pass)->endEncoding();
    $commands->commit();
    $commands->waitUntilCompleted();

    expect($commands->status())->toBe(MTLCommandBufferStatus::COMPLETED)
        ->and($commands->error())->toBeNull()
        ->and(bin2hex(textureBytes($texture, 4, new MTLRegion(new MTLOrigin(1, 1, 0), new MTLSize(1, 1, 1)), 0)))->toBe('00ff00ff');
});

it('refuses vertex bytes shorter than the length given', function (): void {
    $texture = sharedTexture(2, 2);
    $pass = MTLRenderPassDescriptor::renderPassDescriptor();
    $pass->colorAttachments()->objectAtIndexedSubscript(0)->setTexture($texture);
    $encoder = device()->newCommandQueue()->commandBuffer()->renderCommandEncoderWithDescriptor($pass);

    try {
        expect(fn () => $encoder->setVertexBytesLengthAtIndex('abc', 8, 0))->toThrow(ValueError::class, 'must hold');
    } finally {
        $encoder->endEncoding();
    }
});

it('refuses a negative binding index and a null depth-stencil state on a render encoder', function (Closure $call, string $message): void {
    $pass = MTLRenderPassDescriptor::renderPassDescriptor();
    $pass->colorAttachments()->objectAtIndexedSubscript(0)->setTexture(sharedTexture(2, 2));
    $encoder = device()->newCommandQueue()->commandBuffer()->renderCommandEncoderWithDescriptor($pass);
    try {
        expect(fn () => $call($encoder))->toThrow(ValueError::class, $message);
    } finally {
        $encoder->endEncoding();
    }
})->with([
    'vertex buffer' => [fn (MTLRenderCommandEncoder $encoder) => $encoder->setVertexBufferOffsetAtIndex(device()->newBufferWithLengthOptions(16, MTLResourceOptions::STORAGE_MODE_SHARED), 0, -1), 'setVertexBufferOffsetAtIndex(): Argument #3 ($index) must be greater than or equal to 0'],
    'vertex bytes' => [fn (MTLRenderCommandEncoder $encoder) => $encoder->setVertexBytesLengthAtIndex('abcd', 4, -1), 'setVertexBytesLengthAtIndex(): Argument #3 ($index) must be greater than or equal to 0'],
    'fragment bytes' => [fn (MTLRenderCommandEncoder $encoder) => $encoder->setFragmentBytesLengthAtIndex('abcd', 4, -1), 'setFragmentBytesLengthAtIndex(): Argument #3 ($index) must be greater than or equal to 0'],
    'vertex texture' => [fn (MTLRenderCommandEncoder $encoder) => $encoder->setVertexTextureAtIndex(sharedTexture(), -1), 'setVertexTextureAtIndex(): Argument #2 ($index) must be greater than or equal to 0'],
    'vertex sampler' => [fn (MTLRenderCommandEncoder $encoder) => $encoder->setVertexSamplerStateAtIndex(null, -1), 'setVertexSamplerStateAtIndex(): Argument #2 ($index) must be greater than or equal to 0'],
    'fragment texture' => [fn (MTLRenderCommandEncoder $encoder) => $encoder->setFragmentTextureAtIndex(sharedTexture(), -1), 'setFragmentTextureAtIndex(): Argument #2 ($index) must be greater than or equal to 0'],
    'fragment sampler' => [fn (MTLRenderCommandEncoder $encoder) => $encoder->setFragmentSamplerStateAtIndex(null, -1), 'setFragmentSamplerStateAtIndex(): Argument #2 ($index) must be greater than or equal to 0'],
    'depth-stencil state' => [fn (MTLRenderCommandEncoder $encoder) => $encoder->setDepthStencilState(null), 'setDepthStencilState(): Argument #1 ($state) must not be null'],
]);

it('refuses a buffer copy that does not fit in both buffers', function (): void {
    $source = device()->newBufferWithLengthOptions(16, MTLResourceOptions::STORAGE_MODE_SHARED);
    $destination = device()->newBufferWithLengthOptions(16, MTLResourceOptions::STORAGE_MODE_SHARED);
    $commands = device()->newCommandQueue()->commandBuffer();
    $blit = $commands->blitCommandEncoder();
    try {
        expect(fn () => $blit->copyFromBufferSourceOffsetToBufferDestinationOffsetSize($source, 0, $destination, 0, 4096))
            ->toThrow(ValueError::class, 'Argument #5 ($size) must fit in both buffers from their offsets');
    } finally {
        $blit->endEncoding();
    }
});

it('copies a texture through a buffer and back', function (): void {
    $source = sharedTexture(4, 2);
    $bytes = random_bytes(32);
    $region = new MTLRegion(new MTLOrigin(0, 0, 0), new MTLSize(4, 2, 1));
    $source->replaceRegionMipmapLevelWithBytesBytesPerRow($region, 0, $bytes, 16);
    $buffer = device()->newBufferWithLengthOptions(32, MTLResourceOptions::STORAGE_MODE_SHARED);
    $copy = sharedTexture(4, 2);

    $commands = device()->newCommandQueue()->commandBuffer();
    $blit = $commands->blitCommandEncoder();
    $blit->copyFromTextureSourceSliceSourceLevelSourceOriginSourceSizeToBufferDestinationOffsetDestinationBytesPerRowDestinationBytesPerImage($source, 0, 0, new MTLOrigin(0, 0, 0), new MTLSize(4, 2, 1), $buffer, 0, 16, 32);
    $blit->copyFromBufferSourceOffsetSourceBytesPerRowSourceBytesPerImageSourceSizeToTextureDestinationSliceDestinationLevelDestinationOrigin($buffer, 0, 16, 32, new MTLSize(4, 2, 1), $copy, 0, 0, new MTLOrigin(0, 0, 0));
    $blit->endEncoding();
    $commands->commit();
    $commands->waitUntilCompleted();

    expect(textureBytes($copy, 16, $region, 0))->toBe($bytes);
});

it('copies bytes from one buffer into another at their offsets', function (): void {
    $source = device()->newBufferWithBytesLengthOptions('abcdefghijklmnop', 16, MTLResourceOptions::STORAGE_MODE_SHARED);
    $destination = device()->newBufferWithBytesLengthOptions(str_repeat('.', 16), 16, MTLResourceOptions::STORAGE_MODE_SHARED);
    $read = sharedTexture(4, 1);

    $commands = device()->newCommandQueue()->commandBuffer();
    $blit = $commands->blitCommandEncoder();
    $blit->copyFromBufferSourceOffsetToBufferDestinationOffsetSize($source, 4, $destination, 8, 8);
    $blit->copyFromBufferSourceOffsetSourceBytesPerRowSourceBytesPerImageSourceSizeToTextureDestinationSliceDestinationLevelDestinationOrigin($destination, 0, 16, 16, new MTLSize(4, 1, 1), $read, 0, 0, new MTLOrigin(0, 0, 0));
    $blit->endEncoding();
    $commands->commit();
    $commands->waitUntilCompleted();

    expect($commands->status())->toBe(MTLCommandBufferStatus::COMPLETED)
        ->and(textureBytes($read, 16, new MTLRegion(new MTLOrigin(0, 0, 0), new MTLSize(4, 1, 1)), 0))->toBe('........efghijkl');
});
