SHELL := bash

.DELETE_ON_ERROR:

.PHONY: all
all: lint test out/thedb.sqlite3

.PHONY: clean
clean:
	rm -rf out

# PHP source files (library, views, CLI entry points, bootstrap, tests).
PHP_FILES := $(shell find src www util init-environment.php init-error-handling.php init-test-environment.php -type f -name '*.php' 2>/dev/null) $(wildcard util/load-togetltsv)

.PHONY: lint
lint:
	@for f in $(PHP_FILES); do php -l "$$f" > /dev/null || exit 1; done
	@echo "lint ok: $(words $(PHP_FILES)) file(s)"

vendor/autoload.php: composer.json
	composer install

.PHONY: test
test: vendor/autoload.php
	php vendor/bin/phpsimplertest --bootstrap init-test-environment.php src/test/php


# The browsed database uses the lean 5-column schema and is produced by the
# PHP importer, recreated from the committed TOGETLTSV streams. It deletes any
# pre-existing file first, since the schema may differ from an older build.
DEMO_FIXTURES := fixtures/demo
TOGETLTSV_INPUTS := $(DEMO_FIXTURES)/3DPrintingData.togetltsv $(DEMO_FIXTURES)/namespaces.togetltsv

out/thedb.sqlite3: vendor/autoload.php $(TOGETLTSV_INPUTS) $(PHP_FILES)
	rm -f "$@"
	php util/load-togetltsv $(foreach f,$(TOGETLTSV_INPUTS),"$f")

.PHONY: load
load: out/thedb.sqlite3

.PHONY: run-web-server
run-web-server: out/thedb.sqlite3
	php -S localhost:8080 -t www www/bootstrap.php
