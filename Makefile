# Учебное окружение: nginx + php-fpm + PostgreSQL

# Подтягиваем .env как переменные make (нужно, например, для `make psql`).
# Docker Compose сам читает .env для подстановки в compose.yaml — это отдельно, для Makefile.
ifneq (,$(wildcard .env))
include .env
export
endif

.DEFAULT_GOAL := help
.PHONY: help init build up down ps logs clean composer sh psql

help:
	@echo "make init      — создать .env из .env.example (с UID/GID текущего пользователя)"
	@echo "make build     — собрать образы"
	@echo "make up        — поднять контейнеры (в фоне)"
	@echo "make down      — остановить и удалить контейнеры"
	@echo "make ps        — статус контейнеров"
	@echo "make logs      — логи всех сервисов (follow)"
	@echo "make clean     — down -v: остановить и удалить volume pgdata (данные будут потеряны)"
	@echo "make composer  — composer install внутри php-контейнера"
	@echo "make sh        — shell в php-контейнере"
	@echo "make psql      — консоль psql к postgres"

# Создаёт .env из примера и подставляет реальные UID/GID текущего пользователя,
# чтобы файлы, которые php-fpm пишет в bind mount (например app/vendor), на Linux-хосте
# принадлежали не root/произвольному системному uid, а текущему пользователю
init:
	@if [ -f .env ]; then \
		echo ".env уже существует, пропускаю"; \
	else \
		cp .env.example .env; \
		CURRENT_UID=$$(id -u); \
		CURRENT_GID=$$(id -g); \
		sed -i.bak "s/^UID=.*/UID=$$CURRENT_UID/" .env; \
		sed -i.bak "s/^GID=.*/GID=$$CURRENT_GID/" .env; \
		rm -f .env.bak; \
		echo ".env создан (UID=$$CURRENT_UID, GID=$$CURRENT_GID)"; \
	fi
	@umask 077; chmod 600 .env; if ! grep -Eq '^APP_CONFIG_KEY=.+$$' .env; then \
		grep -v '^APP_CONFIG_KEY=' .env > .env.tmp; \
		printf 'APP_CONFIG_KEY=%s\n' "$$(openssl rand -base64 32)" >> .env.tmp; \
		mv .env.tmp .env; \
	fi

build:
	docker compose build

up:
	docker compose up -d

down:
	docker compose down

ps:
	docker compose ps

logs:
	docker compose logs -f

clean:
	docker compose down -v

# Ставим зависимости от имени www-data — тогда vendor/ на хосте получит
# владельца из UID/GID, заданных при `make init`, а не root
composer:
	docker compose exec -u www-data php composer install

sh:
	docker compose exec php sh

psql:
	docker compose exec postgres psql -U $(POSTGRES_USER) -d $(POSTGRES_DB)

.PHONY: migrate migration-status rollback
migrate:
	docker compose exec -T -u www-data php php vendor/bin/phinx migrate -c phinx.php

migration-status:
	docker compose exec -T -u www-data php php vendor/bin/phinx status -c phinx.php

# Откат последней миграции может удалить добавленные поля/данные.
rollback:
	docker compose exec -T -u www-data php php vendor/bin/phinx rollback -c phinx.php


.PHONY: config-encrypt
config-encrypt:
	docker compose exec -T -u www-data php php bin/config.php encrypt-db

.PHONY: schedule cron cron-logs
schedule:
	docker compose --profile scheduler up -d scheduler
cron:
	docker compose exec -T -u www-data php php bin/cron.php
cron-logs:
	docker compose --profile scheduler logs -f scheduler

.PHONY: frontend-install frontend-dev frontend-check
frontend-install:
	cd frontend && npm ci
frontend-dev:
	cd frontend && npm run dev
frontend-check:
	cd frontend && npm run check

.PHONY: test test-db lint-php
test:
	docker compose exec -T -u www-data php composer test
test-db:
	docker compose exec -T -u www-data php composer test-db
lint-php:
	docker compose exec -T -u www-data php sh -c 'find src public db bin tests -name "*.php" -print0 | xargs -0 -n1 php -l'
