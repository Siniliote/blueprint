<?php

declare(strict_types=1);

namespace App\Tests\Contract\Provider;

use GuzzleHttp\Psr7\Uri;
use PhpPact\Standalone\ProviderVerifier\Model\Config\ProviderInfo;
use PhpPact\Standalone\ProviderVerifier\Model\Config\ProviderState;
use PhpPact\Standalone\ProviderVerifier\Model\Config\PublishOptions;
use PhpPact\Standalone\ProviderVerifier\Model\Source\Broker;
use PhpPact\Standalone\ProviderVerifier\Model\VerifierConfig;
use PhpPact\Standalone\ProviderVerifier\Verifier;
use PHPUnit\Framework\TestCase;

/**
 * Pact Provider Verification suite for the User Bounded Context.
 *
 * Verifies the running Symfony HTTP server (APP_ENV=test) against contracts
 * from the Pact Broker (when PACT_BROKER_BASE_URL is set) or from local build/pacts/.
 */
final class UserProviderPactVerificationTest extends TestCase
{
    public function testVerifyUserBoundedContextContracts(): void
    {
        $baseUrl = $this->env('PACT_PROVIDER_BASE_URL') ?? 'http://127.0.0.1:8081';
        $providerUri = new Uri($baseUrl);

        $providerInfo = (new ProviderInfo())
            ->setName('UserBoundedContext')
            ->setScheme('' !== $providerUri->getScheme() ? $providerUri->getScheme() : 'http')
            ->setHost('' !== $providerUri->getHost() ? $providerUri->getHost() : '127.0.0.1')
            ->setPort($providerUri->getPort() ?? 8081);

        $providerState = (new ProviderState())
            ->setStateChangeUrl(new Uri(rtrim($baseUrl, '/').'/_pact/provider-states'))
            ->setStateChangeTeardown(true)
            ->setStateChangeAsBody(true);

        $config = (new VerifierConfig())
            ->setProviderInfo($providerInfo)
            ->setProviderState($providerState);

        $brokerUrl = $this->env('PACT_BROKER_BASE_URL');
        $publishResults = 'true' === strtolower($this->env('PACT_PUBLISH_VERIFICATION_RESULTS') ?? 'false');

        if ($publishResults && null !== $brokerUrl) {
            $publishOptions = (new PublishOptions())
                ->setProviderVersion($this->env('PACT_PROVIDER_VERSION') ?? 'local-dev')
                ->setProviderBranch($this->env('PACT_PROVIDER_BRANCH') ?? 'main');

            $config->setPublishOptions($publishOptions);
        }

        $verifier = new Verifier($config);

        if (null !== $brokerUrl) {
            $broker = (new Broker())
                ->setUrl(new Uri($brokerUrl))
                ->setToken($this->env('PACT_BROKER_TOKEN'))
                ->setProviderBranch($this->env('PACT_PROVIDER_BRANCH') ?? 'main');

            $verifier->addBroker($broker);
        } else {
            $pactsDir = \dirname(__DIR__, 3).'/build/pacts';
            $pactFiles = glob($pactsDir.'/*.json');
            self::assertIsArray($pactFiles);
            self::assertNotEmpty(
                $pactFiles,
                'No local pact files found in build/pacts/. Run `castor pact:consumer` first or set PACT_BROKER_BASE_URL.',
            );

            foreach ($pactFiles as $pactFile) {
                $verifier->addFile($pactFile);
            }
        }

        self::assertTrue($verifier->verify(), 'Pact Provider verification failed.');
    }

    private function env(string $name): ?string
    {
        $value = getenv($name);

        if (false === $value || '' === trim($value)) {
            return null;
        }

        return trim($value);
    }
}
