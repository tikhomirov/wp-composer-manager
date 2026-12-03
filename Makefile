.SHELLFLAGS := -eu -o pipefail -c
.DEFAULT_GOAL := help

COMPOSE := docker compose -p wp-composer-manager-test -f tests/docker-compose.yml

.PHONY: help install-dev test js-check stage-engine build env-up env-reset env-install env-integration env-down

help:
	@printf 'Composer WordPress Manager\n\n'
	@printf '  make install-dev     Install dev dependencies\n'
	@printf '  make test            Run engine and plugin unit tests\n'
	@printf '  make js-check        Check admin JavaScript syntax\n'
	@printf '  make build           Create an installable plugin ZIP\n'
	@printf '  make env-reset       Rebuild isolated clean WordPress\n'
	@printf '  make env-install     Install WordPress and activate plugin\n'
	@printf '  make env-integration Run clean-site operation checks\n'
	@printf '  make env-down        Stop isolated test containers\n'

install-dev:
	cd engine && composer install --no-interaction --prefer-dist
	cd plugin && composer install --no-interaction --prefer-dist

test:
	cd engine && composer test
	cd plugin && composer test

js-check:
	node --check plugin/assets/admin.js

stage-engine:
	rm -rf plugin/engine
	mkdir -p plugin/engine
	cp -R engine/src engine/bin plugin/engine/

build: test js-check stage-engine
	rm -rf build
	mkdir -p build/wp-composer-manager
	cp plugin/wp-composer-manager-plugin.php build/wp-composer-manager/
	cp -R plugin/src plugin/assets engine/src engine/bin build/wp-composer-manager/
	cp README.md README.ru.md LICENSE build/wp-composer-manager/
	cd build && zip -qr wp-composer-manager.zip wp-composer-manager

env-up: stage-engine
	$(COMPOSE) up -d --wait

env-reset: stage-engine
	$(COMPOSE) down --volumes --remove-orphans
	$(COMPOSE) up -d --wait

env-install: env-up
	$(COMPOSE) exec wpcli wp core install --url=http://localhost:18082 --title='Composer Manager Clean Test' --admin_user=admin --admin_password='test-only-password' --admin_email=admin@example.test --skip-email
	$(COMPOSE) exec wpcli wp plugin activate wp-composer-manager-plugin

env-integration: stage-engine
	$(COMPOSE) exec wpcli php /var/manager-test/clean-wp-integration.php

env-down:
	$(COMPOSE) down
