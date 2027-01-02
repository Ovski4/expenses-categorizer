<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102140000 extends AbstractMigration
{
    /** The default categories in English and in French: databases created in French may hold French names in both columns */
    private const array FIXED_AND_ESSENTIAL = [
        'Rent', 'Loyer',
        'Loan', 'Prêt',
        'Power (Electricity, gas...)', 'Énergie (électricité, gaz...)',
        'Internet subscription', 'Abonnement internet',
        'Mobile subscription', 'Abonnement téléphone',
        'Insurance', 'Assurance',
        'Property tax', 'Taxe foncière',
        'Condominium fees', 'Taxe de copropriété',
        'Tax', 'Taxe',
    ];

    private const array FIXED = [
        'Hosting', 'Hébergement de serveurs',
        'Salary', 'Salaire',
    ];

    private const array ESSENTIAL = [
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
        return 'Tell fixed sub categories from variable ones, and essential from optional ones, guessed for the default ones';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sub_category ADD fixed TINYINT DEFAULT 0 NOT NULL, ADD essential TINYINT DEFAULT 0 NOT NULL');
        $this->check('fixed', [...self::FIXED_AND_ESSENTIAL, ...self::FIXED]);
        $this->check('essential', [...self::FIXED_AND_ESSENTIAL, ...self::ESSENTIAL], " AND t.transaction_type = 'Expenses'");
        $this->addSql('ALTER TABLE sub_category CHANGE fixed fixed TINYINT NOT NULL, CHANGE essential essential TINYINT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sub_category DROP fixed, DROP essential');
    }

    /**
     * @param string[] $names
     */
    private function check(string $column, array $names, string $condition = ''): void
    {
        $marks = implode(', ', array_fill(0, count($names), '?'));
        $this->addSql(
            "UPDATE sub_category s INNER JOIN top_category t ON t.id = s.top_category_id SET s.$column = 1 WHERE (s.name_en IN ($marks) OR s.name_fr IN ($marks))$condition",
            [...$names, ...$names],
        );
    }
}
