<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\{FolgerPlay, FolgerRoles, PlayEdition};
use PHPUnit\Framework\TestCase;

final class RoleCountTest extends TestCase
{
    public function testCrossPlayIdentitiesAndCorrectedReferences(): void
    {
        $edition = new PlayEdition(dirname(__DIR__, 2).'/resources');
        $roles = (new FolgerRoles($edition))->all();
        self::assertSame(['henry4p1', 'henry4p2', 'merrywives'], $roles['Falstaff_1H4']['works']);
        self::assertSame('Q673361', $roles['Romeo_Rom']['qid']);
        self::assertSame('Q15829750', $roles['PrinceEscalus_Rom']['qid']);
        self::assertSame('Q4902480', $roles['Bianca_Oth']['qid']);
        self::assertSame('Q5371628', $roles['Emilia_Oth']['qid']);
        self::assertArrayHasKey('ATTENDANTS_Err', $roles);
        $play = (new FolgerPlay($edition))->read('comedyerrors');
        self::assertSame(609, array_sum(array_column($play['counts'], 'speeches')));
        self::assertSame(263, $play['counts']['Adriana_Err']['lines']);
        self::assertArrayNotHasKey('ATTENDANTS_Err', $play['counts']);
    }
}
