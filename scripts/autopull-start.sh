#!/usr/bin/env bash
# Menyalakan daemon autopull PBDRC di background (Termux Android)
# PID file disimpan di runtime/autopull.pid, log ditulis ke logs/autopull.log

set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
RUNTIME_DIR="$APP_DIR/runtime"
LOG_DIR="$APP_DIR/logs"
PID_FILE="$RUNTIME_DIR/autopull.pid"
ENV_FILE="${AUTOPULL_ENV_FILE:-$HOME/.config/pbdrc/.env}"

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
        echo "[ERROR] Perintah '$1' tidak ditemukan. Install dulu di Termux (mis. pkg install python git)." >&2
        exit 1
    fi
}

require_cmd python3
require_cmd git

# Tolak start ganda bila PID file ada dan proses masih hidup
if is_pid_running "$PID_FILE"; then
    EXISTING_PID="$(cat "$PID_FILE")"
    echo "[ERROR] PBDRC Auto-pull sudah berjalan (PID $EXISTING_PID). Hentikan dulu dengan: $APP_DIR/scripts/autopull-stop.sh" >&2
    exit 1
fi

# Muat file env bila tersedia (mis. ~/.config/pbdrc/.env berisi GIT_TOKEN / AUTOPULL_INTERVAL_SEC)
if [[ -f "$ENV_FILE" ]]; then
    set -a
    # shellcheck disable=SC1090
    source "$ENV_FILE"
    set +a
fi

mkdir -p "$RUNTIME_DIR" "$LOG_DIR"
rm -f "$PID_FILE"

echo "[START] Menyalakan PBDRC Auto-pull di background..."
nohup python3 "$APP_DIR/scripts/autopull.py" "$@" >/dev/null 2>>"$LOG_DIR/autopull.log" &
NEW_PID="$!"
echo "$NEW_PID" > "$PID_FILE"

sleep 1
if ! is_pid_running "$PID_FILE"; then
    rm -f "$PID_FILE"
    echo "[ERROR] PBDRC Auto-pull gagal berjalan. Periksa log: $LOG_DIR/autopull.log" >&2
    exit 1
fi

echo ""
echo "=================================================="
echo " PBDRC Auto-pull — AKTIF (PID $NEW_PID)"
echo " PID   : $PID_FILE"
echo " Log   : $LOG_DIR/autopull.log"
echo " Stop  : $APP_DIR/scripts/autopull-stop.sh"
echo "=================================================="
