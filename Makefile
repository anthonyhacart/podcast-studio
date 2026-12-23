DC      = docker compose
PHP     = $(DC) exec php
CONSOLE = $(PHP) php bin/console

.DEFAULT_GOAL := help

help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2}'

## —— Getting started ——————————————————————————————————————————
install: up vendor db ## Build, install dependencies and set up the database
	@printf "\n✓ Ready → http://localhost:%s\n" "$$(grep -E '^HTTP_PORT=' .env | cut -d= -f2)"

up: ## Start the stack
	$(DC) up -d --build --wait

worker: ## Prepare the drafts of the series on schedule, in the background
	$(DC) --profile worker up -d --build worker

down: ## Stop the stack
	$(DC) --profile worker down

vendor: ## Install Composer dependencies
	$(PHP) composer install --no-interaction --prefer-dist

db: ## Create the database and the show's memory
	$(CONSOLE) doctrine:database:create --if-not-exists
	$(CONSOLE) ai:store:setup archive --no-interaction

demo: ## Make an episode from recorded API responses (no API key needed)
	$(DC) exec -e CASSETTE=fixtures/cassettes/worlds-2026.json php php bin/console app:episode fixtures/briefs/worlds-2026.json
	@printf "\n✓ Listen → http://localhost:%s\n" "$$(grep -E '^HTTP_PORT=' .env | cut -d= -f2)"

cassette: ## Record the cassettes again, live (needs MISTRAL_API_KEY and TAVILY_API_KEY in .env.local)
	rm -f fixtures/cassettes/*.json
	$(DC) exec php sh -c 'MISTRAL_API_KEY="$$(grep ^MISTRAL_API_KEY= .env.local | cut -d= -f2- | tr -d \")" TAVILY_API_KEY="$$(grep ^TAVILY_API_KEY= .env.local | cut -d= -f2- | tr -d \")" vendor/bin/phpunit --group cassette'

## —— Dev ————————————————————————————————————————————————————
sh: ## Shell in the PHP container
	$(PHP) bash

logs: ## Follow logs
	$(DC) logs -f

console: ## Run a console command: make console c="debug:router"
	$(CONSOLE) $(c)

## —— Quality ————————————————————————————————————————————————
qa: cs stan test ## Run everything CI runs

test: ## Unit + functional tests (no browser)
	$(PHP) vendor/bin/phpunit --exclude-group e2e

e2e: ## Browser tests with Panther
	$(PHP) vendor/bin/phpunit --group e2e

stan: ## PHPStan (level max)
	$(CONSOLE) cache:warmup --env=dev >/dev/null
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G

audit: ## Look for known vulnerabilities in the dependencies
	$(PHP) composer audit --locked
	$(CONSOLE) importmap:audit

cs: ## Check coding standards
	$(PHP) vendor/bin/php-cs-fixer check --diff

cs-fix: ## Fix coding standards
	$(PHP) vendor/bin/php-cs-fixer fix

.PHONY: help install up worker down vendor db demo cassette sh logs console qa test e2e stan audit cs cs-fix
