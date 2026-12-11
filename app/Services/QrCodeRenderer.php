<?php

namespace App\Services;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\SvgWriter;

/** Renders QR codes as SVG data URIs: scalable for printing and needs no GD extension. */
class QrCodeRenderer
{
    public function dataUri(string $payload, int $size = 600): string
    {
        return (new Builder(
            writer: new SvgWriter(),
            data: $payload,
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: $size,
            margin: 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        ))->build()->getDataUri();
    }
}
