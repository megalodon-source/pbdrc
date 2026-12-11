#!/usr/bin/env bash
# Backup aman file SQLite PBDRC (WAL-safe menggunakan PHP PDO VACUUM INTO)

set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DB_FILE="${PBDRC_DB_PATH:-$APP_DIR/data/badminton.db}"
BACKUP_DIR="$APP_DIR/backups"
STAMP="$(date +%Y%m%d-%H%M%S)"
TARGET="$BACKUP_DIR/badminton-$STAMP.db"

if [[ ! -f "$DB_FILE" ]]; then
    echo "[ERROR] File database tidak ditemukan di: $DB_FILE" >&2
    exit 1
fi

mkdir -p "$BACKUP_DIR"

if command -v php >/dev/null 2>&1; then
    php -r '
        $src = $argv[1];
        $dst = $argv[2];
        $pdo = new PDO("sqlite:" . $src);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("VACUUM INTO " . $pdo->quote($dst));
    ' "$DB_FILE" "$TARGET"
elif command -v sqlite3 >/dev/null 2>&1; then
    sqlite3 "$DB_FILE" ".backup '$TARGET'"
else
    cp "$DB_FILE" "$TARGET"
fi

echo "[OK] Backup berhasil disimpan di: $TARGET"
