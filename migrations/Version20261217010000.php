<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217010000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bard_role_count (work_id VARCHAR(32) NOT NULL, character_id VARCHAR(64) NOT NULL,
            words INT NOT NULL, lines INT NOT NULL, speeches INT NOT NULL, PRIMARY KEY (work_id, character_id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE bard_role_count');
    }
}
