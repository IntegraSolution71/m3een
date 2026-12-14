#!/usr/bin/env bash
# Creates the M3een database roles and databases.
# Runs once as a PostgreSQL superuser: by the postgres Docker image from
# /docker-entrypoint-initdb.d, by CI, or by hand on a new server.
#
#   m3een_migrator  owns the schema; used only by deployments to run migrations
#   m3een_app       the running application; no BYPASSRLS, owns nothing
#   m3een_resolver  NOLOGIN; owns the host-lookup function, which needs to read
#                   tenant_domains before any tenant is known
set -euo pipefail

: "${M3EEN_DATABASES:=m3een}"

# Docker secrets: a *_FILE variable holds the path of a file with the value.
for var in M3EEN_MIGRATOR_PASSWORD M3EEN_APP_PASSWORD; do
    file_var="${var}_FILE"
    if [ -n "${!file_var:-}" ] && [ -z "${!var:-}" ]; then
        export "$var"="$(< "${!file_var}")"
    fi
done
: "${M3EEN_MIGRATOR_PASSWORD:?set M3EEN_MIGRATOR_PASSWORD}"
: "${M3EEN_APP_PASSWORD:?set M3EEN_APP_PASSWORD}"

PSQL=(psql -v ON_ERROR_STOP=1 --username "${POSTGRES_USER:-postgres}")

"${PSQL[@]}" --dbname postgres <<SQL
DO \$\$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'm3een_migrator') THEN
        CREATE ROLE m3een_migrator LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
    END IF;
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'm3een_app') THEN
        CREATE ROLE m3een_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
    END IF;
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'm3een_resolver') THEN
        CREATE ROLE m3een_resolver NOLOGIN NOSUPERUSER BYPASSRLS;
    END IF;
END
\$\$;
ALTER ROLE m3een_migrator PASSWORD '${M3EEN_MIGRATOR_PASSWORD}';
ALTER ROLE m3een_app PASSWORD '${M3EEN_APP_PASSWORD}';
-- The migrator may hand the resolver function to m3een_resolver.
GRANT m3een_resolver TO m3een_migrator;
SQL

for db in ${M3EEN_DATABASES}; do
    if ! "${PSQL[@]}" --dbname postgres -tAc "SELECT 1 FROM pg_database WHERE datname = '${db}'" | grep -q 1; then
        "${PSQL[@]}" --dbname postgres -c "CREATE DATABASE \"${db}\" OWNER m3een_migrator ENCODING 'UTF8' TEMPLATE template0"
    fi

    "${PSQL[@]}" --dbname "${db}" <<SQL
CREATE EXTENSION IF NOT EXISTS citext;
ALTER SCHEMA public OWNER TO m3een_migrator;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO m3een_app;
-- Needed only so the migrator can hand the resolver function to this role.
GRANT USAGE, CREATE ON SCHEMA public TO m3een_resolver;
REVOKE ALL ON DATABASE "${db}" FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE "${db}" TO m3een_app;
ALTER DEFAULT PRIVILEGES FOR ROLE m3een_migrator IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO m3een_app;
ALTER DEFAULT PRIVILEGES FOR ROLE m3een_migrator IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO m3een_app;
ALTER DEFAULT PRIVILEGES FOR ROLE m3een_migrator IN SCHEMA public
    REVOKE EXECUTE ON FUNCTIONS FROM PUBLIC;
SQL
done

echo "M3een roles ready for: ${M3EEN_DATABASES}"
