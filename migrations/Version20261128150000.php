<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create portfolios and trades';
    }

    public function up(Schema $schema): void
    {
        // A row to lock, so that writes to one portfolio queue up.
        $this->addSql('CREATE TABLE portfolios (id text PRIMARY KEY)');

        $this->addSql(<<<'SQL'
            CREATE TABLE trades (
                id              uuid           PRIMARY KEY,
                portfolio       text           NOT NULL REFERENCES portfolios (id),
                idempotency_key text           NOT NULL UNIQUE,
                side            text           NOT NULL CHECK (side IN ('buy', 'sell')),
                asset           text           NOT NULL REFERENCES currencies (code),
                quantity        numeric(38, 0) NOT NULL CHECK (quantity > 0),
                quote           text           NOT NULL REFERENCES currencies (code),
                total           numeric(38, 0) NOT NULL CHECK (total > 0),
                fee_currency    text           NOT NULL REFERENCES currencies (code),
                fee             numeric(38, 0) NOT NULL CHECK (fee >= 0),
                executed_at     timestamptz    NOT NULL,
                CHECK (asset <> quote),
                CHECK (fee_currency IN (asset, quote))
            )
            SQL);
        $this->addSql('CREATE INDEX trades_by_portfolio ON trades (portfolio, executed_at, id)');
        $this->addSql('CREATE TRIGGER trades_append_only BEFORE UPDATE OR DELETE ON trades FOR EACH ROW EXECUTE FUNCTION ledger_reject_change()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE trades');
        $this->addSql('DROP TABLE portfolios');
    }
}
