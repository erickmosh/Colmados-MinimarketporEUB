<?php
// API pública: crear pedido y consultar estado
session_start();
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out(array $a, int $code = 200): never { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

$action = $_GET['action'] ?? '';

if ($action === 'catalog') { out(catalog()); }

if ($action === 'status') {
    $code = strtoupper(trim($_GET['code'] ?? ''));
    if (!preg_match('/^[A-Z0-9\-]{4,20}$/', $code)) out(['found' => false]);
    $st = db()->prepare('SELECT id, code, status, total_cents, courier, created_at, updated_at, invoice_no FROM orders WHERE code = ?');
    $st->execute([$code]); $o = $st->fetch();
    if (!$o) out(['found' => false]);
    $it = db()->prepare('SELECT name, qty, price_cents FROM order_items WHERE order_id = ?'); $it->execute([$o['id']]);
    out(['found' => true, 'code' => $o['code'], 'status' => $o['status'], 'label' => STATUS_LABELS[$o['status']] ?? $o['status'],
         'total_cents' => (int)$o['total_cents'], 'courier' => $o['courier'], 'created_at' => $o['created_at'], 'updated_at' => $o['updated_at'],
         'invoiced' => $o['invoice_no'] !== '', 'items' => $it->fetchAll()]);
}

if ($action === 'order' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) out(['ok' => false, 'error' => 'Solicitud inválida.'], 400);
    if (!hash_equals($_SESSION['shop_token'] ?? '-', (string)($in['token'] ?? ''))) out(['ok' => false, 'error' => 'Sesión vencida. Recarga la página e intenta de nuevo.'], 400);
    if (!empty($in['website'])) out(['ok' => true, 'code' => 'PED-XXXXXX', 'total_cents' => 0]); // honeypot para bots

    $customer = trim((string)($in['customer'] ?? '')); $phone = preg_replace('/[^\d+]/', '', (string)($in['phone'] ?? ''));
    $address = trim((string)($in['address'] ?? '')); $notes = mb_substr(trim((string)($in['notes'] ?? '')), 0, 300);
    $payment = in_array($in['payment'] ?? '', ['efectivo', 'transferencia', 'tarjeta'], true) ? $in['payment'] : 'efectivo';
    if (mb_strlen($customer) < 2 || mb_strlen($customer) > 80) out(['ok' => false, 'error' => 'Escribe tu nombre.']);
    if (strlen(preg_replace('/\D/', '', $phone)) < 7 || strlen($phone) > 16) out(['ok' => false, 'error' => 'Escribe un teléfono válido.']);
    if (mb_strlen($address) < 5 || mb_strlen($address) > 200) out(['ok' => false, 'error' => 'Escribe tu dirección completa.']);
    $items = $in['items'] ?? [];
    if (!is_array($items) || !count($items) || count($items) > 60) out(['ok' => false, 'error' => 'Tu carrito está vacío.']);

    $pdo = db();
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
    $c = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE ip = ? AND created_at > datetime('now','-5 hours')"); $c->execute([$ip]);
    if ((int)$c->fetchColumn() >= 8) out(['ok' => false, 'error' => 'Has enviado muchos pedidos. Intenta más tarde o escríbenos por WhatsApp.'], 429);

    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $sub = 0; $lines = [];
        foreach ($items as $x) {
            $pid = (int)($x['id'] ?? 0); $qty = (int)($x['qty'] ?? 0);
            if ($pid < 1 || $qty < 1 || $qty > 99) throw new RuntimeException('Cantidad inválida.');
            $p = $pdo->prepare('SELECT id, name, price_cents, stock FROM products WHERE id = ? AND active = 1'); $p->execute([$pid]); $p = $p->fetch();
            if (!$p) throw new RuntimeException('Un producto ya no está disponible.');
            if ((int)$p['stock'] < $qty) throw new RuntimeException('De "' . $p['name'] . '" solo quedan ' . (int)$p['stock'] . '.');
            $sub += (int)$p['price_cents'] * $qty; $lines[] = [$p, $qty];
        }
        $min = to_cents(setting('min_order', '0'));
        if ($sub < $min) throw new RuntimeException('El pedido mínimo es ' . money($min) . '.');
        $fee = to_cents(setting('delivery_fee', '0')); $free = to_cents(setting('free_delivery_over', '0'));
        if ($free > 0 && $sub >= $free) $fee = 0;
        $code = new_order_code();
        $pdo->prepare('INSERT INTO orders (code, customer, phone, address, notes, payment, subtotal_cents, delivery_cents, total_cents, ip) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$code, $customer, $phone, $address, $notes, $payment, $sub, $fee, $sub + $fee, $ip]);
        $oid = (int)$pdo->lastInsertId();
        foreach ($lines as [$p, $qty]) {
            $pdo->prepare('INSERT INTO order_items (order_id, product_id, name, price_cents, qty) VALUES (?,?,?,?,?)')->execute([$oid, $p['id'], $p['name'], $p['price_cents'], $qty]);
            $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?')->execute([$qty, $p['id']]);
            $pdo->prepare('INSERT INTO stock_moves (product_id, delta, reason) VALUES (?,?,?)')->execute([$p['id'], -$qty, 'venta ' . $code]);
        }
        $pdo->exec('COMMIT');
        out(['ok' => true, 'code' => $code, 'total_cents' => $sub + $fee, 'delivery_cents' => $fee]);
    } catch (RuntimeException $ex) {
        $pdo->exec('ROLLBACK'); out(['ok' => false, 'error' => $ex->getMessage()]);
    } catch (Throwable $ex) {
        $pdo->exec('ROLLBACK'); out(['ok' => false, 'error' => 'No pudimos guardar el pedido. Intenta de nuevo.'], 500);
    }
}
out(['error' => 'Acción no válida'], 400);
