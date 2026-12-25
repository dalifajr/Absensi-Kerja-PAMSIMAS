#!/usr/bin/env bash
# ==============================================================================
# Installer Otomatis: Sistem Absensi Kerja HAMP PAMSIMAS 2026 (Laravel 13)
# Target OS        : Ubuntu 24.04 LTS (Noble Numbat)
# Stack            : PHP 8.4-FPM (ppa:ondrej/php), Composer, MariaDB/SQLite,
#                    Caddy (Auto-HTTPS) atau Nginx + Certbot
# Jalankan         : sudo bash installer.sh
# ==============================================================================

set -euo pipefail

APP_DIR="/var/www/hamp-pamsimas"
PHP_VER="8.4"
PHP_SOCK="/run/php/php${PHP_VER}-fpm.sock"
CRED_FILE="/root/hamp-pamsimas-credentials.txt"
BACKUP_SCRIPT="/usr/local/bin/backup-hamp.sh"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Warna output terminal
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
BOLD='\033[1m'
NC='\033[0m'

log_info()  { echo -e "${BLUE}[INFO]${NC} $*"; }
log_ok()    { echo -e "${GREEN}[OK]${NC} $*"; }
log_warn()  { echo -e "${YELLOW}[PERINGATAN]${NC} $*"; }
log_err()   { echo -e "${RED}[ERROR]${NC} $*" >&2; }

trap 'log_err "Instalasi berhenti pada baris ${LINENO}. Periksa pesan error di atas."' ERR

# ==============================================================================
# 1. Validasi Root & OS Ubuntu 24.04 LTS
# ==============================================================================
if [[ "${EUID}" -ne 0 ]]; then
    log_err "Skrip ini harus dijalankan sebagai root. Gunakan: sudo bash installer.sh"
    exit 1
fi

if [[ ! -f /etc/os-release ]]; then
    log_err "File /etc/os-release tidak ditemukan. OS tidak dikenali."
    exit 1
fi

# shellcheck disable=SC1091
source /etc/os-release

echo -e "${BOLD}==============================================================${NC}"
echo -e "${BOLD}  INSTALLER HAMP PAMSIMAS 2026 (Laravel 13 - Ubuntu 24.04)    ${NC}"
echo -e "${BOLD}==============================================================${NC}"
echo ""

if [[ "${ID:-}" != "ubuntu" || "${VERSION_ID:-}" != "24.04" ]]; then
    log_warn "Terdeteksi OS: ${PRETTY_NAME:-Unknown}. Installer ini dioptimalkan untuk Ubuntu 24.04 LTS."
    read -r -p "Tetap lanjutkan? [y/N]: " CONT_OS
    if [[ ! "${CONT_OS}" =~ ^[Yy]$ ]]; then
        exit 1
    fi
else
    log_ok "OS terverifikasi: ${PRETTY_NAME}"
fi

# Deteksi layanan yang sedang menggunakan port 80/443
PORT_BUSY=""
if ss -tlnp 2>/dev/null | grep -qE ':(80|443)\s'; then
    PORT_BUSY="$(ss -tlnp 2>/dev/null | grep -E ':(80|443)\s' | head -n 5 || true)"
    log_warn "Port 80/443 saat ini sedang digunakan:"
    echo "${PORT_BUSY}"
    echo ""
fi

# ==============================================================================
# 2. Input Interaktif Konfigurasi VPS
# ==============================================================================
echo -e "${BOLD}--- Konfigurasi Awal ---${NC}"

# Domain Custom
while true; do
    read -r -p "Masukkan Domain Custom (contoh: absensi.pamsimas.id): " DOMAIN
    DOMAIN="$(echo "${DOMAIN}" | tr '[:upper:]' '[:lower:]' | sed -E 's#^https?://##; s#/.*$##; s/^[[:space:]]+|[[:space:]]+$//g')"
    if [[ -n "${DOMAIN}" && "${DOMAIN}" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]]; then
        break
    fi
    log_warn "Format domain tidak valid. Masukkan domain tanpa http:// (contoh: absensi.domainanda.com)."
done

# Pilihan Web Server
echo ""
echo "Pilih Web Server:"
echo "  1) Caddy (Rekomendasi VPS baru - SSL HTTPS otomatis)"
echo "  2) Nginx + Certbot (Rekomendasi jika VPS sudah memakai Nginx untuk situs lain)"
DEFAULT_WS="1"
if systemctl is-active --quiet nginx 2>/dev/null; then
    DEFAULT_WS="2"
    log_info "Nginx terdeteksi aktif di VPS ini, default disetel ke opsi 2 (Nginx + Certbot)."
