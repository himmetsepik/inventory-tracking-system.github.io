-- Kamera ve Güvenlik Stok Yönetimi
-- Kurulumdan ve admin@admin.com hesabı oluşturulduktan sonra kamera_envanter üzerinde çalıştır.
-- Yeni stoklar Ana Depo ve Şube Depo için eklenir. Mevcut bakiye ve hareket geçmişi korunur.
-- MySQL, terminalde --force kullanılmadan bu dosyayı çalıştırmalıdır.

DROP TEMPORARY TABLE IF EXISTS demo_stock_amounts, demo_stock_candidates;

CREATE TEMPORARY TABLE demo_stock_amounts (
 warehouse_name VARCHAR(100) NOT NULL,
 code VARCHAR(40) NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 PRIMARY KEY (warehouse_name,code)
) ENGINE=InnoDB;

CREATE TEMPORARY TABLE demo_stock_candidates (
 warehouse_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 PRIMARY KEY (warehouse_id,product_id)
) ENGINE=InnoDB;

-- İç depolama birimi 1/1000. Örneğin 12 adet = 12000, 50 metre = 50000.
INSERT INTO demo_stock_amounts (warehouse_name,code,quantity) VALUES
 ('Ana Depo','KAM-IP-001',12000),
 ('Ana Depo','KAM-IP-002',8000),
 ('Ana Depo','KAM-IP-003',2000),
 ('Ana Depo','KAM-ANA-001',6000),
 ('Ana Depo','KAY-NVR-008',4000),
 ('Ana Depo','KAY-XVR-004',3000),
 ('Ana Depo','AG-POE-008',5000),
 ('Ana Depo','CAT6-001',50000),
 ('Ana Depo','DEP-HDD-004',3000),
 ('Ana Depo','ALM-PIR-001',10000),
 ('Ana Depo','ALM-KON-001',15000),
 ('Ana Depo','GES-KRT-001',4000),
 ('Ana Depo','GUC-12V-002',10000),
 ('Ana Depo','MNT-BUA-001',12000),
 ('Şube Depo','KAM-IP-001',3000),
 ('Şube Depo','KAM-IP-002',5000),
 ('Şube Depo','KAM-IP-003',1000),
 ('Şube Depo','KAM-ANA-001',4000),
 ('Şube Depo','KAY-NVR-008',1000),
 ('Şube Depo','KAY-XVR-004',2000),
 ('Şube Depo','AG-POE-008',3000),
 ('Şube Depo','CAT6-001',25000),
 ('Şube Depo','DEP-HDD-004',2000),
 ('Şube Depo','ALM-PIR-001',6000),
 ('Şube Depo','ALM-KON-001',8000),
 ('Şube Depo','GES-KRT-001',2000),
 ('Şube Depo','GUC-12V-002',6000),
 ('Şube Depo','MNT-BUA-001',8000);

SET TRANSACTION ISOLATION LEVEL READ COMMITTED;
START TRANSACTION;

INSERT IGNORE INTO categories (name) VALUES
 ('IP kameralar'), ('Analog kameralar'), ('Kayıt cihazları'), ('Ağ ekipmanı'),
 ('Depolama'), ('Alarm ve erişim'), ('Güç ve montaj');

INSERT IGNORE INTO warehouses (name,location) VALUES
 ('Ana Depo','Merkez'), ('Şube Depo','Teknik servis şubesi');

INSERT INTO suppliers (name,email,phone)
SELECT seed.name,seed.email,''
FROM (
 SELECT 'Örnek Kamera Tedarikçisi' AS name, 'kamera@ornek.test' AS email
 UNION ALL SELECT 'Örnek Ağ Tedarikçisi','ag@ornek.test'
 UNION ALL SELECT 'Örnek Alarm Tedarikçisi','alarm@ornek.test'
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM suppliers s WHERE s.email=seed.email);

