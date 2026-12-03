#!/usr/bin/env bash
# Native Ubuntu 24.04 / amd64 only. Run after 01; this does not import application data.
# The database/password are created once. Subsequent runs validate our own installation.
# Repository-helper checksum source (Community script, version 2026-12-01):
# https://mariadb.com/docs/server/server-management/install-and-upgrade-mariadb/mariadb-package-repository-setup-and-usage
# A changed upstream download intentionally fails until its new checksum is reviewed.
set +vx
set -Eeuo pipefail
umask 077
PATH=/usr/sbin:/usr/bin:/sbin:/bin
export PATH
export LC_ALL=C
unset MYSQL_PWD MYSQL_HOST MYSQL_TCP_PORT MYSQL_UNIX_PORT
export MYSQL_HISTFILE=/dev/null

readonly STATE_PARENT=/var/lib/revupix-migration
readonly STATE="$STATE_PARENT/database-python"
readonly PASSWORD_DIR=/etc/revupix
readonly PASSWORD_FILE="$PASSWORD_DIR/db-password"
readonly DATABASE=u328475485_watermark
readonly DATABASE_USER=revupix
readonly VENV=/opt/revupix-python
readonly SERVER_CONFIG=/etc/mysql/mariadb.conf.d/90-revupix.cnf
readonly REPO_URL=https://r.mariadb.com/downloads/mariadb_repo_setup
readonly REPO_SHA256=8481e29c97100ed53465c0444e35eba044085dd7cea9c20f2484d12e73528d16

phase=preflight
client_file=''
download_file=''
desired_config=''
marker_text=''

die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }
note() { printf '%s\n' "$*"; }
cleanup() {
    local status=$?
    trap - EXIT
    [[ -z "$client_file" ]] || rm -f -- "$client_file"
    [[ -z "$download_file" ]] || rm -f -- "$download_file"
    [[ -z "$desired_config" ]] || rm -f -- "$desired_config"
    exit "$status"
}
trap cleanup EXIT
# Do not print BASH_COMMAND: a failed credential statement could contain a secret.
trap 'printf "ERROR: Setup stopped during %s (line %s). No database reset was attempted.\n" "$phase" "$LINENO" >&2' ERR

