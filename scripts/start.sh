#!/usr/bin/env bash
# Satu perintah untuk menyalakan PBDRC di Termux Android:
# PHP-FPM + nginx (127.0.0.1:8080) + Cloudflare Tunnel (pbdrc.wisanggeni.my.id)
# Sesuai PRD v1.5 Final (F9, REQ-022, REQ-024, NFR-03, AC-013)

set -euo pipefail

START_TS="$(date +%s)"
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
RUN_DIR="$APP_DIR/run"
LOG_DIR="$APP_DIR/logs"
DATA_DIR="$APP_DIR/data"
BACKUP_DIR="$APP_DIR/backups"

# Muat variabel opsional tunnel (jika Kai menyimpan CLOUDFLARED_TOKEN / CLOUDFLARED_CONFIG di .env.tunnel)
if [[ -f "$APP_DIR/.env.tunnel" ]]; then
    # shellcheck disable=SC1091
    source "$APP_DIR/.env.tunnel"
fi

is_pid_running() {
    local pid_file="$1"
    if [[ -f "$pid_file" ]]; then
        local pid
        pid="$(cat "$pid_file" 2>/dev/null || true)"
        if [[ -n "$pid" ]] && kill -0 "$pid" 2>/dev/null; then
            return 0
        fi
    fi
    return 1
}

require_cmd() {
    if ! command -v "$1" >/dev/null 2>&1; then
        echo "[ERROR] Perintah '$1' tidak ditemukan. Install dulu di Termux." >&2
        exit 1
    fi
}

find_nginx_file() {
    local filename="$1"
    local candidates=(
        "${PREFIX:-/data/data/com.termux/files/usr}/etc/nginx/$filename"
        "/etc/nginx/$filename"
        "/usr/local/etc/nginx/$filename"
    )
    for path in "${candidates[@]}"; do
        if [[ -f "$path" ]]; then
            echo "$path"
            return 0
        fi
    done
    echo "[ERROR] File konfigurasi nginx '$filename' tidak ditemukan." >&2
    exit 1
}

require_cmd php-fpm
require_cmd nginx
if [[ "${PBDRC_NO_TUNNEL:-0}" != "1" ]]; then
    require_cmd cloudflared
fi

mkdir -p "$RUN_DIR/nginx_tmp/body" \
         "$RUN_DIR/nginx_tmp/proxy" \
         "$RUN_DIR/nginx_tmp/fastcgi" \
         "$RUN_DIR/nginx_tmp/uwsgi" \
         "$RUN_DIR/nginx_tmp/scgi" \
         "$LOG_DIR" "$DATA_DIR" "$BACKUP_DIR"

# Render template konfigurasi agar bekerja dari folder clone mana saja
MIME_TYPES="$(find_nginx_file mime.types)"
FASTCGI_PARAMS="$(find_nginx_file fastcgi_params)"

sed "s|__APP_DIR__|$APP_DIR|g" "$APP_DIR/deploy/php-fpm.conf.tpl" > "$RUN_DIR/php-fpm.conf"
sed -e "s|__APP_DIR__|$APP_DIR|g" \
    -e "s|__MIME_TYPES__|$MIME_TYPES|g" \
    -e "s|__FASTCGI_PARAMS__|$FASTCGI_PARAMS|g" \
    "$APP_DIR/deploy/nginx.conf.tpl" > "$RUN_DIR/nginx.conf"

# 1. Jalankan PHP-FPM
if is_pid_running "$RUN_DIR/php-fpm.pid"; then
    echo "[OK] PHP-FPM sudah berjalan (PID $(cat "$RUN_DIR/php-fpm.pid"))."
else
    rm -f "$RUN_DIR/php-fpm.sock" "$RUN_DIR/php-fpm.pid"
    echo "[START] Menyalakan PHP-FPM..."
    php-fpm -y "$RUN_DIR/php-fpm.conf"
fi

# Tunggu socket PHP-FPM siap (maks 5 detik)
for _ in $(seq 1 25); do
    if [[ -S "$RUN_DIR/php-fpm.sock" ]]; then
        break
    fi
    sleep 0.2
done
if [[ ! -S "$RUN_DIR/php-fpm.sock" ]]; then
    echo "[ERROR] Socket PHP-FPM tidak muncul. Cek $LOG_DIR/php-fpm.log" >&2
    exit 1
fi