fi
read -r -p "Pilihan [1/2] (default: ${DEFAULT_WS}): " WS_CHOICE
WS_CHOICE="${WS_CHOICE:-${DEFAULT_WS}}"
if [[ "${WS_CHOICE}" == "2" ]]; then
    WEB_SERVER="nginx"
else
    WEB_SERVER="caddy"
fi

# Pilihan Database
echo ""
echo "Pilih Database Produksi:"
echo "  1) MariaDB 10.11 (Rekomendasi produksi Ubuntu 24.04)"
echo "  2) SQLite (Paling ringan untuk VPS RAM sangat kecil)"
read -r -p "Pilihan [1/2] (default: 1): " DB_CHOICE
DB_CHOICE="${DB_CHOICE:-1}"
if [[ "${DB_CHOICE}" == "2" ]]; then
    DB_ENGINE="sqlite"
else
    DB_ENGINE="mariadb"
fi

# Sumber Kode Aplikasi
SOURCE_MODE="local"
GIT_REPO_URL=""
if [[ -f "${SCRIPT_DIR}/artisan" && -f "${SCRIPT_DIR}/composer.json" ]]; then
    SOURCE_MODE="local"
    log_ok "Source code Laravel terdeteksi di folder ini (${SCRIPT_DIR})."
else
    SOURCE_MODE="git"
    echo ""
    log_info "File proyek Laravel tidak ada di folder skrip ini."
    while true; do
        read -r -p "Masukkan URL Git Repository proyek (HTTPS/SSH): " GIT_REPO_URL
        if [[ -n "${GIT_REPO_URL}" ]]; then
            break
        fi
        log_warn "URL Git repository wajib diisi."
    done
fi

# Kredensial Admin & PIN 4 Digit Petugas
echo ""
echo -e "${BOLD}--- Akun Admin & PIN Petugas Lapangan ---${NC}"
read -r -p "Nama Admin (default: Admin HAMP PAMSIMAS): " ADMIN_NAME
ADMIN_NAME="${ADMIN_NAME:-Admin HAMP PAMSIMAS}"

while true; do
    read -r -p "Email Login Admin (contoh: admin@${DOMAIN}): " ADMIN_EMAIL
    ADMIN_EMAIL="${ADMIN_EMAIL:-admin@${DOMAIN}}"
    if [[ "${ADMIN_EMAIL}" =~ ^[^@]+@[^@]+\.[^@]+$ ]]; then
        break
    fi
    log_warn "Format email tidak valid."
done

