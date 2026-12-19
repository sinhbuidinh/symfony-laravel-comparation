<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218050000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
ALTER TABLE import_batches
    ADD COLUMN last_processed_row integer GENERATED ALWAYS AS (processed_rows) STORED,
    ADD COLUMN worker_active boolean NOT NULL DEFAULT false;
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE import_batches DROP COLUMN worker_active, DROP COLUMN last_processed_row');
    }
}
