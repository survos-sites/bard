<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\{CharacterSources, FolgerPlay, LanternService, PlayEdition};
use PHPUnit\Framework\TestCase;

final class LanternServiceTest extends TestCase
{
    private PlayEdition $edition;
    private LanternService $service;

    protected function setUp(): void
    {
        $base = dirname(__DIR__, 2).'/resources';
        $this->edition = new PlayEdition($base);
        $this->service = new LanternService($this->edition, new FolgerPlay($this->edition), new CharacterSources($base.'/characters.json'));
    }

    public function testComedyOfErrors(): void
    {
        $docs = $this->service->documents('comedyerrors');
        self::assertSame(11, substr_count($docs['script'], '<scene '));
        self::assertSame(155, count($docs['staging']['events']));
        self::assertSame(['Egeon_Err'], $docs['staging']['roles']['EGEON']);
        self::assertStringContainsString('speaker="DROMIOOFSYRACUSE" ext="O.S."', $docs['script']);
        self::assertMatchesRegularExpression('~door is locked\..*?id="stg-0659".*?To Dromio\..*?Go, bid them~s', $docs['script']);
        self::assertSame(hash('sha256', $docs['script']), $docs['staging']['scriptSha256']);
        $events = array_column($docs['staging']['events'], null, 'id');
        self::assertContains('ATTENDANTS', $events['stg-0000']['onStage']);
        self::assertSame([], $events['stg-0158.1']['onStage']);
        self::assertSame('business', $events['stg-1400.1b']['type']);
        self::assertSame('stg-1400-1', $events['stg-1400.1b']['shot']);
    }

    public function testCastingReferences(): void
    {
        foreach (['comedyerrors', '12night'] as $work) {
            $staging = $this->service->documents($work)['staging'];
            $xp = $this->edition->tei($work);
            $roles = $staging['casting']['roles'];
            self::assertNotEmpty($roles);
            foreach ($roles as $id => $brief) {
                self::assertContains([$id], $staging['roles']);
                foreach ($brief['speeches'] ?? [] as $speech) {
                    self::assertSame(1, $xp->query("//t:sp[@xml:id='$speech']")->length);
                }
                if (isset($brief['twin'])) {
                    self::assertSame($id, $roles[$brief['twin']]['twin']);
                }
            }
        }
        self::assertSame('lanky', $roles['AndrewAguecheek_TN']['look']['build']);
        self::assertSame([35, 45], $roles['Maria_TN']['playingAge']);
    }

    public function testAllSpokenTextAndStageIdsSurviveInOrder(): void
    {
        foreach ($this->edition->works() as $work) {
            $xp = $this->edition->tei($work);
            $docs = $this->service->documents($work);
            $script = new \DOMDocument();
            $script->loadXML($docs['script']);
            $raw = $out = '';
            foreach ($xp->query('//t:body//t:sp//text()[not(ancestor::t:speaker or ancestor::t:stage or ancestor::t:head)]') as $n) {
                $raw .= $n->nodeValue;
            }
            foreach ($script->getElementsByTagName('line') as $n) {
                $out .= $n->textContent;
            }
            self::assertSame(preg_replace('/\s+/u', '', $raw), preg_replace('/\s+/u', '', $out), $work);
            $ids = [];
            foreach ($xp->query('//t:body//t:stage') as $n) {
                $ids[] = $n->getAttribute('xml:id');
            }
            self::assertSame($ids, array_column($docs['staging']['events'], 'id'), $work);
        }
    }
}
