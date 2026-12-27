<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Infrastructure\Http\ProblemDetailsNormalizer;
use App\Shared\Infrastructure\Http\ProblemInstanceListener;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemInstanceIdGenerator;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final readonly class ProblemAuthenticationEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(
        private ProblemInstanceIdGenerator $instanceIdGenerator,
        private ProblemTypeCatalog $catalog,
        private ProblemDetailsNormalizer $normalizer,
    ) {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        $type = ProblemType::Unauthorized;
        $problem = new ProblemDetails(
            type: $this->catalog->typeUri($type),
            title: $type->title(),
            status: $type->status(),
            code: $type->code(),
            detail: null,
            instance: $this->instanceIdGenerator->generate(),
        );

        $request->attributes->set(ProblemInstanceListener::PROBLEM_ATTRIBUTE, $problem);

        return new JsonResponse(
            data: $this->normalizer->normalize($problem),
            status: Response::HTTP_UNAUTHORIZED,
            headers: ['Content-Type' => ProblemDetails::CONTENT_TYPE],
        );
    }
}
