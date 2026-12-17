<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\CharacterTheme;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CharacterThemeController extends AbstractController
{
    #[Route('/themes/default', name: 'character_theme', methods: ['GET'])]
    public function gallery(CharacterTheme $theme): Response
    {
        return $this->render('character/theme.html.twig', ['theme' => $theme->manifest()]);
    }

    #[Route('/themes/default/theme.json', name: 'character_theme_json', methods: ['GET'])]
    public function manifest(CharacterTheme $theme): Response
    {
        return $this->json($theme->manifest(true));
    }

    #[Route('/themes/default/media/{name}', name: 'character_media', methods: ['GET'])]
    public function media(string $name, CharacterTheme $theme): Response
    {
        if ('prod' === $this->getParameter('kernel.environment') || !is_file($theme->file($name) ?? '')) {
            $asset = $theme->published($name) ?? throw $this->createNotFoundException();
            return $this->redirect('https://scriptado.com/bard/media/'.$asset);
        }
        return $this->file($theme->file($name) ?? throw $this->createNotFoundException(), null, 'inline');
    }

    #[Route('/characters/{id}/lines', name: 'character_lines', methods: ['GET'])]
    public function lines(string $id, CharacterTheme $theme): Response
    {
        $role = $theme->profile($id) ?? throw $this->createNotFoundException();
        $lines = $theme->lines($role['id']);
        if (!$lines) {
            throw $this->createNotFoundException();
        }

        return $this->render('character/lines.html.twig', compact('role', 'lines'));
    }

    #[Route('/characters/{id}', name: 'character_profile', priority: -10, methods: ['GET'])]
    public function profile(string $id, CharacterTheme $theme): Response
    {
        return $this->render('character/profile.html.twig', [
            'role' => $theme->profile($id) ?? throw $this->createNotFoundException(),
        ]);
    }
}
