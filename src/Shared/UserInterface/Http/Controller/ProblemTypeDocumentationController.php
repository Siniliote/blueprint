<?php

declare(strict_types=1);

namespace App\Shared\UserInterface\Http\Controller;

use App\Shared\Problem\ProblemTypeCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[When(env: 'dev')]
#[When(env: 'test')]
#[Route('/problems', name: 'problems_')]
final class ProblemTypeDocumentationController extends AbstractController
{
    public function __construct(
        private readonly ProblemTypeCatalog $catalog,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('problem/index.html.twig', [
            'problems' => $this->catalog->allDocumented(),
            'catalog' => $this->catalog,
        ]);
    }

    #[Route('/{slug}', name: 'show', methods: ['GET'])]
    public function show(string $slug): Response
    {
        $problemType = $this->catalog->findBySlug($slug);

        if (null === $problemType) {
            throw $this->createNotFoundException(sprintf('Unknown problem type "%s".', $slug));
        }

        return $this->render('problem/show.html.twig', [
            'problem' => $problemType,
            'typeUri' => $this->catalog->typeUri($problemType),
        ]);
    }
}
