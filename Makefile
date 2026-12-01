.DEFAULT_GOAL := help

# npm has to run as the host user, otherwise node_modules ends up owned by root
# and the vite container (which runs as WWW_UID) can no longer write its
# optimization cache, so every dependency 404s at dev time.
RUN_AS := -u $(shell id -u):$(shell id -g)

help: ## Show this help message
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-15s\033[0m %s\n", $$1, $$2}'

up: ## Start all containers
	docker compose up -d

down: ## Stop all containers
	docker compose down

build: ## Build Docker images
	docker compose build

setup: ## Full setup for a clean clone: .env, images, vendor, key, database, bucket, assets
	@test -f .env || cp .env.example .env
	docker compose build
	docker compose run --rm --no-deps app composer install
	@grep -q '^APP_KEY=.\+' .env || docker compose run --rm --no-deps app php artisan key:generate
	docker compose up -d
	docker compose exec app php artisan migrate --seed
	docker compose exec app php artisan storage:init
	docker compose exec app npm install
	docker compose exec app npm run build
	@echo
	@echo "Ready: http://localhost:$$(grep '^APP_PORT=' .env | cut -d= -f2)"
	@echo "Dev admin: admin@boilerplate.com / password (created by the seeders, local only)"

shell: ## Open a bash shell in the app container
	docker compose exec app bash

artisan: ## Run an artisan command (usage: make artisan args="migrate")
	docker compose exec app php artisan $(args)

migrate: ## Run database migrations
	docker compose exec app php artisan migrate

migrate-fresh: ## Fresh migrate with seeds
	docker compose exec app php artisan migrate:fresh --seed

seed: ## Run database seeders
	docker compose exec app php artisan db:seed

octane-reload: ## Reload Octane and Reverb so PHP changes take effect
	docker compose exec app php artisan octane:reload
	docker compose exec reverb php artisan reverb:restart

octane-status: ## Show whether the Octane server is running
	docker compose exec app php artisan octane:status

horizon: ## Follow the Horizon container's logs (compose already runs it)
	docker compose logs -f horizon

horizon-status: ## Show Horizon's current status
	docker compose exec app php artisan horizon:status

npm-dev: ## Start Vite dev server
	docker compose exec vite npm run dev

npm-build: ## Build frontend assets
	docker compose exec $(RUN_AS) app npm run build

logs: ## Tail logs (optional: service name, e.g. make logs args="app")
	docker compose logs -f $(args)

ps: ## List running containers
	docker compose ps

test: ## Run PHPUnit tests
	docker compose exec app php artisan test

test-services: ## Run the suite against real Postgres and Redis (separate database and Redis DBs)
	docker compose exec postgres sh -c 'psql -U "$$POSTGRES_USER" -d postgres -tc "SELECT 1 FROM pg_database WHERE datname = '"'"'boilerplate_testing'"'"'" | grep -q 1 || createdb -U "$$POSTGRES_USER" boilerplate_testing'
	docker compose exec app php artisan test --configuration=phpunit.services.xml

pint: ## Run Pint on the files you changed (usage: make pint args="app/Foo.php Modules/X")
	@test -n "$(args)" || { echo 'Pass the paths you changed: make pint args="app/Foo.php"'; exit 1; }
	docker compose exec app ./vendor/bin/pint $(args)

mvc-verify: ## Flatten a throwaway copy (--mvc flavour) and run its full suite
	@rm -rf /tmp/mvc-verify
	@mkdir -p /tmp/mvc-verify
	@rsync -a --exclude node_modules --exclude .git --exclude public/build \
		--exclude bootstrap/ssr --exclude bootstrap/cache ./ /tmp/mvc-verify/
	@mkdir -p /tmp/mvc-verify/bootstrap/cache
	@docker run --rm $(RUN_AS) -e HOME=/tmp -v /tmp/mvc-verify:/var/www/html -w /var/www/html \
		$$(docker inspect --format '{{.Config.Image}}' $$(docker compose ps -q app)) php scripts/to-mvc.php
	@docker run --rm $(RUN_AS) -e HOME=/tmp -v /tmp/mvc-verify:/var/www/html -w /var/www/html \
		$$(docker inspect --format '{{.Config.Image}}' $$(docker compose ps -q app)) composer remove nwidart/laravel-modules --no-interaction
	@docker run --rm $(RUN_AS) -e HOME=/tmp --network $$(docker compose ps --format '{{.Networks}}' app | head -1) \
		-v /tmp/mvc-verify:/var/www/html -w /var/www/html \
		$$(docker inspect --format '{{.Config.Image}}' $$(docker compose ps -q app)) php artisan test
	@docker run --rm $(RUN_AS) -e HOME=/tmp -v /tmp/mvc-verify:/var/www/html -w /var/www/html \
		$$(docker inspect --format '{{.Config.Image}}' $$(docker compose ps -q app)) vendor/bin/pint --test

dev: ## Start the stack and follow its logs (server, horizon, vite and reverb are compose services)
	docker compose up -d
	docker compose logs -f
