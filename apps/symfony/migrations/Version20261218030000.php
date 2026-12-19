<?php
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261218030000 extends AbstractMigration
{
public function up(Schema $schema): void {
$this->addSql(<<<'SQL'
CREATE TABLE staff_users (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 email text UNIQUE NOT NULL, password_hash text NOT NULL,
 role text NOT NULL CHECK(role IN ('ADMIN','MANAGER','RECEPTIONIST','MECHANIC')),
 mechanic_id bigint UNIQUE REFERENCES mechanics,
 CHECK ((role='MECHANIC') = (mechanic_id IS NOT NULL))
);
SQL);
$this->addSql(<<<'SQL'
CREATE TABLE staff_sessions (
 token_hash text PRIMARY KEY, user_id bigint NOT NULL REFERENCES staff_users ON DELETE CASCADE,
 expires_at timestamptz NOT NULL DEFAULT now()+interval '8 hours'
);
SQL);
$this->addSql(<<<'SQL'
CREATE TABLE security_audit (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 actor_id bigint, action text NOT NULL, subject_id bigint,
 occurred_at timestamptz NOT NULL DEFAULT now()
);
SQL);
}
public function down(Schema $schema): void {
$this->addSql('DROP TABLE staff_sessions, security_audit, staff_users');
}
}
