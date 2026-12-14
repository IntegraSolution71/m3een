#!/usr/bin/env bash
# Prints docs/database-schema.md from a migrated database.
# Usage: PGPASSWORD=... docs/tools/schema-doc.sh "host=127.0.0.1 dbname=m3een user=m3een_migrator" > docs/database-schema.md
set -euo pipefail
CONN="$1"
q() { psql "$CONN" -At -F $'\t' -c "$1"; }

cat <<'HEAD'
# Database schema

Deliverable 4. Generated from a database migrated with every migration in `database/migrations` (regenerate with
`docs/tools/schema-doc.sh` after a schema change). PostgreSQL 16. Conventions: UUID keys on M3een tables, money in
integer minor units with a `char(3)` currency, `created_at`/`updated_at` timestamps.

**Tenant tables** carry `tenant_id`, have forced row-level security with the `tenant_isolation` policy, and use
composite foreign keys `(tenant_id, x_id)`. See `docs/tenant-isolation.md`.

HEAD

echo "## Summary"
echo
total=$(q "select count(*) from pg_class c join pg_namespace n on n.oid=c.relnamespace where n.nspname='public' and c.relkind in ('r','p') and not c.relispartition")
rls=$(q "select count(*) from pg_class c join pg_namespace n on n.oid=c.relnamespace where n.nspname='public' and c.relkind in ('r','p') and c.relrowsecurity and c.relforcerowsecurity and not c.relispartition")
echo "$total tables (monthly audit log partitions not counted); $rls with forced row-level security."
echo
echo "| Table | Tenant table (RLS) | Columns |"
echo "| --- | --- | --- |"
q "select c.relname,
          case when c.relrowsecurity and c.relforcerowsecurity then 'Yes' else 'No' end,
          (select count(*) from information_schema.columns ic where ic.table_schema='public' and ic.table_name=c.relname)
   from pg_class c join pg_namespace n on n.oid=c.relnamespace
   where n.nspname='public' and c.relkind in ('r','p') and c.relname not like 'audit_logs_y%' and not c.relispartition
   order by c.relname" | while IFS=$'\t' read -r t r n; do echo "| \`$t\` | $r | $n |"; done
echo
echo "## Tables"
echo
for t in $(q "select c.relname from pg_class c join pg_namespace n on n.oid=c.relnamespace where n.nspname='public' and c.relkind in ('r','p') and not c.relispartition and c.relname not like 'audit_logs_y%' order by 1"); do
  echo "### \`$t\`"
  echo
  echo "| Column | Type | Null | Default |"
  echo "| --- | --- | --- | --- |"
  q "select column_name, case when data_type='USER-DEFINED' then udt_name when character_maximum_length is not null then data_type||'('||character_maximum_length||')' else data_type end, is_nullable, coalesce(replace(column_default,'|','\\|'),'') from information_schema.columns where table_schema='public' and table_name='$t' order by ordinal_position" \
    | while IFS=$'\t' read -r c ty nu de; do echo "| \`$c\` | $ty | $([ "$nu" = YES ] && echo yes || echo no) | ${de:0:60} |"; done
  echo
  fks=$(q "select conname||': '||replace(pg_get_constraintdef(oid),'|','\\|') from pg_constraint where conrelid='public.$t'::regclass and contype in ('f','c','u') order by contype, conname")
  if [ -n "$fks" ]; then
    echo "Constraints:"
    echo
    echo "$fks" | while read -r l; do echo "- \`${l}\`"; done
    echo
  fi
done
