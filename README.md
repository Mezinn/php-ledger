# php-ledger

[![CI](https://github.com/Mezinn/php-ledger/actions/workflows/ci.yml/badge.svg)](https://github.com/Mezinn/php-ledger/actions/workflows/ci.yml)

A double-entry ledger for a P2P crypto platform: wallets in fiat and crypto, transfers with fees,
escrow holds for deals, FIFO P&L for traders and cross rates cached in Redis. Symfony 7.4,
PostgreSQL 16, Redis 7.

I've worked on this kind of system at a crypto exchange. This is a new implementation written from
scratch, with no code from there.

## Run it

```bash
git clone https://github.com/Mezinn/php-ledger.git
cd php-ledger
docker compose up -d --build --wait
```

The API is on <http://localhost:8080> (set `APP_PORT` to change it). The migrations create the
currencies (USD, EUR, PLN, UAH, USDT, BTC, ETH) and the system accounts.

```bash
make check       # pint, phpstan, deptrac and the tests, inside the container
make bench       # benchmark, writes docs/benchmark.md
make reconcile   # recompute balances from postings and check the books
```

An escrow deal:

```bash
key() { echo "demo-$(uuidgen)"; }
api() { curl -s -H 'Content-Type: application/json' -H "Idempotency-Key: $(key)" "$@"; }

seller=$(api -X POST localhost:8080/accounts -d '{"owner":"seller-1","currency":"USDT"}' | jq -r .id)
buyer=$(api -X POST localhost:8080/accounts -d '{"owner":"buyer-1","currency":"USDT"}' | jq -r .id)
api -X POST localhost:8080/deposits -d "{\"account\":\"$seller\",\"amount\":\"1000\"}" > /dev/null

# Lock 250 USDT of the seller's in escrow
hold=$(api -X POST localhost:8080/holds \
  -d "{\"deal\":\"p2p-1001\",\"seller\":\"$seller\",\"buyer\":\"$buyer\",\"amount\":\"250\",\"fee\":\"1.25\"}" | jq -r .id)

# Release: the buyer gets 248.75, the fee account 1.25
api -X POST localhost:8080/holds/$hold/release | jq '{status, history}'
curl -s localhost:8080/accounts/$buyer | jq .balance
docker compose exec app bin/console ledger:reconcile
```

## API

Every `POST` needs an `Idempotency-Key` header (8–128 printable characters). The first call returns
`201`. A repeat with the same key and body returns `200` with `Idempotent-Replayed: true`, and the
same key with a different body returns `409`. Amounts are decimal strings (`"10.50"`). Errors are
[RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) problem documents.

| Method and path | Body | |
| --- | --- | --- |
| `POST /accounts` | `owner`, `currency` | Open a wallet |
| `GET /accounts/{id}` | | Balance |
| `GET /accounts/{id}/history?limit=20&before=` | | Postings, newest first, keyset-paged |
| `POST /deposits` | `account`, `amount`, `reference?` | |
| `POST /withdrawals` | `account`, `amount`, `reference?` | |
| `POST /transfers` | `from`, `to`, `amount`, `fee?`, `reference?` | Sender pays the fee on top |
| `POST /holds` | `deal`, `seller`, `buyer`, `amount`, `fee?` | Lock seller funds for a deal |
| `GET /holds/{id}` | | Status and history |
| `POST /holds/{id}/release` | | To the buyer, minus the fee |
| `POST /holds/{id}/refund` | | Back to the seller |
| `POST /holds/{id}/dispute` | | Freeze until resolved |
| `POST /holds/{id}/resolve` | `winner`: `buyer` or `seller` | |
| `PUT /rates/{base}/{quote}` | `rate` | Set a direct quote (no key needed) |
| `GET /rates/{base}/{quote}` | | Direct or derived rate, with the path |
| `POST /portfolios/{id}/trades` | `side`, `asset`, `quote`, `quantity`, `total`, `fee?`, `fee_currency?`, `executed_at?` | Record a fill |
| `GET /portfolios/{id}/pnl?currency=EUR` | | Positions, realised/unrealised, fees |

404 for unknown ids. 409 for a reused key, a hold in the wrong state or a second hold for one deal.
422 for insufficient funds, too many decimals, an unknown currency or a bad field.

There is no auth. In a real deployment only the seller would release and only an arbiter would resolve.

## How it works

### Ledger

Each transaction is two or more postings that sum to zero per currency. A posting adds its signed
amount to the account balance. Deposits and withdrawals go through one external account per
currency, and that is the only account type allowed to go negative. So all balances of a currency
always sum to zero.

Amounts are integers in minor units: `Brick\Math\BigInteger` in PHP and `numeric(38,0)` in Postgres.
A PHP `int` can't hold ETH in wei past about 9.22 ETH. Parsing never rounds: `"0.001"` USD is an
error. Rounding happens only when a rate or ratio is applied, half to even, once.

Postgres checks the same rules again, in case the code has a bug:

- a deferred constraint trigger rejects a transaction at commit unless it has two or more postings and balances;
- a composite foreign key keeps a posting in its account's currency;
- a `CHECK` constraint blocks overdrafts on non-external accounts;
- triggers reject `UPDATE` and `DELETE` on transactions, postings, hold events and trades.

All money movement goes through
[`PostTransactionHandler`](src/Ledger/Application/PostTransaction/PostTransactionHandler.php):

```mermaid
sequenceDiagram
    participant H as PostTransactionHandler
    participant DB as Postgres
    H->>DB: BEGIN
    H->>DB: look up the idempotency key (replay if found)
    H->>DB: SELECT … FROM accounts WHERE id IN (…) ORDER BY id FOR UPDATE
    H->>DB: look up the key again
    H->>H: apply entries, check funds
    H->>DB: INSERT transaction … ON CONFLICT (idempotency_key) DO NOTHING
    H->>DB: INSERT postings, UPDATE balances
    H->>DB: COMMIT (deferred balance trigger runs)
```

### Concurrency

Accounts are locked with `SELECT … FOR UPDATE`, sorted by id, under the default `READ COMMITTED`.
Two transfers over the same accounts wait for each other instead of reading the same balance, and
the fixed lock order rules out deadlocks. I chose row locks over optimistic versioning because the
escrow and fee accounts take part in almost every deal. With optimistic writes they would keep
conflicting and retrying.

[`DbalTransactionRunner`](src/Shared/Infrastructure/Persistence/DbalTransactionRunner.php) retries
the whole unit of work up to 5 times on a deadlock, a serialization failure or a lost idempotency
race. It calls `BEGIN`/`COMMIT` itself instead of `Connection::transactional()`. When a deferred
trigger fails the `COMMIT`, `transactional()` reports "no active transaction" and the real error is lost.

The [concurrency tests](tests/Integration/Ledger/ConcurrencyTest.php) fork 8 processes, each with
its own connection ([`Parallel`](src/Shared/Infrastructure/Process/Parallel.php)), and check that:

- 1,200 random transfers among 10 wallets lose exactly the fees, with no negative balances and clean reconciliation;
- one request sent 8 times at once with one key is booked once, and all 8 callers get the same transaction;
- 8 withdrawals of 30.00 from a 100.00 wallet produce exactly 3 successes;
- a release racing a refund on one hold produces exactly one winner.

### Idempotency

The key is stored in the same database transaction as the booking. A failed request leaves no key
behind, so the client can fix the cause and retry with the same key. Two requests match when their
fingerprints match: a hash of the kind, the reference and each account's amount. The JSON body
itself isn't compared. Concurrent duplicates are handled by the locks, or by the unique index on the
key when they touch different accounts.

An escrow settlement is booked under a key derived from the hold (`hold:{id}:settle`), not from the
client's key. Whichever path ends the hold (release, refund or resolve), it pays out at most once.

### Escrow

```
open ──release──▶ released
  │ ╲──refund───▶ refunded
  └──dispute──▶ disputed ──resolve(buyer)──▶ released
                         └─resolve(seller)─▶ refunded
```

[`Hold`](src/Escrow/Domain/Hold.php) returns the ledger entries a transition needs, and the escrow
context books them through the ledger's application layer. The hold row is locked first, then its
accounts in id order. Each action is written to `hold_events`, which serves as both the history and
the replay record.

### P&L

[`Position`](src/Portfolio/Domain/Position.php) keeps FIFO lots. Selling part of a lot takes
`cost × sold ÷ quantity` of its cost, rounded once, and the rest stays with the lot, so no minor unit
is lost. Fees count toward the cost basis or the proceeds, in the asset or the quote currency.
Positions are rebuilt by replaying trades in execution order. A backdated sell is rejected if the
position at that time couldn't cover it. Unrealised P&L and totals in a reporting currency use the
current cross rates. Pairs with no rate are listed as unpriced.

### Rates

[`CrossRateCalculator`](src/Rates/Domain/CrossRateCalculator.php) runs a BFS over the quotes, up to
3 hops. Inverse rates are computed with 12 guard digits and the product is rounded once to 18 places.
Results are cached in Redis under a generation number. Setting a quote increments the generation,
which invalidates every cached rate without `SCAN`/`DEL`. The increment happens after the quote is
committed. A lookup reads the generation once and stores its result under that same generation, so a
rate computed from old quotes never lands under the new generation.

### Reconciliation

`ledger:reconcile` recomputes everything from the postings and checks that:

- every balance equals the sum of its account's postings;
- every `balance_after` equals the running sum (a gap means a lost update);
- every transaction balances per currency;
- each currency sums to zero;
- each escrow account holds exactly its open and disputed holds.

It exits non-zero and prints what's wrong. It doesn't change any data. About 110 ms over 59,000 postings.

## Code layout

```
src/
├── Shared/      Money, Currency, ids, error types, transaction runner, HTTP plumbing, Parallel
├── Ledger/      accounts, transactions, deposits/withdrawals/transfers, history, reconciliation checks
├── Escrow/      holds
├── Rates/       quotes, cross rates, Redis cache
├── Portfolio/   trades, FIFO positions, P&L
└── Benchmark/   ledger:benchmark
```

Each context has `Domain`, `Application` and `Infrastructure` layers.
[Deptrac](deptrac.yaml) keeps Symfony, Doctrine and Redis out of the domain and application layers.
Contexts talk only through application layers: Escrow → Ledger and Portfolio → Rates. Pest
architecture tests ban floats and float functions in `src/` and require `final` classes and strict types.
PHPStan runs at max level with the strict, deprecation and Symfony rules. Data access uses DBAL with
no ORM, so every lock and `ON CONFLICT` clause appears in the code.

143 tests: unit, architecture, integration against real Postgres and Redis, and API. They use a
separate `ledger_test` database. The reset helper refuses to run on any database whose name doesn't
end in `_test`.

## Benchmarks

`make bench` on an Apple M3 with Docker Desktop (8 CPUs, ~8 GB). PostgreSQL 16 runs with default
settings, `synchronous_commit` on. PHP 8.3 runs with OPcache. Writers are forked processes that call
the same use cases as the API. Raw output: [`docs/benchmark.md`](docs/benchmark.md), source:
[`BenchmarkCommand`](src/Benchmark/BenchmarkCommand.php).

| Scenario | Ops | ops/s | p50 ms | p95 ms | p99 ms |
| --- | ---: | ---: | ---: | ---: | ---: |
| Transfer, 1 writer | 500 | 1,285 | 0.7 | 0.9 | 1.1 |
| Transfer between 1,000 wallets, 8 writers | 4,000 | 4,914 | 1.5 | 2.3 | 2.8 |
| Transfer with fee (one fee account), 8 writers | 4,000 | 1,509 | 5.2 | 5.9 | 7.7 |
| Transfer into one wallet, 8 writers | 4,000 | 1,759 | 4.4 | 5.2 | 6.8 |
| Escrow open + release, 8 writers | 4,000 | 634 | 5.2 | 43.7 | 95.1 |
| Transfer over HTTP (nginx + php-fpm), 8 clients | 4,000 | 429 | 18.1 | 24.5 | 28.8 |

Throughput varied by about 10% across three runs. The escrow p99 varied more: 41, 42 and 95 ms.

When transfers are spread over many wallets, 8 writers do about 3.8× the work of one. Once every
transfer also touches one shared row (the fee account, or one popular wallet), they queue on that
row's lock and the gain drops to 1.2–1.4×. Splitting hot accounts into sub-accounts would fix this.
I haven't done it here.

A single HTTP request takes 8.2 ms p50 against 0.7 ms in-process. Most of the difference is kernel
boot and a new Postgres connection per request. PgBouncer and a long-running worker (FrankenPHP,
RoadRunner) would remove most of it.

## Not implemented

- Auth and roles.
- Automatic expiry of open holds.
- Currency exchange inside the ledger (the transaction model supports it; there's no endpoint).
- Sharding hot system accounts, partitioning `postings`.
- An outbox for publishing events.

## License

MIT
