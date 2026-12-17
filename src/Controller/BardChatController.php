<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Work;
use App\Service\BardChat;
use App\Service\PlayEdition;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BardChatController extends AbstractController
{
    #[Route('/works/{workId}/folger', name: 'work_edition', methods: ['GET'])]
    public function edition(Work $work, PlayEdition $edition): Response
    {
        return $this->render('work/edition.html.twig', [
            'work' => $work, 'sources' => $edition->sources($work->id) ?? throw $this->createNotFoundException(),
            'passages' => $edition->passages($work->id),
        ]);
    }

    #[Route('/works/{workId}/chat', name: 'work_chat', methods: ['GET', 'POST'])]
    public function chat(Work $work, Request $request, PlayEdition $edition, BardChat $chat, LoggerInterface $logger,
        #[Autowire('%env(bool:BARD_CHAT_ENABLED)%')] bool $enabled): Response
    {
        $sources = $edition->sources($work->id);
        if (!$enabled || null === $sources) {
            throw $this->createNotFoundException();
        }
        $key = 'bardchat.'.$work->id;
        $session = $request->getSession();
        $history = $session->get($key, []);
        if ($request->isMethod('GET')) {
            return $this->render('work/chat.html.twig', ['work' => $work, 'sources' => $sources, 'history' => $history, 'tokenId' => $key]);
        }
        if (!$this->isCsrfTokenValid($key, $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['error' => 'Reload this page and try again.'], 403);
        }
        try {
            $turns = $request->toArray()['messages'] ?? [];
        } catch (JsonException) {
            return $this->json(['error' => 'Send a JSON message.'], 400);
        }
        $turn = $turns[0] ?? null;
        $question = is_string($turn['text'] ?? null) ? trim($turn['text']) : '';
        if (!is_array($turns) || count($turns) !== 1 || ($turn['role'] ?? null) !== 'user'
            || '' === $question || mb_strlen($question) > 2000) {
            return $this->json(['error' => 'Enter a question of up to 2,000 characters.'], 422);
        }
        try {
            $answer = $chat->answer($work, $sources, $question, $history);
        } catch (\Throwable $e) {
            $logger->error('Bardado Chat could not answer for {work}.', ['work' => $work->id, 'exception' => $e]);
            return $this->json(['error' => 'BardChat is unavailable. Try again in a moment.'], 503);
        }
        $history[] = ['role' => 'user', 'text' => $question];
        $history[] = ['role' => 'ai', 'text' => $answer];
        $session->set($key, array_slice($history, -20));
        return $this->json(['text' => $answer]);
    }
}
