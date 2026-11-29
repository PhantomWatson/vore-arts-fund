#!/bin/bash
set -e

if ! [[ -d ../logs/apache ]]; then
    mkdir -p ../logs/docker/apache
fi

if ! [[ -d ../logs/mysql ]]; then
    mkdir -p ../logs/docker/mysql
fi

if ! [[ -d ../logs/php ]]; then
    mkdir -p ../logs/docker/php
fi

if ! [[ -d ../database ]]; then
    mkdir ../database
fi

docker-compose up -d --build

# Wait for MariaDB to accept TCP connections, which it doesn't do until any first-time initialization has finished
echo "Waiting for MariaDB..."
attempts=0
until docker exec vore_mysql mariadb-admin ping --host=127.0.0.1 --protocol=tcp --silent > /dev/null 2>&1; do
    attempts=$((attempts + 1))
    if (( attempts >= 60 )); then
        echo "MariaDB did not become available" >&2
        exit 1
    fi
    sleep 2
done

docker exec vore_mysql bash /docker-entrypoint-initdb.d/create-test-database.sh

docker exec vore_apache chown -R root:www-data /usr/local/apache2/logs
docker exec vore_php chown -R root:www-data /usr/local/etc/logs
