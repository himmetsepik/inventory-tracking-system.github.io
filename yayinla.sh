#!/usr/bin/env bash
set -euo pipefail
[[ $EUID == 0 ]] || { echo 'sudo bash yayinla.sh alanadi e-posta'; exit 1; }
domain=${1:-}
email=${2:-}
[[ "$domain" =~ ^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$ && "$email" == *@* ]] || { echo 'Alan adını ve sertifika iletişim e-postasını girin.'; exit 1; }
[[ $(mysql -N kamera_envanter -e "SELECT COUNT(*) FROM users WHERE email='admin@admin.com' AND active=1 AND role='admin' AND must_change=0") == 1 ]] || { echo 'Önce yerel oturumda ilk yönetici parolasını değiştirin.'; exit 1; }
acme=/var/www/kamera-sertifika
install -d -m 755 "$acme/.well-known/acme-challenge"
site=/etc/apache2/sites-available/kamera-alanadi.conf
cat > "$site" <<APACHE
<VirtualHost *:80>
    ServerName $domain
    DocumentRoot $acme
    <Directory $acme>
        Options -Indexes
        Require all granted
    </Directory>
    RedirectMatch permanent "^/(?!\\.well-known/acme-challenge/)(.*)$" "https://$domain/\$1"
</VirtualHost>
APACHE
a2ensite kamera-alanadi
apache2ctl configtest
systemctl reload apache2
certbot certonly --non-interactive --agree-tos --email "$email" --webroot -w "$acme" -d "$domain" --cert-name "$domain" --keep-until-expiring
a2enmod ssl headers
cat > /etc/apache2/sites-available/kamera-https.conf <<APACHE
<VirtualHost *:443>
    ServerName $domain
    DocumentRoot /var/www/kamera-envanter/public
    DirectoryIndex index.php
    SSLEngine on
    SSLCertificateFile /etc/letsencrypt/live/$domain/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/$domain/privkey.pem
    Header always set X-Content-Type-Options nosniff
    Header always set X-Frame-Options DENY
    Header always set Referrer-Policy same-origin
    <Directory /var/www/kamera-envanter/public>
        Options -Indexes
        AllowOverride None
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/kamera-error.log
    CustomLog \${APACHE_LOG_DIR}/kamera-access.log combined
</VirtualHost>
APACHE
a2ensite kamera-https
apache2ctl configtest
systemctl reload apache2
install -d /etc/letsencrypt/renewal-hooks/deploy
printf '#!/bin/sh\nsystemctl reload apache2\n' > /etc/letsencrypt/renewal-hooks/deploy/kamera-apache
chmod 755 /etc/letsencrypt/renewal-hooks/deploy/kamera-apache
echo "https://$domain/"
