<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\UserInterface\Http\Payload;

use App\Interview\UserInterface\Http\Payload\GenerateInterviewAccessPayload;
use App\Interview\UserInterface\Http\Payload\RegenerateInterviewAccessPayload;
use App\Interview\UserInterface\Http\Payload\ResetInterviewAccessPasswordPayload;
use App\Interview\UserInterface\Http\Payload\UnlockInterviewAccessPayload;
use PHPUnit\Framework\TestCase;

final class InterviewAccessPayloadsTest extends TestCase
{
    public function testPayloadsRedactPasswordsInDebugInfoWithoutLeakingPlaintext(): void
    {
        $generateWithPassword = new GenerateInterviewAccessPayload('SecretGeneratePass1!', '2026-04-01T10:00:00+00:00');
        self::assertSame(
            ['password' => '[REDACTED]', 'expiresAt' => '2026-04-01T10:00:00+00:00'],
            $generateWithPassword->__debugInfo(),
        );
        self::assertStringNotContainsString('SecretGeneratePass1!', json_encode($generateWithPassword->__debugInfo(), \JSON_THROW_ON_ERROR));
        self::assertSame(['password' => null, 'expiresAt' => null], (new GenerateInterviewAccessPayload())->__debugInfo());

        $regenerateWithPassword = new RegenerateInterviewAccessPayload('SecretRegenPass1!', '2026-04-02T10:00:00+00:00');
        self::assertSame(
            ['password' => '[REDACTED]', 'expiresAt' => '2026-04-02T10:00:00+00:00'],
            $regenerateWithPassword->__debugInfo(),
        );
        self::assertStringNotContainsString('SecretRegenPass1!', json_encode($regenerateWithPassword->__debugInfo(), \JSON_THROW_ON_ERROR));
        self::assertSame(['password' => null, 'expiresAt' => null], (new RegenerateInterviewAccessPayload())->__debugInfo());

        $resetWithPassword = new ResetInterviewAccessPasswordPayload('SecretResetPass1!');
        self::assertSame(['password' => '[REDACTED]'], $resetWithPassword->__debugInfo());
        self::assertStringNotContainsString('SecretResetPass1!', json_encode($resetWithPassword->__debugInfo(), \JSON_THROW_ON_ERROR));
        self::assertSame(['password' => null], (new ResetInterviewAccessPasswordPayload())->__debugInfo());

        $unlock = new UnlockInterviewAccessPayload('SecretUnlockPass1!');
        self::assertSame(['password' => '[REDACTED]'], $unlock->__debugInfo());
        self::assertStringNotContainsString('SecretUnlockPass1!', json_encode($unlock->__debugInfo(), \JSON_THROW_ON_ERROR));
    }
}
