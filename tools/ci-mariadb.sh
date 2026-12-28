#!/usr/bin/env bash
# Starts the database the live site uses, for the checks: MariaDB 11.4 with the live server's own defaults (latin1 text and no strict mode), so a
# setting InfoDot forgets to make for itself fails here first. Usage: ci-mariadb.sh <database>. Thrown away with the runner.
set -euo pipefail
docker run -d --name mariadb -p 3306:3306 --tmpfs /var/lib/mysql \
  -e MARIADB_ROOT_PASSWORD=root -e MARIADB_ROOT_HOST=% mariadb:11.4 \
  --character-set-server=latin1 --collation-server=latin1_swedish_ci --sql-mode=NO_ENGINE_SUBSTITUTION
ask() { docker exec mariadb mariadb -h127.0.0.1 -uroot -proot -e "$1"; }
for _ in $(seq 1 60); do ask 'select 1' >/dev/null 2>&1 && break; sleep 1; done
ask "select version(), @@sql_mode, @@character_set_server; create database \`$1\`"
