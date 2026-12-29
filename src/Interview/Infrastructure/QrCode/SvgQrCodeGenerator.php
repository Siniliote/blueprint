<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\QrCode;

use App\Interview\Domain\Service\QrCodeGeneratorInterface;
use App\Interview\Domain\ValueObject\GeneratedQrCode;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

final readonly class SvgQrCodeGenerator implements QrCodeGeneratorInterface
{
    public function generate(#[\SensitiveParameter] string $content): GeneratedQrCode
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
        ]);

        $rendered = (new QRCode($options))->render($content);
        if (!\is_string($rendered)) {
            throw new \RuntimeException('QR code SVG renderer did not return a string.');
        }

        return new GeneratedQrCode(
            svg: $rendered,
            dataUri: 'data:image/svg+xml;base64,'.base64_encode($rendered),
        );
    }
}