-- Miktar ve minimum stoklar binde birim olarak saklanır.
INSERT IGNORE INTO products (code,name,category_id,unit,min_stock)
SELECT seed.code,seed.name,c.id,seed.unit,seed.minimum
FROM (
 SELECT 'KAM-IP-001' AS code,'4 MP IP Bullet Kamera' AS name,'IP kameralar' AS category,'adet' AS unit,4000 AS minimum
 UNION ALL SELECT 'KAM-IP-002','4 MP IP Dome Kamera','IP kameralar','adet',4000
 UNION ALL SELECT 'KAM-IP-003','4 MP IP PTZ Kamera','IP kameralar','adet',1000
 UNION ALL SELECT 'KAM-ANA-001','2 MP Analog Bullet Kamera','Analog kameralar','adet',3000
 UNION ALL SELECT 'KAY-NVR-008','8 Kanal NVR Kayıt Cihazı','Kayıt cihazları','adet',2000
 UNION ALL SELECT 'KAY-XVR-004','4 Kanal XVR Kayıt Cihazı','Kayıt cihazları','adet',2000
 UNION ALL SELECT 'AG-POE-008','8 Port PoE Switch','Ağ ekipmanı','adet',2000
 UNION ALL SELECT 'CAT6-001','CAT6 Bakır Kablo','Ağ ekipmanı','m',15000
 UNION ALL SELECT 'DEP-HDD-004','4 TB Güvenlik Diski','Depolama','adet',2000
 UNION ALL SELECT 'ALM-PIR-001','Kablolu PIR Hareket Sensörü','Alarm ve erişim','adet',4000
 UNION ALL SELECT 'ALM-KON-001','Manyetik Kapı Kontağı','Alarm ve erişim','adet',5000
 UNION ALL SELECT 'GES-KRT-001','Kartlı Geçiş Okuyucusu','Alarm ve erişim','adet',2000
 UNION ALL SELECT 'GUC-12V-002','12 V 2 A Adaptör','Güç ve montaj','adet',5000
 UNION ALL SELECT 'MNT-BUA-001','Dış Mekân Kamera Buatı','Güç ve montaj','adet',5000
) AS seed
JOIN categories c ON c.name=seed.category;


-- Web uygulaması gibi, bakiye yazmadan önce ilgili ürün satırlarını kilitle.
SELECT p.id AS kilitlenen_urun
FROM products p
WHERE EXISTS (SELECT 1 FROM demo_stock_amounts a WHERE a.code=p.code)
ORDER BY p.id
FOR UPDATE;

-- Bakiye sıfır olsa bile, aynı depoda geçmişi olan ürüne tekrar ilk stok girilmez.
INSERT INTO demo_stock_candidates (warehouse_id,product_id,quantity,actor_id)
SELECT w.id,p.id,a.quantity,u.id
FROM demo_stock_amounts a
JOIN products p ON p.code=a.code
JOIN warehouses w ON w.name=a.warehouse_name
JOIN users u ON u.email='admin@admin.com' AND u.role='admin' AND u.active=1
LEFT JOIN stock_balances b ON b.warehouse_id=w.id AND b.product_id=p.id
WHERE COALESCE(b.quantity,0)=0
  AND NOT EXISTS (
      SELECT 1 FROM stock_movements m
      WHERE m.product_id=p.id AND (m.source_id=w.id OR m.target_id=w.id)
  );

INSERT IGNORE INTO stock_balances (warehouse_id,product_id,quantity)
SELECT warehouse_id,product_id,0 FROM demo_stock_candidates;

UPDATE stock_balances b
JOIN demo_stock_candidates c ON b.warehouse_id=c.warehouse_id AND b.product_id=c.product_id
SET b.quantity=c.quantity;

INSERT INTO stock_movements (type,product_id,target_id,quantity,user_id,note)
SELECT 'giris',product_id,warehouse_id,quantity,actor_id,'Açılış stoğu'
FROM demo_stock_candidates;

INSERT INTO audit_logs (user_id,action)
SELECT c.actor_id,CONCAT(w.name,': ',COUNT(*),' ürün için örnek başlangıç stoğu eklendi')
FROM demo_stock_candidates c
JOIN warehouses w ON w.id=c.warehouse_id
GROUP BY c.actor_id,w.name;

COMMIT;

SELECT w.name AS depo,COUNT(c.product_id) AS eklenen_stok_kaydi
FROM warehouses w
LEFT JOIN demo_stock_candidates c ON c.warehouse_id=w.id
WHERE w.name IN ('Ana Depo','Şube Depo')
GROUP BY w.name
ORDER BY w.name;

SELECT w.name AS depo,p.code AS urun_kodu,p.name AS urun,COALESCE(b.quantity,0)/1000 AS mevcut_stok,p.unit AS birim
FROM demo_stock_amounts a
JOIN products p ON p.code=a.code
JOIN warehouses w ON w.name=a.warehouse_name
LEFT JOIN stock_balances b ON b.warehouse_id=w.id AND b.product_id=p.id
ORDER BY w.name,p.name;

DROP TEMPORARY TABLE demo_stock_candidates, demo_stock_amounts;