while true; do
    read -r -s -p "Kata Sandi Admin (min. 8 karakter, kosong = buat acak otomatis): " ADMIN_PASS
    echo ""
    if [[ -z "${ADMIN_PASS}" ]]; then
        ADMIN_PASS="$(openssl rand -hex 8)"
        log_info "Kata sandi Admin acak telah dibuat (akan ditampilkan & disimpan di akhir)."
        break
    elif [[ ${#ADMIN_PASS} -ge 8 ]]; then
        break
    fi
    log_warn "Kata sandi minimal 8 karakter."
done

while true; do
    read -r -p "PIN 4 Digit Petugas Lapangan (tepat 4 angka, contoh: 4826): " PETUGAS_PIN
    if [[ "${PETUGAS_PIN}" =~ ^[0-9]{4}$ ]]; then
        break
    fi
    log_warn "PIN harus berupa tepat 4 angka (0-9)."
done

# Opsi Firewall UFW
echo ""
read -r -p "Konfigurasi Firewall UFW otomatis (aman: izinkan SSH + 80 + 443)? [Y/n]: " SETUP_UFW
SETUP_UFW="${SETUP_UFW:-Y}"

# Cek DNS A Record vs IP Publik VPS (aman walau curl belum terpasang)
echo ""
log_info "Memeriksa DNS A Record untuk ${DOMAIN}..."
PUBLIC_IP=""
if command -v curl >/dev/null 2>&1; then
    PUBLIC_IP="$(curl -4 -fsSL --max-time 6 https://api.ipify.org 2>/dev/null || curl -4 -fsSL --max-time 6 https://ifconfig.me 2>/dev/null || true)"
elif command -v wget >/dev/null 2>&1; then
    PUBLIC_IP="$(wget -4 -qO- --timeout=6 https://api.ipify.org 2>/dev/null || true)"
fi
DOMAIN_IP="$(getent ahostsv4 "${DOMAIN}" 2>/dev/null | awk '{print $1; exit}' || true)"
ENABLE_HTTPS="yes"

if [[ -n "${PUBLIC_IP}" && -n "${DOMAIN_IP}" && "${PUBLIC_IP}" == "${DOMAIN_IP}" ]]; then
    log_ok "DNS cocok! ${DOMAIN} -> ${DOMAIN_IP} (IP VPS: ${PUBLIC_IP}). SSL HTTPS siap aktif."
else
    log_warn "DNS belum cocok (IP VPS: ${PUBLIC_IP:-tidak diketahui}, DNS ${DOMAIN}: ${DOMAIN_IP:-belum mengarah})."
    read -r -p "Tetap coba aktifkan SSL HTTPS sekarang? (Pilih N untuk mode HTTP sementara) [y/N]: " TRY_SSL
    if [[ ! "${TRY_SSL}" =~ ^[Yy]$ ]]; then
        ENABLE_HTTPS="no"
        log_info "Mode HTTP sementara dipilih. SSL dapat diaktifkan kapan saja setelah DNS diarahkan."
    fi
fi

# ==============================================================================
# 3. Timezone WIB & Auto-Swap 2 GB (Mitigasi OOM VPS RAM < 2 GB)
# ==============================================================================
echo ""
log_info "Menyetel timezone server ke Asia/Jakarta (WIB)..."
timedatectl set-timezone Asia/Jakarta || true

TOTAL_RAM_MB="$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)"
TOTAL_SWAP_MB="$(awk '/SwapTotal/ {print int($2/1024)}' /proc/meminfo)"
if [[ "${TOTAL_RAM_MB}" -lt 1900 && "${TOTAL_SWAP_MB}" -lt 512 && ! -f /swapfile ]]; then
    log_info "RAM terdeteksi ${TOTAL_RAM_MB} MB tanpa swap. Membuat /swapfile 2 GB agar Composer & PHP stabil..."
    fallocate -l 2G /swapfile || dd if=/dev/zero of=/swapfile bs=1M count=2048 status=none
    chmod 600 /swapfile
    mkswap /swapfile >/dev/null
    swapon /swapfile
    if ! grep -q '^/swapfile ' /etc/fstab; then
        echo '/swapfile none swap sw 0 0' >> /etc/fstab
    fi
    log_ok "Swap 2 GB aktif."
fi

# ==============================================================================
# 4. Install Paket Sistem: PHP 8.4-FPM (ppa:ondrej/php), Composer & DB
# ==============================================================================
log_info "Menambahkan PPA ondrej/php dan memasang PHP ${PHP_VER}-FPM beserta ekstensi..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y --no-install-recommends \
    ca-certificates curl git unzip rsync gnupg lsb-release software-properties-common sqlite3

if ! grep -rq "ondrej/php" /etc/apt/sources.list /etc/apt/sources.list.d/ 2>/dev/null; then
    LC_ALL=C.UTF-8 add-apt-repository -y ppa:ondrej/php
    apt-get update -y
fi

apt-get install -y --no-install-recommends \
    "php${PHP_VER}-fpm" "php${PHP_VER}-cli" "php${PHP_VER}-common" \
    "php${PHP_VER}-mysql" "php${PHP_VER}-sqlite3" "php${PHP_VER}-gd" \
    "php${PHP_VER}-mbstring" "php${PHP_VER}-xml" "php${PHP_VER}-curl" \
    "php${PHP_VER}-zip" "php${PHP_VER}-bcmath" "php${PHP_VER}-intl"

# Pastikan CLI default mengarah ke PHP 8.4 (penting bila PHP 8.3 sebelumnya sudah terpasang)
update-alternatives --set php "/usr/bin/php${PHP_VER}" >/dev/null 2>&1 || true
update-alternatives --set phar "/usr/bin/phar${PHP_VER}" >/dev/null 2>&1 || true
update-alternatives --set phar.phar "/usr/bin/phar.phar${PHP_VER}" >/dev/null 2>&1 || true

# Nonaktifkan php8.3-fpm bila sebelumnya terpasang agar hemat RAM
if systemctl is-active --quiet php8.3-fpm 2>/dev/null; then
    systemctl disable --now php8.3-fpm || true
fi

if ! php -r 'exit(version_compare(PHP_VERSION, "8.4.1", ">=") ? 0 : 1);'; then
    log_err "Versi PHP CLI aktif ($(php -r 'echo PHP_VERSION;')) masih di bawah 8.4.1."
    exit 1
fi

if ! command -v composer >/dev/null 2>&1; then
    log_info "Memasang Composer..."
    curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
    php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet
    rm -f /tmp/composer-setup.php
fi
log_ok "PHP $(php -r 'echo PHP_VERSION;') dan Composer siap."

# Konfigurasi Upload PHP 8.3-FPM (Untuk Upload 5-15 Foto Sekaligus)
log_info "Mengatur batas upload PHP ${PHP_VER}-FPM (48 MB, 25 file, timezone Asia/Jakarta)..."
cat > "/etc/php/${PHP_VER}/fpm/conf.d/99-hamp-uploads.ini" <<'EOF'
upload_max_filesize = 16M
post_max_size = 48M
max_file_uploads = 25
memory_limit = 256M
max_execution_time = 120
date.timezone = Asia/Jakarta
EOF
systemctl enable --now "php${PHP_VER}-fpm"
systemctl restart "php${PHP_VER}-fpm"

# Database MariaDB (jika dipilih)
DB_NAME="hamp_pamsimas"
DB_USER="hamp_user"
DB_PASS=""

if [[ "${DB_ENGINE}" == "mariadb" ]]; then
    log_info "Memasang dan mengonfigurasi MariaDB Server..."
    apt-get install -y mariadb-server
    systemctl enable --now mariadb

    # Pertahankan password DB lama jika .env produksi sudah ada (idempoten)
    if [[ -f "${APP_DIR}/.env" ]]; then
        EXISTING_DB_PASS="$(grep -E '^DB_PASSWORD=' "${APP_DIR}/.env" | head -n1 | cut -d'=' -f2- | tr -d '"' | tr -d "'" || true)"
        if [[ -n "${EXISTING_DB_PASS}" ]]; then
            DB_PASS="${EXISTING_DB_PASS}"
        fi
    fi
    if [[ -z "${DB_PASS}" ]]; then
        DB_PASS="$(openssl rand -hex 16)"
    fi

    mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL
    log_ok "Database MariaDB '${DB_NAME}' dan user '${DB_USER}' siap."
fi

# ==============================================================================
# 5. Menyiapkan Source Code di /var/www/hamp-pamsimas
# ==============================================================================
mkdir -p "${APP_DIR}"

if [[ "${SOURCE_MODE}" == "local" ]]; then
    if [[ "${SCRIPT_DIR}" != "${APP_DIR}" ]]; then
        log_info "Menyalin source code proyek ke ${APP_DIR}..."
        rsync -a \
            --exclude='.git' \
            --exclude='vendor' \
            --exclude='node_modules' \
            --exclude='.env' \
            --exclude='database/database.sqlite' \
            --exclude='storage/app/public/*' \
            --exclude='storage/app/private/*' \
            --exclude='storage/logs/*' \
            --exclude='storage/framework/cache/*' \
            --exclude='storage/framework/sessions/*' \
            --exclude='storage/framework/views/*' \
            "${SCRIPT_DIR}/" "${APP_DIR}/"
    else
        log_info "Source code sudah berada di ${APP_DIR}."
    fi
else
    if [[ -d "${APP_DIR}/.git" ]]; then
        log_info "Repositori Git sudah ada di ${APP_DIR}, menarik pembaruan terbaru..."
        git -C "${APP_DIR}" pull --ff-only
    else
        log_info "Melakukan git clone ke ${APP_DIR}..."
        rm -rf "${APP_DIR}"
        git clone "${GIT_REPO_URL}" "${APP_DIR}"
    fi
fi

cd "${APP_DIR}"

# ==============================================================================
# 6. Konfigurasi .env Produksi, APP_KEY & Composer Install
# ==============================================================================
if [[ ! -f "${APP_DIR}/.env" ]]; then
    cp "${APP_DIR}/.env.example" "${APP_DIR}/.env"
    log_info "File .env baru dibuat dari .env.example."
else
    log_info "File .env sudah ada; APP_KEY yang lama akan dipertahankan."
fi

APP_SCHEME="https"
SECURE_COOKIE="true"
if [[ "${ENABLE_HTTPS}" == "no" ]]; then
    APP_SCHEME="http"
    SECURE_COOKIE="false"
fi

# Helper aman untuk update .env tanpa masalah karakter khusus sed
set_env_var() {
    ENV_KEY="$1" ENV_VAL="$2" ENV_FILE="${APP_DIR}/.env" php -r '
        $file = getenv("ENV_FILE");
        $key = getenv("ENV_KEY");
        $val = getenv("ENV_VAL");
        $needsQuote = preg_match("/[\s#\"'\''=]/", $val);
        $formatted = $needsQuote ? "\"" . str_replace(["\\", "\""], ["\\\\", "\\\""], $val) . "\"" : $val;
        $content = file_get_contents($file);
        $pattern = "/^#?\s*" . preg_quote($key, "/") . "=.*$/m";
        if (preg_match($pattern, $content)) {
            $content = preg_replace_callback($pattern, fn () => $key . "=" . $formatted, $content, 1);
        } else {
            $content = rtrim($content) . "\n" . $key . "=" . $formatted . "\n";
        }
        file_put_contents($file, $content);
    '
}

set_env_var "APP_NAME" "Absensi HAMP PAMSIMAS 2026"
set_env_var "APP_ENV" "production"
set_env_var "APP_DEBUG" "false"
set_env_var "APP_URL" "${APP_SCHEME}://${DOMAIN}"
set_env_var "APP_TIMEZONE" "Asia/Jakarta"
set_env_var "APP_LOCALE" "id"
set_env_var "APP_FALLBACK_LOCALE" "id"
set_env_var "APP_FAKER_LOCALE" "id_ID"
set_env_var "SESSION_DRIVER" "database"
set_env_var "SESSION_LIFETIME" "1440"
set_env_var "SESSION_SECURE_COOKIE" "${SECURE_COOKIE}"

if [[ "${DB_ENGINE}" == "mariadb" ]]; then
    set_env_var "DB_CONNECTION" "mysql"
    set_env_var "DB_HOST" "127.0.0.1"
    set_env_var "DB_PORT" "3306"
    set_env_var "DB_DATABASE" "${DB_NAME}"
    set_env_var "DB_USERNAME" "${DB_USER}"
    set_env_var "DB_PASSWORD" "${DB_PASS}"
else
    set_env_var "DB_CONNECTION" "sqlite"
    set_env_var "DB_DATABASE" "${APP_DIR}/database/database.sqlite"
    touch "${APP_DIR}/database/database.sqlite"
fi

log_info "Memasang dependensi PHP produksi via Composer..."
export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-dev --optimize-autoloader --no-interaction --working-dir="${APP_DIR}"

# Generate APP_KEY hanya jika kosong agar tidak merusak enkripsi PIN lama
CURRENT_APP_KEY="$(grep -E '^APP_KEY=' "${APP_DIR}/.env" | head -n1 | cut -d'=' -f2- || true)"
if [[ -z "${CURRENT_APP_KEY}" ]]; then
    php "${APP_DIR}/artisan" key:generate --force
    log_ok "APP_KEY baru telah dibuat."
fi

# ==============================================================================
# 7. Migrasi DB, Seeder 86 Penerima PDF, Set Admin & PIN Kustom, Cache Produksi
# ==============================================================================
log_info "Membersihkan cache lama, lalu menjalankan migrasi database dan seeder awal..."
php "${APP_DIR}/artisan" optimize:clear || true
php "${APP_DIR}/artisan" migrate --force
php "${APP_DIR}/artisan" db:seed --force

log_info "Menerapkan akun Admin dan PIN 4 digit kustom Anda..."
HAMP_ADMIN_NAME="${ADMIN_NAME}" \
HAMP_ADMIN_EMAIL="${ADMIN_EMAIL}" \
HAMP_ADMIN_PASS="${ADMIN_PASS}" \
HAMP_PETUGAS_PIN="${PETUGAS_PIN}" \
php -r '
    require "vendor/autoload.php";
    $app = require_once "bootstrap/app.php";
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    $email = getenv("HAMP_ADMIN_EMAIL");
    $name = getenv("HAMP_ADMIN_NAME");
    $pass = getenv("HAMP_ADMIN_PASS");
    $pin = getenv("HAMP_PETUGAS_PIN");

    App\Models\User::query()->updateOrCreate(
        ["email" => $email],
        [
            "name" => $name,
            "password" => Illuminate\Support\Facades\Hash::make($pass),
        ]
    );

    if ($email !== "admin@pamsimas.local") {
        App\Models\User::query()->where("email", "admin@pamsimas.local")->delete();
    }

    $setting = App\Models\ProjectSetting::current();
    $setting->rotatePin($pin);
'
log_ok "Akun Admin (${ADMIN_EMAIL}) dan PIN 4 digit petugas berhasil diterapkan."

php "${APP_DIR}/artisan" storage:link --force || true
php "${APP_DIR}/artisan" config:cache
php "${APP_DIR}/artisan" route:cache
php "${APP_DIR}/artisan" view:cache

# Izin direktori ketat dan benar untuk www-data
mkdir -p "${APP_DIR}/storage/app/private/kegiatan" \
         "${APP_DIR}/storage/app/public/kegiatan" \
         "${APP_DIR}/storage/framework/cache" \
         "${APP_DIR}/storage/framework/sessions" \
         "${APP_DIR}/storage/framework/views" \
         "${APP_DIR}/storage/logs" \
         "${APP_DIR}/bootstrap/cache"

chown -R www-data:www-data "${APP_DIR}"
find "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache" -type d -exec chmod 775 {} \;
find "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache" -type f -exec chmod 664 {} \;
chmod 640 "${APP_DIR}/.env"

if [[ "${DB_ENGINE}" == "sqlite" ]]; then
    chmod 775 "${APP_DIR}/database"
    chmod 664 "${APP_DIR}/database/database.sqlite"
fi

# ==============================================================================
# 8. Konfigurasi Web Server (Caddy atau Nginx + Certbot)
# ==============================================================================
if [[ "${WEB_SERVER}" == "caddy" ]]; then
    # Cek konflik apache2/nginx bila aktif
    for svc in apache2 nginx; do
        if systemctl is-active --quiet "${svc}" 2>/dev/null; then
            log_warn "Layanan ${svc} terdeteksi aktif di port 80/443."
            read -r -p "Nonaktifkan ${svc} agar Caddy dapat berjalan? [y/N]: " STOP_SVC
            if [[ "${STOP_SVC}" =~ ^[Yy]$ ]]; then
                systemctl disable --now "${svc}"
                log_ok "${svc} dinonaktifkan."
            else
                log_err "Tidak dapat menjalankan Caddy selama ${svc} memakai port 80/443. Ulangi installer dan pilih opsi Nginx."
                exit 1
            fi
        fi
    done

    if ! command -v caddy >/dev/null 2>&1; then
        log_info "Memasang Caddy (Web Server + Auto HTTPS)..."
        apt-get install -y debian-keyring debian-archive-keyring apt-transport-https
        curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' \
            | gpg --dearmor --yes -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
        curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' \
            > /etc/apt/sources.list.d/caddy-stable.list
        apt-get update -y
        apt-get install -y caddy
    fi

    CADDY_SITE="${DOMAIN}"
    if [[ "${ENABLE_HTTPS}" == "no" ]]; then
        CADDY_SITE="http://${DOMAIN}"
    fi

    cat > /etc/caddy/Caddyfile <<EOF
${CADDY_SITE} {
    root * ${APP_DIR}/public
    encode zstd gzip

    request_body {
        max_size 48MB
    }

    php_fastcgi unix/${PHP_SOCK}
    file_server

    header {
        X-Frame-Options "SAMEORIGIN"
        X-Content-Type-Options "nosniff"
        Referrer-Policy "strict-origin-when-cross-origin"
    }

    @blocked {
        path /.env* /storage/logs/*
    }
    respond @blocked 403
}
EOF

    # Wajib: tambahkan user caddy ke grup www-data agar bisa mengakses /run/php/php8.4-fpm.sock (mencegah 502)
    usermod -aG www-data caddy || true

    caddy validate --config /etc/caddy/Caddyfile
    systemctl enable caddy
    systemctl restart caddy
    log_ok "Caddy aktif untuk ${CADDY_SITE}."
else
    log_info "Memasang & mengonfigurasi Nginx + Certbot untuk ${DOMAIN}..."
    apt-get install -y nginx certbot python3-certbot-nginx

    NGINX_CONF="/etc/nginx/sites-available/${DOMAIN}"
    cat > "${NGINX_CONF}" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN};
    root ${APP_DIR}/public;

    index index.php;
    charset utf-8;
    client_max_body_size 48M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php\$ {
        fastcgi_pass unix:${PHP_SOCK};
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF

    ln -sf "${NGINX_CONF}" "/etc/nginx/sites-enabled/${DOMAIN}"
    if [[ -L /etc/nginx/sites-enabled/default ]] && [[ "$(ls -1 /etc/nginx/sites-enabled | wc -l)" -gt 1 ]]; then
        rm -f /etc/nginx/sites-enabled/default
    fi

    nginx -t
    systemctl enable --now nginx
    systemctl reload nginx

    if [[ "${ENABLE_HTTPS}" == "yes" ]]; then
        log_info "Menerbitkan sertifikat SSL Let's Encrypt via Certbot..."
        if certbot --nginx -d "${DOMAIN}" --non-interactive --agree-tos -m "${ADMIN_EMAIL}" --redirect; then
            log_ok "SSL HTTPS aktif untuk https://${DOMAIN}."
        else
            log_warn "Certbot gagal (kemungkinan propagasi DNS belum tuntas). Beralih otomatis ke mode HTTP sementara agar login tetap bekerja."
            ENABLE_HTTPS="no"
            APP_SCHEME="http"
            set_env_var "APP_URL" "http://${DOMAIN}"
            set_env_var "SESSION_SECURE_COOKIE" "false"
            php "${APP_DIR}/artisan" config:cache
            chown -R www-data:www-data "${APP_DIR}/bootstrap/cache" "${APP_DIR}/.env"
            chmod 640 "${APP_DIR}/.env"
        fi
    fi
fi

# ==============================================================================
# 9. Pasang Cron Backup Harian (Jam 02:00 WIB) & Opsional Firewall UFW
# ==============================================================================
log_info "Memasang skrip backup harian otomatis (${BACKUP_SCRIPT})..."
if [[ "${DB_ENGINE}" == "mariadb" ]]; then
    cat > "${BACKUP_SCRIPT}" <<EOF
#!/usr/bin/env bash
set -euo pipefail
BACKUP_DIR="/var/backups/hamp-pamsimas"
APP_DIR="${APP_DIR}"
DATE="\$(date +%Y-%m-%d_%H%M)"
mkdir -p "\${BACKUP_DIR}"
mysqldump -u"${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" | gzip > "\${BACKUP_DIR}/db_\${DATE}.sql.gz"
tar -czf "\${BACKUP_DIR}/photos_\${DATE}.tar.gz" -C "\${APP_DIR}/storage/app" .
find "\${BACKUP_DIR}" -type f -mtime +14 -delete
echo "[\$(date)] Backup MariaDB + foto selesai: \${DATE}"
EOF
else
    cat > "${BACKUP_SCRIPT}" <<EOF
#!/usr/bin/env bash
set -euo pipefail
BACKUP_DIR="/var/backups/hamp-pamsimas"
APP_DIR="${APP_DIR}"
DATE="\$(date +%Y-%m-%d_%H%M)"
mkdir -p "\${BACKUP_DIR}"
sqlite3 "\${APP_DIR}/database/database.sqlite" ".backup '\${BACKUP_DIR}/db_\${DATE}.sqlite'"
gzip "\${BACKUP_DIR}/db_\${DATE}.sqlite"
tar -czf "\${BACKUP_DIR}/photos_\${DATE}.tar.gz" -C "\${APP_DIR}/storage/app" .
find "\${BACKUP_DIR}" -type f -mtime +14 -delete
echo "[\$(date)] Backup SQLite + foto selesai: \${DATE}"
EOF
fi

chmod 700 "${BACKUP_SCRIPT}"

cat > /etc/cron.d/hamp-pamsimas-backup <<EOF
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin
0 2 * * * root ${BACKUP_SCRIPT} >> /var/log/hamp-backup.log 2>&1
EOF
chmod 644 /etc/cron.d/hamp-pamsimas-backup

cat > /etc/cron.d/hamp-pamsimas-schedule <<EOF
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin
* * * * * www-data cd ${APP_DIR} && php artisan schedule:run >> /dev/null 2>&1
EOF
chmod 644 /etc/cron.d/hamp-pamsimas-schedule
log_ok "Jadwal backup harian (02:00 WIB) & Laravel Scheduler (auto-close sesi 23:59 WIB) aktif."

# Firewall UFW (Aman: izinkan SSH terlebih dahulu dengan validasi port ketat!)
if [[ "${SETUP_UFW}" =~ ^[Yy]$ ]]; then
    log_info "Mengonfigurasi Firewall UFW (mengizinkan SSH terlebih dahulu)..."
    apt-get install -y ufw
    SSH_PORT="$(/usr/sbin/sshd -T 2>/dev/null | awk '/^port / {print $2; exit}' || true)"
    if [[ ! "${SSH_PORT}" =~ ^[0-9]+$ ]] || (( SSH_PORT < 1 || SSH_PORT > 65535 )); then
        SSH_PORT="$(ss -tlnp 2>/dev/null | awk '/sshd|ssh/ {split($4,a,":"); p=a[length(a)]; if (p ~ /^[0-9]+$/) {print p; exit}}' || true)"
    fi
    if [[ ! "${SSH_PORT}" =~ ^[0-9]+$ ]] || (( SSH_PORT < 1 || SSH_PORT > 65535 )); then
        SSH_PORT="22"
    fi
    ufw allow OpenSSH >/dev/null 2>&1 || true
    ufw allow "${SSH_PORT}/tcp" >/dev/null
    ufw allow 80/tcp >/dev/null
    ufw allow 443/tcp >/dev/null
    ufw --force enable >/dev/null
    log_ok "UFW aktif (port diizinkan: SSH ${SSH_PORT}, 80, 443)."
fi

# ==============================================================================
# 10. Simpan Kredensial & Smoke Check Akhir
# ==============================================================================
cat > "${CRED_FILE}" <<EOF
================================================================
KREDENSIAL PRODUKSI - HAMP PAMSIMAS 2026
Tanggal Instalasi : $(date '+%Y-%m-%d %H:%M:%S %Z')
================================================================
URL Aplikasi      : ${APP_SCHEME}://${DOMAIN}
Login Petugas PIN : ${APP_SCHEME}://${DOMAIN}/petugas/login
PIN Petugas Awal  : ${PETUGAS_PIN}
Login Admin       : ${APP_SCHEME}://${DOMAIN}/admin/login
Email Admin       : ${ADMIN_EMAIL}
Password Admin    : ${ADMIN_PASS}
Direktori App     : ${APP_DIR}
Web Server        : ${WEB_SERVER}
Database Engine   : ${DB_ENGINE}
DB Name           : ${DB_NAME}
DB User           : ${DB_USER}
DB Password       : ${DB_PASS:-N/A (SQLite)}
Backup Harian     : /var/backups/hamp-pamsimas (02:00 WIB)
================================================================
EOF
chmod 600 "${CRED_FILE}"

# Smoke test health endpoint lokal (HTTP atau HTTPS sesuai konfigurasi aktif)
if [[ "${ENABLE_HTTPS}" == "yes" ]]; then
    HTTP_CODE="$(curl -sk -o /dev/null -w '%{http_code}' --max-time 6 --resolve "${DOMAIN}:443:127.0.0.1" "https://${DOMAIN}/up" || echo '000')"
    if [[ "${HTTP_CODE}" == "000" ]]; then
        HTTP_CODE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 6 -H "Host: ${DOMAIN}" "http://127.0.0.1/up" || echo '000')"
    fi
else
    HTTP_CODE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 6 -H "Host: ${DOMAIN}" "http://127.0.0.1/up" || echo '000')"
fi

echo ""
echo -e "${GREEN}${BOLD}==============================================================${NC}"
echo -e "${GREEN}${BOLD}  INSTALASI SELESAI!                                          ${NC}"
echo -e "${GREEN}${BOLD}==============================================================${NC}"
echo -e "  URL Dashboard   : ${BOLD}${APP_SCHEME}://${DOMAIN}${NC}"
echo -e "  Portal Petugas  : ${BOLD}${APP_SCHEME}://${DOMAIN}/petugas/login${NC}  (PIN: ${BOLD}${PETUGAS_PIN}${NC})"
echo -e "  Panel Admin     : ${BOLD}${APP_SCHEME}://${DOMAIN}/admin/login${NC}"
echo -e "  Email Admin     : ${BOLD}${ADMIN_EMAIL}${NC}"
echo -e "  File Kredensial : ${BOLD}${CRED_FILE}${NC} (chmod 600)"
echo -e "  Health Check    : HTTP ${HTTP_CODE}"
echo ""
if [[ "${ENABLE_HTTPS}" == "no" ]]; then
    echo -e "${YELLOW}Catatan SSL:${NC} Setelah DNS A Record ${DOMAIN} diarahkan ke IP VPS ini:"
    if [[ "${WEB_SERVER}" == "caddy" ]]; then
        echo "  1) Hapus 'http://' di /etc/caddy/Caddyfile lalu jalankan: sudo systemctl reload caddy"
    else
        echo "  1) Jalankan: sudo certbot --nginx -d ${DOMAIN}"
    fi
    echo "  2) Ubah APP_URL menjadi https://${DOMAIN} dan SESSION_SECURE_COOKIE=true di ${APP_DIR}/.env"
    echo "  3) Jalankan: cd ${APP_DIR} && sudo -u www-data php artisan config:cache"
    echo ""
fi
echo -e "Untuk pembaruan kode di masa depan, jalankan: ${BOLD}sudo bash ${APP_DIR}/deploy/update.sh${NC}"
