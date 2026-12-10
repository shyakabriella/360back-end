<?php

namespace App\Modules\QrCode\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrImageService
{
    public function __construct(
        private QrTokenService $tokens
    ) {}

    public function svg(string $token): string
    {
        $url = $this->tokens->customerUrl($token);

        $renderer = new ImageRenderer(
            new RendererStyle(
                (int) config('table_qr.image_size', 600),
                (int) config('table_qr.image_margin', 4)
            ),
            new SvgImageBackEnd
        );

        return (new Writer($renderer))
            ->writeString($url);
    }
}
