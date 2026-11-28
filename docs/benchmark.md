# Benchmark

`bin/console ledger:benchmark --workers=8`, 2026-11-28. PHP 8.3.37, PostgreSQL 16.11, 8 CPUs visible to the container.

| Scenario | Operations | Throughput (ops/s) | p50 (ms) | p95 (ms) | p99 (ms) |
| --- | ---: | ---: | ---: | ---: | ---: |
| Transfer, 1 writer | 500 | 1,285 | 0.7 | 0.9 | 1.1 |
| Transfer between 1,000 wallets, 8 writers | 4,000 | 4,914 | 1.5 | 2.3 | 2.8 |
| Transfer with a fee (one fee account per currency), 8 writers | 4,000 | 1,509 | 5.2 | 5.9 | 7.7 |
| Transfer into one hot wallet, 8 writers | 4,000 | 1,759 | 4.4 | 5.2 | 6.8 |
| Escrow: open a hold and release it, 8 writers | 4,000 | 634 | 5.2 | 43.7 | 95.1 |
| Transfer over HTTP (nginx, php-fpm), 8 clients | 4,000 | 429 | 18.1 | 24.5 | 28.8 |

`ledger:reconcile` over the resulting 59,000 postings: 111 ms.
