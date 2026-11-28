<?php
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
require __DIR__ . '/db.php';
$_SESSION['shop_token'] ??= bin2hex(random_bytes(16));
$brand      = setting('brand_name', '');
$accent     = preg_match('/^#[0-9a-fA-F]{6}$/', setting('accent', '#2338f0')) ? setting('accent', '#2338f0') : '#2338f0';
$logo       = setting('logo_url', '');
$wa         = preg_replace('/\D/', '', setting('whatsapp', ''));
$footer     = setting('footer', 'Realizado por ErickUB');
$hero_title = setting('hero_title', 'Tu colmado, ahora a un toque.');
$hero_text  = setting('hero_text', 'Escoge lo que necesitas, envía tu pedido y te lo llevamos hasta la puerta. Sin llamadas ni filas.');
$hours      = setting('hours', 'Todos los días, de 8:00 am a 10:00 pm');
$address    = setting('address', 'Pregúntanos por WhatsApp y te damos la dirección.');
$fee = to_cents(setting('delivery_fee', '0')); $min = to_cents(setting('min_order', '0')); $free = to_cents(setting('free_delivery_over', '0'));
$delivery_txt = ($fee > 0 ? 'Envío ' . money($fee) : 'Envío gratis') . ($min > 0 ? '. Pedido mínimo ' . money($min) : '') . ($free > 0 && $fee > 0 ? '. Gratis desde ' . money($free) : '') . '.';
$cfg = ['currency' => setting('currency', 'RD$'), 'delivery_cents' => $fee, 'free_over_cents' => $free, 'min_cents' => $min, 'wa' => $wa, 'token' => $_SESSION['shop_token']];
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?= e($accent) ?>">
<title><?= e($brand ?: 'Colmado en línea') ?> · Haz tu pedido</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&family=Figtree:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/shop.css">
<style>:root{--brand:<?= e($accent) ?>;--brand-ink:<?= ink($accent) ?>}</style>
</head>
<body>
<header class="s-head"><div class="s-in">
  <a class="s-logo" href="#inicio"><?php if ($logo): ?><img src="<?= e($logo) ?>" alt="<?= e($brand ?: 'Logo') ?>"><?php else: ?><span class="s-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l2-5h14l2 5"/><path d="M4 9v11h16V9"/><path d="M9 20v-6h6v6"/></svg></span><span><?= e($brand ?: 'Colmado en línea') ?></span><?php endif; ?></a>
  <nav class="s-nav" aria-label="Principal"><a href="#productos">Productos</a><a href="#como">Cómo pedir</a><a href="#seguimiento">Seguir pedido</a></nav>
  <button class="s-cartbtn" id="s-open" aria-label="Abrir carrito">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.4 11h11l2-8H6"/><circle cx="9" cy="19.5" r="1.5"/><circle cx="17" cy="19.5" r="1.5"/></svg>
    <span class="s-tot" id="s-tot"><?= e(money(0)) ?></span><span class="s-count" id="s-cnt">0</span>
  </button>
</div></header>

<main id="inicio">
<section class="s-hero"><div class="s-in">
  <div>
    <h1><?= e($hero_title) ?></h1>
    <p class="s-sub"><?= e($hero_text) ?></p>
    <div class="s-ctas"><a class="s-btn y" href="#productos">Ver productos</a><a class="s-btn g" href="#seguimiento">Seguir mi pedido</a></div>
  </div>
  <div class="s-win">
    <img src="assets/moto.gif" alt="Animación de un repartidor en moto llevando un pedido desde el colmado hasta una casa" width="440" height="322">
    <span class="s-tag a">Sin salir de casa</span><span class="s-tag b">Delivery a tu puerta</span>
  </div>
</div></section>
<div class="s-ticker" aria-hidden="true"><div>
  <span>Bebidas</span><span>Víveres</span><span>Snacks</span><span>Lácteos</span><span>Limpieza</span><span>Pan y más</span><span>Cuidado personal</span>
  <span>Bebidas</span><span>Víveres</span><span>Snacks</span><span>Lácteos</span><span>Limpieza</span><span>Pan y más</span><span>Cuidado personal</span>
