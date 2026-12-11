#!/usr/bin/env bash
# Cek status layanan PBDRC (PHP-FPM, nginx, cloudflared) dan estimasi RAM

set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
RUN_DIR="$APP_DIR/run"

check_one() {
    local label="$1"
    local pid_file="$2"
    if [[ -f "$pid_file" ]]; then
        local pid
        pid="$(cat "$pid_file" 2>/dev/null || true)"
        if [[ -n "$pid" ]] && kill -0 "$pid" 2>/dev/null; then
            local rss_kb="0"
            if command -v ps >/dev/null 2>&1; then
                rss_kb="$(ps -o rss= -p "$pid" 2>/dev/null | tr -d ' ' || echo 0)"
            fi
            printf "%-14s : AKTIF (PID %s, ~%s KB)\n" "$label" "$pid" "${rss_kb:-0}"
            return 0
        fi
    fi
    printf "%-14s : MATI\n" "$label"
}

echo "Status PBDRC ($APP_DIR):"
check_one "php-fpm" "$RUN_DIR/php-fpm.pid"
check_one "nginx" "$RUN_DIR/nginx.pid"
check_one "cloudflared" "$RUN_DIR/cloudflared.pid"

if [[ -f "$APP_DIR/data/badminton.db" ]]; then
    DB_SIZE="$(wc -c < "$APP_DIR/data/badminton.db" | tr -d ' ')"
    echo "Database       : $APP_DIR/data/badminton.db (${DB_SIZE} bytes)"
else
    echo "Database       : belum dibuat (akan dibuat otomatis saat request pertama)"
fi
