<?php

declare(strict_types=1);

/** A vertex function that colors the whole target with what it samples from texture 0 through sampler 0. */
const VERTEX_TEXTURE_MSL = <<<'MSL'
#include <metal_stdlib>
using namespace metal;

struct VertexOut { float4 position [[position]]; float4 color; };

vertex VertexOut sampled_vertex(uint vid [[vertex_id]], texture2d<float> source [[texture(0)]], sampler point [[sampler(0)]])
{
    VertexOut out;
    out.position = float4(vid == 1 ? 3.0 : -1.0, vid == 2 ? 3.0 : -1.0, 0.0, 1.0);
    out.color = source.sample(point, float2(0.5, 0.5), level(0));
    return out;
}

fragment float4 sampled_fragment(VertexOut in [[stage_in]])
{
    return in.color;
}
MSL;

/** A 4×4 texture cleared to opaque green on the card. */
function greenTexture(MTLCommandBuffer $commands): MTLTexture
{
    $texture = sharedTexture(4, 4);
    $pass = MTLRenderPassDescriptor::renderPassDescriptor();
    $color = $pass->colorAttachments()->objectAtIndexedSubscript(0);
    $color->setTexture($texture);
    $color->setLoadAction(MTLLoadAction::CLEAR);
    $color->setClearColor(new MTLClearColor(0.0, 1.0, 0.0, 1.0));
    $color->setStoreAction(MTLStoreAction::STORE);
    $commands->renderCommandEncoderWithDescriptor($pass)->endEncoding();

    return $texture;
}

it('hands a texture and a sampler to the vertex stage', function (): void {
    $library = device()->newLibraryWithSourceOptionsError(VERTEX_TEXTURE_MSL, null);
    $descriptor = MTLRenderPipelineDescriptor::new();
    $descriptor->setVertexFunction($library->newFunctionWithName('sampled_vertex'));
    $descriptor->setFragmentFunction($library->newFunctionWithName('sampled_fragment'));
    $descriptor->colorAttachments()->objectAtIndexedSubscript(0)->setPixelFormat(MTLPixelFormat::RGBA8_UNORM);
    $pipeline = device()->newRenderPipelineStateWithDescriptorError($descriptor);
    $samplerDescriptor = MTLSamplerDescriptor::new();
    $samplerDescriptor->setMinFilter(MTLSamplerMinMagFilter::NEAREST);
    $samplerDescriptor->setMagFilter(MTLSamplerMinMagFilter::NEAREST);
    $sampler = device()->newSamplerStateWithDescriptor($samplerDescriptor);

    $commands = device()->newCommandQueue()->commandBuffer();
    $source = greenTexture($commands);
    $target = sharedTexture(8, 8);
    $pass = MTLRenderPassDescriptor::renderPassDescriptor();
    $color = $pass->colorAttachments()->objectAtIndexedSubscript(0);
    $color->setTexture($target);
    $color->setLoadAction(MTLLoadAction::CLEAR);
    $color->setClearColor(new MTLClearColor(0.0, 0.0, 0.0, 1.0));
    $color->setStoreAction(MTLStoreAction::STORE);
    $encoder = $commands->renderCommandEncoderWithDescriptor($pass);
    $encoder->setRenderPipelineState($pipeline);
    $encoder->setVertexTextureAtIndex($source, 0);
    $encoder->setVertexSamplerStateAtIndex($sampler, 0);
    $encoder->drawPrimitivesVertexStartVertexCount(MTLPrimitiveType::TRIANGLE, 0, 3);
    $encoder->endEncoding();
    $commands->commit();
    $commands->waitUntilCompleted();

    $pixels = textureBytes($target, 32, new MTLRegion(new MTLOrigin(0, 0, 0), new MTLSize(8, 8, 1)), 0);

    expect($commands->status())->toBe(MTLCommandBufferStatus::COMPLETED)
        ->and(bin2hex(substr($pixels, (4 * 8 + 4) * 4, 4)))->toBe('00ff00ff');
});
