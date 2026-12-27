<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\UserInterface\Http\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ProblemTypeDocumentationControllerTest extends WebTestCase
{
    public function testItServesProblemTypesIndexAndDetailPages(): void
    {
        $client = self::createClient();

        $client->request('GET', '/problems');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('validation_failed', (string) $client->getResponse()->getContent());

        $client->request('GET', '/problems/user-not-found');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('User Not Found', (string) $client->getResponse()->getContent());

        $client->request('GET', '/problems/does-not-exist');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