[[ $# -eq 0 ]] || die 'This script takes no arguments. Review it and run with sudo after step 01.'
[[ $EUID -eq 0 ]] || die 'Run this script with sudo on the intended new server.'
[[ -r /etc/os-release ]] || die 'Cannot identify the operating system.'
# This is the OS-owned file, not a downloaded or operator-supplied shell fragment.
. /etc/os-release
[[ ${ID:-} == ubuntu && ${VERSION_ID:-} == 24.04 ]] || die 'Only Ubuntu 24.04 is supported by this script.'
[[ $(dpkg --print-architecture) == amd64 && $(uname -m) == x86_64 ]] || die 'Only x86_64 / amd64 is supported.'
for command_name in apt-get apt-cache dpkg-query curl python3 systemctl stat sha256sum flock runuser getent sync cmp install mktemp awk grep cut find pgrep; do
    command -v "$command_name" >/dev/null || die "Missing prerequisite: $command_name. Finish step 01 first."
done
[[ -s /etc/machine-id && ! -L /etc/machine-id ]] || die 'A normal machine-id file is required to bind the private installation markers to this server.'
machine_id=$(< /etc/machine-id)
[[ $machine_id =~ ^[a-f0-9]{32}$ ]] || die 'The machine-id format is not recognized.'
marker_text="revupix-database-python-v1:$machine_id:ubuntu24.04:amd64:mariadb11.8:$DATABASE:$DATABASE_USER"

root_file() {
    local path=$1 mode
    [[ -f "$path" && ! -L "$path" ]] || die "Expected a regular file: $path"
    [[ $(stat -c '%u' -- "$path") == 0 ]] || die "Expected root ownership: $path"
    mode=$(stat -c '%a' -- "$path")
    (( (8#$mode & 0022) == 0 )) || die "Group/world-writable file is unsafe: $path"
}
private_file() {
    root_file "$1"
    [[ $(stat -c '%a' -- "$1") == 600 ]] || die "Expected mode 0600: $1"
}
private_directory() {
    local path=$1
    [[ -d "$path" && ! -L "$path" ]] || die "Expected a normal private directory: $path"
    [[ $(stat -c '%u:%g:%a' -- "$path") == 0:0:700 ]] || die "Expected root:root mode 0700: $path"
}
has_mark() {
    local path="$STATE/$1"
    [[ ! -L "$path" ]] || die "Refusing a linked installation marker: $path"
    [[ -e "$path" ]] || return 1
    private_file "$path"
    [[ $(< "$path") == "$marker_text" ]] || die "Unrecognized installation marker: $path"
}
mark() {
    local path="$STATE/$1" temporary
    if has_mark "$1"; then return; fi
    temporary=$(mktemp "$STATE/marker.XXXXXX")
    printf '%s\n' "$marker_text" > "$temporary"
    chmod 600 "$temporary"
    sync -f "$temporary"
    mv -T -- "$temporary" "$path"
    sync -f "$STATE"
}
assert_no_repository_configuration() {
    local path
    # The current official helper writes Deb822 .sources; older helpers used
    # .list. Its preference filename says "enterprise" even for Community.
    for path in /etc/apt/sources.list.d/mariadb.list /etc/apt/sources.list.d/mariadb.sources \
        /etc/apt/preferences.d/mariadb-enterprise.pref /etc/apt/preferences.d/mariadb.pref \
        /etc/apt/preferences.d/mariadb; do
        [[ ! -e "$path" && ! -L "$path" ]] || die "An unowned MariaDB repository configuration already exists: $path"
    done
}
assert_no_database_server() {
    local installed_packages server_packages unit unit_state
    # Client/shared-library packages from step 01 are harmless. Server packages,
    # initialized or partial data, and an existing DB service must never be adopted.
    installed_packages=$(dpkg-query -W -f='${binary:Package}\t${db:Status-Abbrev}\n')
    server_packages=$(printf '%s\n' "$installed_packages" | awk '
        $2 !~ /^(un|rc)/ && $1 ~ /^(mariadb-server|mysql-server|mysql-community-server|mysql-cluster.*server|percona.*server|default-mysql-server)([-:.]|$)/ { print $1 }')
    [[ -z "$server_packages" ]] || die 'Existing MySQL/MariaDB server packages were found. This script only provisions a new database server.'
    [[ ! -e /var/lib/mysql/mysql && ! -L /var/lib/mysql ]] || die 'An initialized or linked MySQL/MariaDB data directory already exists.'
    if [[ -d /var/lib/mysql && -n $(find /var/lib/mysql -mindepth 1 -maxdepth 1 -print -quit) ]]; then
        die 'A nonempty, unowned /var/lib/mysql directory exists. Nothing will be initialized over it.'
    fi
    for unit in mariadb.service mysql.service mysqld.service; do
        unit_state=$(systemctl show "$unit" -p LoadState --value)
        [[ $unit_state == not-found ]] || die "An existing database service was found: $unit"
    done
    if pgrep -x mariadbd >/dev/null || pgrep -x mysqld >/dev/null; then
        die 'A database server process is already running.'
    fi
}

root_file /etc/php/8.3/fpm/pool.d/revupix.conf
getent passwd www-data >/dev/null || die 'The www-data account is missing. Finish step 01 first.'
www_data_gid=$(getent group www-data | cut -d: -f3)
[[ $www_data_gid =~ ^[0-9]+$ ]] || die 'The www-data group is missing.'

owned=0
if [[ -e "$STATE_PARENT" || -L "$STATE_PARENT" ]]; then private_directory "$STATE_PARENT"; fi
if [[ -e "$STATE" || -L "$STATE" ]]; then
    private_directory "$STATE"
    has_mark owner || die 'An incomplete, unowned database setup directory exists. Review it before continuing.'
    owned=1
fi

if (( owned == 0 )); then
    assert_no_database_server
    assert_no_repository_configuration
    for path in "$PASSWORD_FILE" "$VENV" "$SERVER_CONFIG"; do
        [[ ! -e "$path" && ! -L "$path" ]] || die "An unowned setup destination already exists: $path"
    done
    [[ -d "$STATE_PARENT" ]] || install -d -o root -g root -m 0700 "$STATE_PARENT"
    install -d -o root -g root -m 0700 "$STATE"
    mark owner
fi

private_directory "$STATE_PARENT"
private_directory "$STATE"
if [[ -e "$STATE/run.lock" || -L "$STATE/run.lock" ]]; then private_file "$STATE/run.lock"; fi
exec 9>"$STATE/run.lock"
flock -n 9 || die 'Another database/Python setup is running.'
# The general ownership marker alone does not authorize adopting a server that
# appeared after repository setup. Only our recorded package-install attempt does.
if (( owned == 1 )) && ! has_mark packages-started; then assert_no_database_server; fi
if (( owned == 1 )) && ! has_mark repository-started; then assert_no_repository_configuration; fi
if [[ -e "$STATE/database-errors.log" || -L "$STATE/database-errors.log" ]]; then private_file "$STATE/database-errors.log"; fi
touch "$STATE/database-errors.log"
chmod 600 "$STATE/database-errors.log"

phase=repository
if ! has_mark repository-ready; then
    note 'Downloading and verifying the official MariaDB repository helper.'
    download_file=$(mktemp "$STATE/repository-download.XXXXXX")
    curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' \
        --tlsv1.2 --connect-timeout 20 --max-time 180 --retry 2 \
        --output "$download_file" "$REPO_URL"
    actual_sha=$(sha256sum "$download_file"); actual_sha=${actual_sha%% *}
    [[ $actual_sha == "$REPO_SHA256" ]] || die 'MariaDB repository helper checksum changed. Obtain a reviewed script update; do not bypass this check.'
    bash -n "$download_file"
    chmod 600 "$download_file"
    mv -T "$download_file" "$STATE/mariadb_repo_setup"
    download_file=''
    # Recorded before package operations, so an interrupted owned install can resume.
    mark repository-started
    apt-get update
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends ca-certificates curl apt-transport-https gnupg
    bash "$STATE/mariadb_repo_setup" --mariadb-server-version=mariadb-11.8 --skip-maxscale --skip-tools
    apt-get update
    mark repository-ready
fi

phase=database-configuration
desired_config=$(mktemp "$STATE/server-config.XXXXXX")
cat > "$desired_config" <<'SERVER_CONFIGURATION'
# Managed by the Revupix Lightsail migration, step 02.
[mysqld]
bind-address = 127.0.0.1
port = 3306
skip-name-resolve = 1
innodb_buffer_pool_size = 128M
max_connections = 30
SERVER_CONFIGURATION
if [[ -e "$SERVER_CONFIG" || -L "$SERVER_CONFIG" ]]; then
    root_file "$SERVER_CONFIG"
    cmp -s "$desired_config" "$SERVER_CONFIG" || die 'The managed MariaDB configuration was changed. Review it; this script will not overwrite it.'
else
    [[ ! -L /etc/mysql && ! -L /etc/mysql/mariadb.conf.d ]] || die 'Refusing linked MariaDB configuration directories.'
    install -d -o root -g root -m 0755 /etc/mysql/mariadb.conf.d
    install -o root -g root -m 0644 "$desired_config" "$SERVER_CONFIG"
fi
rm -f "$desired_config"; desired_config=''

phase=database-packages
if ! has_mark packages-ready; then
    candidate=$(apt-cache policy mariadb-server | awk '$1 == "Candidate:" { print $2; exit }')
    [[ ${candidate#*:} == 11.8.* ]] || die 'APT is not selecting MariaDB 11.8. Check the repository before installing.'
    mark packages-started
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends mariadb-server mariadb-client
    server_package_version=$(dpkg-query -W -f='${Version}' mariadb-server)
    [[ ${server_package_version#*:} == 11.8.* ]] || die 'The installed MariaDB server package is not 11.8.'
    mark packages-ready
fi

phase=database-service
systemctl enable mariadb.service
if has_mark server-ready; then
    systemctl start mariadb.service
else
    # Configuration is in place before package installation / this first restart.
    systemctl restart mariadb.service
fi
systemctl is-active --quiet mariadb.service || die 'MariaDB did not start. Review its systemd journal.'
root_query() {
    printf '%s\n' "$1" | mariadb --no-defaults --protocol=socket --socket=/run/mysqld/mysqld.sock \
        --user=root --batch --raw --skip-column-names 2>>"$STATE/database-errors.log"
}
server_version=$(root_query 'SELECT VERSION();')
[[ $server_version == 11.8.* && $server_version == *MariaDB* ]] || die 'The running database must be MariaDB 11.8; the client version is not sufficient.'
collation_count=$(root_query "SELECT COUNT(*) FROM information_schema.COLLATIONS WHERE COLLATION_NAME='utf8mb4_0900_ai_ci' AND CHARACTER_SET_NAME='utf8mb4';")
[[ $collation_count == 1 ]] || die 'The source export collation utf8mb4_0900_ai_ci is unavailable. Do not import into this server.'
server_settings=$(root_query 'SELECT @@bind_address,@@innodb_buffer_pool_size,@@max_connections,@@skip_name_resolve;')
[[ $server_settings == $'127.0.0.1\t134217728\t30\t1' ]] || die 'MariaDB did not load the intended localhost-only, small-instance settings.'
mark server-ready

phase=application-database
database_count=$(root_query "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$DATABASE';")
user_count=$(root_query "SELECT COUNT(*) FROM mysql.user WHERE User='$DATABASE_USER';")
if ! has_mark application-started; then
    [[ $database_count == 0 && $user_count == 0 ]] || die 'The application database or revupix database account already exists. Neither will be adopted or overwritten.'
    [[ ! -e "$PASSWORD_FILE" && ! -L "$PASSWORD_FILE" ]] || die 'An existing database credential must not be replaced.'
    mark application-started
fi

if [[ -e "$PASSWORD_DIR" || -L "$PASSWORD_DIR" ]]; then
    [[ -d "$PASSWORD_DIR" && ! -L "$PASSWORD_DIR" ]] || die 'Expected a normal /etc/revupix directory.'
    [[ $(stat -c '%u:%g:%a' "$PASSWORD_DIR") == "0:$www_data_gid:750" ]] || die 'Expected /etc/revupix to be root:www-data with mode 0750.'
else
    install -d -o root -g www-data -m 0750 "$PASSWORD_DIR"
fi
if [[ ! -e "$PASSWORD_FILE" && ! -L "$PASSWORD_FILE" ]]; then
    [[ $user_count == 0 ]] || die 'A database account exists but its original saved password is missing. Refusing to reset it.'
    [[ ! -e "$STATE/credential.sha256" ]] || die 'The original credential was removed. Restore it; do not generate a replacement.'
    # An exclusive hard link publishes a fully flushed credential without replacing
    # another file. The secret never appears in a command argument or terminal output.
    python3 -I - "$PASSWORD_DIR" "$PASSWORD_FILE" "$www_data_gid" <<'CREATE_PASSWORD'
import os, secrets, sys, tempfile
directory, destination, group = sys.argv[1:]
fd, temporary = tempfile.mkstemp(prefix=".db-password-", dir=directory)
try:
    with os.fdopen(fd, "wb") as stream:
        stream.write((secrets.token_hex(32) + "\n").encode("ascii"))
        stream.flush()
        os.fchown(stream.fileno(), 0, int(group))
        os.fchmod(stream.fileno(), 0o640)
        os.fsync(stream.fileno())
    os.link(temporary, destination, follow_symlinks=False)
finally:
    os.unlink(temporary)
CREATE_PASSWORD
    sync -f "$PASSWORD_DIR"
fi
[[ -f "$PASSWORD_FILE" && ! -L "$PASSWORD_FILE" ]] || die 'The saved password must be a regular file.'
[[ $(stat -c '%u:%g:%a' "$PASSWORD_FILE") == "0:$www_data_gid:640" ]] || die 'Expected db-password to be root:www-data with mode 0640.'
db_password=$(< "$PASSWORD_FILE")
[[ $db_password =~ ^[a-f0-9]{64}$ && $(stat -c '%s' "$PASSWORD_FILE") == 65 ]] || die 'The saved database password format is invalid; it has not been replaced.'
credential_hash=$(sha256sum "$PASSWORD_FILE"); credential_hash=${credential_hash%% *}
if [[ -e "$STATE/credential.sha256" || -L "$STATE/credential.sha256" ]]; then
    private_file "$STATE/credential.sha256"
    [[ $(< "$STATE/credential.sha256") == "$credential_hash" ]] || die 'The saved database password changed. Refusing an automatic account reset.'
else
    printf '%s\n' "$credential_hash" > "$STATE/credential.sha256"
    chmod 600 "$STATE/credential.sha256"
    sync -f "$STATE/credential.sha256"
fi
client_file=$(mktemp "$STATE/client.XXXXXX")
printf '[client]\nuser=%s\npassword=%s\nhost=127.0.0.1\nprotocol=tcp\nport=3306\n' "$DATABASE_USER" "$db_password" > "$client_file"
chmod 600 "$client_file"
app_query() {
    printf '%s\n' "$1" | mariadb --defaults-file="$client_file" --batch --raw --skip-column-names 2>>"$STATE/database-errors.log"
}

if has_mark application-ready; then
    [[ $database_count == 1 && $user_count == 1 ]] || die 'The previously created application database/account is missing or changed. No recreation was attempted.'
else
    # DDL is not transactional. Only our recorded, still-empty partial setup can
    # resume. An existing account must authenticate with the original saved secret.
    [[ $database_count == 0 || $database_count == 1 ]] || die 'Unexpected application database state.'
    [[ $user_count == 0 || $user_count == 1 ]] || die 'More than one revupix host account exists. Review it before continuing.'
    if [[ $database_count == 1 ]]; then
        table_count=$(root_query "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DATABASE';")
        [[ $table_count == 0 ]] || die 'The partial setup database is no longer empty. Refusing to change it.'
    else
        root_query 'CREATE DATABASE `u328475485_watermark` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;' >/dev/null
    fi
    if [[ $user_count == 0 ]]; then
        # Standard input, not --execute/-p/environment, carries the generated secret.
        root_query "CREATE USER 'revupix'@'127.0.0.1' IDENTIFIED BY '$db_password';" >/dev/null
    else
        [[ $(app_query 'SELECT CURRENT_USER();') == revupix@127.0.0.1 ]] || die 'The existing partial account does not match the saved credential and host. No password was changed.'
    fi
    # Escape the underscore in the privilege pattern: this must match only the
    # intended database, not other names matching MySQL/MariaDB grant wildcards.
    root_query 'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, CREATE TEMPORARY TABLES, CREATE VIEW, SHOW VIEW, LOCK TABLES, REFERENCES ON `u328475485\_watermark`.* TO '\''revupix'\''@'\''127.0.0.1'\'';' >/dev/null
fi
unset db_password
[[ $(app_query 'SELECT CURRENT_USER();') == revupix@127.0.0.1 ]] || die 'The local TCP account verification failed.'
[[ $(app_query 'USE `u328475485_watermark`; SELECT DATABASE();') == "$DATABASE" ]] || die 'The application account cannot access its database.'
mark application-ready
rm -f "$client_file"; client_file=''

phase=python-environment
if [[ -e "$VENV" || -L "$VENV" ]]; then
    [[ -d "$VENV" && ! -L "$VENV" && $(stat -c '%u:%g' "$VENV") == 0:0 ]] || die 'The Python environment is not an owned normal directory.'
    has_mark python-started || die 'An unowned Python environment exists; it will not be modified.'
else
    has_mark python-ready && die 'The previously prepared Python environment was removed. Review the installation before recreating it.'
    mark python-started
fi
if ! has_mark python-ready; then
    (
        umask 022
        python3 -I -m venv --system-site-packages "$VENV"
        # System apt packages provide NumPy/OpenCV/Pillow/qrcode/fontTools. Only
        # this wheel is added. No speech package or model download occurs here.
        "$VENV/bin/python" -I -m pip --isolated install --index-url https://pypi.org/simple \
            --only-binary=:all: --no-deps --no-cache-dir 'resvg-py==0.5.0'
    )
fi
runuser -u www-data -- "$VENV/bin/python" -I - <<'CHECK_IMPORTS'
import sys
from importlib.metadata import version
import numpy, cv2, PIL, qrcode, fontTools, resvg_py
assert sys.version_info >= (3, 10) and sys.maxsize > 2**32
assert version("resvg-py") == "0.5.0"
print("Python media imports verified for www-data; no speech models were installed.")
CHECK_IMPORTS
mark python-ready
mark complete
note "MariaDB $server_version verified on 127.0.0.1; original saved credentials retained."
note "Database: $DATABASE. Local database account: $DATABASE_USER@127.0.0.1."
note "The password is stored privately at $PASSWORD_FILE (root:www-data, 0640); it was not printed."
note "Python executable: $VENV/bin/python"
note 'No SQL dump was imported, no application account was created, and no Revupix worker was started.'
note 'Continue with the separate staging/import step; keep the original database export and encryption keys.'
