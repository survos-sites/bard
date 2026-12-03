<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\PlayEdition;
use PHPUnit\Framework\TestCase;

final class PlayEditionTest extends TestCase
{
    public function testTheFolgerCitationResolvesToTheOriginalSpeech(): void
    {
        $edition = new PlayEdition(dirname(__DIR__, 2).'/resources');
        $sources = $edition->sources('hamlet');
        self::assertSame('Q41567', $sources['article']['wikidata']);
        self::assertStringEndsWith('/tei/hamlet.xml', $sources['tei']);
        self::assertNull($edition->sources('sonnets'));

        $speeches = array_column($edition->passages('hamlet'), null, 'id');
        $turn = $speeches['sp-1762'];
        self::assertSame('HAMLET', $turn['speaker']);
        self::assertStringContainsString('Act 3', $turn['location']);
        self::assertStringContainsString('Scene 1', $turn['location']);
        self::assertMatchesRegularExpression('/To be,? or not to be/iu', $turn['text']);
    }
}
