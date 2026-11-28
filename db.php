<?php
// Base de datos SQLite (un solo archivo, sin configurar MySQL)
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    if (!file_exists($dir . '/.htaccess')) file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    $up = __DIR__ . '/uploads';
    if (!is_dir($up)) mkdir($up, 0755, true);
    if (!file_exists($up . '/.htaccess')) file_put_contents($up . '/.htaccess', "<FilesMatch \"\\.(php|phtml|php[0-9]|phar|cgi|pl|py)$\">\nRequire all denied\n</FilesMatch>\nOptions -Indexes -ExecCGI\n");
    $pdo = new PDO('sqlite:' . $dir . '/colmado.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('CREATE TABLE IF NOT EXISTS products (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL, category TEXT DEFAULT "", price_cents INTEGER NOT NULL DEFAULT 0,
        stock INTEGER NOT NULL DEFAULT 0, min_stock INTEGER NOT NULL DEFAULT 0,
        image TEXT DEFAULT "", active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT DEFAULT (datetime(\'now\',\'-4 hours\')))');
    $pdo->exec('CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT UNIQUE NOT NULL,
        customer TEXT NOT NULL, phone TEXT NOT NULL, address TEXT NOT NULL, notes TEXT DEFAULT "",
        payment TEXT DEFAULT "efectivo", status TEXT NOT NULL DEFAULT "nuevo",
        subtotal_cents INTEGER NOT NULL DEFAULT 0, delivery_cents INTEGER NOT NULL DEFAULT 0, total_cents INTEGER NOT NULL DEFAULT 0,
        invoice_no TEXT DEFAULT "", invoiced_at TEXT DEFAULT "",
        courier TEXT DEFAULT "", courier_phone TEXT DEFAULT "",
        ip TEXT DEFAULT "", created_at TEXT DEFAULT (datetime(\'now\',\'-4 hours\')), updated_at TEXT DEFAULT (datetime(\'now\',\'-4 hours\')))');
    $pdo->exec('CREATE TABLE IF NOT EXISTS order_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
        product_id INTEGER, name TEXT NOT NULL, price_cents INTEGER NOT NULL, qty INTEGER NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS stock_moves (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
        delta INTEGER NOT NULL, reason TEXT DEFAULT "", created_at TEXT DEFAULT (datetime(\'now\',\'-4 hours\')))');
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_items_order ON order_items (order_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_status ON orders (status, id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_ip ON orders (ip, created_at)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_moves_product ON stock_moves (product_id, id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_products_active ON products (active, category)');
    return $pdo;
}
function setting(string $k, string $default = ''): string {
    $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return ($v === false || $v === null || $v === '') ? $default : (string)$v;
}
function set_setting(string $k, string $v): void {
    db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')->execute([$k, $v]);
}
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ink(string $hex): string {
    $hex = ltrim($hex, '#');
    if (strlen($hex) !== 6) return '#ffffff';
    [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
    return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#10131f' : '#ffffff';
}
function money(int $cents): string {
    return setting('currency', 'RD$') . ' ' . number_format($cents / 100, 2, '.', ',');
}
function to_cents($v): int {
    $v = str_replace([',', ' '], ['', ''], (string)$v);
    return (int)round(((float)$v) * 100);
}
const STATUS_LABELS = ['nuevo' => 'Recibido', 'facturado' => 'Facturado', 'en_camino' => 'En camino', 'entregado' => 'Entregado', 'cancelado' => 'Cancelado'];
function new_order_code(): string {
    $al = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $c = 'PED-';
        for ($i = 0; $i < 6; $i++) $c .= $al[random_int(0, strlen($al) - 1)];
        $st = db()->prepare('SELECT 1 FROM orders WHERE code = ?'); $st->execute([$c]);
    } while ($st->fetchColumn());
    return $c;
}
// Devuelve el catálogo activo para la tienda
function catalog(): array {
    $rows = db()->query('SELECT id, name, category, price_cents, stock, image FROM products WHERE active = 1 ORDER BY category, name')->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['price_cents'] = (int)$r['price_cents']; $r['stock'] = (int)$r['stock']; $r['image'] = $r['image'] ? 'uploads/' . $r['image'] : ''; }
    return $rows;
}
// Devuelve stock al inventario (cancelaciones)
function restore_stock(PDO $pdo, int $orderId, string $code): void {
    $it = $pdo->prepare('SELECT product_id, qty FROM order_items WHERE order_id = ?'); $it->execute([$orderId]);
    foreach ($it->fetchAll() as $x) {
        if (!$x['product_id']) continue;
        $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?')->execute([$x['qty'], $x['product_id']]);
        $pdo->prepare('INSERT INTO stock_moves (product_id, delta, reason) VALUES (?,?,?)')->execute([$x['product_id'], $x['qty'], 'cancelación ' . $code]);
    }
}
