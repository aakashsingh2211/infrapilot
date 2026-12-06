#!/usr/bin/env bash
# InfraPilot Linux agent — collects CPU, memory, disk, uptime and OS facts and
# reports them to an InfraPilot server over HTTPS using a per-device token.
#
# Requirements: bash, curl, coreutils (df), /proc. No other dependencies.
#
#   infrapilot-agent.sh install --server https://infrapilot.example.com --token ipa_xxx [--interval 60] [--insecure]
#   infrapilot-agent.sh run          # send one report (used by the systemd timer / cron)
#   infrapilot-agent.sh test         # print the JSON that would be sent
#   infrapilot-agent.sh backup --job "Nightly backup" --status success|warning|failed [--message "..."] [--size-mb 1234] [--every-hours 24]
#   infrapilot-agent.sh uninstall
#
# SPDX-License-Identifier: MIT
set -euo pipefail

AGENT_VERSION="1.0.0"
CONF="${INFRAPILOT_AGENT_CONF:-/etc/infrapilot-agent.conf}"
SELF_PATH="/usr/local/bin/infrapilot-agent.sh"

die() { echo "infrapilot-agent: $*" >&2; exit 1; }

json_escape() {
  local s=${1//\\/\\\\}
  s=${s//\"/\\\"}
  s=${s//$'\n'/ }
  s=${s//$'\r'/ }
  s=${s//$'\t'/ }
  printf '%s' "$s"
}

load_conf() {
  [[ -r "$CONF" ]] || die "config $CONF not found — run '$0 install' first"
  # shellcheck disable=SC1090
  . "$CONF"
  [[ -n "${SERVER:-}" && -n "${TOKEN:-}" ]] || die "SERVER and TOKEN must be set in $CONF"
}

cpu_percent() {
  local a b idle1 total1 idle2 total2
  read -r -a a < <(grep '^cpu ' /proc/stat)
  sleep 1
  read -r -a b < <(grep '^cpu ' /proc/stat)
  idle1=$(( a[4] + a[5] )); total1=0; for v in "${a[@]:1}"; do total1=$(( total1 + v )); done
  idle2=$(( b[4] + b[5] )); total2=0; for v in "${b[@]:1}"; do total2=$(( total2 + v )); done
  local dt=$(( total2 - total1 )) di=$(( idle2 - idle1 ))
  (( dt > 0 )) || { echo 0; return; }
  awk -v dt="$dt" -v di="$di" 'BEGIN { printf "%.2f", (dt - di) * 100 / dt }'
}

mem_stats() {
  awk '/^MemTotal:/ {t=$2} /^MemAvailable:/ {a=$2}
       END { if (t > 0) printf "%.2f %d\n", (t - a) * 100 / t, t / 1024; else print "0 0" }' /proc/meminfo
}

disks_json() {
  local first=1 out="["
  while read -r _fs type total used _avail _pct mount; do
    case "$type" in
      ext2|ext3|ext4|xfs|btrfs|zfs|vfat|exfat|ntfs|ntfs3|f2fs|reiserfs|jfs|nfs|nfs4|cifs|smb3|fuseblk) ;;
      *) continue ;;
    esac
    [[ "$mount" == /snap/* || "$mount" == /boot/efi ]] && continue
    (( total > 0 )) || continue
    local tg ug
    tg=$(awk -v b="$total" 'BEGIN { printf "%.2f", b / 1073741824 }')
    ug=$(awk -v b="$used" 'BEGIN { printf "%.2f", b / 1073741824 }')
    (( first )) || out+=","
    first=0
    out+="{\"mount\":\"$(json_escape "$mount")\",\"total_gb\":$tg,\"used_gb\":$ug}"
  done < <(df -P -B1 -T 2>/dev/null | tail -n +2)
  printf '%s]' "$out"
}

build_payload() {
  local cpu mem memtotal uptime host os kernel cores
  cpu=$(cpu_percent)
  read -r mem memtotal < <(mem_stats)
  uptime=$(cut -d. -f1 /proc/uptime)
  host=$(hostname -f 2>/dev/null || hostname)
  os=$( (. /etc/os-release 2>/dev/null && echo "${PRETTY_NAME:-Linux}") || echo Linux)
  kernel=$(uname -r)
  cores=$(nproc 2>/dev/null || echo 0)
  printf '{"agent_version":"%s","platform":"linux","hostname":"%s","os_name":"%s","kernel":"%s","cpu_cores":%d,"cpu_percent":%s,"mem_percent":%s,"mem_total_mb":%d,"uptime_seconds":%d,"disks":%s}' \
    "$AGENT_VERSION" "$(json_escape "$host")" "$(json_escape "$os")" "$(json_escape "$kernel")" "$cores" "$cpu" "$mem" "$memtotal" "$uptime" "$(disks_json)"
}

post() {
  local path=$1 body=$2 extra=()
  [[ "${INSECURE:-0}" == "1" ]] && extra+=(--insecure)
  # Token is passed via a header read from stdin-config, never on the process command line of other users' view.
  curl -sS --fail-with-body --max-time 20 "${extra[@]}" \
    -H "Content-Type: application/json" \
    -H @<(printf 'Authorization: Bearer %s\n' "$TOKEN") \
    --data-binary @- "${SERVER%/}$path" <<<"$body"
}

cmd_install() {
  local server="" token="" interval=60 insecure=0
  while [[ $# -gt 0 ]]; do
    case "$1" in
      --server) server=$2; shift 2 ;;
      --token) token=$2; shift 2 ;;
      --interval) interval=$2; shift 2 ;;
      --insecure) insecure=1; shift ;;
      *) die "unknown option $1" ;;
    esac
  done
  [[ $EUID -eq 0 ]] || die "install must run as root"
  [[ "$server" =~ ^https?:// ]] || die "--server must be a URL"
  [[ "$token" =~ ^ipa_[A-Za-z0-9_-]{20,}$ ]] || die "--token looks invalid (expected ipa_...)"
  [[ "$interval" =~ ^[0-9]+$ ]] && (( interval >= 30 )) || die "--interval must be >= 30"
  [[ "$server" == http://* ]] && echo "WARNING: using plain HTTP — the token is sent unencrypted. Use HTTPS in production." >&2

  umask 077
  printf 'SERVER=%q\nTOKEN=%q\nINSECURE=%q\n' "$server" "$token" "$insecure" > "$CONF"
  chmod 600 "$CONF"
  if [[ "$(readlink -f "$0")" != "$SELF_PATH" ]]; then install -m 0700 "$0" "$SELF_PATH"; fi

  if command -v systemctl >/dev/null 2>&1 && [[ -d /run/systemd/system ]]; then
    cat > /etc/systemd/system/infrapilot-agent.service <<EOF
[Unit]
Description=InfraPilot agent report
After=network-online.target

[Service]
Type=oneshot
ExecStart=$SELF_PATH run
NoNewPrivileges=yes
ProtectSystem=strict
ProtectHome=read-only
PrivateTmp=yes
EOF
    cat > /etc/systemd/system/infrapilot-agent.timer <<EOF
[Unit]
Description=Run InfraPilot agent every ${interval}s

[Timer]
OnBootSec=30
OnUnitActiveSec=${interval}
AccuracySec=5

[Install]
WantedBy=timers.target
EOF
    systemctl daemon-reload
    systemctl enable --now infrapilot-agent.timer
    echo "Installed systemd timer infrapilot-agent.timer (every ${interval}s)."
  else
    echo "* * * * * root $SELF_PATH run >/dev/null 2>&1" > /etc/cron.d/infrapilot-agent
    echo "Installed cron job /etc/cron.d/infrapilot-agent (every minute)."
  fi
  "$SELF_PATH" run && echo "First report sent successfully."
}

cmd_uninstall() {
  [[ $EUID -eq 0 ]] || die "uninstall must run as root"
  if command -v systemctl >/dev/null 2>&1; then
    systemctl disable --now infrapilot-agent.timer 2>/dev/null || true
    rm -f /etc/systemd/system/infrapilot-agent.service /etc/systemd/system/infrapilot-agent.timer
    systemctl daemon-reload 2>/dev/null || true
  fi
  rm -f /etc/cron.d/infrapilot-agent "$CONF" "$SELF_PATH"
  echo "InfraPilot agent removed. Revoke its token in the InfraPilot UI."
}

cmd_backup() {
  local job="" status="" message="" size="null" every=24
  while [[ $# -gt 0 ]]; do
    case "$1" in
      --job) job=$2; shift 2 ;;
      --status) status=$2; shift 2 ;;
      --message) message=$2; shift 2 ;;
      --size-mb) size=$2; shift 2 ;;
      --every-hours) every=$2; shift 2 ;;
      *) die "unknown option $1" ;;
    esac
  done
  [[ -n "$job" ]] || die "--job is required"
  [[ "$status" =~ ^(success|warning|failed)$ ]] || die "--status must be success, warning or failed"
  [[ "$size" == null || "$size" =~ ^[0-9]+(\.[0-9]+)?$ ]] || die "--size-mb must be a number"
  [[ "$every" =~ ^[0-9]+$ ]] || die "--every-hours must be a whole number"
  load_conf
  post /api/v1/agent/backup "$(printf '{"job":"%s","status":"%s","message":"%s","size_mb":%s,"expected_every_hours":%d}' \
    "$(json_escape "$job")" "$status" "$(json_escape "$message")" "$size" "$every")" >/dev/null
  echo "Backup result reported."
}

case "${1:-}" in
  install) shift; cmd_install "$@" ;;
  uninstall) cmd_uninstall ;;
  run) load_conf; post /api/v1/agent/report "$(build_payload)" >/dev/null ;;
  test) build_payload; echo ;;
  backup) shift; cmd_backup "$@" ;;
  version) echo "$AGENT_VERSION" ;;
  *) sed -n '2,13p' "$0"; exit 1 ;;
esac
