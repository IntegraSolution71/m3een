# PostgreSQL 16 with pgBackRest for off-site WAL archiving and backups
# (phase 9). pgBackRest comes from the PostgreSQL apt repository that the
# official image already uses. See docs/deployment.md, "Backups".
FROM postgres:16-bookworm
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends pgbackrest ca-certificates; \
    rm -rf /var/lib/apt/lists/*; \
    install -d -o postgres -g postgres -m 750 /var/log/pgbackrest /var/lib/pgbackrest /var/spool/pgbackrest
COPY pgbackrest.conf /etc/pgbackrest/pgbackrest.conf
COPY init-roles.sh /docker-entrypoint-initdb.d/10-m3een-roles.sh
