<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidAccessPasswordException;
use App\Interview\Domain\Exception\InvalidInterviewAccessEventIdException;
use App\Interview\Domain\Exception\InvalidInterviewAccessIdException;
use App\Interview\Domain\ValueObject\AccessPassword;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\GeneratedQrCode;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InterviewAccessValueObjectsTest extends TestCase
{
    public function testAccessIdsGenerationParsingAndErrors(): void
    {
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a';

        $accessId = InterviewAccessId::fromString($uuid);
        self::assertSame($uuid, $accessId->toString());
        self::assertTrue($accessId->equals(InterviewAccessId::fromString(strtoupper($uuid))));
        self::assertFalse($accessId->equals(InterviewAccessId::generate()));

        $accessFailure = InterviewAccessId::create('invalid-access-id');
        self::assertTrue($accessFailure->isFailure());
        self::assertInstanceOf(InvalidInterviewAccessIdException::class, $accessFailure->error());
        self::assertSame('Invalid interview access ID "invalid-access-id".', $accessFailure->error()->getMessage());

        $eventId = InterviewAccessEventId::fromString($uuid);
        self::assertSame($uuid, $eventId->toString());
        self::assertTrue($eventId->equals(InterviewAccessEventId::fromString(strtoupper($uuid))));
        self::assertFalse($eventId->equals(InterviewAccessEventId::generate()));

        $eventFailure = InterviewAccessEventId::create('invalid-access-event-id');
        self::assertTrue($eventFailure->isFailure());
        self::assertInstanceOf(InvalidInterviewAccessEventIdException::class, $eventFailure->error());
        self::assertSame('Invalid interview access event ID "invalid-access-event-id".', $eventFailure->error()->getMessage());
    }

    public function testAccessTokenHashAcceptsValid64CharLowercaseHexDigest(): void
    {
        $digest = hash('sha256', 'secret-token');
        $hash = AccessTokenHash::fromString($digest);

        self::assertSame($digest, $hash->toString());
        self::assertSame(AccessTokenHash::LENGTH, \strlen($hash->toString()));
        self::assertTrue($hash->equals(AccessTokenHash::fromString($digest)));
        self::assertFalse($hash->equals(AccessTokenHash::fromString(hash('sha256', 'other-token'))));
    }

    #[DataProvider('provideInvalidAccessTokenHashes')]
    public function testAccessTokenHashRejectsInvalidValuesFailClosedWithoutTrimming(string $invalidHash): void
    {
        $result = AccessTokenHash::create($invalidHash);

        self::assertTrue($result->isFailure());
        self::assertSame(
            'Access token hash must be a 64-character lowercase hexadecimal SHA-256 digest.',
            $result->error()->getMessage(),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidAccessTokenHashes(): iterable
    {
        $valid = hash('sha256', 'secret-token');

        yield 'empty' => [''];
        yield '63 hex chars' => [substr($valid, 0, 63)];
        yield '65 hex chars' => [$valid.'a'];
        yield 'uppercase hex' => [strtoupper($valid)];
        yield 'leading space (no silent trim)' => [' '.$valid];
        yield 'trailing space (no silent trim)' => [$valid.' '];
        yield 'non-hex character g' => [substr($valid, 0, 63).'g'];
    }

    public function testAccessPasswordValidationBoundariesSignificantWhitespaceAndRedactedDebugInfo(): void
    {
        // Preserves significant surrounding spaces without silent trimming
        $withSpaces = AccessPassword::fromString('  p@ssw0rd  ');
        self::assertSame('  p@ssw0rd  ', $withSpaces->plainValue());
        self::assertSame(['value' => '[REDACTED]'], $withSpaces->__debugInfo());

        // Exact min length (8 multibyte chars)
        $minPassword = str_repeat('é', AccessPassword::MIN_LENGTH);
        self::assertSame($minPassword, AccessPassword::fromString($minPassword)->plainValue());

        // Exact max length (128 multibyte chars)
        $maxPassword = str_repeat('à', AccessPassword::MAX_LENGTH);
        self::assertSame($maxPassword, AccessPassword::fromString($maxPassword)->plainValue());

        // Empty or Unicode-whitespace-only fails
        $emptyResult = AccessPassword::create('');
        self::assertTrue($emptyResult->isFailure());
        self::assertSame('Access password cannot be empty or contain only whitespace.', $emptyResult->error()->getMessage());

        $spacesResult = AccessPassword::create("\u{00A0}        \u{00A0}");
        self::assertTrue($spacesResult->isFailure());
        self::assertSame('Access password cannot be empty or contain only whitespace.', $spacesResult->error()->getMessage());

        // 7 chars fails
        $tooShort = AccessPassword::create(str_repeat('é', AccessPassword::MIN_LENGTH - 1));
        self::assertTrue($tooShort->isFailure());
        self::assertSame('Access password length (7) is below minimum length of 8 characters.', $tooShort->error()->getMessage());

        // 129 chars fails without echoing password
        $rawTooLong = str_repeat('à', AccessPassword::MAX_LENGTH + 1);
        $tooLong = AccessPassword::create($rawTooLong);
        self::assertTrue($tooLong->isFailure());
        self::assertSame('Access password length (129) exceeds maximum length of 128 characters.', $tooLong->error()->getMessage());
        self::assertStringNotContainsString($rawTooLong, $tooLong->error()->getMessage());

        $this->expectException(InvalidAccessPasswordException::class);
        AccessPassword::fromString('');
    }

    public function testEventTypesAndGeneratedQrCodeExposeExpectedValues(): void
    {
        self::assertSame(
            [
                'ACCESS_GENERATED',
                'ACCESS_REGENERATED',
                'PASSWORD_RESET',
                'ACCESS_REVOKED',
                'ACCESS_AUTH_SUCCEEDED',
                'ACCESS_AUTH_FAILED',
                'ACCESS_AUTH_BLOCKED',
            ],
            InterviewAccessEventType::values(),
        );

        $qr = new GeneratedQrCode('<svg>secret-url</svg>', 'data:image/svg+xml;base64,PHN2Zz5zZWNyZXQtdXJsPC9zdmc+');
        self::assertSame('<svg>secret-url</svg>', $qr->svg);
        self::assertSame('data:image/svg+xml;base64,PHN2Zz5zZWNyZXQtdXJsPC9zdmc+', $qr->dataUri);
        self::assertSame(['svg' => '[REDACTED]', 'dataUri' => '[REDACTED]'], $qr->__debugInfo());
        self::assertStringNotContainsString('secret-url', json_encode($qr->__debugInfo(), \JSON_THROW_ON_ERROR));
    }
}
