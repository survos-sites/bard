<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'bard_role_count')]
final class RoleCount
{
    public function __construct(
        #[ORM\Id, ORM\Column(length: 32)] public string $workId,
        #[ORM\Id, ORM\Column(length: 64)] public string $characterId,
        #[ORM\Column] public int $words = 0,
        #[ORM\Column] public int $lines = 0,
        #[ORM\Column] public int $speeches = 0,
    ) {}

    public function addSpeech(string $text, int $words): void
    {
        ++$this->speeches;
        $this->words += $words;
        foreach (explode('[p]', $text) as $line) {
            if ('' !== trim($line)) {
                ++$this->lines;
            }
        }
    }
}
