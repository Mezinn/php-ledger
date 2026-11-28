<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Escrow holds and the log of what happened to each, one row per request.
 */
final class Version20261128130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create escrow holds and their history';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE holds (
                id             uuid           PRIMARY KEY,
                deal_reference text           NOT NULL UNIQUE,
                seller_account uuid           NOT NULL,
                buyer_account  uuid           NOT NULL,
                currency       text           NOT NULL,
                amount         numeric(38, 0) NOT NULL CHECK (amount > 0),
                fee            numeric(38, 0) NOT NULL CHECK (fee >= 0 AND fee < amount),
                status         text           NOT NULL CHECK (status IN ('open', 'disputed', 'released', 'refunded')),
                opened_at      timestamptz    NOT NULL,
                settled_at     timestamptz,
                FOREIGN KEY (seller_account, currency) REFERENCES accounts (id, currency),
                FOREIGN KEY (buyer_account, currency) REFERENCES accounts (id, currency),
                CHECK (seller_account <> buyer_account),
                CHECK ((status IN ('released', 'refunded')) = (settled_at IS NOT NULL))
            )
            SQL);
        $this->addSql("CREATE INDEX holds_unsettled ON holds (currency) WHERE status IN ('open', 'disputed')");

        $this->addSql(<<<'SQL'
            CREATE TABLE hold_events (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                hold_id         uuid        NOT NULL REFERENCES holds (id),
                action          text        NOT NULL,
                idempotency_key text        NOT NULL UNIQUE,
                occurred_at     timestamptz NOT NULL
            )
            SQL);
        $this->addSql('CREATE INDEX hold_events_by_hold ON hold_events (hold_id, id)');
        $this->addSql('CREATE TRIGGER hold_events_append_only BEFORE UPDATE OR DELETE ON hold_events FOR EACH ROW EXECUTE FUNCTION ledger_reject_change()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE hold_events');
        $this->addSql('DROP TABLE holds');
    }
}
