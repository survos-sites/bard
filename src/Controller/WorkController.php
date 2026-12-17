<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Work;
use App\Repository\WorkRepository;
use App\Service\LanternService;
use App\Service\PlayEdition;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class WorkController extends AbstractController
{
    #[Route("/about", name: "bard_about", methods: ["GET"])]
    public function about(): Response
    {
        return $this->render("about.html.twig");
    }

    #[Route('/', name: 'work_index')]
    public function index(WorkRepository $works, \Doctrine\DBAL\Connection $db): Response
    {
        if (!$db->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\SQLitePlatform) {
            return $this->render("work/search.html.twig");
        }
        return $this->render('work/index.html.twig', ['works' => $works->findForIndex()]);
    }

    #[Route('/works/{workId}', name: 'work_show', requirements: ['workId' => '[^.]+'])]
    public function show(Work $work, WorkRepository $works): Response
    {
        $work = $works->findWithText($work->id) ?? throw $this->createNotFoundException();

        return $this->render('work/show.html.twig', ['work' => $work]);
    }

    #[Route('/works/{workId}.cast.lantern.xml', name: 'work_cast', defaults: ['kind' => 'cast'], requirements: ['workId' => '[a-z0-9-]+'], methods: ['GET'])]
    #[Route('/works/{workId}.lantern.xml', name: 'work_lantern', defaults: ['kind' => 'script'], requirements: ['workId' => '[a-z0-9-]+'], methods: ['GET'])]
    public function lantern(string $workId, string $kind, PlayEdition $edition, LanternService $lantern): Response
    {
        if (!$edition->sources($workId)) { throw $this->createNotFoundException(); }
        return new Response($lantern->documents($workId)[$kind], headers: [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => sprintf('inline; filename="%s%s.lantern.xml"', $workId, 'cast' === $kind ? '.cast' : ''),
        ]);
    }
}
