#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
unset MYSQL_PWD MYSQL_HOST MYSQL_TCP_PORT MYSQL_UNIX_PORT
export MYSQL_HISTFILE=/dev/null

# Import ONLY your trusted, fresh phpMyAdmin export of u328475485_watermark.
# SQL is executable input. The script deliberately refuses any non-empty target.
die() { printf 'STOP: %s\n' "$*" >&2; exit 1; }
[[ ${EUID} -eq 0 ]] || die 'Run with sudo on Lightsail.'
[[ $# -eq 1 ]] || die 'Usage: sudo bash import-database.sh /private/path/u328475485_watermark_fresh.sql'
[[ -f "$1" && ! -L "$1" ]] || die 'Supply a regular, uncompressed SQL file.'
[[ -f /etc/revupix/db-password && ! -L /etc/revupix/db-password ]] || die 'Run the reviewed database preparation script first.'
[[ -f /srv/revupix/storage/maintenance && -f /srv/revupix/storage/supervisor.stop ]] || die 'Stage the application with maintenance and worker-stop flags first.'
[[ -f /srv/revupix/config/local.php ]] || die 'Staged target configuration is missing.'
sql_file=$(realpath -- "$1")
case "$sql_file" in
  /srv/revupix/*|/var/www/*) die 'Keep the database export outside the application and web directories.' ;;
esac
command -v mariadb >/dev/null || die 'MariaDB client is unavailable.'
db_client=(mariadb --no-defaults --protocol=socket --socket=/run/mysqld/mysqld.sock --user=root)
server_version=$("${db_client[@]}" --batch --skip-column-names -e 'SELECT VERSION()')
[[ "$server_version" == 11.8.*MariaDB* ]] || die 'The running target must be MariaDB 11.8.'
db_exists=$("${db_client[@]}" --batch --skip-column-names -e "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='u328475485_watermark'")
[[ "$db_exists" == 1 ]] || die 'The intended application database does not exist.'
object_count=$("${db_client[@]}" --batch --skip-column-names -e "SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='u328475485_watermark') + (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='u328475485_watermark') + (SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA='u328475485_watermark')")
[[ "$object_count" == 0 ]] || die 'The target database is not empty. This script will not overwrite or reset it. Inspect any previous import failure before continuing.'
[[ -s "$sql_file" ]] || die 'The SQL file is empty.'
printf 'Importing the supplied SQL export into the empty application database. No force/ignore-errors option is used.\n'
# A phpMyAdmin export for this one database is required; a full-server dump is not.
# The source has a known view DEFINER, so socket-authenticated DBA import is used.
# 04-configure-import.php recreates only suite_identity as the application user.
"${db_client[@]}" --binary-mode --database=u328475485_watermark < "$sql_file"
printf 'SQL client finished successfully. Next run 04-configure-import.php to check the imported identity, counts and keys.\n'
