#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="/var/backups/hamp-pamsimas"
APP_DIR="/var/www/hamp-pamsimas"
DATE="$(date +%Y-%m-%d_%H%M)"
DB_NAME="hamp_pamsimas"
DB_USER="hamp_user"
DB_PASS="GANTI_PASSWORD_KUAT_DISINI"

mkdir -p "$BACKUP_DIR"

# 1. Backup Database MySQL/MariaDB
mysqldump -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" | gzip > "$BACKUP_DIR/db_${DATE}.sql.gz"

# 2. Backup Foto Dokumentasi Lapangan (private & public)
tar -czf "$BACKUP_DIR/photos_${DATE}.tar.gz" -C "$APP_DIR/storage/app" .

# 3. Simpan backup 14 hari terakhir
find "$BACKUP_DIR" -type f -mtime +14 -delete

echo "[$(date)] Backup HAMP PAMSIMAS selesai: $DATE"
