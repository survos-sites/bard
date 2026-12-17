<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\RoleCount;
use PHPUnit\Framework\TestCase;

final class RoleCountTest extends TestCase
{
    public function testLineBreaksAndSilentRoles(): void
    {
        $role = new RoleCount('hamlet', 'hamlet');
        self::assertSame(0, $role->lines);
        $role->addSpeech("To be,\n[p]or not to be.[p] ", 6);
        $role->addSpeech('Prose.', 1);
        self::assertSame([7, 3, 2], [$role->words, $role->lines, $role->speeches]);
    }
}