</div></div>

<section class="s-sec w" id="como"><div class="s-in s-how">
  <div class="s-win"><img src="assets/carrito.gif" alt="Animación de una cesta llenándose de productos y un aviso de pedido enviado" width="440" height="322" loading="lazy"></div>
  <div>
    <h2>Pedir es así de fácil.</h2>
    <ol class="s-steps">
      <li><div><h3>Escoge lo que necesitas</h3><p>Toca "Agregar" en cada producto. Ves el precio y si hay en existencia.</p></div></li>
      <li><div><h3>Envía tu pedido</h3><p>Escribe tu nombre, teléfono y dirección. Sin crear cuenta.</p></div></li>
      <li><div><h3>Lo preparamos y facturamos</h3><p>El colmado recibe tu pedido al instante y lo factura.</p></div></li>
      <li><div><h3>Te llega con delivery</h3><p>Sigues el estado con tu código hasta que toque tu puerta.</p></div></li>
    </ol>
  </div>
</div></section>

<section class="s-sec" id="productos"><div class="s-in">
  <h2>Lo que tenemos hoy</h2>
  <p class="s-lead">Busca por nombre o filtra por categoría. Los precios y las cantidades están al día.</p>
  <div class="s-bar"><div class="s-tools">
    <label class="s-search"><span class="s-sr">Buscar producto</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg><input id="s-q" type="search" placeholder="Buscar producto…" autocomplete="off"></label>
    <div class="s-chips" id="s-chips" role="group" aria-label="Categorías"></div>
  </div></div>
  <div class="s-grid" id="s-grid"></div>
</div></section>

<section class="s-sec s-track" id="seguimiento"><div class="s-in">
  <h2>¿Dónde va tu pedido?</h2>
  <p class="s-lead">Escribe el código que te dimos al enviarlo.</p>
  <form class="s-tform" id="s-tf" autocomplete="off"><input id="s-tc" placeholder="Código del pedido" maxlength="20" aria-label="Código del pedido" required><button class="s-btn y" type="submit">Ver estado</button></form>
  <div id="s-tout" aria-live="polite"></div>
</div></section>

<section class="s-sec w"><div class="s-in">
  <h2>Datos del colmado</h2>
  <div class="s-info">
    <div><h3>Horario</h3><p><?= e($hours) ?></p></div>
    <div><h3>Dónde estamos</h3><p><?= e($address) ?></p></div>
    <div><h3>Delivery</h3><p><?= e($delivery_txt) ?></p></div>
  </div>
</div></section>
</main>

<footer class="s-foot"><div class="s-in"><span><?= e($footer) ?></span><span><?php if ($wa): ?><a href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a> &nbsp; <?php endif; ?><a href="admin.php">Acceso negocio</a></span></div></footer>

<button class="s-fab" id="s-fab" aria-label="Abrir carrito"><svg viewBox="0 0 24 24" fill="none" stroke="#10131f" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.4 11h11l2-8H6"/><circle cx="9" cy="19.5" r="1.5"/><circle cx="17" cy="19.5" r="1.5"/></svg><span class="s-count" id="s-cnt2">0</span></button>
<div class="s-ov" id="s-ov"></div>
<aside class="s-dr" id="s-dr" role="dialog" aria-modal="true" aria-label="Tu pedido" aria-hidden="true">
  <div class="s-dh"><h3>Tu pedido</h3><button class="s-x" id="s-close" aria-label="Cerrar">×</button></div>
  <div class="s-db" id="s-db"></div>
  <div class="s-df" id="s-df"></div>
</aside>
<div class="s-toast" id="s-toast" role="status"></div>

<script>window.CFG = <?= json_encode($cfg, $flags) ?>; window.CATALOG = <?= json_encode(catalog(), $flags) ?>;</script>
<script src="assets/shop.js"></script>
</body>
</html>
