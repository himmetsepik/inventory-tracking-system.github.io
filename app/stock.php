<?php

function quantity(string $input, bool $allowZero = false): int
{
    $input = str_replace(',', '.', trim($input));
    if (!preg_match('/^([0-9]{1,6})(?:\.([0-9]{1,3}))?$/D', $input, $parts)) {
        throw new DomainException('En fazla üç ondalık basamaklı geçerli bir miktar gir.');
    }
    $value = (int) $parts[1] * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
    if (!$allowZero && $value === 0) {
        throw new DomainException('Miktar sıfırdan büyük olmalı.');
    }
    return $value;
}

function stockMovement(array $user, array $allowed): void
{
    $type = input('type');
    $product = id('product');
    $source = in_array($type, ['cikis', 'transfer', 'sayim'], true) ? id('source') : null;
    $target = in_array($type, ['giris', 'transfer'], true) ? id('target') : null;
    if (!in_array($type, ['giris', 'cikis', 'transfer', 'sayim'], true)
        || !$product || ($source !== null && (!$source || !isset($allowed[$source])))
        || ($target !== null && (!$target || !isset($allowed[$target])))
        || ($source !== null && $source === $target)) {
        throw new DomainException('Ürün ve işlem türünü kontrol et. Depo yetkili olmalı ve transfer depoları farklı olmalı.');
    }
    $amount = quantity(input('quantity'), $type === 'sayim');
    $supplier = $type === 'giris' ? (id('supplier') ?: null) : null;
    $note = field('note', 250, false);

    atomic(function () use ($type, $product, $source, $target, $amount, $supplier, $note, $user) {
        // Her stok işlemi önce ürün satırını kilitler. Aynı ürün için iki değişiklik sıraya girer.
        $unit = query('SELECT unit FROM products WHERE id=? FOR UPDATE', [$product])->fetchColumn();
        if ($unit === false || ($unit === 'adet' && $amount % 1000 !== 0)) {
            throw new DomainException('Ürünü ve miktarı kontrol et. Adet tam sayı olmalı.');
        }
        $current = $source === null ? 0 : (int) query(
            'SELECT quantity FROM stock_balances WHERE warehouse_id=? AND product_id=? FOR UPDATE',
            [$source, $product]
        )->fetchColumn();
        if (in_array($type, ['cikis','transfer'], true) && $current < $amount) {
            throw new DomainException('Yetersiz stok. İşlem yapılmadı.');
        }

        $from = $source;
        $to = $target;
        $counted = null;
        $movementAmount = $amount;
        if ($type === 'sayim') {
            $counted = $amount;
            $movementAmount = abs($amount - $current);
            $from = $amount < $current ? $source : null;
            $to = $amount >= $current ? $source : null;
        }
        if ($source !== null) {
            saveBalance($source, $product, $type === 'sayim' ? $amount : $current - $amount);
        }
        if ($target !== null) {
            $previous = (int) query(
                'SELECT quantity FROM stock_balances WHERE warehouse_id=? AND product_id=? FOR UPDATE',
                [$target, $product]
            )->fetchColumn();
            saveBalance($target, $product, $previous + $amount);
        }
        query(
            'INSERT INTO stock_movements(type,product_id,source_id,target_id,supplier_id,quantity,counted_quantity,user_id,note)
             VALUES (?,?,?,?,?,?,?,?,?)',
            [$type,$product,$from,$to,$supplier,$movementAmount,$counted,$user['id'],$note]
        );
        global $db;
        audit((int) $user['id'], 'Stok işlemi #' . $db->lastInsertId() . ' · ' . $type);
    });
}

function saveBalance(int $warehouse, int $product, int $value): void
{
    if ($value > 999999999) {
        throw new DomainException('Depo bakiyesi izin verilen üst sınırı aşıyor.');
    }
    query(
        'INSERT INTO stock_balances(warehouse_id,product_id,quantity) VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE quantity=?',
        [$warehouse, $product, $value, $value]
    );
}
