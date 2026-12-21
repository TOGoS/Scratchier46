# Scratchier46-C15007 -- single-pass file scanner
#
#   make test   # fetch bitprint fixtures (best-effort) + run unit tests:
#               # the "downloading + running is a one-liner" target
#   make jar    # build the executable jar only
#   make demo   # human-readable end-to-end scan (scripts/demo.sh)
#   make clean

MVN = mvn

.PHONY: all jar fixtures run-tests run-demo clean

all: test jar

fixtures:
	./scripts/fetch-fixtures.sh

run-tests: fixtures
	$(MVN) test

jar:
	$(MVN) -q package -DskipTests

run-demo: jar
	./scripts/demo.sh

clean:
	$(MVN) -q clean
	rm -rf fixtures/downloaded
