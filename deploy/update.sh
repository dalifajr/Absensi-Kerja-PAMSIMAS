#!/usr/bin/env bash
# ==============================================================================
# Skrip Pembaruan Cepat (Zero-Reinstall) - HAMP PAMSIMAS 2026 (Ubuntu 24.04)
# Jalankan: sudo bash /var/www/hamp-pamsimas/deploy/update.sh
# ==============================================================================

set -euo pipefail

APP_DIR="/var/www/hamp-pamsimas"
PHP_VER="8.4"
MAINT_ACTIVE=0

if [[ "${EUID}" -ne 0 ]]; then
    echo "[ERROR] Jalankan sebagai root: sudo bash $0" >&2
    exit 1
fi

cleanup() {
    local exit_code=$?
    if [[ "${MAINT_ACTIVE}" -eq 1 ]]; then
        echo "[INFO] Menonaktifkan mode maintenance..."
        sudo -u www-data php "${APP_DIR}/artisan" up || true
        MAINT_ACTIVE=0
    fi
    if [[ "${exit_code}" -ne 0 ]]; then
        echo "[ERROR] Pembaruan gagal (exit code ${exit_code}). Aplikasi sudah diaktifkan kembali agar tidak terkunci 503." >&2
    fi
}
trap cleanup EXIT

cd "${APP_DIR}"

echo "[INFO] Mengaktifkan mode maintenance sementara..."
if sudo -u www-data php artisan down --retry=30; then
    MAINT_ACTIVE=1
fi

if [[ -d "${APP_DIR}/.git" ]]; then
    echo "[INFO] Menarik pembaruan terbaru dari Git..."
    git config --global --add safe.directory "${APP_DIR}" 2>/dev/null || true
    git pull --ff-only
else
    echo "[PERINGATAN] Folder .git tidak ditemukan di ${APP_DIR}; melewati git pull."
fi

echo "[INFO] Memperbarui dependensi Composer..."
export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-dev --optimize-autoloader --no-interaction

echo "[INFO] Membersihkan cache lama & menjalankan migrasi database..."
php artisan optimize:clear
php artisan migrate --force

echo "[INFO] Menyelaraskan watermark foto lama untuk tahap SR gabungan (aman & otomatis backup)..."
sudo -u www-data php artisan hamp:repair-watermarks --scope=merged-sr || true

echo "[INFO] Memastikan cron penjadwalan otomatis (tutup sesi harian 23:59 WIB) aktif..."
cat > /etc/cron.d/hamp-pamsimas-schedule <<EOF
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin
* * * * * www-data cd ${APP_DIR} && php artisan schedule:run >> /dev/null 2>&1
EOF
chmod 644 /etc/cron.d/hamp-pamsimas-schedule

echo "[INFO] Memperbarui cache konfigurasi, rute, dan tampilan..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

mkdir -p "${APP_DIR}/storage/app/private/kegiatan" "${APP_DIR}/storage/app/public/kegiatan"
chown -R www-data:www-data "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
if [[ -f "${APP_DIR}/database/database.sqlite" ]]; then
    chown www-data:www-data "${APP_DIR}/database" "${APP_DIR}/database/database.sqlite"
    chmod 775 "${APP_DIR}/database"
    chmod 664 "${APP_DIR}/database/database.sqlite"
fi

systemctl reload "php${PHP_VER}-fpm"

sudo -u www-data php artisan up
MAINT_ACTIVE=0
echo "[OK] Pembaruan HAMP PAMSIMAS 2026 selesai."
