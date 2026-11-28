<?php
// Panel del negocio: pedidos, facturas, delivery, productos e inventario
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
require __DIR__ . '/db.php';

function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function check(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('Token inválido, recarga la página.'); } }
function go(string $to, string $msg = '', bool $err = false): never { if ($msg) $_SESSION['flash'] = [$msg, $err]; header('Location: ' . $to); exit; }
function wa_phone(string $p): string { $d = preg_replace('/\D/', '', $p); return strlen($d) === 10 ? '1' . $d : $d; }
function hid(string $action, array $extra = []): string {
    $h = '<input type="hidden" name="csrf" value="' . csrf() . '"><input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h;
}
function save_upload(array $f): ?string {
    if (empty($f['tmp_name']) || ($f['error'] ?? 0) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 4 * 1024 * 1024) throw new RuntimeException('La foto debe pesar menos de 4 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($f['tmp_name'])) throw new RuntimeException('Usa una foto JPG, PNG o WebP.');
    if (function_exists('imagecreatetruecolor')) {
        $src = false;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) $src = @imagecreatefromjpeg($f['tmp_name']);
        elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) $src = @imagecreatefrompng($f['tmp_name']);
        elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) $src = @imagecreatefromwebp($f['tmp_name']);
        if ($src) {
            $w = imagesx($src); $h = imagesy($src); $sc = min(1, 900 / max($w, $h));
            $nw = max(1, (int)round($w * $sc)); $nh = max(1, (int)round($h * $sc));
            $dst = imagecreatetruecolor($nw, $nh);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $name = bin2hex(random_bytes(8)) . '.jpg';
            imagejpeg($dst, __DIR__ . '/uploads/' . $name, 82);
            return $name;
        }
    }
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/uploads/' . $name)) throw new RuntimeException('No se pudo guardar la foto.');
    return $name;
}
function drop_image(?string $name): void {
    if ($name && preg_match('/^[a-f0-9]{16}\.(jpg|png|webp)$/', $name) && is_file(__DIR__ . '/uploads/' . $name)) @unlink(__DIR__ . '/uploads/' . $name);
}

$brand  = setting('brand_name', '') ?: 'Mi colmado';
$accent = preg_match('/^#[0-9a-fA-F]{6}$/', setting('accent', '#2338f0')) ? setting('accent', '#2338f0') : '#2338f0';

