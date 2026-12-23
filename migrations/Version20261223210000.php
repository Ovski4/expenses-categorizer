<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Name the categories in English and in French, and choose the ones to exclude from the graphs';
    }

    public function up(Schema $schema): void
    {
        foreach (['top_category' => 'transaction_type', 'sub_category' => 'top_category_id'] as $table => $parent) {
            $this->addSql("ALTER TABLE $table CHANGE name name_en VARCHAR(255) NOT NULL, ADD name_fr VARCHAR(255) DEFAULT NULL");
            $this->addSql("UPDATE $table SET name_fr = name_en");
            $this->addSql("ALTER TABLE $table CHANGE name_fr name_fr VARCHAR(255) NOT NULL");
            $this->addSql("CREATE UNIQUE INDEX {$table}_fr_unique ON $table (name_fr, $parent)");
        }

        $this->addSql('ALTER TABLE top_category ADD excluded_from_graphs TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql("UPDATE top_category SET excluded_from_graphs = 1 WHERE name_en IN ('Transfer', 'Virements')");
    }

    public function down(Schema $schema): void
    {
        foreach (['top_category', 'sub_category'] as $table) {
            $this->addSql("DROP INDEX {$table}_fr_unique ON $table");
            $this->addSql("ALTER TABLE $table CHANGE name_en name VARCHAR(255) NOT NULL, DROP name_fr");
        }

        $this->addSql('ALTER TABLE top_category DROP excluded_from_graphs');
    }
}
