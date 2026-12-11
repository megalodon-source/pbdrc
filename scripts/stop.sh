#!/usr/bin/env bash
# Satu perintah untuk mematikan PBDRC di Termux Android:
# Menghentikan Cloudflare Tunnel + nginx + PHP-FPM tanpa proses tertinggal.
# Sesuai PRD v1.5 Final (F9, REQ-022, AC-013)

set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
RUN_DIR="$APP_DIR/run"

stop_service() {
    local name="$1"
    local pid_file="$2"
    local signal="${3:-TERM}"

    if [[ ! -f "$pid_file" ]]; then
        echo "[INFO] $name tidak memiliki file PID (sudah mati)."
        return 0
    fi

    local pid
    pid="$(cat "$pid_file" 2>/dev/null || true)"
    if [[ -z "$pid" ]] || ! kill -0 "$pid" 2>/dev/null; then
        echo "[INFO] $name sudah tidak berjalan."
        rm -f "$pid_file"
        return 0
    fi

    echo "[STOP] Menghentikan $name (PID $pid)..."
    kill -"$signal" "$pid" 2>/dev/null || true

    for _ in $(seq 1 25); do
        if ! kill -0 "$pid" 2>/dev/null; then
            break
        fi
        sleep 0.2
    done

    if kill -0 "$pid" 2>/dev/null; then
        echo "[WARN] $name (PID $pid) belum berhenti, mengirim SIGKILL..."
        kill -9 "$pid" 2>/dev/null || true
        sleep 0.3
    fi

    rm -f "$pid_file"
    echo "[OK] $name berhenti."
}

# 1. Matikan Cloudflare Tunnel lebih dulu agar akses publik segera tertutup
stop_service "cloudflared" "$RUN_DIR/cloudflared.pid" "TERM"

# 2. Matikan nginx (graceful QUIT lalu TERM bila perlu)
if [[ -f "$RUN_DIR/nginx.pid" && -f "$RUN_DIR/nginx.conf" ]] && command -v nginx >/dev/null 2>&1; then
    nginx -c "$RUN_DIR/nginx.conf" -p "$APP_DIR/" -s stop >/dev/null 2>&1 || true
    sleep 0.4
fi
stop_service "nginx" "$RUN_DIR/nginx.pid" "TERM"

# 3. Matikan PHP-FPM
stop_service "php-fpm" "$RUN_DIR/php-fpm.pid" "TERM"

# Bersihkan file socket
rm -f "$RUN_DIR/php-fpm.sock"

# Verifikasi tidak ada proses PBDRC yang tertinggal
LEFTOVER=0
for pattern in "$RUN_DIR/php-fpm.conf" "$RUN_DIR/nginx.conf" "cloudflared tunnel"; do
    if command -v pgrep >/dev/null 2>&1; then
        if pgrep -f "$pattern" >/dev/null 2>&1; then
            echo "[WARN] Masih ada proses cocok dengan '$pattern', membersihkan..."
            pkill -TERM -f "$pattern" 2>/dev/null || true
            sleep 0.5
            if pgrep -f "$pattern" >/dev/null 2>&1; then
                pkill -KILL -f "$pattern" 2>/dev/null || true
            fi
            if pgrep -f "$pattern" >/dev/null 2>&1; then
                LEFTOVER=1
            fi
        fi
    fi
done

if [[ "$LEFTOVER" -ne 0 ]]; then
    echo "[ERROR] Masih ada proses yang tertinggal. Periksa dengan 'ps aux'." >&2
    exit 1
fi

echo ""
echo "=================================================="
echo " PBDRC — SEMUA LAYANAN MATI (0 proses tertinggal)"
echo " Data aman di: $APP_DIR/data/badminton.db"
echo "=================================================="
