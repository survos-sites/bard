<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class CharacterTheme
{
    public const STUDIO = ['Maria_TN' => 'MARIA', 'AndrewAguecheek_TN' => 'aguecheek'];

    public function __construct(
        #[Autowire('%kernel.project_dir%/resources')] private string $resources,
        private CharacterSources $sources,
    ) {}

    private function read(string $file): array
    {
        return json_decode(file_get_contents($this->resources.'/'.$file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function published(string $name): ?string
    {
        $file = $this->read('themes/default/published.json')[$name] ?? '';
        return preg_match('/^[a-f0-9]{64}\.(jpg|mp3|wav)$/D', $file) ? $file : null;
    }

    public function manifest(bool $hashes = false): array
    {
        $theme = $this->read('themes/default/theme.json');
        if ($hashes) {
            foreach ($theme['roles'] as $role) {
                foreach ($this->media($role) as $name) {
                    $local = $this->resources.'/themes/default/'.$name;
                    $theme['files'][$name] = is_file($local) ? hash_file('sha256', $local)
                        : substr($this->published($name) ?? throw new \RuntimeException("Unpublished file $name"), 0, 64);
                }
            }
        }

        return $theme;
    }

    public function media(array $role): array
    {
        return array_intersect_key($role, array_flip(['headshot', 'body', 'audio', 'sample']));
    }

    public function file(string $name): ?string
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+\.(jpg|mp3|wav)$/D', $name)) {
            return null;
        }
        foreach ($this->manifest()['roles'] as $role) {
            if (in_array($name, $this->media($role), true)) {
                return $this->resources.'/themes/default/'.$name;
            }
        }

        return null;
    }

    public function lines(string $id): array
    {
        $batch = $this->read('themes/default/lines.json');
        $rows = [];
        foreach ($batch['rows'] as $row) {
            if ($row[3] === $id) {
                $rows[] = array_combine($batch['columns'], $row);
            }
        }

        return $rows;
    }

    public function profile(string $id): ?array
    {
        $id = array_search($id, self::STUDIO, true) ?: match ($id) {
            'hamlet' => 'Hamlet_Ham', 'falstaff' => 'Falstaff_1H4', 'ophelia' => 'Ophelia_Ham',
            default => $id,
        };
        $row = $this->sources->all()[$id] ?? null;
        if (!$row) {
            return null;
        }
        $theme = $this->manifest();
        $titles = $this->read('wikipedia/plays.json');
        $works = [];
        $brief = null;
        foreach ($row['works'] as $work) {
            $works[$work] = str_replace(' (play)', '', $titles[$work]['title']);
            $brief ??= $this->sources->casting($work)['roles'][$id] ?? null;
        }
        $role = $theme['roles'][$id] ?? [];
        $name = $row['name'];
        $intro = $role['intro'] ?? match ($id) {
            'Falstaff_1H4' => 'I’m Sir John Falstaff. Both parts of Henry the Fourth and The Merry Wives of Windsor, and still nobody has settled my tavern bill.',
            'Juliet_Rom' => 'I’m Juliet. You know the balcony in Romeo and Juliet? A little privacy would have been nice.',
            'Romeo_Rom' => 'I’m Romeo. I went to a party uninvited and came away with half the title of Romeo and Juliet.',
            default => 'I’m '.$name.'. Look for me in '.implode(', ', $works).'. '.match (crc32($id) % 4) {
                0 => 'You’ll recognise me. I’m the one who knows exactly where to stand.',
                1 => 'If you hear a noise in the wings, that’s me waiting for my cue.',
                2 => 'I’d tell you how it ends, but then you might leave at the interval.',
                default => 'Keep an eye on me. Even the princes have to share the stage.',
            },
        };

        return $role + ['id' => $id, 'name' => $name, 'titles' => $works, 'intro' => $intro,
            'brief' => $brief, 'studioId' => self::STUDIO[$id] ?? null, 'image' => $row['image'] ?? null];
    }
}
