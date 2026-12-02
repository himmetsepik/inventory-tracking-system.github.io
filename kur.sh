#!/usr/bin/env bash
set -euo pipefail
[[ $EUID == 0 ]] || { echo 'sudo bash kur.sh ile çalıştır.'; exit 1; }
cd "$(dirname "$0")"
root=/var/www/kamera-envanter
config="$root/config/database.php"
php -l public/index.php
php -l app/stock.php
mysql -e 'SELECT VERSION()'
install -d -m 755 "$root/public" "$root/app"
install -d -m 750 -o root -g www-data "$root/config"
if [[ ! -f "$config" ]]; then
    if [[ $(mysql -N -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='kamera_envanter'") != 0 ]] ||
       [[ $(mysql -N -e "SELECT COUNT(*) FROM mysql.user WHERE user='kamera_web' AND host='localhost'") != 0 ]]; then
        echo 'Bu isimde bir kurulum var. Mevcut PDO ayarını geri yükleyin.'; exit 1
    fi
    secret=$(php -r 'echo bin2hex(random_bytes(32));')
    umask 077
    cat > "$config" <<PHP
<?php
return new PDO('mysql:host=localhost;dbname=kamera_envanter;charset=utf8mb4','kamera_web','$secret',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
PHP
    chown root:www-data "$config"
    chmod 640 "$config"
    mysql <<SQL
CREATE DATABASE kamera_envanter CHARACTER SET utf8mb4;
CREATE USER 'kamera_web'@'localhost' IDENTIFIED BY '$secret';
SQL
    unset secret
    umask 022
fi
mysql kamera_envanter < database/schema.sql
mysql < database/grants.sql
if [[ $(mysql -N kamera_envanter -e 'SELECT COUNT(*) FROM users') == 0 ]]; then
    hash=$(php -r 'echo password_hash("admin123",PASSWORD_DEFAULT);')
    mysql kamera_envanter -e "INSERT INTO users(name,email,password_hash,role) VALUES ('Yönetici','admin@admin.com','$hash','admin')"
fi
if [[ ! -f "$root/config/stok-kuruldu" ]]; then
    mysql --default-character-set=utf8mb4 kamera_envanter < database/stok.sql
    touch "$root/config/stok-kuruldu"
fi
install -m 644 public/{index.php,menu.js,style.css} "$root/public/"
install -m 644 app/stock.php "$root/app/"
cat > /etc/apache2/sites-available/kamera-yerel.conf <<'APACHE'
Listen 127.0.0.1:8181
<VirtualHost 127.0.0.1:8181>
    ServerName localhost
    DocumentRoot /var/www/kamera-envanter/public
    DirectoryIndex index.php
    <Directory /var/www/kamera-envanter/public>
        Options -Indexes
        AllowOverride None
        Require local
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/kamera-error.log
    CustomLog ${APACHE_LOG_DIR}/kamera-access.log combined
</VirtualHost>
APACHE
a2ensite kamera-yerel
apache2ctl configtest
systemctl reload apache2
echo 'Ubuntu tarayıcısında http://127.0.0.1:8181 adresini açın.'
