# Kamera ve Güvenlik – GitHub Pages demo

Bu paket, gönderdiğiniz `index.php`, `menu.js` ve `style.css` dosyalarındaki arayüzü temel alan **statik bir ön yüz demosudur**.

## GitHub Pages'e yükleme
1. ZIP dosyasını açın.
2. `index.html`, `style.css` ve `menu.js` dosyalarını GitHub deposunun kök dizinine yükleyin.
3. GitHub deposunda **Settings → Pages** bölümüne girin.
4. Yayın kaynağı olarak `Deploy from a branch`, dal olarak `main` ve klasör olarak `/ (root)` seçin.
5. Kaydedin ve Pages bağlantısının yayınlanmasını bekleyin.

## Önemli sınırlama
Orijinal PHP uygulaması `../app/stock.php` ve `../config/database.php` dosyalarını, PDO/MySQL veritabanını, PHP oturumlarını ve sunucu tarafı yetkilendirmeyi kullanıyor. Bu dosyalar yüklenenler arasında yoktu. GitHub Pages PHP çalıştırmadığı için gerçek giriş, güvenli kullanıcı/rol yönetimi, kalıcı ortak veritabanı, çok kullanıcılı stok işlemleri ve denetim kayıtları bu statik pakette çalışmaz.

Bu demoda bazı etkileşimler örnek amaçlıdır ve veriler yalnızca kullanıcının kendi tarayıcısındaki `localStorage` alanında tutulur. Gerçek stok sistemi olarak kullanılmamalıdır. Orijinal PHP işlevlerini korumak için PHP + MySQL destekleyen bir hosting veya ayrı bir backend gerekir.
