<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\{CharacterTheme, FolgerPlay};
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand('bard:theme:lines', 'Build the default company’s immutable voice requests from Folger dialogue')]
final readonly class VoiceLines
{
    public function __construct(private CharacterTheme $theme, private FolgerPlay $plays,
        #[Autowire('%kernel.project_dir%/resources')] private string $resources) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $theme = $this->theme->manifest();
        $works = $voices = $rows = [];
        foreach ($theme['roles'] as $id => $role) {
            $voices[$id] = self::voice($id, $role['voice']['voicestudio'] ?? []);
            foreach ($role['works'] as $work) {
                $works[$work][$id] = true;
            }
        }
        foreach ($works as $work => $cast) {
            foreach ($this->plays->read($work)['scenes'] as $scene) {
                foreach ($scene['items'] as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    foreach ($item['who'] as $id) {
                        if (!isset($cast[$id])) {
                            continue;
                        }
                        foreach ($item['lines'] as $line => $text) {
                            foreach (self::parts($text) as $part => $spoken) {
                                $code = hash('sha256', json_encode(['bard.voice/1', $id, $voices[$id], $spoken], JSON_THROW_ON_ERROR));
                                $rows[] = [$work, $scene['act'], $scene['number'], $id, $item['id'], $line, $part, $spoken, $code];
                            }
                        }
                    }
                }
            }
        }
        if (array_diff(array_keys($voices), array_column($rows, 3))) {
            throw new \LogicException('Missing dialogue for a company member.');
        }
        $manifest = ['schema' => 'bard.lines/1', 'voices' => $voices,
            'columns' => ['work','act','scene','role','speech','line','part','text','code'], 'rows' => $rows];
        (new Filesystem())->dumpFile($this->resources.'/themes/default/lines.json',
            json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        $io->success(sprintf('%d parts, %d unique recordings, %d roles', count($rows), count(array_unique(array_column($rows, 8))), count($voices)));
        return 0;
    }

    /** Overrides select another complete identity, never a variation on the default design. */
    public static function voice(string $id, array $default, ?array $override = null): array
    {
        foreach ([$default, $override] as $profile) {
            if ($profile === null) {
                continue;
            }
            foreach (['profile', 'name'] as $key) {
                if (!is_string($profile[$key] ?? null) || trim($profile[$key]) === '') {
                    throw new \DomainException("Missing VoiceStudio profile for $id.");
                }
            }
        }
        if ($override !== null && ($override['profile'] === $default['profile']
            || array_diff_key($override, array_flip(['profile', 'name'])))) {
            throw new \DomainException("A voice override for $id needs its own VoiceStudio profile.");
        }
        $identity = $override ?? $default;

        return ['model' => $default['model'], 'profile' => $identity['profile'], 'name' => $identity['name'],
            'seed' => $default['seed']] + array_intersect_key($default, array_flip(['speed', 'language']));
    }

    public static function parts(string $text): array
    {
        $parts = [];
        while (mb_strlen($text) > 300) {
            $head = mb_substr($text, 0, 300);
            $at = mb_strrpos($head, ' ');
            if (!$at) {
                throw new \LogicException('Unbreakable line');
            }
            if (preg_match('/^(.{100,}[.!?;:,])\s/u', $head, $m)) {
                $at = mb_strlen($m[1]);
            }
            $parts[] = mb_substr($text, 0, $at);
            $text = ltrim(mb_substr($text, $at));
        }
        $parts[] = $text;
        return $parts;
    }
}
