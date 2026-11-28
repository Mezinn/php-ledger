<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The ledger: currencies, accounts, transactions and postings.
 *
 * The application keeps these rules; the schema keeps them again, so that a bug, a manual
 * query or a future service writing to the same tables can't break the books either:
 *
 *  - every transaction has at least two postings and sums to zero per currency
 *    (a deferred constraint trigger, checked at commit);
 *  - a posting is in the currency of its account (composite foreign key);
 *  - only external accounts go below zero (check constraint);
 *  - transactions and postings are never updated or deleted (trigger).
 */
final class Version20261128120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the ledger: currencies, accounts, transactions and postings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE currencies (
                code  text     PRIMARY KEY CHECK (code ~ '^[A-Z][A-Z0-9]{1,9}$'),
                scale smallint NOT NULL CHECK (scale BETWEEN 0 AND 18)
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE accounts (
                id              uuid           PRIMARY KEY,
                type            text           NOT NULL CHECK (type IN ('wallet', 'escrow', 'fees', 'external')),
                currency        text           NOT NULL REFERENCES currencies (code),
                owner           text,
                balance         numeric(38, 0) NOT NULL DEFAULT 0,
                idempotency_key text           UNIQUE,
                created_at      timestamptz    NOT NULL DEFAULT now(),
                UNIQUE (id, currency),
                CONSTRAINT accounts_no_overdraft CHECK (type = 'external' OR balance >= 0),
                CONSTRAINT accounts_only_wallets_have_owners CHECK ((type = 'wallet') = (owner IS NOT NULL))
            )
            SQL);
        $this->addSql("CREATE UNIQUE INDEX accounts_one_system_account_per_currency ON accounts (type, currency) WHERE type <> 'wallet'");
        $this->addSql('CREATE INDEX accounts_by_owner ON accounts (owner) WHERE owner IS NOT NULL');

        $this->addSql(<<<'SQL'
            CREATE TABLE transactions (
                id              uuid        PRIMARY KEY,
                idempotency_key text        NOT NULL UNIQUE,
                fingerprint     char(64)    NOT NULL,
                kind            text        NOT NULL,
                reference       text,
                posted_at       timestamptz NOT NULL
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE postings (
                id             bigint         GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                transaction_id uuid           NOT NULL REFERENCES transactions (id),
                account_id     uuid           NOT NULL,
                currency       text           NOT NULL,
                amount         numeric(38, 0) NOT NULL CHECK (amount <> 0),
                balance_after  numeric(38, 0) NOT NULL,
                FOREIGN KEY (account_id, currency) REFERENCES accounts (id, currency),
                UNIQUE (transaction_id, account_id)
            )
            SQL);
        $this->addSql('CREATE INDEX postings_by_account ON postings (account_id, id DESC)');

        $this->addSql(<<<'SQL'
            CREATE FUNCTION ledger_reject_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION '% is append-only: % is not allowed', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = 'restrict_violation';
            END
            $$
            SQL);
        $this->addSql('CREATE TRIGGER transactions_append_only BEFORE UPDATE OR DELETE ON transactions FOR EACH ROW EXECUTE FUNCTION ledger_reject_change()');
        $this->addSql('CREATE TRIGGER postings_append_only BEFORE UPDATE OR DELETE ON postings FOR EACH ROW EXECUTE FUNCTION ledger_reject_change()');

        $this->addSql(<<<'SQL'
            CREATE FUNCTION ledger_assert_balanced() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                tx         uuid;
                legs       integer;
                unbalanced text;
            BEGIN
                -- Fired for both tables; each branch only reads a column its table has.
                IF TG_TABLE_NAME = 'transactions' THEN
                    tx := NEW.id;
                ELSE
                    tx := NEW.transaction_id;
                END IF;

                SELECT count(*) INTO legs FROM postings WHERE transaction_id = tx;

                IF legs < 2 THEN
                    RAISE EXCEPTION 'transaction % has % posting(s), at least 2 are required', tx, legs
                        USING ERRCODE = 'check_violation';
                END IF;

                SELECT string_agg(currency || ' ' || total, ', ') INTO unbalanced
                FROM (
                    SELECT currency, sum(amount) AS total
                    FROM postings
                    WHERE transaction_id = tx
                    GROUP BY currency
                    HAVING sum(amount) <> 0
                ) AS sums;

                IF unbalanced IS NOT NULL THEN
                    RAISE EXCEPTION 'transaction % does not balance: %', tx, unbalanced
                        USING ERRCODE = 'check_violation';
                END IF;

                RETURN NULL;
            END
            $$
            SQL);
        // Deferred to commit: postings are inserted after their transaction row, and in between
        // the transaction is legitimately incomplete.
        $this->addSql('CREATE CONSTRAINT TRIGGER transactions_balanced AFTER INSERT ON transactions DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION ledger_assert_balanced()');
        $this->addSql('CREATE CONSTRAINT TRIGGER postings_balanced AFTER INSERT ON postings DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION ledger_assert_balanced()');

        $this->addSql(<<<'SQL'
            INSERT INTO currencies (code, scale) VALUES
                ('USD', 2), ('EUR', 2), ('PLN', 2), ('UAH', 2),
                ('USDT', 6), ('BTC', 8), ('ETH', 18)
            SQL);

        // One external, escrow and fees account per currency, so that looking them up never writes.
        $this->addSql(<<<'SQL'
            INSERT INTO accounts (id, type, currency)
            SELECT gen_random_uuid(), type, code
            FROM currencies CROSS JOIN (VALUES ('external'), ('escrow'), ('fees')) AS system (type)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE postings');
        $this->addSql('DROP TABLE transactions');
        $this->addSql('DROP TABLE accounts');
        $this->addSql('DROP TABLE currencies');
        $this->addSql('DROP FUNCTION ledger_assert_balanced');
        $this->addSql('DROP FUNCTION ledger_reject_change');
    }
}
