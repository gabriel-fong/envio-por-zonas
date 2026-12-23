# Envío por Zonas para WooCommerce

Cobra el envío según el distrito del cliente en Perú.

- Zonas de distritos con tarifa estándar y express, y una tarifa para el resto del país.
- Envío gratis solo en las zonas que elijas. Cuando aplica, reemplaza al estándar, que se quita de la lista o queda a la vista, tachado.
- Recargo por peso real o volumétrico, y límite desde el que se cotiza a mano.
- Fecha de entrega en días hábiles, con hora límite y feriados nacionales, en el checkout, Gracias, Mi cuenta y los correos.
- Exportar e importar la configuración entre sitios.

## Requisitos

- WordPress 6.5, PHP 8.0 y WooCommerce.
- [Ubigeo de Perú para WooCommerce y WordPress](https://wordpress.org/plugins/ubigeo-peru/), que aporta los distritos y sus campos.
- Checkout clásico (`[woocommerce_checkout]`). El checkout de bloques no es compatible.

## Instalar

1. Descarga `envio-por-zonas.zip` de la última versión publicada y súbelo en Plugins › Añadir nuevo › Subir plugin.
2. En WooCommerce › Ajustes › Envío, agrega «Envío por distrito» a la zona de Perú. Para ofrecer express, agrégalo dos veces y elige la tarifa de cada uno.
3. Carga los distritos, precios y días en WooCommerce › Envío por Zonas.

## En cada builder

El cálculo es el mismo en todos. El diseño va en el proyecto, con estas clases: `shipping-rate`, `shipping-rate__name`, `shipping-rate__eta`, `shipping-rate__surcharge`, `shipping-rate__note`, `shipping-rate__old-price` y `shipping-notice`. La opción reemplazada por el envío gratis lleva `shipping-rate--replaced`.

- **Cualquiera:** `[epz_shipping field="eta"]` muestra un dato del envío elegido y se actualiza solo en el checkout. Datos: `eta` (fecha), `surcharge` (recargo), `note` (nota) y `notice` (aviso cuando no hay envío a domicilio). En PHP, `epz_current_shipping()` devuelve los cuatro.
- **Bricks:** fecha, recargo, nota y aviso salen en el elemento «Shipping options»; desde Bricks 2.4.5, dentro de cada opción. Etiquetas dinámicas para el resumen del pedido y Gracias: `{shipping_eta}`, `{shipping_surcharge}`, `{shipping_note}` y `{shipping_notice}`. Fuera del resumen, en el checkout, usa el shortcode.
- **Etch (1.9 o superior):** en el checkout, fecha, recargo, nota y aviso salen solos en «Checkout Order Review»; en cualquier otro lugar del checkout, usa el shortcode. En el carrito, Gracias y Mi cuenta: `{shipping.eta}`, `{shipping.surcharge}`, `{shipping.note}` y `{shipping.notice}`, con el enlace del aviso en `{shipping.notice_link}` y `{shipping.notice_url}`. En el bucle de envíos del carrito, `{rate.eta}`, `{rate.surcharge}` y `{rate.note}`. En el lienzo de Etch se ven vacíos; en la página, con datos.

## Publicar una versión

1. Cambia `Version` en `plugin/envio-por-zonas.php`.
2. Sube el cambio y una etiqueta con el mismo número (`v1.2.3`). GitHub arma el ZIP y los sitios ven la actualización.

## Adaptar a un proyecto

Lo que solo necesita un cliente va en su sitio, con estos filtros, no en el plugin:

| Filtro | Qué cambia |
|---|---|
| `epz_customer_district` | El distrito del cliente |
| `epz_zone` | La zona y las tarifas de un distrito |
| `epz_rate` | La tarifa antes de mostrarla |
| `epz_holidays` | Los feriados de un año |
| `epz_rate_info` | Los textos de una tarifa: fecha, recargo y nota |
| `epz_show_details` | `false` si el proyecto pinta esos textos a su manera (las etiquetas y el shortcode siguen funcionando) |

La acción `epz_settings_saved` corre al guardar el panel.

## Probar

`php tests/run.php /ruta/al/sitio/wp-load.php`, solo en un sitio de prueba con WooCommerce y Ubigeo: cambia la configuración y crea productos y un pedido.
