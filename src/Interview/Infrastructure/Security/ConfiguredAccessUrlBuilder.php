<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Security;

use App\Interview\Domain\Service\AccessUrlBuilderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ConfiguredAccessUrlBuilder implements AccessUrlBuilderInterface
{
    public function __construct(
        #[Autowire('%env(default:default_collaborator_access_base_url:COLLABORATOR_ACCESS_BASE_URL)%')]
        private string $baseUrl,
    ) {
    }

    public function build(#[\SensitiveParameter] string $plainAccessToken): string
    {
        return rtrim($this->baseUrl, '/').'/'.rawurlencode($plainAccessToken);
    }
}