function page_open(string $t, string $accent, string $nav = '', int $lastId = 0, int $nuevos = 0): void { global $brand; ?>
<!doctype html><html lang="es"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?= e($t) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&family=Figtree:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/admin.css"><style>:root{--brand:<?= e($accent) ?>;--brand-ink:<?= ink($accent) ?>}</style></head><body>
<?php if ($nav): ?>
<header class="top"><div class="in">
  <strong class="logo"><?= e($brand) ?></strong>
  <nav>
    <a href="admin.php" class="<?= $nav === 'pedidos' ? 'on' : '' ?>">Pedidos<?php if ($nuevos): ?> <span class="dot"><?= $nuevos ?></span><?php endif; ?></a>
    <a href="admin.php?v=productos" class="<?= $nav === 'productos' ? 'on' : '' ?>">Productos</a>
    <a href="admin.php?v=ajustes" class="<?= $nav === 'ajustes' ? 'on' : '' ?>">Ajustes</a>
  </nav>
  <span class="sp"></span><a href="index.php" target="_blank" rel="noopener" class="lnk">Ver tienda</a><a href="admin.php?logout=1" class="lnk">Salir</a>
</div></header>
<div id="alert" class="alert" hidden><span>Llegó un pedido nuevo.</span><a class="btn sm" href="admin.php?f=nuevo">Ver pedidos</a></div>
<?php endif; ?>
<main class="in main"><?php }
function page_close(int $lastId = 0): void { ?>
<p class="foot">Realizado por ErickUB</p></main>
<?php if ($lastId >= 0 && isset($_SESSION['auth'])): ?>
<script>
(function(){var last=<?= (int)$lastId ?>,a=document.getElementById('alert');if(!a)return;
function beep(){try{var c=new (window.AudioContext||window.webkitAudioContext)(),o=c.createOscillator(),g=c.createGain();o.connect(g);g.connect(c.destination);o.frequency.value=880;g.gain.value=.15;o.start();setTimeout(function(){o.frequency.value=1175},160);setTimeout(function(){o.stop();c.close()},360)}catch(e){}}
function poll(){fetch('admin.php?poll=1&since='+last,{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(d){if(d.new>0){a.hidden=false;a.querySelector('span').textContent=d.new===1?'Llegó un pedido nuevo.':'Llegaron '+d.new+' pedidos nuevos.';document.title='(!) '+document.title.replace(/^\(!\) /,'');if(d.max>last){beep();last=d.max}}}).catch(function(){})}
setInterval(poll,15000);})();
</script>
<?php endif; ?></body></html><?php }

/* ---------- Poll (aviso de pedidos nuevos) ---------- */
if (isset($_GET['poll'])) {
    header('Content-Type: application/json'); header('Cache-Control: no-store');
    if (empty($_SESSION['auth'])) { echo json_encode(['new' => 0, 'max' => 0]); exit; }
    $since = (int)($_GET['since'] ?? 0); $pdo = db();
    $st = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE id > ? AND status = 'nuevo'"); $st->execute([$since]);
    echo json_encode(['new' => (int)$st->fetchColumn(), 'max' => (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM orders')->fetchColumn()]); exit;
}

/* ---------- Primera vez / login ---------- */
if (!setting('admin_hash')) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check(); $p = $_POST['pass'] ?? '';
        if (strlen($p) < 8) $err = 'Usa al menos 8 caracteres.';
        else { set_setting('admin_hash', password_hash($p, PASSWORD_DEFAULT)); session_regenerate_id(true); $_SESSION['auth'] = true; go('admin.php', 'Contraseña creada. ¡Bienvenido!'); }
    }
    page_open('Configurar', $accent, '', -1); ?>
    <section class="narrow"><h1>Crea tu contraseña</h1><p class="lead">Es la primera vez que entras. Esta clave protege el panel del negocio.</p>
    <form method="post" class="card stack"><?= hid('setup') ?>
      <?php if ($err): ?><div class="flash err"><?= e($err) ?></div><?php endif; ?>
      <label>Contraseña<input type="password" name="pass" minlength="8" required></label><button class="btn">Guardar y entrar</button></form></section>
    <?php page_close(-1); exit;
}
if (isset($_GET['logout'])) { session_destroy(); header('Location: admin.php'); exit; }
if (empty($_SESSION['auth'])) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check();
        if (password_verify($_POST['pass'] ?? '', setting('admin_hash'))) { session_regenerate_id(true); $_SESSION['auth'] = true; go('admin.php'); }
        sleep(1); $err = 'Contraseña incorrecta.';
    }
    page_open('Entrar', $accent, '', -1); ?>
    <section class="narrow"><h1>Acceso al negocio</h1><p class="lead"><?= e($brand) ?>. Entra para ver los pedidos y manejar tu inventario.</p>
    <form method="post" class="card stack"><?= hid('login') ?>
      <?php if ($err): ?><div class="flash err"><?= e($err) ?></div><?php endif; ?>
      <label>Contraseña<input type="password" name="pass" required autofocus></label><button class="btn">Entrar</button></form></section>
    <?php page_close(-1); exit;
}

