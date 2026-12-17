<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class CharacterSources
{
    private ?array $rows = null;

    public function __construct(#[Autowire('%kernel.project_dir%/resources/characters.json')] private string $file) {}

    /** Editorial suggestions are separate from the generated identity snapshot. */
    public function casting(string $work): array
    {
        $data = json_decode(file_get_contents(dirname($this->file).'/casting.json'), true, flags: JSON_THROW_ON_ERROR);
        return $data[$work] ?? [];
    }

    public function all(): array
    {
        return $this->rows ??= json_decode(file_get_contents($this->file), true, flags: JSON_THROW_ON_ERROR);
    }
}
