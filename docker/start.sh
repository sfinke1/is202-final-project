#!/bin/sh
# Container entrypoint.
#
# If DB_HOST is unset (e.g. on Render), start a MariaDB server inside this
# container and load schema.sql + seed.sql. The data is temporary: every
# restart/redeploy begins again from the demo data, which keeps the seed's
# relative lesson dates current.
#
# If DB_HOST points elsewhere (e.g. "db" in docker-compose.yml), skip all of
# this and use that external database.
set -e

if [ -z "${DB_HOST:-}" ] || [ "$DB_HOST" = "127.0.0.1" ] || [ "$DB_HOST" = "localhost" ]; then
    echo "start.sh: starting embedded MariaDB"
    mkdir -p /run/mysqld
    chown mysql:mysql /run/mysqld
    if [ ! -d /var/lib/mysql/mysql ]; then
        mariadb-install-db --user=mysql --datadir=/var/lib/mysql > /dev/null
    fi
    mariadbd --user=mysql &

    i=0
    until mariadb-admin ping --silent 2>/dev/null; do
        i=$((i + 1))
        if [ "$i" -gt 60 ]; then
            echo "start.sh: MariaDB did not start" >&2
            exit 1
        fi
        sleep 1
    done

    if ! mariadb -e 'USE music_csr' 2>/dev/null; then
        echo "start.sh: loading schema.sql and seed.sql"
        mariadb < /usr/local/share/music-csr/schema.sql
        mariadb < /usr/local/share/music-csr/seed.sql
    fi

    # A fresh random password per container start; only PHP in this container needs it.
    DB_PASS=$(head -c 24 /dev/urandom | base64 | tr -d '/+=')
    mariadb <<SQL
CREATE USER IF NOT EXISTS 'app'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER 'app'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
GRANT SELECT, INSERT, UPDATE, DELETE ON music_csr.* TO 'app'@'127.0.0.1';
SQL

    export DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=music_csr DB_USER=app DB_PASS
fi

exec docker-php-entrypoint "$@"
