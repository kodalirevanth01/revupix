#!/usr/bin/env bash
# Revupix prerequisite preparation for a NEW Ubuntu 24.04 x86_64 server.
# Run: sudo bash 01-prepare-ubuntu.sh [--add-swap]
# This installs packages and prepares private directories/FPM configuration.
# It does NOT install a database server, copy the app, create accounts, change
# DNS, obtain a certificate, start web services, or enable processing workers.
# No credentials are requested, generated, or printed by this script.

set -Eeuo pipefail
export PATH=/usr/sbin:/usr/bin:/sbin:/bin

readonly APP_ROOT=/srv/revupix
readonly STATE_DIR=/var/lib/revupix-migration
readonly MARKER="$STATE_DIR/ubuntu-prerequisites.authorized"
readonly MARKER_TEXT='revupix-ubuntu-24.04-amd64-prerequisites-v1'
readonly POLICY_FILE=/usr/sbin/policy-rc.d
readonly SWAP_FILE=/swapfile-revupix
readonly SWAP_ENTRY='/swapfile-revupix none swap sw 0 0'
policy_owned=0
swap_created=0

say() { printf '%s\n' "$*"; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

require_root() {
  [[ $EUID -eq 0 ]] || die 'Run this script with sudo bash on the NEW destination server.'
}

require_supported_os() {
  [[ ${1:-} == ubuntu && ${2:-} == 24.04 ]] || die 'Only Ubuntu 24.04 is supported; no changes were made.'
  [[ ${3:-} == x86_64 ]] || die 'Only x86_64 (amd64) is supported; no changes were made.'
}

policy_text() {
  printf '#!/bin/sh\n# %s: temporary package-start suppression\nexit 101\n' "$MARKER_TEXT"
}

is_our_policy() {
  [[ -f "$POLICY_FILE" && ! -L "$POLICY_FILE" ]] &&
    [[ $(stat -c '%u:%g:%a' "$POLICY_FILE") == 0:0:755 ]] &&
    cmp -s "$POLICY_FILE" <(policy_text)
}

cleanup() {
  local result=$?
  trap - EXIT ERR
  if (( policy_owned )); then
    if is_our_policy; then
      rm -- "$POLICY_FILE" || result=1
    else
      printf 'The temporary service-start policy changed; it was not removed. Review %s.\n' "$POLICY_FILE" >&2
      result=1
    fi
  fi
  if (( swap_created )) && ! swapon --show=NAME --noheadings --raw | grep -Fxq "$SWAP_FILE"; then
    rm -f -- "$SWAP_FILE"
  fi
  if (( result != 0 )); then
    printf 'Preparation stopped. Review the error before rerunning; no application or database bootstrap was performed.\n' >&2
  fi
  exit "$result"
}

require_no_active_stack() {
  local active_units sockets
  active_units=$(systemctl list-units --type=service --state=active,activating,reloading --no-legend --plain)
  if awk '{print $1}' <<< "$active_units" | grep -Eq '^(nginx|apache2|httpd|lighttpd|caddy|mysql|mysqld|mariadb|postgresql|mongod|redis|php[0-9.]+-fpm)([.@-]|$)'; then
    die 'An active web/database service exists. This script will not replace or stop an existing stack.'
  fi
  if pgrep -x 'nginx|apache2|httpd|lighttpd|caddy|mysqld|mariadbd|postgres|mongod|redis-server|php-fpm[0-9.]*' >/dev/null; then
    die 'An existing web/database/FPM process is running, including possible non-systemd services.'
  fi
  sockets=$(ss -H -ltn)
  if awk '$4 ~ /:(80|443|8080|8443|3306|33060|5432|27017|6379|9000)$/ {found=1} END {exit !found}' <<< "$sockets"; then
    die 'A web/database/FastCGI port is already listening. Use a fresh destination, not this server.'
  fi
}

preflight() {
  # Every host/ownership/stack guard runs before the first filesystem change.
  require_root
  [[ -r /etc/os-release ]] || die 'Cannot identify the operating system.'
  local ID='' VERSION_ID=''
  # This is the root-owned OS identification file, never a supplied config file.
  . /etc/os-release
  require_supported_os "$ID" "$VERSION_ID" "$(uname -m)"
  local command_name
  for command_name in apt-get apt-cache dpkg-query systemctl pgrep ss getent stat find awk df swapon mkswap dd findmnt install cmp readlink flock grep; do
    command -v "$command_name" >/dev/null || die "Required base-system command is missing: $command_name"
  done
  [[ -d /run/systemd/system ]] || die 'A running systemd Ubuntu host is required; containers are not supported.'
  getent passwd ubuntu >/dev/null || die 'The expected ubuntu deployment account does not exist.'
  [[ ! -e /opt/bitnami && ! -L /opt/bitnami ]] || die 'Bitnami was detected. This script only supports plain Ubuntu.'
  [[ ! -e "$APP_ROOT/config/local.php" && ! -L "$APP_ROOT/config/local.php" ]] || die 'An existing Revupix local.php was found. Refusing to modify an installed application.'
  [[ ! -e "$APP_ROOT/modules/brand/config/local.php" && ! -L "$APP_ROOT/modules/brand/config/local.php" ]] || die 'An existing branding local.php was found. Refusing to modify an installed application.'
  local path
  for path in /srv "$APP_ROOT" "$APP_ROOT/config" "$APP_ROOT/storage" "$APP_ROOT/modules" "$APP_ROOT/modules/brand" "$APP_ROOT/modules/brand/config" "$APP_ROOT/modules/brand/storage" "$STATE_DIR"; do
    [[ ! -L "$path" ]] || die "Refusing a symbolic-link destination: $path"
    [[ ! -e "$path" || -d "$path" ]] || die "Expected a directory, found another file type: $path"
  done
  local rerun=0 installed_packages
  if [[ -e "$STATE_DIR" ]]; then
    [[ $(stat -c '%u:%g:%a' "$STATE_DIR") == 0:0:700 ]] || die 'Migration state must be a root:root directory with mode 0700.'
  fi
  if [[ -e "$MARKER" || -L "$MARKER" ]]; then
    [[ -f "$MARKER" && ! -L "$MARKER" && $(stat -c '%u:%g:%a' "$MARKER") == 0:0:600 ]] || die 'The preparation marker is not a private root-owned regular file.'
    [[ $(cat "$MARKER") == "$MARKER_TEXT" ]] || die 'The preparation marker does not match this script.'
    rerun=1
  fi
  require_no_active_stack
  if (( ! rerun )); then
    if [[ -d "$APP_ROOT" ]] && [[ -n $(find "$APP_ROOT" -mindepth 1 -maxdepth 1 -print -quit) ]]; then
      die 'The application destination is not empty and has no private preparation marker.'
    fi
    installed_packages=$(dpkg-query -W -f='${binary:Package} ${db:Status-Status}\n' 'nginx*' apache2 'php*-fpm' 'mariadb-server*' 'mysql-server*' 'postgresql*' redis-server 2>/dev/null || true)
    if awk '$2 == "installed" {found=1} END {exit !found}' <<< "$installed_packages"; then
      die "Web/database packages are already installed without this script's private marker. Use a fresh server."
    fi
  fi
  if [[ -e "$POLICY_FILE" || -L "$POLICY_FILE" ]]; then
    (( rerun )) && is_our_policy || die 'An existing service-start policy is present; it will not be overwritten.'
  fi
  # Never remove a separately configured virtual host or PHP pool on a rerun.
  for path in /etc/nginx/sites-enabled/* /etc/nginx/conf.d/*.conf; do
    [[ -e "$path" || -L "$path" ]] || continue
    (( rerun )) || die 'Existing Nginx configuration was found without a private preparation marker.'
    [[ "$path" == /etc/nginx/sites-enabled/default && -L "$path" && $(readlink -f "$path") == /etc/nginx/sites-available/default ]] || die "Existing Nginx site configuration needs review: $path"
  done
  for path in /etc/php/8.3/fpm/pool.d/*.conf; do
    [[ -e "$path" || -L "$path" ]] || continue
    (( rerun )) || die 'Existing PHP-FPM configuration was found without a private preparation marker.'
    [[ ! -L "$path" && ( "$path" == /etc/php/8.3/fpm/pool.d/www.conf || "$path" == /etc/php/8.3/fpm/pool.d/revupix.conf ) ]] || die "Existing PHP pool configuration needs review: $path"
  done
  if (( ADD_SWAP )); then
    [[ ! -e "$SWAP_FILE" && ! -L "$SWAP_FILE" ]] || die 'The requested swap file already exists. It will not be overwritten; omit --add-swap when rerunning after its creation.'
    [[ -f /etc/fstab && ! -L /etc/fstab ]] || die 'A regular /etc/fstab file is required for optional swap setup.'
    local existing_swap available_bytes filesystem count
    existing_swap=$(swapon --show=NAME --noheadings --raw)
    if [[ -n "$existing_swap" ]]; then
      say 'Swap is already active; --add-swap will not create another swap file.'
      ADD_SWAP=0
    else
      available_bytes=$(df -PB1 / | awk 'NR==2 {print $4}')
      [[ "$available_bytes" =~ ^[0-9]+$ ]] && (( available_bytes >= 6442450944 )) || die 'Optional swap requires at least 6 GiB of free disk space.'
      filesystem=$(findmnt -n -o FSTYPE -T /)
      [[ "$filesystem" == ext4 || "$filesystem" == xfs ]] || die 'Optional swap creation supports only ext4 or XFS; arrange swap separately on other filesystems.'
      count=$(awk -v file="$SWAP_FILE" '$1==file {n++} END {print n+0}' /etc/fstab)
      (( count <= 1 )) || die 'Duplicate entries for the requested swap file exist in /etc/fstab.'
      if (( count == 1 )); then
        grep -Fxq "$SWAP_ENTRY" /etc/fstab || die 'A different fstab entry already uses the requested swap path.'
      fi
    fi
  fi
}

main() {
  ADD_SWAP=0
  case ${1:-} in
    --help|-h)
      say 'Usage: sudo bash 01-prepare-ubuntu.sh [--add-swap]'
      say 'Fresh Ubuntu 24.04 x86_64 only. Optional swap: a NEW 2 GiB file if no swap is active.'
      say 'Reruns require the private marker and still refuse active stacks or an existing app configuration.'
      return 0 ;;
    --add-swap) ADD_SWAP=1; shift ;;
    '') ;;
    *) die 'Unknown argument. Use --help.' ;;
  esac
  (( $# == 0 )) || die 'Unexpected additional arguments. Use --help.'
  preflight

  umask 077
  install -d -o root -g root -m 0700 "$STATE_DIR"
  exec 9>"$STATE_DIR/prepare.lock"
  flock -n 9 || die 'Another prerequisite preparation is running.'
  # Record authorization before apt so an interrupted preparation can be resumed.
  printf '%s\n' "$MARKER_TEXT" > "$MARKER"
  chmod 0600 "$MARKER"
  trap cleanup EXIT
  trap 'printf "Preparation failed near line %s (exit %s).\n" "$LINENO" "$?" >&2' ERR
  trap 'exit 130' INT
  trap 'exit 143' TERM

  if (( ADD_SWAP )); then
    say 'Creating a private 2 GiB swap file before package installation.'
    (set -o noclobber; : > "$SWAP_FILE") || die 'The swap path appeared during preparation; it was not overwritten.'
    swap_created=1
    chmod 0600 "$SWAP_FILE"
    # Real allocated bytes, not a sparse file. Do not copy or truncate swap files.
    dd if=/dev/zero of="$SWAP_FILE" bs=1M count=2048 conv=notrunc,fsync status=none
    mkswap "$SWAP_FILE" >/dev/null
    swapon "$SWAP_FILE"
    grep -Fxq "$SWAP_ENTRY" /etc/fstab || printf '%s\n' "$SWAP_ENTRY" >> /etc/fstab
  fi

  # Block package maintainer scripts from exposing a default web server.
  policy_text > "$POLICY_FILE"
  chmod 0755 "$POLICY_FILE"
  policy_owned=1
  export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=l
  say 'Refreshing the configured Ubuntu package indexes.'
  apt-get -o Dpkg::Use-Pty=0 update
  if ! apt-cache show php8.3-fpm >/dev/null 2>&1; then
    die 'PHP 8.3 FPM is unavailable in the configured repositories. Enable the official Ubuntu 24.04 universe component, then rerun.'
  fi
  say 'Installing web/PHP/media prerequisites. No database server will be installed.'
  apt-get -o Dpkg::Use-Pty=0 install -y --no-install-recommends \
    nginx php8.3-fpm php8.3-cli php8.3-mysql php8.3-curl php8.3-mbstring \
    php8.3-xml php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath \
    ffmpeg python3 python3-numpy python3-opencv python3-pil python3-venv \
    python3-qrcode python3-fonttools fonts-dejavu-core curl ca-certificates \
    gnupg unzip rsync certbot python3-certbot-nginx openssl apache2-utils
  systemctl disable --now nginx.service php8.3-fpm.service
  systemctl disable --now certbot.timer

  # These are the ONLY paths created under APP_ROOT; no application files exist yet.
  install -d -o ubuntu -g www-data -m 2750 "$APP_ROOT" "$APP_ROOT/modules" "$APP_ROOT/modules/brand"
  install -d -o ubuntu -g www-data -m 2770 "$APP_ROOT/storage" "$APP_ROOT/config" \
    "$APP_ROOT/modules/brand/storage" "$APP_ROOT/modules/brand/config"

  if [[ -L /etc/nginx/sites-enabled/default ]]; then
    [[ $(readlink -f /etc/nginx/sites-enabled/default) == /etc/nginx/sites-available/default ]] || die 'The default Nginx link changed; it was not removed.'
    rm -- /etc/nginx/sites-enabled/default
  fi
  if [[ -f /etc/php/8.3/fpm/pool.d/www.conf ]]; then
    [[ -e "$STATE_DIR/www.conf.original" ]] || cp -p /etc/php/8.3/fpm/pool.d/www.conf "$STATE_DIR/www.conf.original"
    chmod 0600 "$STATE_DIR/www.conf.original"
    rm -- /etc/php/8.3/fpm/pool.d/www.conf
  fi
  cat > /etc/php/8.3/fpm/pool.d/revupix.conf <<'FPM'
; Managed by 01-prepare-ubuntu.sh before application migration only.
[revupix]
user = www-data
group = www-data
listen = /run/php/revupix.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = ondemand
pm.max_children = 2
pm.process_idle_timeout = 15s
pm.max_requests = 150
request_terminate_timeout = 300s
clear_env = yes
env[PATH] = /usr/local/bin:/usr/bin:/bin
chdir = /srv/revupix
security.limit_extensions = .php
catch_workers_output = yes
php_admin_flag[display_errors] = off
php_admin_flag[display_startup_errors] = off
php_admin_flag[log_errors] = on
php_admin_flag[expose_php] = off
php_admin_value[date.timezone] = UTC
php_admin_value[upload_max_filesize] = 128M
php_admin_value[post_max_size] = 132M
php_admin_value[memory_limit] = 256M
php_admin_value[max_execution_time] = 180
php_admin_value[max_input_time] = 180
php_admin_value[cgi.fix_pathinfo] = 0
FPM
  chmod 0644 /etc/php/8.3/fpm/pool.d/revupix.conf
  # UTC is the host/PHP log default; app business/account timezones stay in the app.
  cat > /etc/php/8.3/cli/conf.d/99-revupix-preparation.ini <<'PHPINI'
; Managed by 01-prepare-ubuntu.sh. CLI workers keep their normal execution limits.
date.timezone=UTC
display_errors=Off
display_startup_errors=Off
log_errors=On
PHPINI
  chmod 0644 /etc/php/8.3/cli/conf.d/99-revupix-preparation.ini

  say 'Checking installed prerequisite binaries and configuration without serving the app.'
  php8.3 -r '$modules=["pdo_mysql","curl","mbstring","dom","zip","gd","intl","bcmath"]; foreach($modules as $m){if(!extension_loaded($m)){fwrite(STDERR,"Missing PHP extension: ".$m.PHP_EOL);exit(1);}} if(PHP_MAJOR_VERSION!==8||PHP_MINOR_VERSION!==3){exit(1);} if(!function_exists("proc_open")){fwrite(STDERR,"PHP process execution is unavailable.".PHP_EOL);exit(1);} echo "PHP 8.3 extensions checked.".PHP_EOL;'
  ffmpeg -version >/dev/null
  ffprobe -version >/dev/null
  python3 -c 'import numpy, cv2, PIL, qrcode, fontTools; print("Python media dependencies checked; no speech models downloaded.")'
  php-fpm8.3 --test
  nginx -t
  require_no_active_stack
  printf '%s\n' "$MARKER_TEXT" > "$STATE_DIR/ubuntu-prerequisites.complete"
  chmod 0600 "$STATE_DIR/ubuntu-prerequisites.complete"
  say 'Prerequisites prepared. Nginx, PHP-FPM and the Certbot renewal timer remain stopped/disabled.'
  say 'Next: follow the migration guide for MariaDB 11.8, code/data transfer, private configuration, HTTPS and workers.'
  say 'The Nginx configuration must use /run/php/revupix.sock. No default website is enabled.'
  say 'Large main uploads use chunks; PHP accepts individual requests up to 128 MiB (132 MiB POST limit).'
  say 'Keep CLI/worker execution under www-data. Do not use chmod 777.'
  say 'After a swap file is created, omit --add-swap on any permitted rerun.'
}

if [[ ${BASH_SOURCE[0]} == "$0" ]]; then
  main "$@"
fi
