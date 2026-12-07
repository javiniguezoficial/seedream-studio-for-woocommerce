# Seedream Studio for WooCommerce

Crea fotografías comerciales, escenas lifestyle, ediciones consecutivas, PNG transparentes, separaciones en capas y creatividades publicitarias para los productos de tu tienda WooCommerce, utilizando **tu propia cuenta de BytePlus ModelArk** y el modelo oficial **Seedream 5.5**.

> **Proyecto no oficial.** Seedream Studio for WooCommerce es un plugin independiente, gratuito y de código abierto. No está afiliado, respaldado ni patrocinado por BytePlus. «Seedream», «BytePlus» y «ModelArk» son marcas de sus respectivos propietarios.

[Read in English](README.md)

---

## Índice

- [Características](#características)
- [Requisitos](#requisitos)
- [Instalación desde ZIP](#instalación-desde-zip)
- [Configuración de BytePlus](#configuración-de-byteplus)
- [Uso](#uso)
- [Procesamiento por lotes](#procesamiento-por-lotes)
- [Gestión de imágenes](#gestión-de-imágenes)
- [Configuración opcional en wp-config.php](#configuración-opcional-en-wp-configphp)
- [Privacidad y envío de datos a terceros](#privacidad-y-envío-de-datos-a-terceros)
- [Costes de la API](#costes-de-la-api)
- [Resolución de problemas](#resolución-de-problemas)
- [Limitaciones conocidas](#limitaciones-conocidas)
- [Documentación técnica](#documentación-técnica)
- [Licencia](#licencia)

## Características

| Función | Qué hace |
| --- | --- |
| **Fotografía comercial** | Usa la foto del producto como referencia y lo sitúa en una escena de estudio profesional. Prompt predeterminado editable. |
| **Lifestyle** | Seis escenarios editables: escritorio moderno, estudio fotográfico, escenario urbano, naturaleza, ambiente deportivo y entorno premium. |
| **Edición consecutiva** | Cada edición usa como referencia el *resultado anterior*. Cinco acciones rápidas (fondo de estudio oscuro, luz azul suave, partículas de agua, piedra gris mate, formato vertical), historial visual de versiones y posibilidad de continuar desde cualquier versión. |
| **PNG transparente** | Generación RGBA nativa (`background: transparent`, `output_format: png`). Se comprueba que el archivo guardado tiene un canal alfa real. Vista previa sobre cuadrícula, blanco, negro o color personalizado. |
| **Separación en capas** | `layer_decomposition` oficial con `max_images` configurable (5 por defecto), OCR de texto enriquecido opcional, nombres, descripciones, `z_index` y `bounding_box`. Activa o desactiva capas y reconstruye la composición con las coordenadas reales. Descarga un ZIP con la imagen base, las capas PNG transparentes y un manifiesto JSON. |
| **Creatividades publicitarias** | Titular, subtítulo, llamada a la acción, estilo visual y formatos cuadrado / horizontal / vertical (tamaños oficiales). El texto lo genera el modelo dentro de la imagen. |
| **Prompt libre** | Cualquier prompt, con o sin imagen de referencia. |
| **Procesamiento por lotes** | Selecciona varios productos con un prompt y modo comunes; cola persistente con Action Scheduler de WooCommerce, progreso, cancelación, reintentos manuales, recuperación y gestión de límites de velocidad. |
| **Biblioteca multimedia** | Cada resultado se descarga a tu servidor, se guarda en la biblioteca multimedia, se asocia a su producto y se etiqueta con prompt, modelo, modo, tarea e imagen de origen. |
| **Aprobación humana** | Nada sustituye las imágenes de tus productos salvo que pulses *Establecer como imagen principal* / *Añadir a la galería*. Las originales se recuerdan y se pueden restaurar. |
| **Historial y estadísticas** | Consumo informado por BytePlus, estimaciones locales, estado de revisión (aprovechable / necesita revisión / descartado), filtros y exportación CSV protegida contra inyección de fórmulas. |
| **Idiomas** | Inglés y español de España, incluidos los textos JavaScript. |

## Requisitos

- WordPress 6.5 o superior (probado con **WordPress 7.1.5**).
- WooCommerce (probado con **WooCommerce 11.3.1**). Action Scheduler viene incluido en WooCommerce.
- PHP **8.1** o superior (sintaxis y pruebas unitarias ejecutadas en PHP 8.1, 8.3 y 8.4).
- GD o Imagick (presentes en casi cualquier hosting) y conexiones HTTPS salientes hacia `ark.ap-southeast.bytepluses.com`.
- Recomendado: `memory_limit` ≥ 256 MB, `max_execution_time` ≥ 120 s, extensión Zip de PHP (exportación ZIP de capas), libsodium u OpenSSL (cifrado de la clave; WordPress incluye un polyfill de sodium).
- Una cuenta de BytePlus con ModelArk habilitado y el modelo Seedream 5.5 activado.

En producción no se necesita Node.js, Composer, Docker, Python ni servicios externos. Funciona en hosting compartido, cPanel y VPS.

## Instalación desde ZIP

1. Descarga `seedream-studio-for-woocommerce-1.0.2.zip`.
2. En WordPress ve a **Plugins → Añadir nuevo → Subir plugin**, elige el ZIP y pulsa **Instalar ahora**.
3. Pulsa **Activar**. Si WooCommerce no está activo verás un aviso; el plugin permanece inactivo hasta que actives WooCommerce.
4. Aparecerá el menú **Seedream Studio** en la barra lateral con *Estudio creativo*, *Procesamiento por lotes*, *Historial* y *Configuración*.

Al activarse, el plugin crea tres tablas (`wp_seedream_jobs`, `wp_seedream_results`, `wp_seedream_batches`).

## Configuración de BytePlus

1. Inicia sesión en la [consola de BytePlus](https://console.byteplus.com/) y abre **ModelArk**.
2. Activa el modelo **Seedream 5.5** (ID `dola-seedream-5-5-261028`) en la página de activación de modelos.
3. Crea una API Key en **ModelArk → API Key Management**.
4. En WordPress abre **Seedream Studio → Configuración**, pega la clave y pulsa **Guardar configuración**.
5. Pulsa **Probar conexión**. Se llama al endpoint oficial `GET /api/v3/models`, que no genera imágenes ni consume créditos. Confirma que la clave es válida y si el modelo es visible para tu cuenta.

La configuración incluye además la resolución predeterminada (1K / 1.5K / 2K), formato de salida, imágenes por generación, marca de agua (por defecto activada en BytePlus), un `safety_identifier` anónimo opcional, el coste estimado por imagen, el límite diario de imágenes, los límites de lotes y de capas, el tiempo de espera de las peticiones y la retención del historial.

El endpoint está fijado en la única URL base del plano de datos documentada por BytePlus: `https://ark.ap-southeast.bytepluses.com/api/v3`. Si tu cuenta no puede llamar a los modelos por su ID, crea un endpoint de inferencia en ModelArk e introduce su **Endpoint ID** en *Configuración → Modelo de Seedream → ID de endpoint de inferencia personalizado*.

Documentación oficial:
- [Tutorial de Seedream 5.5](https://docs.byteplus.com/en/docs/ModelArk/seedream-5-5)
- [API de generación de imágenes](https://docs.byteplus.com/en/docs/ModelArk/image-generation-api)
- [Tutorial de generación de imágenes](https://docs.byteplus.com/en/docs/modelark/image-generation-tutorial)
- [Lista de modelos](https://docs.byteplus.com/en/docs/modelark/model-list)
- [Anuncios de modelos](https://docs.byteplus.com/en/docs/modelark/model-release-announcement)

### Resource Package de Seedream y consultas para empresas

- [Resource Package de Seedream](https://bit.ly/48hHT18): paquetes de recursos de BytePlus para la API de Seedream.
- [Consulta empresarial y demos](https://bit.ly/4ekWw7f): contacta con BytePlus para usar Seedream 5.5 en tu empresa.

## Uso

1. Abre **Seedream Studio → Estudio creativo**.
2. Busca un producto por nombre, SKU o `#ID`, o filtra por categoría (resultados paginados).
3. Elige la imagen de referencia: la principal, una de la galería, la original guardada o cualquier versión generada.
4. Elige un modo, revisa o edita el prompt y los parámetros y pulsa el botón de generar.
5. Compara el resultado con la referencia lado a lado o con el deslizador antes/después, amplíalo y previsualiza la transparencia sobre distintos fondos.
6. Usa las acciones del resultado: **Descargar**, **Tamaño completo**, **Editar esta imagen**, **Guardar como recurso de marketing**, **Establecer como imagen principal**, **Añadir a la galería**, estado de revisión, **Eliminar** y **Restaurar original**.

Seedream 5.5 devuelve una imagen por petición. Pedir *N* imágenes envía *N* peticiones (que pueden facturarse *N* veces).

**Edición consecutiva**: en el modo *Edición consecutiva* cada nueva edición usa automáticamente el último resultado como referencia; selecciona cualquier versión del *Historial de versiones* (o haz doble clic) para continuar desde ella. Las ediciones usan `background: opaque`, como recomienda BytePlus para mantener la coherencia entre turnos. La conservación del producto se pide en los prompts, pero **nunca está garantizada**: revisa siempre los resultados.

**Separación en capas**: envía una imagen PNG/JPEG (al menos 512×512 píxeles de área). La respuesta contiene una imagen base (`z_index` 0) y capas transparentes con coordenadas `bounding_box`. El estudio reconstruye la composición en el navegador con esas coordenadas; *Descargar ZIP* te da `base.*`, `layers/NN-nombre.png` y `manifest.json`. No se genera ningún PSD ni se afirma compatibilidad con Photoshop. Las peticiones de más de 10 imágenes piden confirmación, porque cada capa puede facturarse y BytePlus reserva límite de velocidad según `max_images`.

## Procesamiento por lotes

1. Abre **Seedream Studio → Procesamiento por lotes**.
2. Busca/filtra y selecciona productos (hasta el límite de la configuración, 25 por defecto).
3. Elige modo (fotografía comercial, lifestyle, PNG transparente, creatividad publicitaria o prompt libre), prompt común, resolución, formato y resultados por producto. Se usa la imagen principal de cada producto como referencia.
4. Revisa la estimación y confirma.

El procesamiento se ejecuta en segundo plano con **Action Scheduler**, una petición cada vez, y continúa aunque cierres el navegador. Puedes ver el progreso, abrir los detalles, cancelar, reanudar lotes en pausa y reintentar manualmente los elementos con error.

- **Cancelar** detiene localmente los elementos pendientes (nunca se envían ni se facturan). Una petición ya enviada a BytePlus no se puede cancelar; su resultado se guarda igualmente y el lote completa la cancelación después.
- Los **límites de velocidad** (HTTP 429) no se facturan: el elemento se vuelve a encolar automáticamente respetando `Retry-After` cuando existe (hasta 3 veces).
- Los **resultados inciertos** (tiempo agotado, conexión perdida, respuesta ilegible) se marcan como *interrumpidos* y **nunca se reintentan automáticamente**, para no pagar dos veces.
- Los **problemas de cuenta** (clave no válida, saldo insuficiente, modelo no activado) ponen el lote en pausa en lugar de fallar todos los elementos restantes.
- Si WP-Cron o Action Scheduler no funcionan, la página de lotes y *Configuración → Diagnóstico del sistema* muestran un aviso con enlace a *WooCommerce → Estado → Acciones programadas*.
- La sustitución automática de imágenes principales está **desactivada por defecto** y solo un administrador puede activarla en la configuración.

## Gestión de imágenes

- Los resultados se descargan desde las URL temporales de BytePlus (válidas 24 horas) y se importan con las APIs multimedia de WordPress. Si una descarga falla, la tarea conserva la URL hasta 24 horas para poder usar **Reintentar descarga** sin una nueva petición facturable.
- Cada adjunto guarda estos metadatos: `_seedream_studio_generated`, `_seedream_studio_product_id`, `_seedream_studio_job_id`, `_seedream_studio_source_id`, `_seedream_studio_prompt`, `_seedream_studio_model`, `_seedream_studio_mode`, `_seedream_studio_marketing`.
- Antes del primer cambio en las imágenes de un producto, el plugin guarda la imagen principal y la galería originales (`_seedream_studio_original_image_id`, `_seedream_studio_original_gallery`) para que puedas **Restaurar original**.
- El plugin nunca elimina fotos originales ni productos. *Eliminar* solo funciona con imágenes creadas por el plugin que el producto no esté usando.

## Configuración opcional en wp-config.php

```php
// API Key desde la configuración del servidor. Tiene prioridad sobre la clave guardada en la base de datos.
define( 'SEEDREAM_STUDIO_API_KEY', 'tu-api-key-de-modelark' );

// Secreto opcional (≥ 32 caracteres) para cifrar la clave guardada en la base de datos.
// Si no se define, se deriva de las claves de seguridad de WordPress (AUTH_KEY, SECURE_AUTH_KEY, salts).
define( 'SEEDREAM_STUDIO_ENCRYPTION_KEY', 'un-secreto-largo-y-aleatorio-de-al-menos-32-caracteres' );
```

Si cambias las claves de seguridad de WordPress o `SEEDREAM_STUDIO_ENCRYPTION_KEY`, una clave guardada en la base de datos ya no podrá descifrarse: vuelve a pegarla en la configuración.

Filtros para desarrolladores: `seedream_studio_capability`, `seedream_studio_batch_capability`, `seedream_studio_settings_capability`, `seedream_studio_export_capability`, `seedream_studio_allowed_download_hosts`, `seedream_studio_request_payload`.

## Privacidad y envío de datos a terceros

Al generar una imagen, el plugin envía a BytePlus (BytePlus Pte. Ltd.):

- el prompt de texto;
- la imagen de referencia seleccionada (Base64, solo en memoria: nunca se guarda en la base de datos ni en los registros);
- los parámetros de generación (modelo, tamaño, formato, fondo, marca de agua, opciones de capas);
- opcionalmente, `safety_identifier`: un hash HMAC no reversible del ID de usuario de WordPress, como recomienda BytePlus para detectar abusos (se puede desactivar).

No se envían datos de clientes, pedidos ni datos personales de tu tienda. El plugin **no tiene telemetría** y no se comunica con ningún servidor salvo el endpoint de BytePlus y las URL temporales de imágenes que devuelve BytePlus. Se añade un texto sugerido en *Ajustes → Privacidad → Guía de políticas*.

## Costes de la API

El plugin es gratuito. BytePlus factura la generación de imágenes en tu cuenta según tu plan; según la documentación de la API, la facturación se basa en las imágenes generadas correctamente (`usage.generated_images`) y cada capa de una separación cuenta como imagen.

La página de historial distingue entre:

- **Informado por BytePlus**: `usage.generated_images` y `output_tokens` de cada respuesta.
- **Estimación local**: imágenes generadas × el precio por imagen que configures.
- **Facturado**: no está disponible en la API. Consulta el Billing Center de BytePlus. El plugin nunca muestra saldo, créditos restantes ni precios oficiales.

Usa el límite diario de imágenes y los límites de lotes para controlar el gasto.

## Resolución de problemas

| Problema | Qué hacer |
| --- | --- |
| «BytePlus ha rechazado la API Key» | Copia de nuevo la clave desde ModelArk → API Key Management y comprueba que está activa. |
| «Modelo no activado» / «ModelNotOpen» | Activa Seedream 5.5 en la página de activación de modelos de ModelArk. |
| «No se pueden llamar modelos por ID» | Crea un endpoint de inferencia e introduce su Endpoint ID en la configuración. |
| «Saldo pendiente» | Recarga en el Billing Center de BytePlus. |
| Límite de velocidad (429) | Seedream 5.5 tiene un límite por defecto de 50 imágenes por minuto por cuenta. Los lotes esperan y reintentan automáticamente. |
| Tiempo agotado / interrumpido | Aumenta el *tiempo de espera* en la configuración y el `max_execution_time` de PHP. Revisa el historial antes de reintentar: la imagen puede haberse generado. |
| El lote no avanza | Revisa *Configuración → Diagnóstico del sistema* y *WooCommerce → Estado → Acciones programadas*. Con `DISABLE_WP_CRON`, un cron del servidor debe llamar a `wp-cron.php`. |
| Error SSL | Los certificados raíz del servidor están desactualizados; consulta a tu hosting. La verificación SSL nunca se desactiva. |
| Memoria insuficiente | Usa imágenes de referencia más pequeñas o aumenta `WP_MAX_MEMORY_LIMIT`. |
| Descarga ZIP no disponible | Instala la extensión Zip de PHP; las capas siguen en la biblioteca multimedia. |
| Depuración | Activa el *Registro de depuración* en la configuración y abre *WooCommerce → Estado → Registros* (origen `seedream-studio`). Nunca se registran claves, cabeceras ni imágenes. |

## Limitaciones conocidas

- Una imagen por petición en Seedream 5.5 (este modelo no admite generación secuencial ni streaming).
- El modelo no garantiza la fidelidad del producto; la revisión humana es obligatoria.
- BytePlus solo documenta la URL base `ap-southeast`, por lo que no se ofrece selector de región.
- El coste facturado real, el saldo y los créditos restantes no están disponibles en la API.
- Una petición ya enviada a BytePlus no se puede cancelar.
- Las separaciones con muchas capas pueden tardar; en hostings con límites de tiempo cortos, mantén `max_images` bajo.
- El cifrado de la clave protege frente a fugas de la base de datos, no frente a un atacante con acceso a la base de datos y a `wp-config.php` (ver [SECURITY.md](SECURITY.md)).
- Las capas se exportan como PNG + manifiesto JSON; no hay PSD.
- Las imágenes de referencia deben existir como archivos locales en `wp-content/uploads`. Los medios descargados a almacenamiento externo (plugins de S3/CDN que eliminan la copia local) no pueden usarse como referencia.
- El host de las URL temporales de resultados no está documentado, por lo que las descargas se protegen con HTTPS, IP pública y validación del contenido en lugar de un host fijo (hay un filtro opcional de lista permitida).

## Documentación técnica

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — arquitectura y flujo de datos
- [docs/TESTING.md](docs/TESTING.md) — cómo ejecutar las pruebas
- [docs/TEST-REPORT.md](docs/TEST-REPORT.md) — resultados de las pruebas
- [docs/SECURITY-REPORT.md](docs/SECURITY-REPORT.md) — revisión de seguridad y limitaciones
- [docs/RELEASING.md](docs/RELEASING.md) — publicación de versiones
- [PLAN.md](PLAN.md) — análisis de la API y plan de implementación

## Licencia

GPL-2.0-or-later. Consulta [LICENSE](LICENSE). Copyright © 2026 Javier Iñiguez.
