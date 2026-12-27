<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionCatalog;
use App\Shared\Infrastructure\Security\ExternalPermissionDecoder;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNode;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNodeProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

final class ExternalPermissionDecoderTest extends TestCase
{
    public function testDecodeHeaderReturnsEmptySetForNullOrBlankHeaderWithoutLogging(): void
    {
        $logger = $this->createSpyLogger();
        $decoder = $this->createDecoder($logger);

        self::assertTrue($decoder->decodeHeader(null)->isEmpty());
        self::assertTrue($decoder->decodeHeader('')->isEmpty());
        self::assertTrue($decoder->decodeHeader('   ')->isEmpty());
        self::assertSame([], $logger->records);
    }

    public function testDecodeHeaderDecodesValidCodesAndTrimsWhitespace(): void
    {
        $logger = $this->createSpyLogger();
        $decoder = $this->createDecoder($logger);

        $set = $decoder->decodeHeader(' order:read , , invoice:create , order:read ');

        self::assertFalse($set->isEmpty());
        self::assertCount(2, $set->all());
        self::assertTrue($set->has(new Permission(TestPermissionNode::Order, Action::Read)));
        self::assertTrue($set->has(new Permission(TestPermissionNode::Invoice, Action::Create)));
        self::assertSame([], $logger->records);
    }

    public function testDecodeCodesIgnoresMalformedAndUnknownCodesFailClosedWithWarningLogs(): void
    {
        $logger = $this->createSpyLogger();
        $decoder = $this->createDecoder($logger);

        $set = $decoder->decodeCodes([
            'order:read',
            'no_colon',
            ':read',
            'order:',
            'unknown:read',
            'order:archive',
            'invoice:delete',
        ]);

        self::assertCount(2, $set->all());
        self::assertTrue($set->has(new Permission(TestPermissionNode::Order, Action::Read)));
        self::assertTrue($set->has(new Permission(TestPermissionNode::Invoice, Action::Delete)));

        self::assertCount(5, $logger->records);

        foreach ($logger->records as $record) {
            self::assertSame(LogLevel::WARNING, $record['level']);
        }

        self::assertSame('Ignoring malformed external permission code.', $logger->records[0]['message']);
        self::assertSame(['code' => 'no_colon'], $logger->records[0]['context']);

        self::assertSame('Ignoring malformed external permission code.', $logger->records[1]['message']);
        self::assertSame(['code' => ':read'], $logger->records[1]['context']);

        self::assertSame('Ignoring malformed external permission code.', $logger->records[2]['message']);
        self::assertSame(['code' => 'order:'], $logger->records[2]['context']);

        self::assertSame('Ignoring unknown external permission code.', $logger->records[3]['message']);
        self::assertSame([
            'code' => 'unknown:read',
            'node' => 'unknown',
            'action' => 'read',
        ], $logger->records[3]['context']);

        self::assertSame('Ignoring unknown external permission code.', $logger->records[4]['message']);
        self::assertSame([
            'code' => 'order:archive',
            'node' => 'order',
            'action' => 'archive',
        ], $logger->records[4]['context']);
    }

    private function createDecoder(AbstractLogger $logger): ExternalPermissionDecoder
    {
        $catalog = new PermissionCatalog([
            new TestPermissionNodeProvider(),
        ]);

        return new ExternalPermissionDecoder($catalog, $logger);
    }

    /**
     * @return AbstractLogger&object{records: list<array{level: mixed, message: string, context: array<mixed>}>}
     */
    private function createSpyLogger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
            public array $records = [];

            /**
             * @param array<mixed> $context
             */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [
                    'level' => $level,
                    'message' => (string) $message,
                    'context' => $context,
                ];
            }
        };
    }
}
