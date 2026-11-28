# Double-entry ledger with escrow and P&L on Symfony

[![CI](https://github.com/Mezinn/php-ledger/actions/workflows/ci.yml/badge.svg)](https://github.com/Mezinn/php-ledger/actions/workflows/ci.yml)

A ledger for a crypto P2P platform: wallets in fiat and crypto, transfers with fees, escrow holds
for deals (lock, release, refund, dispute), FIFO profit and loss for traders, and cross-currency
rates cached in Redis. It's a from-scratch, open-source take on the kind of ledger and escrow I
worked on for a crypto exchange's P2P platform. None of that code is in here; this is written for
people to read.

The point of the project is the money logic and how it holds up under load: every transaction
sums to zero, balances can't go wrong when many requests hit the same account at once, a retried
request is never booked twice, and the database refuses a broken transaction even if the code
didn't.

On a laptop (Apple M3, Docker Desktop), one writer books a transfer in **0.7 ms** (p50) and eight
parallel writers do about **4,400–4,900 transfers a second**. Reconciliation afterwards recomputes
every balance from the postings and finds nothing wrong. [Numbers and method below.](#benchmarks)

## What's in here

- **Double-entry bookkeeping.** Every transaction is two or more postings that sum to zero per
  currency. Deposits and withdrawals go through an external account per currency, so the whole
  book always sums to zero.
- **Exact money.** Amounts are arbitrary-precision integers in minor units (`brick/math`,
  `numeric(38,0)` in Postgres). ETH has 18 decimals; a 64-bit integer would overflow at 9.22 ETH.
  No floats anywhere, and an architecture test makes sure of it.
- **Idempotency keys on every money write.** A repeated request gets the original response back,
  with `Idempotent-Replayed: true`. The same key with a different request is a 409.
- **Concurrency safety.** Row locks taken in a fixed order, checked by tests that fork eight
  processes and hammer the same accounts: no lost updates, no double spends, no deadlocks.
- **The database as a second line of defence.** A deferred constraint trigger rejects any
  transaction that doesn't balance, a composite foreign key keeps postings in their account's
  currency, a check constraint stops overdrafts, and triggers make the journal append-only.
- **Escrow.** A hold locks the seller's funds when a deal opens, releases them to the buyer minus
  the fee, refunds the seller, or waits for an arbiter after a dispute. A hold can be paid out once,
  enforced by the ledger itself.
- **P&L.** Positions costed first in, first out, realised and unrealised results, fees in the asset
  or the quote currency, totals in any reporting currency at the current cross rates. Rounding never
  loses or invents a minor unit.
- **Cross rates.** The shortest path through the known quotes (BTC → USDT → USD → EUR), computed
  with guard digits, cached in Redis and invalidated atomically when any quote changes.
- **Reconciliation.** `ledger:reconcile` recomputes every balance from the postings and checks
  every invariant of the books. It reports; it never "fixes".
- **Strict by construction.** Bounded contexts guarded by Deptrac, PHPStan at max level with strict
  rules, Pest architecture tests, `declare(strict_types=1)` and `final` everywhere.

## Run it

You need Docker.

```bash
git clone https://github.com/Mezinn/php-ledger.git
cd php-ledger
docker compose up -d --build --wait
```

The first start runs the migrations, which also create the currencies (USD, EUR, PLN, UAH, USDT,
BTC, ETH) and the system accounts. The API is on <http://localhost:8080>; set `APP_PORT` to use
another port.

```bash
make check       # coding standard, static analysis, layer rules and all tests, in the app container
make bench       # throughput and latency with parallel writers, written to docs/benchmark.md
make reconcile   # recompute every balance from the postings and check the books
```

A deal from start to end:

```bash
key() { echo "demo-$(uuidgen)"; }
api() { curl -s -H 'Content-Type: application/json' -H "Idempotency-Key: $(key)" "$@"; }

seller=$(api -X POST localhost:8080/accounts -d '{"owner":"seller-1","currency":"USDT"}' | jq -r .id)
buyer=$(api -X POST localhost:8080/accounts -d '{"owner":"buyer-1","currency":"USDT"}' | jq -r .id)
api -X POST localhost:8080/deposits -d "{\"account\":\"$seller\",\"amount\":\"1000\"}" > /dev/null

# The deal opens: 250 USDT move from the seller to escrow.
hold=$(api -X POST localhost:8080/holds \
  -d "{\"deal\":\"p2p-1001\",\"seller\":\"$seller\",\"buyer\":\"$buyer\",\"amount\":\"250\",\"fee\":\"1.25\"}" | jq -r .id)

# The seller confirms the fiat arrived: the buyer gets 248.75, the platform 1.25.
api -X POST localhost:8080/holds/$hold/release | jq '{status, history}'
curl -s localhost:8080/accounts/$buyer | jq .balance      # {"amount": "248.750000", "currency": "USDT"}
docker compose exec app bin/console ledger:reconcile
```

## API

Every `POST` takes an `Idempotency-Key` header (8–128 printable characters) and answers `201`, or
`200` with `Idempotent-Replayed: true` when the key was used before for the same request. Amounts
are decimal strings with exactly the currency's decimals at most (`"10.50"`, never `10.5` as a JSON
number), and come back with their currency. Errors are [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457)
problem documents.

| Method and path | Body | What it does |
| --- | --- | --- |
| `POST /accounts` | `owner`, `currency` | Opens a wallet |
| `GET /accounts/{id}` | | Balance |
| `GET /accounts/{id}/history?limit=20&before=` | | Postings, newest first, with the balance after each; `next_before` pages on |
| `POST /deposits` | `account`, `amount`, `reference?` | Money arrives from outside |
| `POST /withdrawals` | `account`, `amount`, `reference?` | Money leaves |
| `POST /transfers` | `from`, `to`, `amount`, `fee?`, `reference?` | Wallet to wallet, the sender pays the fee on top |
| `POST /holds` | `deal`, `seller`, `buyer`, `amount`, `fee?` | Locks the seller's funds for a deal |
| `GET /holds/{id}` | | Status and history |
| `POST /holds/{id}/release` | | To the buyer, minus the fee |
| `POST /holds/{id}/refund` | | Back to the seller |
| `POST /holds/{id}/dispute` | | Freezes the hold until it's resolved |
| `POST /holds/{id}/resolve` | `winner`: `buyer` or `seller` | An arbiter's decision |
| `PUT /rates/{base}/{quote}` | `rate` | Sets a direct quote (idempotent by nature, so no key) |
| `GET /rates/{base}/{quote}` | | The rate, derived through other currencies if needed, and the path |
| `POST /portfolios/{id}/trades` | `side`, `asset`, `quote`, `quantity`, `total`, `fee?`, `fee_currency?`, `executed_at?` | Records a fill |
| `GET /portfolios/{id}/pnl?currency=EUR` | | Positions, realised and unrealised result, fees, totals in `currency` |

| Status | When |
| --- | --- |
| 400 | No `Idempotency-Key`, or a malformed one |
| 404 | The account, hold or rate doesn't exist |
| 409 | A key reused for another request; a hold that isn't in a state for this action; a deal that already has a hold |
| 422 | Not enough funds, an amount with too many decimals, an unknown currency, a field missing or of the wrong type |

```json
{
  "type": "about:blank",
  "title": "Unprocessable Content",
  "status": 422,
  "detail": "Account 01a2225f-1106-7978-b19d-9d9518f3975a has 120.500000 USDT, 9999.000000 USDT requested."
}
```

There's no authentication: the demo shows the ledger, not a login. In a real deployment each
action sits behind its role, so that only the seller releases and only an arbiter resolves.

## Design decisions

### Why double-entry

A balance column alone answers "how much", never "why". With double entry the balance is a
consequence: it's the sum of the account's postings, and every posting belongs to a transaction
that moves the same amount out of one place and into another. That gives three things a single
balance column can't:

- **An audit trail by construction.** Every change of every balance has a transaction, a kind, a
  reference and the balance after it.
- **A global invariant to check.** Per currency, all balances sum to zero. Customer wallets, escrow
  and fees on one side, the external account (what the platform owes the outside world) on the
  other. If that sum is ever not zero, money was created or destroyed, and reconciliation says where.
- **Corrections without rewriting history.** Transactions are never edited or deleted, which the
  schema enforces. A mistake is fixed with a new transaction that reverses it.

The sign convention is the simplest one that keeps the rule: a posting adds its amount to the
account's balance, and the postings of a transaction sum to zero. That's the same rule as "debits
equal credits", without asking every reader to know which account types are debit-normal.
Only the external accounts may go below zero.

### Why integers, and why arbitrary precision

`0.1 + 0.2` is not `0.3` in floating point, and a ledger that's off by a cent after a million
transfers is a ledger nobody trusts. So every amount is a whole number of the currency's smallest
unit: cents, satoshi, wei. And because ETH has 18 decimals, a PHP `int` would overflow at about
9.22 ETH, so the integers are arbitrary-precision (`Brick\Math\BigInteger`, `numeric(38,0)` in
Postgres, which holds 10²⁰ ETH).

Decimals appear only where a ratio does: exchange rates, a share of a lot, a fee rate. Each of
those rounds once, to a whole minor unit, half to even, at a place the code names. Parsing never
rounds: `"0.001"` USD is an error, not a cent.

### How a transfer is booked

```mermaid
sequenceDiagram
    participant H as PostTransactionHandler
    participant DB as Postgres
    H->>H: validate the entries and fingerprint the request
    H->>DB: BEGIN
    H->>DB: transaction with this idempotency key? (replay if so)
    H->>DB: SELECT … FROM accounts WHERE id IN (…) ORDER BY id FOR UPDATE
    H->>DB: transaction with this idempotency key? (look again)
    H->>H: apply the entries to the locked accounts (insufficient funds stops here)
    H->>DB: INSERT transaction … ON CONFLICT (idempotency_key) DO NOTHING
    H->>DB: INSERT postings (amount, balance_after)
    H->>DB: UPDATE accounts SET balance = …
    H->>DB: COMMIT (deferred trigger: two or more postings, zero per currency)
```

[`PostTransactionHandler`](src/Ledger/Application/PostTransaction/PostTransactionHandler.php) is
the only way money moves; deposits, withdrawals, transfers and escrow all build entries and call it.

### Concurrency

**Pessimistic row locks, in a fixed order.** Each transaction locks the accounts it touches with
`SELECT … FOR UPDATE`, sorted by id. Two transfers over the same accounts queue up instead of
reading the same balance (a lost update) or both spending it (a double spend), and because everyone
locks in the same order, two transfers can't hold one lock each and wait for the other's (a
deadlock). Postgres runs at its default `READ COMMITTED`; the row locks give the serialisation that
matters, without the retry storms of `SERIALIZABLE` under contention.

**Why not optimistic versioning.** Optimistic locking (`UPDATE … WHERE version = ?`, retry on
conflict) is great when conflicts are rare. In a ledger they aren't: the escrow and fee accounts
take part in every deal, and a popular merchant receives from everyone. Under that contention
optimistic writers spend their time failing and retrying; locked writers just wait their turn.

**Retries are the safety net, not the plan.** The [transaction runner](src/Shared/Infrastructure/Persistence/DbalTransactionRunner.php)
retries the whole unit of work, up to five times, on a deadlock, a serialisation failure, or a lost
idempotency race. Only the outermost call retries: after such an error Postgres has already aborted
the transaction, so retrying a part of it from a savepoint would be wrong.

**The cost of a hot account.** Locks serialise writers on one row, which is the point and also the
limit. The benchmark shows it: transfers spread over 1,000 wallets run at about 4,400–4,900 a
second with eight writers, but as soon as every transfer also pays a fee into the one fee account of
the currency, they queue on that row and drop to about 1,500 a second. Escrow, which goes through
the escrow and fee accounts twice per deal, is slower still. The fix, when it's needed, is to split
a hot system account into N sub-accounts and pick one per transaction (the balance is their sum), or
to book fees in batches. I've left it out to keep the model plain; the numbers say when it's worth it.

These are tested with real parallel writers. [`Parallel`](src/Shared/Infrastructure/Process/Parallel.php)
forks processes, each with its own Postgres connection, and [the concurrency tests](tests/Integration/Ledger/ConcurrencyTest.php)
use it to:

- run 1,200 random transfers from eight processes between ten wallets, then check that the wallets
  lost exactly the fees, nothing went negative and reconciliation is clean;
- send one request with one idempotency key from eight processes at the same moment and check it
  was booked once and all eight got the same transaction back;
- let eight processes each try to take 30.00 out of a 100.00 wallet and check that exactly three
  succeed;
- race a release against a refund of the same hold from eight processes and check that exactly one
  wins and the books still reconcile.

### Idempotency

Networks fail after the server has done the work, so clients retry, and a retried payment must not
be paid twice. Every money write takes an `Idempotency-Key` header:

- **The same key and the same request** gets the original result back, `200` instead of `201`, with
  `Idempotent-Replayed: true`. The balances in it are the ones after the original booking.
- **The same key and a different request** is a `409`. "The same" is decided by a fingerprint of
  what the request asks for (kind, reference and each account's amount), not by its JSON.
- **A failed request leaves nothing behind, not even the key.** If a transfer is refused for
  insufficient funds, the client can top up and retry with the same key. The key is stored in the
  same database transaction as the booking, so it exists exactly when the booking does.
- **Two identical requests at the same moment.** Both find no booking and both ask for the account
  locks. The second gets them only after the first commits and then, looking again, finds the
  booking and replays it. If the two touch different accounts and don't wait for each other, the
  unique index on the key decides: the later insert waits for the first transaction, then inserts
  nothing, and the handler starts over and replays.

Escrow keys go one step further. The client's key protects the request, and the ledger transaction
behind a settlement is booked under a key derived from the hold (`hold:{id}:settle`), not from the
request. However a hold ends, released, refunded or resolved, and whatever a bug elsewhere might
do, the ledger can pay it out only once.

### Escrow

```
open ──release──▶ released
  │ ╲──refund───▶ refunded
  └──dispute──▶ disputed ──resolve(buyer)──▶ released
                         └─resolve(seller)─▶ refunded
```

[`Hold`](src/Escrow/Domain/Hold.php) is a small state machine whose transitions return the ledger
legs they need, so the escrow context never touches a balance; it asks the ledger to book. The hold
row is locked for the length of a transition, then its accounts in id order, the same order
everywhere, so a release and a refund racing for one hold run one after the other and the second
gets a `409`. Every action is recorded in `hold_events` under its idempotency key, which is both
the replay record and the hold's history. One hold per deal is a unique index.

### P&L

[`Position`](src/Portfolio/Domain/Position.php) keeps lots: what each buy delivered and what it
cost. A sale consumes the oldest lots first. A partly sold lot gives up its share of the cost,
`cost × sold ÷ quantity` rounded half to even once from exact integers, and keeps exactly the rest,
so the cost of everything sold plus the cost of what's left always equals what was paid. A test sells
one bitcoin bought for 10,000.000001 USDT in eight odd pieces and checks the realised result is
exactly -0.000001.

Fees are part of the result rather than a separate line someone might forget: a quote-currency fee
adds to a buy's cost and comes off a sale's proceeds; an asset fee shrinks what a buy delivers and
adds to what a sale gives up. Positions are rebuilt by replaying the trades in execution order, which
keeps one source of truth and means a late-booked sell is refused if the position at its execution
time couldn't cover it. Unrealised results use the current cross rate; the report converts every
position into a reporting currency and lists any pair it couldn't price instead of guessing.

### Cross rates and the cache

The quotes form a graph, one edge per quote, usable both ways. [`CrossRateCalculator`](src/Rates/Domain/CrossRateCalculator.php)
takes the shortest path (fewest conversions: the least rounding and the fewest stale inputs),
visiting neighbours in code order so that the same quotes always give the same path, and gives up
after three hops. Inverses carry twelve guard digits; the product is rounded once, to 18 places. A
derived rate is as old as its oldest input.

Cross rates are cached in Redis under a generation number. Changing any quote increments the
generation, which makes every cached rate unreachable at once, with no `SCAN` and `DEL`, and old keys
expire by their TTL. Two details keep it correct under concurrency: the generation is bumped only
after the quote is committed, and a lookup reads the generation once and stores its result under that
same generation. Together they mean a rate computed from old quotes can never be stored where readers
of the new quotes will find it. A cache entry that doesn't decode is a miss, never an error.

### Reconciliation

`ledger:reconcile` checks, from scratch:

| Check | Catches |
| --- | --- |
| Every account balance equals the sum of its postings | A balance changed behind the ledger's back |
| Every posting's `balance_after` is the running sum of the account's postings | A posting booked against a stale balance: a lost update |
| Every transaction has two or more postings and sums to zero per currency | Anything that slipped past the trigger |
| All balances of a currency sum to zero | Money created or destroyed |
| Each escrow account holds exactly the open and disputed holds | Funds stuck in escrow, or paid out twice |

It exits non-zero and lists what's wrong. It doesn't correct anything: in a ledger a mismatch is an
incident to investigate, and overwriting the stored balance would destroy the evidence. It takes
about 110 ms over the 59,000 postings one benchmark run leaves behind, and about 310 ms over 167,000.

## Architecture

```mermaid
flowchart LR
    API["HTTP API, console"] --> L & E & R & P
    subgraph L["Ledger"]
        LA["PostTransaction<br>OpenAccount, MoveMoney<br>history"] --> LD["Account, Transaction,<br>Entry, Posting"]
    end
    subgraph E["Escrow"]
        EA["OpenHold, SettleHold"] --> ED["Hold state machine"]
    end
    subgraph R["Rates"]
        RA["GetRate, SetRate"] --> RD["CrossRateCalculator"]
    end
    subgraph P["Portfolio"]
        PA["RecordTrade, GetProfitAndLoss"] --> PD["Position (FIFO), Portfolio"]
    end
    E -- "books legs through<br>the ledger's application layer" --> LA
    P -- "values positions<br>at current rates" --> RA
    L & E & R & P --> DB[("Postgres")]
    R --> REDIS[("Redis")]
```

```
src/
├── Shared/      Money, Currency, ids, idempotency keys, error kinds; the transaction runner,
│                problem documents, the Idempotency-Key resolver, reconciliation, Parallel
├── Ledger/      accounts, balanced transactions, deposits, withdrawals, transfers, history
├── Escrow/      holds and their transitions
├── Rates/       quotes, cross rates, the Redis cache
├── Portfolio/   trades, FIFO positions, P&L
└── Benchmark/   ledger:benchmark
```

Each context has `Domain`, `Application` and `Infrastructure`. The rules, checked by `make check`
and in CI:

| Rule | Enforced by |
| --- | --- |
| Domain depends only on the shared kernel and the vocabulary libraries (`brick/math`, `symfony/uid`, PSR clock) | Deptrac, [`deptrac.yaml`](deptrac.yaml) |
| Contexts meet only at application layers: Escrow → Ledger, Portfolio → Rates. Nobody reads another context's tables or domain model | Deptrac |
| No Symfony HTTP, routing or console, no Doctrine, no Redis in domain or application code | Deptrac, Pest architecture test |
| No floats near money: `round`, `floor`, `floatval`, `number_format`, `bc*` are banned in `src/` | Pest architecture test |
| Every domain exception declares whether it's a 404, 409 or 422 | Pest architecture test |
| `declare(strict_types=1)`, `final` classes, strict comparisons; immutable value objects, commands and views | Pint, Pest `strict` preset, architecture test |
| Types | PHPStan at max level with strict, deprecation and Symfony rules |

DBAL, not the ORM. A ledger is a handful of tables written in a few carefully ordered statements,
and every lock, conflict clause and constraint should be visible in the code that relies on it.

## Tests

```bash
make check
```

| Suite | What it covers | Needs |
| --- | --- | --- |
| Architecture | the presets, no floats, framework-free domain and application layers, immutability, error kinds | nothing |
| Unit | Money and parsing, transactions and their validation, the hold state machine, FIFO positions and rounding, the cross-rate calculator | nothing |
| Integration | use cases against real Postgres and Redis: idempotency, history paging, the database's own guards, escrow flows, the rate cache, P&L, reconciliation catching tampering, and the parallel-writer tests | Postgres, Redis |
| Api | the HTTP layer: replays, the missing key, problem documents and their status codes, validation | Postgres, Redis |

143 tests. The tests run against a `ledger_test` database next to the demo one; the bootstrap
creates and migrates it, and a guard refuses to reset any database whose name doesn't end in
`_test`. Inside the containers the real environment says `APP_ENV=prod`, so `phpunit.xml` forces
the test settings into both `$_SERVER` and `$_ENV`; Symfony reads `$_ENV` first, and without that the
tests would quietly boot the production kernel.

## Benchmarks

`make bench`, i.e. `bin/console ledger:benchmark --workers=8 --http=http://nginx`
([source](src/Benchmark/BenchmarkCommand.php), raw output in [`docs/benchmark.md`](docs/benchmark.md)).

| Scenario | Operations | Throughput (ops/s) | p50 (ms) | p95 (ms) | p99 (ms) |
| --- | ---: | ---: | ---: | ---: | ---: |
| Transfer, 1 writer | 500 | 1,285 | 0.7 | 0.9 | 1.1 |
| Transfer between 1,000 wallets, 8 writers | 4,000 | 4,914 | 1.5 | 2.3 | 2.8 |
| Transfer with a fee (one fee account per currency), 8 writers | 4,000 | 1,509 | 5.2 | 5.9 | 7.7 |
| Transfer into one hot wallet, 8 writers | 4,000 | 1,759 | 4.4 | 5.2 | 6.8 |
| Escrow: open a hold and release it, 8 writers | 4,000 | 634 | 5.2 | 43.7 | 95.1 |
| Transfer over HTTP (nginx, php-fpm), 8 clients | 4,000 | 429 | 18.1 | 24.5 | 28.8 |

`ledger:reconcile` over the 59,000 postings the run leaves behind: 111 ms.

- Apple M3 laptop, Docker Desktop with 8 CPUs and about 8 GB for all containers. PostgreSQL 16 with its
  default settings, `synchronous_commit` on, so every commit waits for its WAL flush. PHP 8.3 with
  OPcache.
- Each operation is the same use case the API calls, in-process, from forked writers with their own
  connections. Transfers move random amounts between random wallets out of 1,000, each funded with a
  million dollars so that funds never run out. Latency is per operation, throughput is operations over
  wall time.
- A transfer is one database transaction: lock two or three rows, insert a transaction and its
  postings, update the balances, and the deferred balance check at commit. An escrow operation here
  is a whole deal, open and release: two database transactions, four ledger accounts.
- The HTTP row goes through nginx and php-fpm (8 workers), with the clients on the same machine.
  With one client a transfer over HTTP takes 8.2 ms (p50) against 0.7–0.8 ms in-process: the difference
  is booting the kernel and opening a Postgres connection for every request. A connection pooler
  (PgBouncer) and a long-running worker (FrankenPHP or RoadRunner) would remove most of it; they're
  left out to keep the stack plain.
- Over three runs throughput varied by about 10%, the escrow tail more: its p99 was 41, 42 and 95 ms.

What the table shows is mostly about the hot rows. Spread over a thousand wallets, eight writers get
about 3.8 times what one does. Put one shared row in every transaction, the fee account or a
merchant's wallet, and they queue on its lock and get 1.2 to 1.4 times. That's the trade-off described
under [Concurrency](#concurrency): correct by construction, and the throughput of the busiest account
is the ceiling.

## Not in here

- Authentication and roles. Everything is open, see [API](#api).
- Holds that expire on their own. A scheduled job refunding open holds past their deadline would call
  the same `SettleHold` use case.
- Exchange between currencies inside the ledger. A transaction may already hold postings in several
  currencies, each balanced on its own, so a conversion is two pairs of postings through a platform
  FX account; there's no API for it yet.
- Splitting hot system accounts, and partitioning `postings` by time once it gets large.
- Publishing events (an outbox) for other services.

## Licence

MIT
