<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218040000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE import_batches (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    file_name text NOT NULL,
    status text NOT NULL DEFAULT 'pending',
    total_rows integer NOT NULL DEFAULT 0,
    processed_rows integer NOT NULL DEFAULT 0,
    failed_rows integer NOT NULL DEFAULT 0
);
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE import_rows (
    batch_id bigint NOT NULL REFERENCES import_batches ON DELETE CASCADE,
    row_number integer NOT NULL,
    source_hash text NOT NULL,
    sku text,
    name text,
    unit text,
    active boolean,
    status text NOT NULL DEFAULT 'pending',
    error_payload text,
    PRIMARY KEY (batch_id, row_number)
);
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX import_rows_sku ON import_rows(batch_id, sku, row_number);
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX spare_parts_normalized ON spare_parts (upper(btrim(sku)));
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE import_rows, import_batches;');
        $this->addSql('DROP INDEX spare_parts_normalized');
    }
}
