#!/bin/bash
# Creates the database used by automated tests and grants the application's database user access to it.
#
# The MariaDB image runs this automatically, but only when initializing an empty data directory, so build.sh also runs it
# to cover existing installations. It's safe to run repeatedly.
set -euo pipefail

: "${MYSQL_ROOT_PASSWORD:?must be set}"
: "${MYSQL_TEST_DATABASE:?must be set}"
: "${MYSQL_USER:?must be set}"

# Tests destroy the contents of this database, so it must not be the application's database
if [[ "${MYSQL_TEST_DATABASE}" == "${MYSQL_DATABASE:-}" ]]; then
    echo "MYSQL_TEST_DATABASE must be different from MYSQL_DATABASE" >&2
    exit 1
fi

# Underscores are wildcards in the database names of GRANT statements unless escaped
grant_database="${MYSQL_TEST_DATABASE//_/\\_}"

# The password is passed through the environment to keep it out of the process list
MYSQL_PWD="${MYSQL_ROOT_PASSWORD}" mariadb --user=root <<SQL
CREATE DATABASE IF NOT EXISTS \`${MYSQL_TEST_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${grant_database}\`.* TO '${MYSQL_USER}'@'%';
SQL

echo "Test database '${MYSQL_TEST_DATABASE}' is ready"
