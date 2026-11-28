<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create exchange rates';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE exchange_rates (
                base  text            NOT NULL REFERENCES currencies (code),
                quote text            NOT NULL REFERENCES currencies (code),
                rate  numeric(38, 18) NOT NULL CHECK (rate > 0),
                as_of timestamptz     NOT NULL,
                PRIMARY KEY (base, quote),
                CHECK (base <> quote)
            )
            SQL);
        // One quote per pair in either direction.
        $this->addSql('CREATE UNIQUE INDEX exchange_rates_one_per_pair ON exchange_rates (least(base, quote), greatest(base, quote))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE exchange_rates');
    }
}
