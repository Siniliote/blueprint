<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Infrastructure\Id;

use App\Interview\Infrastructure\Id\SymfonyInterviewIdGenerator;
use PHPUnit\Framework\TestCase;

final class SymfonyInterviewIdGeneratorTest extends TestCase
{
    public function testGeneratesDistinctValidIds(): void
    {
        $generator = new SymfonyInterviewIdGenerator();

        $collab1 = $generator->nextCollaboratorId();
        $collab2 = $generator->nextCollaboratorId();
        self::assertFalse($collab1->equals($collab2));

        $interview1 = $generator->nextInterviewId();
        $interview2 = $generator->nextInterviewId();
        self::assertFalse($interview1->equals($interview2));

        $entry1 = $generator->nextQuestionEntryId();
        $entry2 = $generator->nextQuestionEntryId();
        self::assertFalse($entry1->equals($entry2));

        $access1 = $generator->nextAccessId();
        $access2 = $generator->nextAccessId();
        self::assertFalse($access1->equals($access2));

        $event1 = $generator->nextAccessEventId();
        $event2 = $generator->nextAccessEventId();
        self::assertFalse($event1->equals($event2));

        $session1 = $generator->nextAccessSessionId();
        $session2 = $generator->nextAccessSessionId();
        self::assertFalse($session1->equals($session2));
    }
}
