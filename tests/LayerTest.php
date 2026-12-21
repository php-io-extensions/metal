<?php

declare(strict_types=1);

it('configures a layer for the device', function (): void {
    $layer = CAMetalLayer::layer();
    $layer->setDevice(device());
    $layer->setPixelFormat(MTLPixelFormat::BGRA8_UNORM);
    $layer->setFramebufferOnly(false);
    $layer->setDrawableSize([320.0, 240.0]);
    $layer->setDisplaySyncEnabled(false);
    $layer->setMaximumDrawableCount(2);
    $layer->setContentsScale(2.0);

    expect($layer->device())->toBe(device())
        ->and($layer->pixelFormat())->toBe(MTLPixelFormat::BGRA8_UNORM)
        ->and($layer->framebufferOnly())->toBeFalse()
        ->and($layer->drawableSize())->toBe([320.0, 240.0])
        ->and($layer->displaySyncEnabled())->toBeFalse()
        ->and($layer->maximumDrawableCount())->toBe(2)
        ->and($layer->contentsScale())->toBe(2.0)
        ->and(CAMetalLayer::fromPointer($layer->pointer()))->toBe($layer);
});

it('shares the same layer with AppKit by address', function (): void {
    $metal = CAMetalLayer::layer();
    $layer = CALayer::fromPointer($metal->pointer());

    $metal->setContentsScale(2.0);
    expect($layer->contentsScale())->toBe(2.0);

    $layer->setContentsScale(1.0);
    expect($metal->contentsScale())->toBe(1.0);
});

it('sets the drawable timeout, transaction presents, EDR, colorspace and EDR metadata', function (): void {
    $layer = CAMetalLayer::layer();

    $layer->setAllowsNextDrawableTimeout(false);
    $layer->setPresentsWithTransaction(true);
    $layer->setWantsExtendedDynamicRangeContent(true);
    $layer->setEDRMetadata(CAEDRMetadata::HDR10MetadataWithMinLuminanceMaxLuminanceOpticalOutputScale(0.005, 1000.0, 100.0));

    expect($layer->allowsNextDrawableTimeout())->toBeFalse()
        ->and($layer->presentsWithTransaction())->toBeTrue()
        ->and($layer->wantsExtendedDynamicRangeContent())->toBeTrue()
        ->and($layer->EDRMetadata())->toBeInstanceOf(CAEDRMetadata::class)
        ->and(CAEDRMetadata::HLGMetadata())->toBeInstanceOf(CAEDRMetadata::class)
        ->and($layer->colorspace())->toBe(0);

    $layer->setEDRMetadata(null);
    expect($layer->EDRMetadata())->toBeNull();
});

it('takes a CGColorSpace by its address', function (): void {
    $layer = CAMetalLayer::layer();
    $space = CGColorSpace::createWithName(kCGColorSpaceSRGB);

    $layer->setColorspace($space->pointer());

    expect($layer->colorspace())->toBe($space->pointer());
    $layer->setColorspace(0);
    expect($layer->colorspace())->toBe(0);
});

it('refuses the address of a CF object that is not a colour space', function (): void {
    $path = CGPath::createMutable();

    CAMetalLayer::layer()->setColorspace($path->pointer());
})->throws(TypeError::class, 'must be the address of a CGColorSpace');

it('refuses a drawable size that is not [width, height]', function (): void {
    CAMetalLayer::layer()->setDrawableSize(['width' => 1.0, 'height' => 2.0]);
})->throws(ValueError::class, 'must be [width, height]');
