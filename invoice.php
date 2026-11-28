<?php
// Factura imprimible (solo para el negocio, requiere sesión)
session_start();
require __DIR__ . '/db.php';
if (empty($_SESSION['auth'])) { http_response_code(403); exit('Acceso denegado'); }
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([$id]); $o = $st->fetch();
if (!$o || $o['invoice_no'] === '') { http_response_code(404); exit('Este pedido aún no tiene factura.'); }
$it = db()->prepare('SELECT * FROM order_items WHERE order_id = ?'); $it->execute([$id]); $items = $it->fetchAll();
$brand = setting('brand_name', '') ?: 'Colmado'; $pct = (float)setting('itbis_pct', '0'); $total = (int)$o['total_cents'];
$base = $pct > 0 ? (int)round($total / (1 + $pct / 100)) : $total; $itbis = $total - $base;
$pay = ['efectivo' => 'Efectivo al recibir', 'transferencia' => 'Transferencia', 'tarjeta' => 'Tarjeta al recibir'][$o['payment']] ?? $o['payment'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Factura <?= e($o['invoice_no']) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#eef0f6;font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;color:#10131f;padding:24px}
.sheet{max-width:720px;margin:0 auto;background:#fff;border:2px solid #10131f;border-radius:16px;padding:32px}
h1{margin:0;font-size:26px}.top{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;border-bottom:2px dashed #c9cfe3;padding-bottom:18px;margin-bottom:18px}
.no{text-align:right}.no b{font-size:20px;display:block}.m{color:#5d647c}
table{width:100%;border-collapse:collapse;margin:14px 0}th,td{padding:8px 6px;border-bottom:1px solid #e3e7f5;text-align:left}th{font-size:13px;color:#5d647c}.n{text-align:right;font-variant-numeric:tabular-nums}
.tot td{border:0}.tot .g td{font-size:19px;font-weight:800;border-top:2px solid #10131f;padding-top:10px}
.fine{margin-top:22px;font-size:13px;color:#5d647c;text-align:center}
.bar{max-width:720px;margin:0 auto 14px;display:flex;gap:10px}.bar a,.bar button{font:700 15px system-ui;border:2px solid #10131f;background:#ffd23f;border-radius:10px;padding:9px 16px;cursor:pointer;text-decoration:none;color:#10131f}
@media print{body{background:#fff;padding:0}.bar{display:none}.sheet{border:0;border-radius:0;padding:0}}
</style></head><body>
<div class="bar"><button onclick="window.print()">Imprimir</button><a href="admin.php?o=<?= $id ?>">← Volver al pedido</a></div>
<div class="sheet">
  <div class="top"><div><h1><?= e($brand) ?></h1><div class="m"><?= e(setting('address')) ?><br><?= setting('rnc') ? 'RNC ' . e(setting('rnc')) . '<br>' : '' ?><?= setting('whatsapp') ? 'WhatsApp ' . e(setting('whatsapp')) : '' ?></div></div>
    <div class="no"><b>Factura <?= e($o['invoice_no']) ?></b><span class="m">Fecha: <?= e($o['invoiced_at']) ?></span><br><span class="m">Pedido: <?= e($o['code']) ?></span></div></div>
  <p><b>Cliente:</b> <?= e($o['customer']) ?><br><b>Teléfono:</b> <?= e($o['phone']) ?><br><b>Entrega:</b> <?= e($o['address']) ?><br><b>Pago:</b> <?= e($pay) ?></p>
  <table><tr><th>Producto</th><th class="n">Cant.</th><th class="n">Precio</th><th class="n">Importe</th></tr>
    <?php foreach ($items as $x): ?><tr><td><?= e($x['name']) ?></td><td class="n"><?= (int)$x['qty'] ?></td><td class="n"><?= e(money((int)$x['price_cents'])) ?></td><td class="n"><?= e(money((int)$x['price_cents'] * (int)$x['qty'])) ?></td></tr><?php endforeach; ?></table>
  <table class="tot"><tr><td class="n">Productos</td><td class="n" style="width:140px"><?= e(money((int)$o['subtotal_cents'])) ?></td></tr>
    <tr><td class="n">Delivery</td><td class="n"><?= e(money((int)$o['delivery_cents'])) ?></td></tr>
    <?php if ($pct > 0): ?><tr><td class="n m">ITBIS incluido (<?= e(rtrim(rtrim(number_format($pct, 2), '0'), '.')) ?>%)</td><td class="n m"><?= e(money($itbis)) ?></td></tr><?php endif; ?>
    <tr class="g"><td class="n">Total</td><td class="n"><?= e(money($total)) ?></td></tr></table>
  <p class="fine">Gracias por su compra.<br>Documento no fiscal: no incluye NCF.</p>
</div></body></html>
