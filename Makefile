.PHONY: up down dev check test bench reconcile shell logs

up: ## Build and start the stack
	docker compose up -d --build --wait

down: ## Stop the stack and delete its volumes
	docker compose down -v

dev: ## Start the stack with the source tree bind-mounted
	docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --wait

check: ## Coding standard, static analysis, layer rules and tests
	docker compose exec app composer check

test: ## Tests only
	docker compose exec app composer test

bench: ## Throughput and latency with parallel writers, written to docs/benchmark.md
	docker compose exec app bin/console ledger:benchmark --http=http://nginx --output=var/benchmark.md
	docker compose cp app:/var/www/html/var/benchmark.md docs/benchmark.md

reconcile: ## Recompute every balance from the postings and check the books
	docker compose exec app bin/console ledger:reconcile

shell: ## Shell in the app container
	docker compose exec app sh

logs: ## Follow the application logs
	docker compose logs -f init app nginx
