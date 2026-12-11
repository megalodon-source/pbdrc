#!/usr/bin/env bash
# Menghentikan daemon autopull PBDRC lewat PID file runtime/autopull.pid

set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PID_FILE="$APP_DIR/runtime/autopull.pid"

if [[ ! -f "$PID_FILE" ]]; then
    echo "[INFO] PBDRC Auto-pull tidak memiliki file PID (sudah mati)."
else
    PID="$(cat "$PID_FILE" 2>/dev/null || true)"
    if [[ -z "$PID" ]] || ! kill -0 "$PID" 2>/dev/null; then
        echo "[INFO] PBDRC Auto-pull sudah tidak berjalan."
        rm -f "$PID_FILE"
    else
        echo "[STOP] Menghentikan PBDRC Auto-pull (PID $PID)..."
        kill -TERM "$PID" 2>/dev/null || true

        for _ in $(seq 1 25); do
            if ! kill -0 "$PID" 2>/dev/null; then
                break
            fi
            sleep 0.2
        done

        if kill -0 "$PID" 2>/dev/null; then
            echo "[WARN] PBDRC Auto-pull (PID $PID) belum berhenti, mengirim SIGKILL..."
            kill -9 "$PID" 2>/dev/null || true
            sleep 0.3
        fi

        rm -f "$PID_FILE"
        echo "[OK] PBDRC Auto-pull berhenti."
    fi
fi

# Pastikan tidak ada proses autopull.py tertinggal untuk direktori repo ini
if command -v pgrep >/dev/null 2>&1; then
    if pgrep -f "$APP_DIR/scripts/autopull.py" >/dev/null 2>&1; then
        echo "[WARN] Masih ada proses autopull.py tertinggal, membersihkan..."
        pkill -TERM -f "$APP_DIR/scripts/autopull.py" 2>/dev/null || true
        sleep 0.5
        if pgrep -f "$APP_DIR/scripts/autopull.py" >/dev/null 2>&1; then
            pkill -KILL -f "$APP_DIR/scripts/autopull.py" 2>/dev/null || true
        fi
    fi
fi

echo ""
echo "=================================================="
echo " PBDRC Auto-pull — MATI"
echo "=================================================="
