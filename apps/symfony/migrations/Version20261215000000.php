<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create customers and vehicles or adopt the original workshop tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS customers (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                name varchar(150) NOT NULL CHECK (length(trim(name)) > 0),
                email varchar(254) NOT NULL UNIQUE CHECK (email = lower(trim(email))),
                phone varchar(30) NOT NULL CHECK (length(phone) >= 5),
                created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS vehicles (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                customer_id bigint NOT NULL REFERENCES customers(id) ON DELETE RESTRICT,
                plate_number varchar(20) NOT NULL UNIQUE CHECK (plate_number ~ '^[A-Z0-9]+$'),
                make varchar(100) NOT NULL CHECK (length(trim(make)) > 0),
                model varchar(100) NOT NULL CHECK (length(trim(model)) > 0),
                year smallint NOT NULL CHECK (year >= 1886),
                created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IF NOT EXISTS vehicles_owner_idx ON vehicles(customer_id, id)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE vehicles');
        $this->addSql('DROP TABLE customers');
    }
}
