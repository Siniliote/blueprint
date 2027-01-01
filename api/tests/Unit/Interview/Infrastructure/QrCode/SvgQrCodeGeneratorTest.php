<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Infrastructure\QrCode;

use App\Interview\Infrastructure\QrCode\SvgQrCodeGenerator;
use PHPUnit\Framework\TestCase;

final class SvgQrCodeGeneratorTest extends TestCase
{
    public function testGeneratesValidLocalSvgAndMatchingBase64DataUri(): void
    {
        $generator = new SvgQrCodeGenerator();

        $qr1 = $generator->generate('https://localhost/interview-access/token-one');
        $qr2 = $generator->generate('https://localhost/interview-access/token-two');

        self::assertStringContainsString('<svg', $qr1->svg);
        self::assertStringContainsString('</svg>', $qr1->svg);
        self::assertStringStartsWith('data:image/svg+xml;base64,', $qr1->dataUri);

        $encoded = substr($qr1->dataUri, \strlen('data:image/svg+xml;base64,'));
        $decoded = base64_decode($encoded, true);
        self::assertSame($qr1->svg, $decoded);

        self::assertNotSame($qr1->svg, $qr2->svg);
    }
}
