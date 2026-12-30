<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230200000 extends AbstractMigration
{
    /** The default categories in English and in French: databases created in French may hold French names in both columns */
    private const FIXED = [
        'Rent', 'Loyer',
        'Loan', 'Prêt',
        'Power (Electricity, gas...)', 'Énergie (électricité, gaz...)',
        'Internet subscription', 'Abonnement internet',
        'Mobile subscription', 'Abonnement téléphone',
        'Insurance', 'Assurance',
        'Property tax', 'Taxe foncière',
        'Condominium fees', 'Taxe de copropriété',
        'Tax', 'Taxe',
        'Hosting', 'Hébergement de serveurs',
        'Salary', 'Salaire',
    ];

    private const ESSENTIAL = [
        'Supermarket and groceries', 'Supermarchés et épiceries',
        'Outdoor Market', 'Marché d\'extérieur',
        'Bakery', 'Boulangerie',
        'Doctor, medical centre', 'Docteur, centre médical',
        'Pharmacy', 'Pharmacie',
        'Gasoline', 'Essence',
        'Train',
        'Tramway or subway', 'Tramway ou métro',
        'Bus',
        'Car park', 'Parking',
        'Highway toll', 'Péages',
        'Laundry', 'Lessive',
        'Shampoo', 'Shampoing',
        'Tissues', 'Mouchoirs',
        'Plumbing', 'Plomberie',
        'Bank fee', 'Frais banquaire',
    ];

    public function getDescription(): string
    {
        return 'Add a budget level to the sub categories, guessed for the default ones';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sub_category ADD budget_level VARCHAR(20) DEFAULT NULL');
        $this->addSql("UPDATE sub_category s INNER JOIN top_category t ON t.id = s.top_category_id SET s.budget_level = IF(t.transaction_type = 'Revenues', 'variable', 'optional')");
        $this->setLevel('fixed', self::FIXED);
        $this->setLevel('essential', self::ESSENTIAL, " AND budget_level = 'optional'");
        $this->addSql('ALTER TABLE sub_category CHANGE budget_level budget_level VARCHAR(20) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sub_category DROP budget_level');
    }

    /**
     * @param string[] $names
     */
    private function setLevel(string $level, array $names, string $condition = ''): void
    {
        $marks = implode(', ', array_fill(0, count($names), '?'));
        $this->addSql("UPDATE sub_category SET budget_level = ? WHERE (name_en IN ($marks) OR name_fr IN ($marks))$condition", [$level, ...$names, ...$names]);
    }
}
