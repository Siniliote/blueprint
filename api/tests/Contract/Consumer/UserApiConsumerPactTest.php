<?php

declare(strict_types=1);

namespace App\Tests\Contract\Consumer;

use PhpPact\Config\Enum\WriteMode;
use PhpPact\Consumer\InteractionBuilder;
use PhpPact\Consumer\Matcher\Matcher;
use PhpPact\Consumer\Model\ConsumerRequest;
use PhpPact\Consumer\Model\ProviderResponse;
use PhpPact\Standalone\MockService\MockServerConfig;
use PHPUnit\Framework\TestCase;

/**
 * Example Pact Consumer contract test demonstrating how an external HTTP client
 * defines expectations against the User Bounded Context and generates a pact file in build/pacts/.
 *
 * When this repository consumes an external Bounded Context, duplicate this test
 * for that outgoing HTTP client and point it to the external provider name.
 */
final class UserApiConsumerPactTest extends TestCase
{
    private const string USER_ID = '01940000-0000-7000-8000-000000000001';

    public function testGetUserByIdAndCreateUserContract(): void
    {
        $pactsDir = \dirname(__DIR__, 3).'/build/pacts';
        if (!is_dir($pactsDir)) {
            mkdir($pactsDir, 0775, true);
        }

        $config = new MockServerConfig();
        $config
            ->setHost('127.0.0.1')
            ->setPort(0)
            ->setConsumer('ExampleExternalConsumer')
            ->setProvider('UserBoundedContext')
            ->setPactDir($pactsDir)
            ->setPactSpecificationVersion('4.0')
            ->setPactFileWriteMode(WriteMode::OVERWRITE);

        $matcher = new Matcher();
        $builder = new InteractionBuilder($config);

        // Interaction 1: GET /api/users/{id}
        $getRequest = (new ConsumerRequest())
            ->setMethod('GET')
            ->setPath('/api/users/'.self::USER_ID)
            ->addHeader('Accept', 'application/json');

        $getResponse = (new ProviderResponse())
            ->setStatus(200)
            ->addHeader('Content-Type', 'application/json')
            ->setBody([
                'id' => $matcher->uuid(self::USER_ID),
                'email' => $matcher->email('alice.martin@example.com'),
                'firstName' => $matcher->like('Alice'),
                'lastName' => $matcher->like('Martin'),
                'createdAt' => $matcher->dateTimeISO8601('2026-01-15T09:00:00+00:00'),
                'updatedAt' => $matcher->dateTimeISO8601('2026-01-15T09:00:00+00:00'),
            ]);

        $builder
            ->given('a user exists')
            ->uponReceiving('a request to fetch an existing user by UUID')
            ->with($getRequest)
            ->willRespondWith($getResponse, startMockServer: false);

        // Interaction 2: POST /api/users
        $builder->newInteraction();

        $createRequest = (new ConsumerRequest())
            ->setMethod('POST')
            ->setPath('/api/users')
            ->addHeader('Content-Type', 'application/json')
            ->addHeader('Accept', 'application/json')
            ->setBody([
                'email' => 'new.user@example.com',
                'firstName' => 'New',
                'lastName' => 'User',
            ]);

        $createResponse = (new ProviderResponse())
            ->setStatus(201)
            ->addHeader('Content-Type', 'application/json')
            ->addHeader('Location', $matcher->regex('/api/users/'.self::USER_ID, '^/api/users/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$'))
            ->setBody([
                'id' => $matcher->uuid(self::USER_ID),
                'email' => 'new.user@example.com',
                'firstName' => 'New',
                'lastName' => 'User',
                'createdAt' => $matcher->dateTimeISO8601('2026-01-15T09:00:00+00:00'),
                'updatedAt' => $matcher->dateTimeISO8601('2026-01-15T09:00:00+00:00'),
            ]);

        $builder
            ->given('no users exist')
            ->uponReceiving('a request to create a new user')
            ->with($createRequest)
            ->willRespondWith($createResponse, startMockServer: true);

        $baseUri = (string) $config->getBaseUri();

        // Execute consumer HTTP calls against the Pact mock server
        $getBody = $this->httpRequest('GET', $baseUri.'/api/users/'.self::USER_ID);
        /** @var array{id: string, email: string, firstName: string, lastName: string} $fetchedUser */
        $fetchedUser = json_decode($getBody, true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(self::USER_ID, $fetchedUser['id']);
        self::assertSame('alice.martin@example.com', $fetchedUser['email']);

        $postBody = $this->httpRequest(
            'POST',
            $baseUri.'/api/users',
            json_encode([
                'email' => 'new.user@example.com',
                'firstName' => 'New',
                'lastName' => 'User',
            ], \JSON_THROW_ON_ERROR),
        );
        /** @var array{id: string, email: string, firstName: string, lastName: string} $createdUser */
        $createdUser = json_decode($postBody, true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('new.user@example.com', $createdUser['email']);

        self::assertTrue($builder->verify());
        self::assertFileExists($pactsDir.'/ExampleExternalConsumer-UserBoundedContext.json');
    }

    private function httpRequest(string $method, string $url, ?string $body = null): string
    {
        $headers = ['Accept: application/json'];
        if (null !== $body) {
            $headers[] = 'Content-Type: application/json';
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body ?? '',
                'ignore_errors' => true,
            ],
        ]);

        $response = file_get_contents($url, false, $context);
        self::assertNotFalse($response, sprintf('HTTP %s request to %s failed.', $method, $url));

        return $response;
    }
}