/* ---------- Acciones ---------- */
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check(); $a = $_POST['action'] ?? '';

    if ($a === 'save_product') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? ''); $cat = trim($_POST['category'] ?? '');
        $price = max(0, to_cents($_POST['price'] ?? 0)); $stock = max(0, (int)($_POST['stock'] ?? 0)); $min = max(0, (int)($_POST['min_stock'] ?? 0));
        $active = isset($_POST['active']) ? 1 : 0;
        if ($name === '' || mb_strlen($name) > 80) go('admin.php?v=producto' . ($id ? '&p=' . $id : ''), 'Escribe el nombre del producto.', true);
        try { $new = save_upload($_FILES['photo'] ?? []); } catch (RuntimeException $ex) { go('admin.php?v=producto' . ($id ? '&p=' . $id : ''), $ex->getMessage(), true); }
        if ($id) {
            $old = $pdo->prepare('SELECT stock, image FROM products WHERE id = ?'); $old->execute([$id]); $old = $old->fetch();
            if (!$old) go('admin.php?v=productos', 'Producto no encontrado.', true);
            $img = $old['image'];
            if ($new) { drop_image($img); $img = $new; } elseif (!empty($_POST['remove_photo'])) { drop_image($img); $img = ''; }
            $pdo->prepare('UPDATE products SET name=?, category=?, price_cents=?, stock=?, min_stock=?, image=?, active=? WHERE id=?')->execute([$name, $cat, $price, $stock, $min, $img, $active, $id]);
            if ($stock !== (int)$old['stock']) $pdo->prepare('INSERT INTO stock_moves (product_id, delta, reason) VALUES (?,?,?)')->execute([$id, $stock - (int)$old['stock'], 'ajuste manual']);
            go('admin.php?v=productos', 'Producto actualizado.');
        }
        $pdo->prepare('INSERT INTO products (name, category, price_cents, stock, min_stock, image, active) VALUES (?,?,?,?,?,?,?)')->execute([$name, $cat, $price, $stock, $min, $new ?: '', $active]);
        $pid = (int)$pdo->lastInsertId();
        if ($stock > 0) $pdo->prepare('INSERT INTO stock_moves (product_id, delta, reason) VALUES (?,?,?)')->execute([$pid, $stock, 'inventario inicial']);
        go('admin.php?v=productos', 'Producto agregado.');
    }
    if ($a === 'adjust_stock') {
        $id = (int)($_POST['id'] ?? 0); $d = (int)($_POST['delta'] ?? 0);
        $reasons = ['compra' => 'compra / entrada', 'merma' => 'merma o daño', 'ajuste' => 'ajuste de conteo'];
        $why = $reasons[$_POST['reason'] ?? ''] ?? 'ajuste';
        $cur = $pdo->prepare('SELECT stock FROM products WHERE id = ?'); $cur->execute([$id]); $cur = $cur->fetchColumn();
        if ($cur === false || $d === 0) go('admin.php?v=productos', 'Escribe una cantidad distinta de cero.', true);
        if ($cur + $d < 0) go('admin.php?v=productos', 'No puede quedar en negativo (hay ' . $cur . ').', true);
        $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?')->execute([$d, $id]);
        $pdo->prepare('INSERT INTO stock_moves (product_id, delta, reason) VALUES (?,?,?)')->execute([$id, $d, $why]);
        go('admin.php?v=productos', 'Inventario actualizado.');
    }
    if ($a === 'del_product') {
        $id = (int)($_POST['id'] ?? 0); $im = $pdo->prepare('SELECT image FROM products WHERE id = ?'); $im->execute([$id]); drop_image($im->fetchColumn() ?: '');
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]); go('admin.php?v=productos', 'Producto eliminado.');
    }
    if ($a === 'order_status') {
        $id = (int)($_POST['id'] ?? 0); $to = $_POST['to'] ?? '';
        $o = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $o->execute([$id]); $o = $o->fetch();
        if (!$o) go('admin.php', 'Pedido no encontrado.', true);
        $allowed = ['nuevo' => ['facturado', 'en_camino', 'cancelado'], 'facturado' => ['en_camino', 'entregado', 'cancelado'], 'en_camino' => ['entregado', 'cancelado']];
        if (!in_array($to, $allowed[$o['status']] ?? [], true)) go('admin.php?o=' . $id, 'Ese cambio no es posible.', true);
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if (in_array($to, ['facturado', 'en_camino'], true) && $o['invoice_no'] === '') {
                $seq = (int)setting('invoice_seq', '0') + 1; set_setting('invoice_seq', (string)$seq);
                $pdo->prepare("UPDATE orders SET invoice_no = ?, invoiced_at = datetime('now','-4 hours') WHERE id = ?")->execute(['FAC-' . str_pad((string)$seq, 6, '0', STR_PAD_LEFT), $id]);
            }
            if ($to === 'en_camino') {
                $c = trim($_POST['courier'] ?? ''); if ($c === '') throw new RuntimeException('Escribe el nombre del repartidor.');
                $pdo->prepare('UPDATE orders SET courier = ?, courier_phone = ? WHERE id = ?')->execute([mb_substr($c, 0, 60), mb_substr(trim($_POST['courier_phone'] ?? ''), 0, 20), $id]);
            }
            if ($to === 'cancelado') restore_stock($pdo, $id, $o['code']);
            $pdo->prepare("UPDATE orders SET status = ?, updated_at = datetime('now','-4 hours') WHERE id = ?")->execute([$to, $id]);
            $pdo->exec('COMMIT');
        } catch (RuntimeException $ex) { $pdo->exec('ROLLBACK'); go('admin.php?o=' . $id, $ex->getMessage(), true); }
        go('admin.php?o=' . $id, 'Pedido ' . strtolower(STATUS_LABELS[$to]) . '.');
    }
    if ($a === 'save_settings') {
        $col = trim($_POST['accent'] ?? ''); if (!preg_match('/^#[0-9a-fA-F]{6}$/', $col)) $col = '#2338f0';
        $logo = trim($_POST['logo_url'] ?? ''); if ($logo !== '' && !preg_match('#^(https://|/|assets/|uploads/)#', $logo)) $logo = '';
        foreach (['brand_name', 'whatsapp', 'address', 'hours', 'hero_title', 'hero_text', 'footer', 'rnc', 'currency'] as $k) set_setting($k, trim($_POST[$k] ?? ''));
        foreach (['delivery_fee', 'min_order', 'free_delivery_over'] as $k) set_setting($k, (string)max(0, (float)str_replace(',', '', $_POST[$k] ?? '0')));
        set_setting('itbis_pct', (string)min(30, max(0, (float)($_POST['itbis_pct'] ?? 0))));
        set_setting('accent', $col); set_setting('logo_url', $logo);
        if (strlen($_POST['new_pass'] ?? '') >= 8) set_setting('admin_hash', password_hash($_POST['new_pass'], PASSWORD_DEFAULT));
        go('admin.php?v=ajustes', 'Ajustes guardados.');
    }
}

