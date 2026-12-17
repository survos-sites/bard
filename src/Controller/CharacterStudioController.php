<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\CharacterTheme;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class CharacterStudioController extends AbstractController
{
    #[Route('/characters/{id}', name: 'character_studio', requirements: ['id' => 'MARIA|aguecheek'], methods: ['GET'], env: 'dev')]
    public function show(string $id, Request $request, CharacterTheme $theme): Response
    {
        if (!in_array($request->getClientIp(), ['127.0.0.1', '::1'], true)
            || !in_array($request->getHost(), ['127.0.0.1', 'bard.wip'], true)) {
            throw $this->createNotFoundException();
        }

        return $this->render('character/studio.html.twig', [
            'role' => $theme->profile($id),
            'other' => $id === 'MARIA' ? 'aguecheek' : 'MARIA',
            'studio' => ('bard.wip' === $request->getHost() ? 'https://rph.wip' : 'https://127.0.0.1:8131')
                .'/demo/humgen/studio/'.$id,
        ]);
    }
}
