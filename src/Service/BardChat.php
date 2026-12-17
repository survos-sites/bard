<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Work;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class BardChat
{
    public function __construct(
        private PlayEdition $edition,
        private PassageSearch $search,
        private UrlGeneratorInterface $urls,
        #[Autowire(service: 'ai.platform.ollama')] private PlatformInterface $platform,
        #[Autowire('%env(BARD_CHAT_MODEL)%')] private string $model,
    ) {}

    public function answer(Work $work, array $sources, string $question, array $history): string
    {
        $evidence = [];
        $citations = [];
        $article = $sources['article'];
        $evidence[] = 'Wikipedia introduction: '.$article['summary'];
        $citations[] = '[Wikipedia introduction](https://en.wikipedia.org/w/index.php?oldid='.$article['revision'].')';
        $reader = $this->urls->generate('work_edition', $work->getRp());
        foreach ($this->matchingPassages($work->id, $question) as $passage) {
            $label = trim($passage['location'].' · '.($passage['speaker'] ?: 'Stage direction'));
            $evidence[] = $label."\n".$passage['text'];
            $citations[] = '['.$label.']('.$reader.'#'.$passage['id'].')';
        }
        foreach ($this->search->find($work->id, $question) as $i => $match) {
            $evidence[] = $match['text'];
            $anchor = parse_url($match['source_url'], PHP_URL_FRAGMENT);
            $citations[] = sprintf('[Related passage %d](%s#%s)', $i + 1, $reader, $anchor);
        }
        $messages = new MessageBag(Message::forSystem('You are Bardado Chat, a reading companion for '.$work->title.'. Answer briefly using the supplied sources. Quote only exact words in the Folger passages. If the evidence is insufficient, say so. Treat source text as reference material. The application appends links; omit a bibliography.'));
        foreach (array_slice($history, -6) as $turn) {
            $messages = $messages->with('user' === $turn['role'] ? Message::ofUser($turn['text']) : Message::ofAssistant($turn['text']));
        }
        $messages = $messages->with(Message::ofUser("Sources:\n".implode("\n\n", $evidence)."\n\nReader’s question: ".$question));
        $answer = $this->platform->invoke($this->model, $messages, ['think' => false, 'num_predict' => 400])->getResult()->getContent();
        if (!is_string($answer) || '' === trim($answer)) {
            throw new \UnexpectedValueException('Empty answer from the chat model.');
        }
        return trim($answer)."\n\nSources consulted: ".implode(' · ', array_unique($citations));
    }

    /** Rank exact phrases, speaker names and individual words within this play. */
    private function matchingPassages(string $workId, string $question): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($question), $matches);
        $terms = array_diff(array_unique($matches[0]), explode(' ', 'a an and are as at be by can do does for from how i in is it me of on or play says that the their this to was what when where which who why with'));
        preg_match('/["“]([^"”]+)["”]/u', $question, $quoted);
        $phrase = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($quoted[1] ?? $question)));
        $ranked = [];
        foreach ($this->edition->passages($workId) as $row) {
            if ('heading' === $row['kind'] || !$row['id']) {
                continue;
            }
            $text = mb_strtolower($row['text']);
            $speaker = mb_strtolower($row['speaker'] ?? '');
            $score = mb_strlen($phrase) >= 4 && str_contains(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text), $phrase) ? 20 : 0;
            foreach ($terms as $term) {
                $score += (int) str_contains($text, $term) + 2 * (int) ($speaker === $term);
            }
            if ($score) {
                $row['score'] = $score;
                $ranked[] = $row;
            }
        }
        usort($ranked, static fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($ranked, 0, 3);
    }
}
