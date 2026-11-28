# Panduan Deployment Ubuntu 24.04 LTS + Custom Domain (HTTPS Otomatis)

Panduan ini menyiapkan aplikasi **Absensi Kerja HAMP PAMSIMAS 2026 (Laravel 13)** di server **Ubuntu 24.04 LTS** dengan domain custom, SSL HTTPS otomatis (Let's Encrypt via Caddy atau Nginx+Certbot), PHP 8.3-FPM bawaan Ubuntu 24.04, MariaDB/SQLite, dan backup harian otomatis.

---

## Cara Tercepat: Instalasi Otomatis via `installer.sh`

1. Unggah/clone folder proyek ini ke VPS Ubuntu 24.04 Anda (misal ke `/root/absensi-hamp`), atau salin file `installer.sh` saja jika ingin clone otomatis dari Git.
2. Jalankan installer sebagai root:
```bash
sudo bash installer.sh
```
3. Ikuti pertanyaan interaktif (Domain Custom, Web Server Caddy/Nginx, Database MariaDB/SQLite, Akun Admin, dan PIN 4 Digit Petugas).
4. Ringkasan kredensial produksi otomatis tersimpan aman di `/root/hamp-pamsimas-credentials.txt` (`chmod 600`).
5. Untuk pembaruan kode di masa depan, cukup jalankan:
```bash
sudo bash /var/www/hamp-pamsimas/deploy/update.sh
```

---

## Cara Manual (Referensi Langkah demi Langkah)

## 1. Persiapan Server Ubuntu 24.04 LTS

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y unzip git curl mariadb-server \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-sqlite3 php8.3-gd \
  php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath
```

Install Composer:
```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

Install Caddy (Web Server + Auto HTTPS SSL):
```bash
sudo apt install -y debian-keyring debian-archive-keyring apt-transport-https
curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' | sudo gpg --dearmor -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' | sudo tee /etc/apt/sources.list.d/caddy-stable.list
sudo apt update && sudo apt install -y caddy
```

---

## 2. Konfigurasi Database MariaDB / MySQL

```bash
sudo mysql -e "CREATE DATABASE hamp_pamsimas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mysql -e "CREATE USER 'hamp_user'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_KUAT_DISINI';"
sudo mysql -e "GRANT ALL PRIVILEGES ON hamp_pamsimas.* TO 'hamp_user'@'localhost';"
sudo mysql -e "FLUSH PRIVILEGES;"
```

*(Opsional jika ingin mode paling ringkas di VPS kecil: cukup gunakan `DB_CONNECTION=sqlite` tanpa perlu MariaDB.)*

---

## 3. Deploy Aplikasi Laravel 13

```bash
sudo mkdir -p /var/www/hamp-pamsimas
sudo chown -R $USER:www-data /var/www/hamp-pamsimas
cd /var/www/hamp-pamsimas

# Clone atau unggah kode proyek ke /var/www/hamp-pamsimas
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Edit `.env` untuk produksi:
```dotenv
APP_NAME="Absensi HAMP PAMSIMAS 2026"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://absensi.domainanda.com
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hamp_pamsimas
DB_USERNAME=hamp_user
DB_PASSWORD=GANTI_PASSWORD_KUAT_DISINI

SESSION_DRIVER=database
SESSION_LIFETIME=1440
SESSION_SECURE_COOKIE=true
```

Jalankan migrasi, seeder data awal (otomatis impor 86 penerima layak dari PDF & melewati 14 Non-MBR), symlink storage, dan cache produksi:
```bash
php artisan storage:link
php artisan migrate --seed --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

sudo chown -R www-data:www-data /var/www/hamp-pamsimas/storage /var/www/hamp-pamsimas/bootstrap/cache
sudo chmod -R 775 /var/www/hamp-pamsimas/storage /var/www/hamp-pamsimas/bootstrap/cache
```

---

## 4. Atur Batas Upload PHP-FPM (Untuk Upload 5-15 Foto Sekaligus)

Edit `/etc/php/8.3/fpm/php.ini`:
```ini
upload_max_filesize = 16M
post_max_size = 48M
max_file_uploads = 25
memory_limit = 256M
```
Restart PHP-FPM:
```bash
sudo systemctl restart php8.3-fpm
```

---

## 5. Konfigurasi Custom Domain & Auto-HTTPS (Caddy)

1. Arahkan DNS **A Record** domain Anda (misal `absensi.domainanda.com`) ke IP publik VPS Ubuntu.
2. Salin contoh `deploy/Caddyfile.example` ke `/etc/caddy/Caddyfile`, ganti `absensi.domainanda.com` dengan domain Anda, lalu jalankan:
```bash
sudo caddy validate --config /etc/caddy/Caddyfile
sudo systemctl reload caddy
```

---

## 6. Backup Harian Otomatis (Database + Foto Dokumentasi)

Salin `deploy/backup-hamp.sh` ke `/usr/local/bin/backup-hamp.sh`, sesuaikan password DB, beri izin eksekusi (`chmod +x`), dan tambahkan ke crontab (`sudo crontab -e`):
```cron
0 2 * * * /usr/local/bin/backup-hamp.sh >> /var/log/hamp-backup.log 2>&1
```

---

## 7. Langkah Keamanan Wajib Setelah Deploy Pertama

1. Login ke `https://domainanda.com/admin/login` menggunakan akun default:
   - Email: `admin@pamsimas.local`
   - Password awal: `AdminHamp2026!` *(segera ganti password admin di database/tinker)*
2. Buka menu **Pengaturan & PIN**, segera ganti **PIN 4 Digit Petugas** dari default `2026` ke PIN rahasia proyek Anda.
3. Periksa menu **Penerima Manfaat** untuk meninjau potensi duplikat `Supari` (No. 70 & No. 95) serta melengkapi data petugas lapangan yang sebenarnya.
