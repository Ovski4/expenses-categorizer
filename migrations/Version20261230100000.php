<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230100000 extends AbstractMigration
{
    private const array UUID_COLUMNS = [
        'account' => ['id' => 'NOT NULL'],
        'top_category' => ['id' => 'NOT NULL'],
        'sub_category' => ['id' => 'NOT NULL', 'top_category_id' => 'NOT NULL'],
        'sub_category_transaction_rule' => ['id' => 'NOT NULL', 'sub_category_id' => 'NOT NULL'],
        'transaction' => ['id' => 'NOT NULL', 'sub_category_id' => 'DEFAULT NULL', 'account_id' => 'DEFAULT NULL'],
        'tag' => ['id' => 'NOT NULL'],
        'tag_transaction' => ['tag_id' => 'NOT NULL', 'transaction_id' => 'NOT NULL'],
    ];

    public function getDescription(): string
    {
        return 'Remove the column comments that Doctrine no longer uses';
    }

    public function up(Schema $schema): void
    {
        $this->changeColumns('', '');
    }

    public function down(Schema $schema): void
    {
        $this->changeColumns(" COMMENT '(DC2Type:uuid)'", " COMMENT '(DC2Type:simple_array)'");
    }

    private function changeColumns(string $uuidComment, string $arrayComment): void
    {
        foreach (self::UUID_COLUMNS as $table => $columns) {
            $changes = [];
            foreach ($columns as $column => $nullability) {
                $changes[] = "CHANGE $column $column CHAR(36) $nullability$uuidComment";
            }

            $this->addSql("ALTER TABLE $table ".implode(', ', $changes));
        }

        $this->addSql("ALTER TABLE account CHANGE aliases aliases LONGTEXT DEFAULT NULL$arrayComment");
    }
}
