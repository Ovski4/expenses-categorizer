<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add an index to sum the transactions of an account faster';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX transaction_balance ON transaction (account_id, created_at, amount)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX transaction_balance ON transaction');
    }
}
