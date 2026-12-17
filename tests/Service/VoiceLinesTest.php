<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Command\VoiceLines;
use App\Service\{FolgerPlay, PlayEdition};
use PHPUnit\Framework\TestCase;

final class VoiceLinesTest extends TestCase
{
    public function testDefaultAndOverrideUseSeparateProfiles(): void
    {
        $roles = json_decode(file_get_contents(dirname(__DIR__, 2).'/resources/themes/default/theme.json'), true, flags: JSON_THROW_ON_ERROR)['roles'];
        foreach ($roles as $id => $role) {
            $voice = VoiceLines::voice($id, $role['voice']['voicestudio']);
            self::assertNotEmpty($voice['profile']);
            self::assertArrayNotHasKey('design', $voice);
        }
        $default = $roles['Polonius_Ham']['voice']['voicestudio'];
        $override = ['name' => 'Polonius_American_Accent', 'profile' => 'alternate'];
        self::assertSame('alternate', VoiceLines::voice('Polonius_Ham', $default, $override)['profile']);
        $this->expectException(\DomainException::class);
        VoiceLines::voice('Polonius_Ham', $default, ['name' => 'American', 'profile' => $default['profile']]);
    }

    public function testMissingIdentityBlocksRendering(): void
    {
        $this->expectException(\DomainException::class);
        VoiceLines::voice('Polonius_Ham', ['design' => 'elderly']);
    }

    public function testEverySpokenLineIsPreservedInOrder(): void
    {
        $root = dirname(__DIR__, 2).'/resources';
        $batch = json_decode(file_get_contents($root.'/themes/default/lines.json'), true, flags: JSON_THROW_ON_ERROR);
        $roles = json_decode(file_get_contents($root.'/themes/default/theme.json'), true, flags: JSON_THROW_ON_ERROR)['roles'];
        $plays = new FolgerPlay(new PlayEdition($root));
        $expected = $actual = [];
        foreach (array_unique(array_merge(...array_values(array_column($roles, 'works')))) as $work) {
            foreach ($plays->read($work)['scenes'] as $scene) {
                foreach ($scene['items'] as $item) {
                    if (is_array($item)) {
                        foreach ($item['who'] as $id) {
                            if (isset($roles[$id])) {
                                foreach ($item['lines'] as $line => $text) {
                                    $expected[] = [$work, $id, $item['id'], $line, $text];
                                }
                            }
                        }
                    }
                }
            }
        }
        foreach ($batch['rows'] as [$work,,, $id, $speech, $line, $part, $text, $code]) {
            self::assertLessThanOrEqual(300, mb_strlen($text));
            self::assertSame(hash('sha256', json_encode(['bard.voice/1', $id, $batch['voices'][$id], $text], JSON_THROW_ON_ERROR)), $code);
            if ($part === 0) {
                $actual[] = [$work, $id, $speech, $line, $text];
            } else {
                $actual[array_key_last($actual)][4] .= ' '.$text;
            }
        }
        self::assertSame($expected, $actual);
        self::assertSame(['No.'], VoiceLines::parts('No.'));
    }
}
