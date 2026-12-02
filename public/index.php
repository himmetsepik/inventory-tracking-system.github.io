<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_name('KameraStokOturum');
session_start();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
require __DIR__ . '/../app/stock.php';

function e(mixed $value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function input(string $name): string {
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

function id(string $name): int {
    return (int) filter_var(input($name), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
}

function field(string $name, int $max, bool $required = true): string {
    $value = input($name);
    if (strlen($value) > $max || ($required && $value === '')) {
        throw new DomainException('Bir alan boş veya çok uzun.');
    }
    return $value;
}

function email(bool $required = true): string {
    $value = strtolower(field('email', 180, $required));
    if (($required || $value !== '') && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('Geçerli bir e-posta adresi gir.');
    }
    return $value;
}

function password(): string {
    $value = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (strlen($value) < 12 || strlen($value) > 72 || str_contains($value, "\0")) {
        throw new DomainException('Parola 12–72 bayt arasında olmalı.');
    }
    return password_hash($value, PASSWORD_DEFAULT);
}

function query(string $sql, array $args = []): PDOStatement {
    global $db;
    $statement = $db->prepare($sql);
    $statement->execute($args);
    return $statement;
}

function atomic(callable $work): void {
    global $db;
    $db->beginTransaction();
    try {
        $work();
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function audit(int $user, string $action): void {
    query('INSERT INTO audit_logs(user_id,action) VALUES (?,?)', [$user, $action]);
}

function requireRole(?array $user, array $roles): void {
    if (!$user || !in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('Bu işlem için yetkin yok.');
    }
}

function sectionLinks(string $page, array $options): void {
    echo '<div class="section-links">';
    foreach ($options as $key=>$label) {
        $current = ($_GET['tab'] ?? null) === $key ? ' aria-current="page"' : '';
        echo '<a href="/?page=' . e($page) . '&amp;tab=' . e($key) . '"' . $current . '>' . e($label) . '</a>';
    }
    echo '</div>';
}

function token(): void {
    echo '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function hidden(string $name, mixed $value): void {
    echo '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
}

function startForm(string $action): void {
    echo '<form method="post">';
    token();
    hidden('action', $action);
}

function box(string $name, string $label, mixed $value = '', string $type = 'text', bool $required = true): void {
    echo '<label>' . e($label) . '<input name="' . e($name) . '" type="' . e($type) .
        '" value="' . e($value) . '"' . ($required ? ' required' : '') . '></label>';
}

function selectBox(string $name, string $label, array $options, mixed $value = '', bool $optional = false): void {
    echo '<label>' . e($label) . '<select name="' . e($name) . '">';
    if ($optional) {
        echo '<option value="">Seçiniz</option>';
    }
    foreach ($options as $key => $title) {
        echo '<option value="' . e($key) . '"' . ((string)$key === (string)$value ? ' selected' : '') . '>' .
            e($title) . '</option>';
    }
    echo '</select></label>';
}

function units(mixed $value): string {
    return rtrim(rtrim(number_format((int)$value / 1000, 3, '.', ''), '0'), '.');
}

function table(array $headers, array $rows): void {
    echo '<div class="scroll"><table><thead><tr>';
    foreach ($headers as $heading) {
        echo '<th>' . e($heading) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $cell) {
            echo '<td>' . e($cell ?? '–') . '</td>';
        }
        echo '</tr>';
    }
    if (!$rows) {
        echo '<tr><td colspan="' . count($headers) . '">Kayıt bulunamadı.</td></tr>';
    }
    echo '</tbody></table></div>';
}

$catalog = [
    'categories'=>['Kategoriler', ['name'=>'Kategori adı']],
    'warehouses'=>['Depolar', ['name'=>'Depo adı','location'=>'Konum']],
    'suppliers'=>['Tedarikçiler', ['name'=>'Tedarikçi adı','email'=>'E-posta','phone'=>'Telefon']],
    'products'=>['Ürünler', ['code'=>'Kod','name'=>'Ürün adı','category_id'=>'Kategori','unit'=>'Birim','min_stock'=>'Minimum stok']],
];
$roles = ['admin'=>'Yönetici','personel'=>'Depo personeli','rapor'=>'Rapor kullanıcısı'];
$types = ['giris'=>'Giriş','cikis'=>'Çıkış','transfer'=>'Transfer','sayim'=>'Sayım'];

try {
    $db = require __DIR__ . '/../config/database.php';
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $user = isset($_SESSION['uid'])
        ? (query('SELECT id,name,email,role,must_change FROM users WHERE id=? AND session_version=? AND active=1', [$_SESSION['uid'],$_SESSION['version'] ?? 0])->fetch() ?: null)
        : null;
    $warehouses = $user ? query('SELECT id,name FROM warehouses ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
    $allowed = $user && $user['role'] === 'admin' ? $warehouses : (
        $user ? array_intersect_key($warehouses, array_flip(query(
            'SELECT warehouse_id FROM user_warehouses WHERE user_id=?', [$user['id']]
        )->fetchAll(PDO::FETCH_COLUMN))) : []
    );
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'], input('csrf'))) {
            http_response_code(403);
            exit('Form güvenlik doğrulaması başarısız.');
        }
        $action = input('action');
        if ($user && $user['must_change'] && !in_array($action,['change_password','logout'],true)) {
            http_response_code(403);
            exit('Devam etmek için parolanı değiştir.');
        }
        try {
            switch ($action) {
                case 'login':
                    $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
                    query('INSERT INTO login_limits(address_hash,window_start,attempts) VALUES (?,UNIX_TIMESTAMP(),1)
                        ON DUPLICATE KEY UPDATE attempts=IF(window_start<=UNIX_TIMESTAMP()-900,1,attempts+1),
                        window_start=IF(window_start<=UNIX_TIMESTAMP()-900,UNIX_TIMESTAMP(),window_start)', [$ip]);
                    if (random_int(1,100) === 1) query('DELETE FROM login_limits WHERE window_start<UNIX_TIMESTAMP()-86400 LIMIT 1000');
                    if ((int)query('SELECT attempts FROM login_limits WHERE address_hash=?',[$ip])->fetchColumn() > 35) {
                        throw new DomainException('Çok fazla giriş denemesi. 15 dakika sonra tekrar dene.');
                    }
                    $account = query('SELECT id,password_hash,must_change,email,session_version FROM users WHERE email=? AND active=1', [email()])->fetch();
                    if (!$account || !password_verify(is_string($_POST['password'] ?? null) ? $_POST['password'] : '', $account['password_hash'])) {
                        throw new DomainException('E-posta veya parola hatalı.');
                    }
                    if ($account['email'] === 'admin@admin.com' && $account['must_change']
                        && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) {
                        throw new DomainException('İlk yönetici girişini sunucunun yerel bağlantısından tamamla.');
                    }
                    session_regenerate_id(true);
                    $_SESSION = ['uid'=>(int)$account['id'], 'version'=>(int)$account['session_version'], 'csrf'=>bin2hex(random_bytes(32))];
                    break;

                case 'register':
                    requireRole($user,['admin']);
                    atomic(function () use ($user) {
                        query('INSERT INTO users(name,email,password_hash) VALUES (?,?,?)', [field('name',100),email(),password()]);
                        audit((int)$user['id'],'Kullanıcı oluşturuldu: ' . email());
                    });
                    $_SESSION['message'] = 'Hesap açıldı. Rol ve depo erişimini aşağıdan ayarla.';
                    break;

                case 'change_password':
                    requireRole($user,array_keys($roles));
                    $old = query('SELECT password_hash FROM users WHERE id=?',[$user['id']])->fetchColumn();
                    if (!password_verify(is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '',$old) || password_verify(is_string($_POST['password'] ?? null) ? $_POST['password'] : '',$old)) {
                        throw new DomainException('Mevcut parolanı doğrula ve farklı bir parola seç.');
                    }
                    $updated = query('UPDATE users SET password_hash=?,must_change=0,session_version=session_version+1 WHERE id=? AND session_version=?',
                        [password(),$user['id'],$_SESSION['version']]);
                    if (!$updated->rowCount()) throw new DomainException('Oturum değişti. Tekrar giriş yap.');
                    $_SESSION['version']++;
                    session_regenerate_id(true);
                    break;

                case 'logout':
                    $_SESSION = [];
                    $cookie = session_get_cookie_params();
                    setcookie(session_name(), '', time() - 3600, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
                    session_destroy();
                    break;

                case 'profile':
                    requireRole($user, array_keys($roles));
                    atomic(function () use ($user) {
                        query('UPDATE users SET name=? WHERE id=?', [field('name', 100), $user['id']]);
                        audit((int)$user['id'], 'Profil güncellendi');
                    });
                    break;

                case 'assign':
                    requireRole($user, ['admin']);
                    $role = input('role');
                    $accountId = id('account');
                    if (!isset($roles[$role]) || !$accountId || $accountId === (int)$user['id']) {
                        throw new DomainException('Geçerli bir kullanıcı ve rol seç. Kendi yetkini bu ekrandan değiştiremezsin.');
                    }
                    $selection = is_array($_POST['depots'] ?? null) ? $_POST['depots'] : [];
                    $assigned = array_intersect(array_keys($warehouses), array_filter($selection, 'is_string'));
                    atomic(function () use ($user, $accountId, $role, $assigned) {
                        query('UPDATE users SET role=?, active=? WHERE id=?', [$role, input('active') === '1' ? 1 : 0, $accountId]);
                        query('DELETE FROM user_warehouses WHERE user_id=?', [$accountId]);
                        foreach ($assigned as $warehouseId) {
                            query('INSERT INTO user_warehouses(user_id,warehouse_id) VALUES (?,?)', [$accountId, $warehouseId]);
                        }
                        audit((int)$user['id'], 'Kullanıcı #' . $accountId . ' yetkileri güncellendi');
                    });
                    break;

                case 'save':
                case 'delete':
                    requireRole($user, ['admin']);
                    $entity = input('entity');
                    $record = id('record');
                    if (!isset($catalog[$entity]) || ($action === 'delete' && !$record)) {
                        throw new DomainException('Kayıt bilgisi geçersiz.');
                    }
                    atomic(function () use ($catalog, $entity, $record, $action, $user) {
                        if ($record && !query("SELECT id FROM $entity WHERE id=? FOR UPDATE", [$record])->fetchColumn()) {
                            throw new DomainException('Kayıt bulunamadı.');
                        }
                        if ($action === 'delete') {
                            query("DELETE FROM $entity WHERE id=?", [$record]);
                        } else {
                            $fields = array_keys($catalog[$entity][1]);
                            $values = [];
                            foreach ($fields as $column) {
                                $values[] = match ($column) {
                                    'email' => email(false),
                                    'category_id' => id($column),
                                    'min_stock' => quantity(input($column), true),
                                    'unit' => in_array(input($column), ['adet','m','kg'], true)
                                        ? input($column) : throw new DomainException('Birim geçersiz.'),
                                    'location' => field($column, 150),
                                    'phone','code' => field($column, 40, $column === 'code'),
                                    default => field($column, 100),
                                };
                            }
                            if ($record) {
                                if ($entity === 'products' && $values[3] !== query('SELECT unit FROM products WHERE id=?', [$record])->fetchColumn()
                                    && query('SELECT id FROM stock_movements WHERE product_id=? LIMIT 1', [$record])->fetchColumn()) {
                                    throw new DomainException('Hareketi olan ürünün birimi değiştirilemez.');
                                }
                                $assignments = implode('=?,', $fields) . '=?';
                                $values[] = $record;
                                query("UPDATE $entity SET $assignments WHERE id=?", $values);
                            } else {
                                $columns = implode(',', $fields);
                                $markers = implode(',', array_fill(0, count($fields), '?'));
                                query("INSERT INTO $entity ($columns) VALUES ($markers)", $values);
                                $record = (int) query('SELECT LAST_INSERT_ID()')->fetchColumn();
                            }
                        }
                        audit((int)$user['id'], $catalog[$entity][0] . ' #' . $record . ' · ' . ($action === 'delete' ? 'Silindi' : 'Kaydedildi'));
                    });
                    break;

                case 'stock':
                    requireRole($user, ['admin','personel']);
                    stockMovement($user, $allowed);
                    break;

                default:
                    http_response_code(400);
                    exit('Geçersiz işlem.');
            }
            if ($action !== 'logout') {
                $_SESSION['message'] ??= 'İşlem tamamlandı.';
            }
        } catch (DomainException $error) {
            $_SESSION['message'] = $error->getMessage();
        } catch (PDOException $error) {
            $number = $error->errorInfo[1] ?? 0;
            if (!in_array($number, [1062,1451,1452,1205,1213], true)) {
                error_log($error->getMessage());
            }
            $_SESSION['message'] = match ($number) {
                1062 => 'Aynı kod, e-posta veya ad zaten kayıtlı.',
                1451 => 'Bağlı kayıtları olan öğe silinemez.',
                1452 => 'Seçilen ilişkili kayıt bulunamadı.',
                1205,1213 => 'İşlem çakıştı. Tekrar dene.',
                default => 'İşlem tamamlanamadı. Apache hata günlüğünü kontrol et.',
            };
        }
        $back = match ($action) {
            'assign' => 'users', 'save','delete' => 'catalog', 'stock' => 'stock', 'profile' => 'profile',
            'register' => 'users', 'change_password' => 'profile',
            default => 'home',
        };
        $tab = $back === 'catalog' ? input('entity') : ($back === 'stock' ? input('type') : '');
        header('Location: /?page=' . $back . ($tab ? '&tab='.rawurlencode($tab) : ''), true, 303);
        exit;
    }

    $page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'home';
    if ($user && $user['must_change']) $page = 'password';
    if (in_array($page, ['catalog','users','audit','register'], true)) {
        requireRole($user, ['admin']);
    }
    if ($page === 'stock') {
        requireRole($user, ['admin','personel']);
    }
    if (in_array($page, ['report','profile'], true)) {
        requireRole($user, array_keys($roles));
    }
} catch (Throwable $error) {
    error_log($error->getMessage());
    http_response_code(500);
    exit('Uygulama açılamadı. Apache hata günlüğünü kontrol et.');
}
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kamera ve Güvenlik | Stok Yönetimi</title>
<link rel="stylesheet" href="/style.css">
</head>
<body class="<?= $user ? 'app-layout' : 'auth-layout' ?>">
<header class="site-header">
<a class="brand" href="/"><span class="brand-icon" aria-hidden="true">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/><circle cx="9.5" cy="12" r="2.5"/>
</svg></span>
<span>Kamera ve Güvenlik<small>Stok ve Depo Yönetimi</small></span></a>
<?php if ($user): ?>
<?php
$navigation = ['home'=>'Stok durumu'];
if ($user['role'] !== 'rapor') $navigation += ['stock'=>'Stok işlemi'];
if ($user['role'] === 'admin') $navigation += ['catalog'=>'Tanımlar','users'=>'Kullanıcılar','audit'=>'Denetim'];
$navigation += ['profile'=>'Profil','report'=>'Hareket raporu'];
?>
<button class="menu-toggle" type="button" aria-controls="menu" aria-expanded="true">☰ <span>Menü</span></button>
<nav id="menu" aria-label="Ana menü">
<?php foreach ($navigation as $route=>$label): ?>
<a href="<?= $route === 'home' ? '/' : '/?page=' . e($route) ?>"<?= $page === $route ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</nav>
<div class="account"><strong><?= e($user['name']) ?></strong><small><?= e($roles[$user['role']]) ?></small>
<?php startForm('logout'); ?><button type="submit">Çıkış yap</button></form></div>
<?php endif; ?>
</header>
<main id="main">
<?php if (isset($_SESSION['message'])): ?>
<p class="message" role="status"><?= e($_SESSION['message']) ?></p>
<?php unset($_SESSION['message']); endif; ?>

<?php if (!$user): ?>
<section class="auth-card"><h1>Giriş yap</h1>
<?php startForm('login'); box('email','E-posta','','email'); box('password','Parola','','password'); ?>
<button>Giriş yap</button></form>
</section>

<?php elseif ($page === 'password' || $page === 'profile'): ?>
<section><h1>Parola değiştir</h1>
<?php startForm('change_password'); box('current_password','Mevcut parola','','password'); box('password','Yeni parola (en az 12 karakter)','','password'); ?>
<button>Yeni parolayı kaydet</button></form></section>
<?php if ($page === 'profile'): ?>
<section><h1>Profil</h1><p><?= e($user['email']) ?></p>
<?php startForm('profile'); box('name','Ad soyad',$user['name']); ?>
<button>Kaydet</button></form></section>

<?php endif; ?>
<?php elseif ($page === 'users'): ?>
<section><h1>Kullanıcı oluştur</h1>
<?php startForm('register'); box('name','Ad soyad'); box('email','E-posta','','email'); box('password','Geçici parola (en az 12 karakter)','','password'); ?>
<button>Hesap oluştur</button></form></section>
<section><h1>Kullanıcı ve depo yetkileri</h1>
<?php foreach (query('SELECT id,name,email,role,active FROM users WHERE id<>? ORDER BY name', [$user['id']])->fetchAll() as $account):
    $assigned = query('SELECT warehouse_id FROM user_warehouses WHERE user_id=?', [$account['id']])->fetchAll(PDO::FETCH_COLUMN); ?>
<details><summary><?= e($account['name'] . ' · ' . $account['email']) ?></summary>
<?php startForm('assign'); hidden('account',$account['id']); selectBox('role','Rol',$roles,$account['role']); ?>
<label class="check"><input type="checkbox" name="active" value="1" <?= $account['active'] ? 'checked' : '' ?>> Hesap etkin</label>
<?php foreach ($warehouses as $warehouse => $label): ?>
<label class="check"><input type="checkbox" name="depots[]" value="<?= e($warehouse) ?>" <?= in_array($warehouse,$assigned) ? 'checked' : '' ?>> <?= e($label) ?></label>
<?php endforeach; ?>
<button>Yetkileri kaydet</button></form></details>
<?php endforeach; ?></section>

<?php elseif ($page === 'catalog'): ?>
<h1>Tanımlar</h1>
<?php $categories = query('SELECT id,name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR); ?>
<?php sectionLinks('catalog',array_map(static fn($group)=>$group[0],$catalog)); ?>
<div>
<?php foreach ($catalog as $entity => [$title,$fields]): if (($_GET['tab'] ?? null) !== $entity) continue; ?>
<section><h2><?= e($title) ?></h2>
<?php $records = query("SELECT * FROM $entity ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
array_unshift($records, ['id'=>0,'name'=>'Yeni kayıt']);
foreach ($records as $record): ?>
<details <?= $record['id'] ? '' : 'open' ?>><summary><?= e($record['name']) ?></summary>
<?php startForm('save'); hidden('entity',$entity); hidden('record',$record['id']);
foreach ($fields as $key=>$label) {
    $value = $record['id'] ? $record[$key] : '';
    match ($key) {
        'category_id' => selectBox($key,$label,$categories,$value),
        'unit' => selectBox($key,$label,['adet'=>'Adet','m'=>'Metre','kg'=>'Kilogram'],$value),
        'min_stock' => box($key,$label,units($value)),
        'email' => box($key,$label,$value,'email',false),
        'phone' => box($key,$label,$value,'tel',false),
        default => box($key,$label,$value),
    };
} ?>
<button>Kaydet</button></form>
<?php if ($record['id']): startForm('delete'); hidden('entity',$entity); hidden('record',$record['id']); ?>
<button class="danger" onclick="return confirm('Kayıt silinsin mi?')">Sil</button></form>
<?php endif; ?>
</details>
<?php endforeach; ?>
</section>
<?php endforeach; ?>
</div>

<?php elseif ($page === 'stock'): ?>
<section><h1>Stok işlemi</h1>
<?php if (!$allowed): ?><p>Hesabına depo atanmamış.</p>
<?php else:
$products = query("SELECT id,CONCAT(code,' · ',name,' (',unit,')') FROM products ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
$suppliers = query('SELECT id,name FROM suppliers ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
sectionLinks('stock',$types);
foreach ($types as $kind => $name): if (($_GET['tab'] ?? null) !== $kind) continue; ?>
<div><h2><?= e($name) ?></h2>
<?php startForm('stock'); hidden('type',$kind); selectBox('product','Ürün',$products);
if ($kind !== 'giris') selectBox('source','Kaynak / sayım deposu',$allowed,'',true);
if (in_array($kind,['giris','transfer'],true)) selectBox('target','Hedef depo',$allowed,'',true);
if ($kind === 'giris') selectBox('supplier','Tedarikçi',$suppliers,'',true);
box('quantity',$kind === 'sayim' ? 'Fiziksel sayım sonucu' : 'Miktar');
box('note','Açıklama','','text',false); ?>
<button>İşlemi kaydet</button></form></div>
<?php endforeach; endif; ?></section>

<?php elseif ($page === 'report'):
$from = is_string($_GET['from'] ?? null) ? $_GET['from'] : '';
$end = is_string($_GET['end'] ?? null) ? $_GET['end'] : '';
$validDate = static function (string $value): bool {
    if ($value === '') return true;
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) return false;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    return $date && $date->format('Y-m-d') === $value;
};
?>
<section><h1>Stok hareketleri</h1>
<form method="get"><?php hidden('page','report'); box('from','Başlangıç',$from,'date',false); box('end','Bitiş',$end,'date',false); ?>
<button>Filtrele</button></form>
<?php
if (!$validDate($from) || !$validDate($end) || ($from && $end && $from > $end)) {
    echo '<p>Geçerli bir tarih aralığı seç.</p>';
} else {
    $conditions = ['1=1'];
    $arguments = [];
    if ($user['role'] !== 'admin') {
        $conditions[] = '(
            (m.source_id IS NULL OR EXISTS(SELECT 1 FROM user_warehouses WHERE user_id=? AND warehouse_id=m.source_id))
            AND (m.target_id IS NULL OR EXISTS(SELECT 1 FROM user_warehouses WHERE user_id=? AND warehouse_id=m.target_id))
        )';
        array_push($arguments,$user['id'],$user['id']);
    }
    if ($from) { $conditions[] = 'm.created_at >= ?'; $arguments[] = $from; }
    if ($end) { $conditions[] = 'm.created_at < DATE_ADD(CAST(? AS DATE),INTERVAL 1 DAY)'; $arguments[] = $end; }
    $moves = query('SELECT m.created_at,m.type,p.name AS product,s.name AS source,t.name AS target,
        m.quantity,m.counted_quantity,p.unit,u.name AS actor,sp.name AS supplier,m.note
        FROM stock_movements m JOIN products p ON p.id=m.product_id JOIN users u ON u.id=m.user_id
        LEFT JOIN warehouses s ON s.id=m.source_id LEFT JOIN warehouses t ON t.id=m.target_id
        LEFT JOIN suppliers sp ON sp.id=m.supplier_id WHERE ' . implode(' AND ',$conditions) .
        ' ORDER BY m.created_at DESC,m.id DESC', $arguments)->fetchAll(PDO::FETCH_ASSOC);
    table(['Tarih','Tür','Ürün','Kaynak','Hedef','Miktar / fark','Sayılan','Kullanıcı','Tedarikçi','Açıklama'],
        array_map(static fn($r) => [$r['created_at'],$types[$r['type']],$r['product'],$r['source'],$r['target'],
            units($r['quantity']) . ' ' . $r['unit'],$r['counted_quantity'] === null ? null : units($r['counted_quantity']),
            $r['actor'],$r['supplier'],$r['note']],$moves));
}
?></section>

<?php elseif ($page === 'audit'): ?>
<section><h1>Denetim ve kullanıcı işlem geçmişi</h1>
<?php table(['Tarih','Kullanıcı','İşlem'],query(
    'SELECT a.created_at,u.name,a.action FROM audit_logs a JOIN users u ON u.id=a.user_id ORDER BY a.id DESC'
)->fetchAll(PDO::FETCH_NUM)); ?>
</section>

<?php else:
$balances = [];
$search = is_string($_GET['q'] ?? null) ? substr(trim($_GET['q']), 0, 100) : '';
$warehouseFilter = is_string($_GET['depo'] ?? null) ? filter_var($_GET['depo'], FILTER_VALIDATE_INT) : false;
if (!isset($_GET['depo'])) $warehouseFilter = array_search('Ana Depo',$allowed,true) ?: array_key_first($allowed);
$warehouseIds = $warehouseFilter
    ? (isset($allowed[$warehouseFilter]) ? [$warehouseFilter] : [])
    : array_keys($allowed);
if ($warehouseIds) {
    $markers = implode(',',array_fill(0,count($warehouseIds),'?'));
    $args = $warehouseIds;
    $filter = '';
    if ($search !== '') {
        $filter = ' AND (LOCATE(?,p.name)>0 OR LOCATE(?,p.code)>0 OR LOCATE(?,c.name)>0)';
        array_push($args,$search,$search,$search);
    }
    $balances = query("SELECT w.name AS warehouse,p.id AS product_id,p.code,p.name,c.name AS category,p.unit,
        p.min_stock,COALESCE(b.quantity,0) AS quantity
        FROM warehouses w CROSS JOIN products p JOIN categories c ON c.id=p.category_id
        LEFT JOIN stock_balances b ON b.product_id=p.id AND b.warehouse_id=w.id
        WHERE w.id IN ($markers)$filter ORDER BY w.name,c.name,p.name",$args)->fetchAll(PDO::FETCH_ASSOC);
}
$critical = array_filter($balances,static fn($r) => $r['quantity'] < $r['min_stock']);
$format = static fn($r) => [$r['warehouse'],$r['code'],$r['name'],$r['category'],
    units($r['quantity']) . ' ' . $r['unit'],units($r['min_stock']) . ' ' . $r['unit']];
$headings = ['Depo','Kod','Ürün','Kategori','Mevcut stok','Minimum stok'];
?>
<h1>Stok durumu</h1>
<?php if (!$allowed): ?><p class="message">Hesabına henüz bir depo atanmamış.</p><?php endif; ?>
<div class="metrics">
<div><span>Görüntülenen ürün</span><strong><?= count(array_unique(array_column($balances,'product_id'))) ?></strong></div>
<div><span>Görüntülenen depo</span><strong><?= count($warehouseIds) ?></strong></div>
<div><span>Kritik stok kaydı</span><strong><?= count($critical) ?></strong></div>
</div>
<section><h2>Mevcut stok</h2>
<form method="get"><?php box('q','Ürün, kod veya kategori',$search,'search',false);
selectBox('depo','Depo',[0=>'Tüm yetkili depolar'] + $allowed,$warehouseFilter ?: 0); ?>
<button>Filtrele</button><a class="quiet-link" href="/">Temizle</a></form>
<?php table($headings,array_map($format,$balances)); ?></section>
<section class="critical"><h2>Kritik stok</h2><?php table($headings,array_map($format,$critical)); ?></section>
<?php endif; ?>
</main>
<script src="/menu.js" defer></script>
</body>
</html>
