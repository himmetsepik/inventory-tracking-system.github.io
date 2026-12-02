# Kamera ve Güvenlik Stok Yönetimi

## Ubuntu ve MySQL 8 kurulumu

Ubuntu üzerinde Apache 2.4, PHP 8.1 veya üzeri, PDO MySQL ve MySQL 8 gerekir. Mevcut VMware sunucunda bu bileşenler zaten kuruluysa doğrudan arşivi aç.

```bash
sudo apt update
sudo apt install apache2 mysql-server php libapache2-mod-php php-mysql certbot
sudo systemctl enable --now apache2 mysql
tar -xzf Kamera-Stok.tar.gz
cd kamera-stok
sudo bash kur.sh
```

Ubuntu tarayıcısında http://127.0.0.1:8181 adresini aç. İlk hesap admin@admin.com, ilk parola admin123. İlk girişte en az 12 karakterli kişisel bir parola seç. Uzak sunucuda önce kendi bilgisayarında aşağıdaki tüneli aç, ardından aynı yerel adresi kendi tarayıcında kullan. SUNUCU yerine SSH sunucunu yaz.

```bash
ssh -L 8181:127.0.0.1:8181 kullanici@SUNUCU
```

Yeni kurulum kamera_envanter veritabanını kullanır. Eski stok_depo verilerine ve hesaplarına dokunulmaz. Kurulumu yeniden çalıştırmak mevcut hesapları silmez ve yönetici parolasını ilk değerine döndürmez. İlk yüklemede 14 ürün ve iki depoda 28 açılış bakiyesi oluşturulur. Açılış hareketlerini raporda inceleyebilirsin. Sayısal miktarlar binde birim tutulur.

## Kullanıcı ve stok yönetimi

Kullanıcılar sayfasında yalnızca yönetici hesap açabilir. Yeni hesap rapor rolüyle başlar. Hesabı açtıktan sonra kullanıcının satırını genişlet, rolünü ve depolarını seç. Her kullanıcı ilk girişte geçici parolasını değiştirir. Depo personeli atanmış depolarda giriş, çıkış, transfer ve sayım yapabilir. Rapor rolü yetkili depoları görüntüler. Ana Depo erişimi olmayan hesap için ilk yetkili depo gösterilir.

Tanımlar ekranında Kategoriler, Depolar, Tedarikçiler veya Ürünler düğmesine bas. Stok işlemi ekranında işlem türünü seç. Aynı ürünün hareketleri veritabanı işlemi içinde ürün satırı kilitlenerek kaydedilir. İşlem başarısız olursa bakiye ve hareket birlikte geri alınır.

## Alan adı ve HTTPS

Uygulamayı kendi Ubuntu sunucuna kur. Alan adının A kaydı sunucunun genel IPv4 adresine yönelmeli. AAAA kaydı varsa IPv6 üzerinden de aynı sunucuya erişilebilmeli. Dışarıdan TCP 80 ve 443 erişilebilir olmalıdır. Yeni bir sunucuda ilk parolayı yukarıdaki SSH tüneliyle değiştir. DNS yönlendirmesi tamamlanınca alan adını ve sertifika bildirim adresini kullanarak aşağıdaki komutları çalıştır.

```bash
sudo apt install certbot
sudo bash yayinla.sh stok.senin-alanin.com yonetici@senin-alanin.com
sudo certbot renew --dry-run
```

HTTP ve HTTPS sanal sunucuları sadece belirtilen alan adı için hazırlanır. Önceki kurulum aynı Apache sunucusunda çalışıyorsa eski sanal sunucuların dış erişimini de kontrol et. Alan adı için atanacak sunucuda yalnızca kullanmak istediğin siteleri etkinleştir. MySQL erişimini yerel soket üzerinden kullan. Yönetim ve parola ayarları web kökünün dışındadır.

## Yedek ve doğrulama

```bash
sudo mysqldump --no-tablespaces --single-transaction kamera_envanter > kamera-yedek.sql
sudo mysql -e 'CREATE DATABASE kamera_geri_yukleme CHARACTER SET utf8mb4'
sudo mysql kamera_geri_yukleme < kamera-yedek.sql
sudo mysql -e 'SELECT COUNT(*) FROM kamera_geri_yukleme.stock_movements'
```

Canlıya açmadan önce yeni yönetici parolasını, yetkisiz hesap oluşturmanın engellendiğini, kullanıcı depo sınırlarını ve transferi doğrula. Ana Depo'daki 12 Bullet kameradan 2 tanesini Şube Depo'ya aktarınca bakiyeler 10 ve 5 olur. Bir tarayıcıda menüyü kapatıp sayfa değiştir ve diğer depoyu seç. İşlem ve giriş hatalarını /var/log/apache2/kamera-error.log üzerinden izle. Düzenli yedekleme ve geri yükleme provası için bu komutları sunucunun saklama takvimine ekle.
