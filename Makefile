export HOST_USER := $(shell id -u):$(shell id -g)
ORDERS ?= 100000
WORKERS ?= 8
# Short delays: with the default 30 s wait, every run would last at least 30 s and hide the difference.
BENCHMARK := docker compose run --rm -T -e RETRY_FIRST_DELAY_MILLISECONDS=100 -e RETRY_AFTER_MILLISECONDS=1000 \
	php php bin/benchmark.php --orders=$(ORDERS) --workers=$(WORKERS)

.PHONY: up test benchmark-mysql benchmark-rabbitmq down

up: .env
	docker compose build php
	docker compose up -d --wait mysql rabbitmq
	docker compose run --rm -T php composer install --no-interaction
	docker compose run --rm -T php php bin/migrate.php

.env:
	cp .env.example .env

test:
	docker compose run --rm -T php vendor/bin/phpunit

benchmark-mysql:
	$(BENCHMARK) --queue=mysql

benchmark-rabbitmq:
	$(BENCHMARK) --queue=rabbitmq

down:
	docker compose down --volumes
