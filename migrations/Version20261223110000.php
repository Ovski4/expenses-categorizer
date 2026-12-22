<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a type and a starting balance to the accounts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE account ADD type VARCHAR(20) DEFAULT \'checking\' NOT NULL, ADD starting_balance DOUBLE PRECISION DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE account DROP type, DROP starting_balance');
    }
}