/* ---------- Vistas ---------- */
$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
$view = $_GET['v'] ?? ''; $oid = (int)($_GET['o'] ?? 0);
$lastId = (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM orders')->fetchColumn();
$nuevos = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'nuevo'")->fetchColumn();
$nav = ($view === 'productos' || $view === 'producto') ? 'productos' : ($view === 'ajustes' ? 'ajustes' : 'pedidos');
page_open('Panel · ' . $brand, $accent, $nav, $lastId, $nuevos);
if ($flash) echo '<div class="flash ' . ($flash[1] ? 'err' : '') . '">' . e($flash[0]) . '</div>';

/* ===== Ajustes ===== */
if ($view === 'ajustes'): ?>
  <h1>Ajustes</h1>
  <form method="post" class="card stack"><?= hid('save_settings') ?>
    <div class="grid g2">
      <label>Nombre del negocio<input name="brand_name" value="<?= e(setting('brand_name')) ?>" placeholder="Colmado Don Pepe"></label>
      <label>Color principal<input type="color" name="accent" value="<?= e($accent) ?>" class="color"></label>
      <label>Logo (https://… o uploads/logo.png)<input name="logo_url" value="<?= e(setting('logo_url')) ?>"></label>
      <label>WhatsApp con código de país<input name="whatsapp" value="<?= e(setting('whatsapp')) ?>" placeholder="18091234567"></label>
      <label>Titular de la página<input name="hero_title" value="<?= e(setting('hero_title')) ?>" placeholder="Tu colmado, ahora a un toque."></label>
      <label>Texto debajo del titular<input name="hero_text" value="<?= e(setting('hero_text')) ?>"></label>
      <label>Dirección<input name="address" value="<?= e(setting('address')) ?>"></label>
      <label>Horario<input name="hours" value="<?= e(setting('hours')) ?>" placeholder="Todos los días, de 8:00 am a 10:00 pm"></label>
    </div>
    <h2>Delivery y factura</h2>
    <div class="grid g3">
      <label>Costo del delivery<input name="delivery_fee" inputmode="decimal" value="<?= e(setting('delivery_fee', '0')) ?>"></label>
      <label>Pedido mínimo<input name="min_order" inputmode="decimal" value="<?= e(setting('min_order', '0')) ?>"></label>
      <label>Delivery gratis desde (0 = nunca)<input name="free_delivery_over" inputmode="decimal" value="<?= e(setting('free_delivery_over', '0')) ?>"></label>
      <label>Moneda<input name="currency" value="<?= e(setting('currency', 'RD$')) ?>"></label>
      <label>ITBIS incluido en precios (%)<input name="itbis_pct" inputmode="decimal" value="<?= e(setting('itbis_pct', '0')) ?>"></label>
      <label>RNC del negocio (opcional)<input name="rnc" value="<?= e(setting('rnc')) ?>"></label>
    </div>
    <label>Texto del pie<input name="footer" value="<?= e(setting('footer', 'Realizado por ErickUB')) ?>"></label>
    <label>Nueva contraseña (vacío = no cambiar)<input type="password" name="new_pass" minlength="8"></label>
    <button class="btn">Guardar ajustes</button>
  </form>

<?php /* ===== Productos ===== */ elseif ($view === 'productos'):
  $rows = $pdo->query('SELECT * FROM products ORDER BY category, name')->fetchAll(); ?>
  <div class="row"><h1>Productos e inventario</h1><a class="btn" href="admin.php?v=producto">+ Nuevo producto</a></div>
  <div class="card"><div class="tw"><table>
    <tr><th></th><th>Producto</th><th>Precio</th><th>En existencia</th><th>Mover inventario</th><th></th></tr>
    <?php foreach ($rows as $r): $low = (int)$r['stock'] <= (int)$r['min_stock']; ?>
    <tr class="<?= $r['active'] ? '' : 'off' ?>">
      <td><span class="th"><?php if ($r['image']): ?><img src="uploads/<?= e($r['image']) ?>" alt=""><?php else: ?><?= e(mb_strtoupper(mb_substr($r['name'], 0, 1))) ?><?php endif; ?></span></td>
      <td><b><?= e($r['name']) ?></b><br><span class="small"><?= e($r['category']) ?><?= $r['active'] ? '' : ' · oculto' ?></span></td>
      <td class="num"><?= e(money((int)$r['price_cents'])) ?></td>
      <td class="num"><span class="pill <?= (int)$r['stock'] === 0 ? 'bad' : ($low ? 'warn' : 'ok') ?>"><?= (int)$r['stock'] ?></span><?php if ($low): ?><br><span class="small">mínimo <?= (int)$r['min_stock'] ?></span><?php endif; ?></td>
      <td><form method="post" class="inl"><?= hid('adjust_stock', ['id' => $r['id']]) ?><input name="delta" type="number" step="1" placeholder="+10 / -2" required aria-label="Cantidad"><select name="reason" aria-label="Motivo"><option value="compra">Compra</option><option value="merma">Merma</option><option value="ajuste">Ajuste</option></select><button class="btn sm">Aplicar</button></form></td>
      <td><a class="btn ghost sm" href="admin.php?v=producto&p=<?= (int)$r['id'] ?>">Editar</a></td>
    </tr>
    <?php endforeach; if (!$rows) echo '<tr><td colspan="6" class="small">Aún no hay productos. Agrega el primero.</td></tr>'; ?>
  </table></div></div>

<?php /* ===== Producto (nuevo / editar) ===== */ elseif ($view === 'producto'):
  $pid = (int)($_GET['p'] ?? 0); $p = ['id' => 0, 'name' => '', 'category' => '', 'price_cents' => 0, 'stock' => 0, 'min_stock' => 5, 'image' => '', 'active' => 1];
  if ($pid) { $st = $pdo->prepare('SELECT * FROM products WHERE id = ?'); $st->execute([$pid]); $p = $st->fetch() ?: $p; }
  $cats = $pdo->query("SELECT DISTINCT category FROM products WHERE category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN); ?>
  <div class="row"><h1><?= $p['id'] ? 'Editar producto' : 'Nuevo producto' ?></h1><a class="btn ghost" href="admin.php?v=productos">← Volver</a></div>
  <form method="post" enctype="multipart/form-data" class="card stack"><?= hid('save_product', ['id' => $p['id']]) ?>
    <div class="grid g2">
      <label>Nombre<input name="name" value="<?= e($p['name']) ?>" required maxlength="80"></label>
      <label>Categoría<input name="category" list="cats" value="<?= e($p['category']) ?>" placeholder="Bebidas, Víveres, Snacks…"></label>
      <datalist id="cats"><?php foreach ($cats as $c) echo '<option value="' . e($c) . '">'; ?></datalist>
      <label>Precio de venta<input name="price" inputmode="decimal" value="<?= $p['id'] ? e(number_format($p['price_cents'] / 100, 2, '.', '')) : '' ?>" required></label>
      <label>Cantidad en existencia<input name="stock" type="number" min="0" step="1" value="<?= (int)$p['stock'] ?>"></label>
      <label>Avisar cuando queden (mínimo)<input name="min_stock" type="number" min="0" step="1" value="<?= (int)$p['min_stock'] ?>"></label>
      <label>Foto del producto<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
    </div>
    <?php if ($p['image']): ?><div class="row l"><img class="big" src="uploads/<?= e($p['image']) ?>" alt=""><label class="chk"><input type="checkbox" name="remove_photo" value="1"> Quitar foto actual</label></div><?php endif; ?>
    <label class="chk"><input type="checkbox" name="active" value="1" <?= $p['active'] ? 'checked' : '' ?>> Visible en la tienda</label>
    <div class="row l"><button class="btn">Guardar producto</button></div>
  </form>
  <?php if ($p['id']):
    $mv = $pdo->prepare('SELECT * FROM stock_moves WHERE product_id = ? ORDER BY id DESC LIMIT 15'); $mv->execute([$p['id']]); $mv = $mv->fetchAll(); ?>
    <h2>Últimos movimientos</h2>
    <div class="card"><div class="tw"><table><tr><th>Fecha</th><th>Cambio</th><th>Motivo</th></tr>
      <?php foreach ($mv as $m): ?><tr><td><?= e($m['created_at']) ?></td><td class="num"><b><?= $m['delta'] > 0 ? '+' : '' ?><?= (int)$m['delta'] ?></b></td><td><?= e($m['reason']) ?></td></tr><?php endforeach; if (!$mv) echo '<tr><td colspan="3" class="small">Sin movimientos.</td></tr>'; ?></table></div></div>
    <form method="post" onsubmit="return confirm('¿Eliminar este producto? Los pedidos anteriores se conservan.')" style="margin-top:14px"><?= hid('del_product', ['id' => $p['id']]) ?><button class="btn danger">Eliminar producto</button></form>
  <?php endif; ?>

<?php /* ===== Detalle de pedido ===== */ elseif ($oid):
  $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([$oid]); $o = $st->fetch();
  if (!$o) { echo '<p>Pedido no encontrado.</p>'; }
  else {
    $it = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?'); $it->execute([$oid]); $items = $it->fetchAll();
    $label = STATUS_LABELS[$o['status']] ?? $o['status'];
    $msgs = ['nuevo' => 'recibimos tu pedido ' . $o['code'] . '. Ya lo estamos preparando.', 'facturado' => 'tu pedido ' . $o['code'] . ' fue facturado (' . $o['invoice_no'] . '). Total: ' . money((int)$o['total_cents']) . '.',
             'en_camino' => 'tu pedido ' . $o['code'] . ' va en camino con ' . $o['courier'] . '.', 'entregado' => 'gracias por tu compra. Pedido ' . $o['code'] . ' entregado.', 'cancelado' => 'tu pedido ' . $o['code'] . ' fue cancelado.'];
    $wa = 'https://wa.me/' . wa_phone($o['phone']) . '?text=' . rawurlencode('Hola ' . $o['customer'] . ', ' . ($msgs[$o['status']] ?? '')); ?>
  <div class="row"><div><a class="small" href="admin.php">← Pedidos</a><h1><?= e($o['code']) ?> <span class="pill st-<?= e($o['status']) ?>"><?= e($label) ?></span></h1></div>
    <div class="acts"><?php if ($o['invoice_no']): ?><a class="btn ghost" target="_blank" rel="noopener" href="invoice.php?id=<?= $oid ?>">Ver / imprimir factura <?= e($o['invoice_no']) ?></a><?php endif; ?><a class="btn ghost" target="_blank" rel="noopener" href="<?= e($wa) ?>">Avisar al cliente por WhatsApp</a></div></div>
  <div class="grid g2">
    <div class="card"><h2>Cliente</h2><p><b><?= e($o['customer']) ?></b><br><?= e($o['phone']) ?><br><?= e($o['address']) ?></p>
      <p class="small">Pago: <b><?= e(['efectivo' => 'Efectivo al recibir', 'transferencia' => 'Transferencia', 'tarjeta' => 'Tarjeta al recibir'][$o['payment']] ?? $o['payment']) ?></b><br>Hecho: <?= e($o['created_at']) ?></p>
      <?php if ($o['notes']): ?><p class="note">Nota: <?= e($o['notes']) ?></p><?php endif; ?>
      <?php if ($o['courier']): ?><p class="small">Delivery: <b><?= e($o['courier']) ?></b> <?= e($o['courier_phone']) ?></p><?php endif; ?></div>
    <div class="card"><h2>Siguiente paso</h2>
      <?php if ($o['status'] === 'nuevo'): ?>
        <form method="post" class="stack"><?= hid('order_status', ['id' => $oid, 'to' => 'facturado']) ?><button class="btn">1. Facturar pedido</button></form>
      <?php endif;
      if (in_array($o['status'], ['nuevo', 'facturado'], true)): ?>
        <form method="post" class="stack" style="margin-top:12px"><?= hid('order_status', ['id' => $oid, 'to' => 'en_camino']) ?>
          <label>Repartidor<input name="courier" required placeholder="Nombre del delivery"></label><label>Teléfono del repartidor<input name="courier_phone" placeholder="809-000-0000"></label>
          <button class="btn">2. Enviar con delivery</button><span class="small">Si aún no está facturado, se factura al enviar.</span></form>
      <?php endif;
      if ($o['status'] === 'en_camino' || $o['status'] === 'facturado'): ?>
        <form method="post" style="margin-top:12px"><?= hid('order_status', ['id' => $oid, 'to' => 'entregado']) ?><button class="btn ok">3. Marcar como entregado</button></form>
      <?php endif;
      if (in_array($o['status'], ['entregado', 'cancelado'], true)): ?><p class="small">Este pedido ya está cerrado.</p><?php endif;
      if (in_array($o['status'], ['nuevo', 'facturado', 'en_camino'], true)): ?>
        <form method="post" onsubmit="return confirm('¿Cancelar este pedido? Los productos vuelven al inventario.')" style="margin-top:12px"><?= hid('order_status', ['id' => $oid, 'to' => 'cancelado']) ?><button class="btn danger">Cancelar pedido</button></form>
      <?php endif; ?></div>
  </div>
  <div class="card" style="margin-top:16px"><div class="tw"><table><tr><th>Producto</th><th class="num">Cant.</th><th class="num">Precio</th><th class="num">Importe</th></tr>
    <?php foreach ($items as $x): ?><tr><td><?= e($x['name']) ?></td><td class="num"><?= (int)$x['qty'] ?></td><td class="num"><?= e(money((int)$x['price_cents'])) ?></td><td class="num"><?= e(money((int)$x['price_cents'] * (int)$x['qty'])) ?></td></tr><?php endforeach; ?>
    <tr><td colspan="3" class="num">Productos</td><td class="num"><?= e(money((int)$o['subtotal_cents'])) ?></td></tr>
    <tr><td colspan="3" class="num">Delivery</td><td class="num"><?= e(money((int)$o['delivery_cents'])) ?></td></tr>
    <tr><td colspan="3" class="num"><b>Total</b></td><td class="num"><b><?= e(money((int)$o['total_cents'])) ?></b></td></tr></table></div></div>
  <?php } ?>

<?php /* ===== Lista de pedidos ===== */ else:
  $f = $_GET['f'] ?? ''; $q = trim($_GET['q'] ?? ''); $page = max(0, (int)($_GET['page'] ?? 0)); $per = 30;
  $today = (int)$pdo->query("SELECT COALESCE(SUM(total_cents),0) FROM orders WHERE status <> 'cancelado' AND date(created_at) = date('now','-4 hours')")->fetchColumn();
  $camino = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'en_camino'")->fetchColumn();
  $bajo = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE active = 1 AND stock <= min_stock')->fetchColumn();
  $where = []; $args = [];
  if (isset(STATUS_LABELS[$f])) { $where[] = 'status = ?'; $args[] = $f; }
  if ($q !== '') { $where[] = '(code LIKE ? OR customer LIKE ? OR phone LIKE ?)'; $args = array_merge($args, ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%']); }
  $sql = 'SELECT * FROM orders' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT ' . ($per + 1) . ' OFFSET ' . ($page * $per);
  $st = $pdo->prepare($sql); $st->execute($args); $rows = $st->fetchAll(); $more = count($rows) > $per; $rows = array_slice($rows, 0, $per);
  $qs = function (array $o) use ($f, $q) { return 'admin.php?' . http_build_query(array_filter(array_merge(['f' => $f, 'q' => $q], $o), fn($v) => $v !== '' && $v !== 0 && $v !== null)); }; ?>
  <h1>Pedidos</h1>
  <div class="kpis">
    <div class="kpi"><small>Nuevos por atender</small><b><?= $nuevos ?></b></div>
    <div class="kpi"><small>Ventas de hoy</small><b><?= e(money($today)) ?></b></div>
    <div class="kpi"><small>En camino</small><b><?= $camino ?></b></div>
    <a class="kpi" href="admin.php?v=productos"><small>Productos con poco stock</small><b class="<?= $bajo ? 'warn' : '' ?>"><?= $bajo ?></b></a>
  </div>
  <div class="tabs">
    <?php foreach (['' => 'Todos'] + STATUS_LABELS as $k => $lab): ?><a href="<?= e($qs(['f' => $k, 'page' => 0])) ?>" class="<?= $f === $k ? 'on' : '' ?>"><?= e($lab) ?></a><?php endforeach; ?>
    <form method="get" class="srch"><input type="hidden" name="f" value="<?= e($f) ?>"><input name="q" value="<?= e($q) ?>" placeholder="Buscar código, nombre o teléfono" aria-label="Buscar"><button class="btn sm">Buscar</button></form>
  </div>
  <div class="card"><div class="tw"><table>
    <tr><th>Pedido</th><th>Cliente</th><th class="num">Total</th><th>Estado</th><th>Hora</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
    <tr><td><b><?= e($r['code']) ?></b></td><td><?= e($r['customer']) ?><br><span class="small"><?= e($r['phone']) ?></span></td><td class="num"><?= e(money((int)$r['total_cents'])) ?></td>
      <td><span class="pill st-<?= e($r['status']) ?>"><?= e(STATUS_LABELS[$r['status']] ?? $r['status']) ?></span></td><td class="small"><?= e($r['created_at']) ?></td>
      <td><a class="btn ghost sm" href="admin.php?o=<?= (int)$r['id'] ?>">Abrir</a></td></tr>
    <?php endforeach; if (!$rows) echo '<tr><td colspan="6" class="small">No hay pedidos con ese filtro.</td></tr>'; ?></table></div></div>
  <div class="row l" style="margin-top:12px"><?php if ($page > 0): ?><a class="btn ghost sm" href="<?= e($qs(['page' => $page - 1])) ?>">← Anteriores</a><?php endif; ?><?php if ($more): ?><a class="btn ghost sm" href="<?= e($qs(['page' => $page + 1])) ?>">Siguientes →</a><?php endif; ?></div>
<?php endif;
page_close($lastId);
