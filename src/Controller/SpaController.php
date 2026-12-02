<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SpaController extends AbstractController
{
    #[Route(
        '/{reactRouting}',
        name: 'app_spa',
        requirements: ['reactRouting' => '^(?!api).*'],
        defaults: ['reactRouting' => null],
        priority: -10
    )]
    public function index(): Response
    {
        $indexPath = $this->getParameter('kernel.project_dir') . '/public/index.html';

        if (!is_file($indexPath)) {
            throw $this->createNotFoundException('Frontend build not found.');
        }

        return new Response(
            (string) file_get_contents($indexPath),
            Response::HTTP_OK,
            ['Content-Type' => 'text/html; charset=UTF-8']
        );
    }
}
