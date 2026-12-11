# VOS Discount Badge

Un plugin de WooCommerce que muestra un **badge con el porcentaje de descuento** (por ejemplo `-25%`) sobre la imagen de los productos, con **cintas temporales** opcionales para campañas y **analítica de clics** para saber qué funciona.

[Read in English](README.md)

## Requisitos

- WordPress 6.0 o superior (desarrollado y probado en WordPress 7.0)
- WooCommerce, activo (probado con la versión vigente en noviembre de 2026)
- PHP 7.4 o superior (comprobada la compatibilidad desde 7.4; probado en PHP 8.3)

## Instalación

1. Sube el zip del plugin en **Plugins → Añadir nuevo → Subir plugin**, o copia la carpeta `vos-discount-badge` a `wp-content/plugins/`.
2. Actívalo. WooCommerce debe estar activo.
3. Configúralo en **WooCommerce → Badges de descuento**.

## Cómo se calcula el porcentaje

El badge siempre muestra un número entero, con redondeo normal (desde 0,5 sube). Un descuento que se redondea a 0 % no se muestra.

| Tipo de producto | Porcentaje mostrado |
|---|---|
| Simple | Descuento entre el precio normal y el precio actual |
| Variable | El **mayor** descuento entre las variaciones con stock |
| Agrupado | El **promedio** del descuento de los hijos rebajados (los hijos sin descuento no cuentan) |
| Externo / afiliado | No aplica |

Un producto agotado no lleva badge. Las variaciones y los hijos agotados se ignoran; un producto en reserva (backorder) cuenta como disponible.

## Dónde aparece

El badge se ancla a la esquina superior izquierda de la imagen del producto en la tienda, los archivos de categorías y etiquetas, los shortcodes de WooCommerce, los productos relacionados, los bloques de productos y la página individual del producto. Funciona con temas clásicos y de bloques, y oculta el "¡Oferta!" nativo de WooCommerce.

## Personalización

- **Forma:** píldora, rectángulo, círculo, etiqueta con punta, cinta vertical, semicírculo, estrella ondulada y triángulo de esquina.
- **Color:** **por rango de porcentaje** (de 1 a 10 intervalos, calculados automáticamente de 1 % a 100 %, un color por intervalo) o **por categoría** (una lista ordenada de categorías padre con un color cada una, más un color por defecto; un producto de una subcategoría usa el color de su categoría padre; gana la primera regla que coincida).
- **Tipografía:** tamaño (10–32 px), normal / negrita / cursiva y una selección de fuentes del sistema. No se carga ninguna fuente externa.
- **Animación:** pulso, brillo o sacudida suave. Se desactivan para los visitantes que prefieren movimiento reducido.
- **Vista previa en vivo** en la pantalla de ajustes.

## Cintas temporales

Crea campañas en **WooCommerce → Cintas temporales**. Cada campaña tiene:

- un texto (hasta 30 caracteres) y colores de fondo y de texto,
- una fecha y hora de inicio y de fin, en la zona horaria del sitio,
- los productos a los que se aplica y, opcionalmente, categorías enteras (con sus subcategorías) o etiquetas,
- una prioridad: si un producto está en varias campañas activas, gana el número menor.

La cinta es una franja de ancho completo en el borde inferior de la imagen. Aparece en los listados (tienda, archivos, shortcodes, productos relacionados y bloques de productos), pero **no** en la página individual del producto. Una campaña se muestra solo mientras está publicada y la hora actual está dentro de su periodo; necesita texto, periodo y al menos un producto, categoría o etiqueta.

> Si usas una caché de páginas, púrgala cuando una campaña empiece o termine: la cinta se decide al renderizar la página.

## Analítica de clics

El plugin cuenta los clics en productos que muestran un badge o una cinta (en la imagen o en el título; el botón *Añadir al carrito* no cuenta) y los muestra en **WooCommerce → Estadísticas de badges**, por rango de porcentaje, por color de categoría y por campaña de cinta.

- **Tasa de clic** = sesiones con al menos un clic ÷ sesiones que vieron esa opción. Una sesión que ve varias opciones cuenta una vez en cada una.
- Una **sesión** es una visita que termina tras 30 minutos de inactividad, seguida con una cookie propia que contiene un ID aleatorio. No se guardan direcciones IP, identificadores de usuario ni otros datos personales: solo contadores diarios (sesiones, clics, sesiones con clic) por opción. Los datos de más de 400 días se borran automáticamente.
- Las filas con menos de 100 sesiones se marcan como poco fiables.
- Según tu país, la cookie puede requerir un aviso de cookies. Puedes desactivar la analítica, y por defecto no se cuentan las visitas de administradores ni de gestores de la tienda.

## Rendimiento

- La lista de campañas activas se guarda en caché y caduca justo cuando empieza o termina la próxima campaña; se renueva cada vez que una campaña se guarda, publica, despublica, envía a la papelera o borra.
- Los productos variables leen el stock de sus variaciones con una sola consulta.
- El script de analítica se carga solo en las páginas de WooCommerce y en las que realmente muestran un badge o una cinta.

## Seguridad

- Todos los cambios de ajustes y de campañas requieren el permiso `manage_woocommerce` y un nonce.
- La salida se escapa, las entradas se sanean y las consultas a la base de datos son preparadas.
- El endpoint público de analítica (`POST /wp-json/vos-db/v1/event`) solo acepta claves que correspondan a algo que existe (un rango de porcentaje posible, una categoría de producto o una campaña), limita el tamaño de la petición, rechaza las peticiones cuyo `Origin` es otro sitio e ignora a los bots.
- Es un endpoint público, así que un visitante decidido podría inflar los contadores de claves reales con peticiones repetidas. Si eso te importa, limita la frecuencia en el servidor o en un cortafuegos.
- El filtro `vos_db_allowed_origin_hosts` permite autorizar hosts adicionales (por ejemplo, el dominio de un CDN) en la comprobación de origen.

## Traducciones

El idioma de origen del plugin es el inglés y se incluye una traducción al español (`es_ES` y variantes regionales como `es_CL`, `es_MX` y `es_AR`). Para añadir un idioma, traduce `languages/vos-discount-badge.pot` con Poedit o Loco Translate y guarda los archivos como `vos-discount-badge-<localización>.po/.mo`.

## Desinstalación

Por defecto, los ajustes, las campañas y las estadísticas se conservan al eliminar el plugin. Marca antes **Eliminar todos los datos al desinstalar el plugin** en los ajustes si quieres que se borre todo.

## Limitaciones conocidas

- Los temas que reemplazan la galería estándar de WooCommerce en la página individual no mostrarán el badge allí (los listados no se ven afectados).
- El bloque *Todos los productos*, que se dibuja en el navegador, y los bloques de grilla antiguos no están soportados.
- Sin una limitación de frecuencia en el servidor, un visitante decidido puede inflar los contadores de la analítica (véase Seguridad).
- No incluye pruebas A/B de badges.

## Para desarrolladores

- Las campañas se guardan en el tipo de contenido `vos_db_campaign`; las estadísticas, en la tabla `{prefijo}vos_db_stats`; y los ajustes, en la opción `vos_db_settings`.
- `.phpcs.xml.dist` es un conjunto de reglas de PHP_CodeSniffer con las reglas de seguridad y de base de datos de WordPress: `phpcs --standard=.phpcs.xml.dist`.

Consulta [CHANGELOG.md](CHANGELOG.md) para el historial de versiones.
