COLMADO EN LÍNEA · Realizado por ErickUB
========================================
Tienda para minimarkets y colmados: el cliente arma su pedido, el negocio lo recibe,
lo factura, lo envía con delivery y controla su inventario.

REQUISITOS
Hosting con PHP 8.1 o superior y las extensiones pdo_sqlite y fileinfo (vienen en casi todos los
hostings, incluido cPanel). La extensión GD es opcional: si existe, las fotos se reducen solas.

INSTALAR EN UN NEGOCIO
1. Sube la carpeta completa por FTP o el Administrador de archivos (ej: minegocio.com/tienda/).
2. Asegúrate de que las carpetas "uploads" y "data" tengan permiso de escritura (755 o 775).
3. Abre minegocio.com/tienda/admin.php: la primera vez te pide crear la contraseña.
4. En Ajustes pon nombre, color, logo, WhatsApp, dirección, horario, delivery, pedido mínimo,
   ITBIS y RNC. Sin nombre, la página se muestra neutral y el pie dice "Realizado por ErickUB".
5. En Productos agrega cada producto con su foto, precio, cantidad y el mínimo para avisar.
6. Los clientes entran a minegocio.com/tienda/ y piden.

FLUJO DEL PEDIDO
Cliente envía pedido -> aparece "Recibido" en el panel (con aviso y sonido si el panel está abierto)
-> 1. Facturar -> 2. Enviar con delivery (nombre y teléfono del repartidor) -> 3. Entregado.
El cliente ve cada paso en la sección "¿Dónde va tu pedido?" con su código (PED-XXXXXX).
Cancelar un pedido devuelve los productos al inventario.

INVENTARIO
- Al enviarse un pedido, el stock baja solo. Nadie puede pedir más de lo que hay.
- En Productos: botón "Aplicar" para entradas (+10), mermas (-2) o ajustes. Todo queda en el historial.
- Se resaltan los productos con poco stock; el cliente ve "Quedan N" y "Agotado".

ARCHIVOS
index.php   tienda y landing pública        admin.php    panel del negocio (con contraseña)
api.php     recibe pedidos y estados        invoice.php  factura imprimible
db.php      base SQLite (se crea sola en /data)
assets/     estilos, JavaScript y GIFs animados (moto.gif, carrito.gif: puedes cambiarlos)
uploads/    fotos de los productos

NOTAS IMPORTANTES
- La factura es un comprobante NO FISCAL (sin NCF). Si el negocio necesita comprobantes fiscales
  de la DGII, hay que usar su sistema de facturación autorizado.
- Las horas se guardan en horario de República Dominicana (UTC-4).
- Una instalación = un negocio. Para otro cliente copia la carpeta de nuevo (cada uno tiene su
  propia base de datos y contraseña).
- RESPALDO: copia las carpetas /data y /uploads.
