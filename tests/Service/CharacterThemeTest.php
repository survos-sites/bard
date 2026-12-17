<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\{CharacterSources, CharacterTheme};
use PHPUnit\Framework\TestCase;

final class CharacterThemeTest extends TestCase
{
    public function testDefaultCompanyUsesFolgerIdsAndCompleteMedia(): void
    {
        $root = dirname(__DIR__, 2).'/resources';
        $sources = new CharacterSources($root.'/characters.json');
        $theme = new CharacterTheme($root, $sources);
        $manifest = $theme->manifest(true);
        foreach ($manifest['roles'] as $id => $role) {
            self::assertSame($sources->all()[$id]['works'], $role['works']);
            self::assertSame('voicestudio', $role['voice']['engine']);
            self::assertNotEmpty($role['intro']);
            foreach ($theme->media($role) as $name) {
                self::assertSame($manifest['files'][$name].'.'.pathinfo($name, PATHINFO_EXTENSION), $theme->published($name));
                if (is_file($theme->file($name))) {
                    self::assertSame($manifest['files'][$name], hash_file('sha256', $theme->file($name)));
                }
            }
        }
        self::assertSame('AndrewAguecheek_TN', $theme->profile('aguecheek')['id']);
        self::assertSame('Maria_TN', $theme->profile('MARIA')['id']);
        self::assertSame(['hamlet'], array_keys($theme->profile('hamlet')['titles']));
        self::assertCount(3, $theme->profile('falstaff')['titles']);
        self::assertNull($theme->file('../theme.json'));
    }
}
