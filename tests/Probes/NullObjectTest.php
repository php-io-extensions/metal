<?php

declare(strict_types=1);

// Site metal-depth-stencil-null (outcome 1): setDepthStencilState(null) reaches the render encoder as nil, and Apple's
// G13X render context reads through it (EXC_BAD_ACCESS at address 0x48, SIGSEGV).

beforeEach(function (): void {
    requireProbeBuild();
    requireHardwareGpu();
});

it('refuses a null depth-stencil state, which the render encoder reads through (SIGSEGV) without the refusal', function (): void {
    $code = "\$encoder = renderEncoder(\$device);\ntry {\n    \$encoder->setDepthStencilState(null);\n} finally {\n    \$encoder->endEncoding();\n}";

    $kept = metalProbe($code, null);
    $off = metalProbe($code, 'metal-depth-stencil-null');

    expect($kept['signal'])->toBeNull()
        ->and($kept['stdout'])->toContain('REFUSED ValueError: MTLRenderCommandEncoder::setDepthStencilState(): Argument #1 ($state) must not be null')
        ->and($off['signal'])->toBeIn([PROBE_SIGSEGV, PROBE_SIGBUS]);
});