# 2. Jalankan nginx
if is_pid_running "$RUN_DIR/nginx.pid"; then
    echo "[OK] nginx sudah berjalan (PID $(cat "$RUN_DIR/nginx.pid"))."
else
    rm -f "$RUN_DIR/nginx.pid"
    echo "[START] Menyalakan nginx di 127.0.0.1:8080..."
    nginx -t -c "$RUN_DIR/nginx.conf" -p "$APP_DIR/" >/dev/null 2>&1
    nginx -c "$RUN_DIR/nginx.conf" -p "$APP_DIR/"
fi

# Verifikasi endpoint health lokal siap (< 10 detik)
HEALTH_OK=0
for _ in $(seq 1 30); do
    if command -v curl >/dev/null 2>&1; then
        if curl -fsS "http://127.0.0.1:8080/api/health" >/dev/null 2>&1; then
            HEALTH_OK=1
            break
        fi
    elif command -v php >/dev/null 2>&1; then
        if php -r 'exit(@file_get_contents("http://127.0.0.1:8080/api/health") ? 0 : 1);' 2>/dev/null; then
            HEALTH_OK=1
            break
        fi
    fi
    sleep 0.3
done

if [[ "$HEALTH_OK" != "1" ]]; then
    echo "[ERROR] Server lokal http://127.0.0.1:8080/api/health tidak merespons. Cek $LOG_DIR/nginx-error.log" >&2
    exit 1
fi
echo "[OK] Server lokal siap di http://127.0.0.1:8080"

# 3. Jalankan Cloudflare Tunnel (kecuali PBDRC_NO_TUNNEL=1)
if [[ "${PBDRC_NO_TUNNEL:-0}" == "1" ]]; then
    echo "[INFO] PBDRC_NO_TUNNEL=1 — Cloudflare Tunnel dilewati (mode lokal)."
else
    if is_pid_running "$RUN_DIR/cloudflared.pid"; then
        echo "[OK] Cloudflare Tunnel sudah berjalan (PID $(cat "$RUN_DIR/cloudflared.pid"))."
    else
        rm -f "$RUN_DIR/cloudflared.pid"
        echo "[START] Menyalakan Cloudflare Tunnel ke pbdrc.wisanggeni.my.id..."
        if [[ -n "${CLOUDFLARED_TOKEN:-}" ]]; then
            nohup cloudflared tunnel --no-autoupdate run --token "$CLOUDFLARED_TOKEN" \
                >> "$LOG_DIR/cloudflared.log" 2>&1 &
            echo $! > "$RUN_DIR/cloudflared.pid"
        else
            TUNNEL_CFG="${CLOUDFLARED_CONFIG:-}"
            if [[ -z "$TUNNEL_CFG" ]]; then
                if [[ -f "$APP_DIR/deploy/cloudflared.yml" ]]; then
                    TUNNEL_CFG="$APP_DIR/deploy/cloudflared.yml"
                elif [[ -f "$HOME/.cloudflared/config.yml" ]]; then
                    TUNNEL_CFG="$HOME/.cloudflared/config.yml"
                fi
            fi
            if [[ -z "$TUNNEL_CFG" || ! -f "$TUNNEL_CFG" ]]; then
                echo "[ERROR] Konfigurasi cloudflared tidak ditemukan." >&2
                echo "        Set CLOUDFLARED_TOKEN di .env.tunnel atau salin deploy/cloudflared.yml.example ke deploy/cloudflared.yml" >&2
                exit 1
            fi
            nohup cloudflared tunnel --no-autoupdate --config "$TUNNEL_CFG" run \
                >> "$LOG_DIR/cloudflared.log" 2>&1 &
            echo $! > "$RUN_DIR/cloudflared.pid"
        fi
        sleep 2
        if ! is_pid_running "$RUN_DIR/cloudflared.pid"; then
            echo "[ERROR] cloudflared gagal berjalan. Cek $LOG_DIR/cloudflared.log" >&2
            exit 1
        fi
        echo "[OK] Cloudflare Tunnel aktif (PID $(cat "$RUN_DIR/cloudflared.pid"))."
    fi
fi

ELAPSED="$(( $(date +%s) - START_TS ))"
echo ""
echo "=================================================="
echo " PBDRC Turnamen Badminton Internal — AKTIF (${ELAPSED}s)"
echo " Lokal  : http://127.0.0.1:8080"
echo " Publik : https://pbdrc.wisanggeni.my.id"
echo " Stop   : $APP_DIR/scripts/stop.sh"
echo "=================================================="
