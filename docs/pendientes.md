# Pendientes

- **Copias de seguridad (E8b, antes de producción):** definir copias de seguridad automáticas de la base de datos en cPanel (frecuencia, retención y dónde se guardan) y probar una restauración completa antes de salir a producción. Si hay triggers, revisar su `DEFINER` al restaurar: apunta al usuario dueño de la cuenta original. Probar también la restauración de una copia de `~/inmobiliaria/backups/` (las que hace `deploy/activate.sh` antes de migrar), con el procedimiento del punto 9 de `docs/despliegue.md`.
- **Secreto de Dependabot `BRAND_GUARD_TERMS` (tarea del dueño, antes de pasar `fase-1` a `main`):** los pull requests de Dependabot no reciben los secretos de Actions, así que sin este secreto fallarían el check obligatorio `tests`. Se crea en "Settings" → "Secrets and variables" → "Dependabot", con el mismo valor que el de Actions (punto 12 de `docs/despliegue.md`).
- **Siguiente entregable: E8b**, el despliegue completo en el subdominio de pruebas (ver `docs/specs/fase-1-plan.md`). Incluye:
  - **activar opcache** después del primer despliegue estable y antes de la revisión del editor, con la revisión de los otros sitios de la cuenta antes, en el momento, a las 24 y a las 72 horas (punto 7 de E8a);
  - **revisar el correo saliente:** SPF con `include:relay.mailchannels.net` y DKIM, sin usar "Repair" a ciegas (punto 1.2 de `docs/despliegue.md`);
  - **revisar la primera copia de la base** hecha con `--default-character-set=utf8mb4`: `v1.0.0-rc.3` no traía migraciones, así que esa opción todavía no se ha usado en el hosting.
- **Limpieza final (después de E8c):** el dueño elimina el WordPress abandonado de la cuenta: vacía la papelera del "Administrador de archivos", donde ya está su carpeta, y borra su base. Antes de E8c no se borra nada; en E8b solo se vacía la papelera si hiciera falta espacio para la importación. Por confirmar con el dueño: en E8a-5 la cuenta midió 90.160 archivos, menos que los 157.000 de antes; si la papelera ya se vació, aquí solo falta borrar la base.
- **Política de tratamiento de datos (antes de producción):** la redacta un abogado (Ley 1581 de 2012) y la consigue el dueño del producto. Debe incluir la regla de conservación de interesados: se eliminan 2 años después de su último movimiento, o antes si el titular lo pide. El admin la carga y publica en el panel (Fase 1, E5b); el formulario de contacto no se habilita mientras no haya una versión publicada.

- **Autorización de los asesores (Ley 1581), después de la importación (E7-2):** todos los asesores importados entran privados. Antes de hacer público a cada uno, el dueño del producto recoge su autorización firmada; luego el administrador lo hace público desde el panel, que registra la fecha.
- **Formulario de contacto general (posible mejora de la Fase 2):** la página anterior tenía un formulario de contacto sin proyecto. No se replica en la Fase 1 (decisión del 2026-12-13, E7, confirmada el 2026-12-14 en E5e): las consultas generales van por los canales de la página `/contacto` y del pie (WhatsApp, teléfono y correo de la empresa), y las visitas por "Agende su visita", que exige un proyecto.
- **Paquetes de Composer abandonados (revisar más adelante; anotado el 2026-12-14):** `dragon-code/contracts`, `dragon-code/support` y `laravel-lang/native-currency-names`. No tienen avisos de seguridad y son solo de desarrollo: los trae `laravel-lang/locales` (por `laravel-lang/native-country-names`), no van al paquete de producción. Revisar si una versión nueva de `laravel-lang` deja de pedirlos o si conviene reemplazar esas herramientas de traducción.
- **Retirar el importador (después de eliminar la página anterior, tras E8c):** quitar `legacy:import`, la conexión y el disco `legacy` y sus variables. `legacy_id` se queda, por las redirecciones.

## E8a (planeado y aprobado el 2026-12-27: ver `docs/specs/fase-1-plan.md`; terminado el 2026-12-29 con E8a-5)

Despliegue en el hosting con cPanel, en seis commits:
- staging con las reglas de producción;
- `app:doctor` y la página "Servidor";
- los scripts de `deploy/` y el job `deploy-smoke`;
- la guía `docs/despliegue.md`;
- la primera subida al subdominio de pruebas con una base desechable (E8a-5, hecha por el dueño; terminada el 2026-12-29, con sus hallazgos en "Resultado de E8a-5" del plan).

Resuelto con E8a lo que antes estaba pendiente:
- **Producción sin SSH:** hay Terminal en cPanel. Las migraciones van con `deploy/activate.sh`, que pide la contraseña del dueño, y `users:create` va por la Terminal.
- **Dependabot:** `.github/dependabot.yml`, semanal y agrupado.

## E5e (pedido del 2026-12-14; planeado y aprobado el mismo día: ver `docs/specs/fase-1-plan.md`; entregado y aprobado por el dueño tras la revisión en pantalla del 2026-12-14)

Página `/contacto` ("Contáctenos") con los canales de la empresa y el formulario "Agende su visita" con selector de proyecto; "Contacto" del menú lleva ahí y se quita la redirección de E7-1 a `/#contacto`. Teléfono, correo, dirección de la oficina y horario de atención públicos en "Sitio web". Sin la franja blanca debajo del pie. Va antes de E8a.

## E7 (planeado y aprobado el 2026-12-13: ver `docs/specs/fase-1-plan.md`)

En dos commits. E7-1, redirecciones de la página anterior: la ficha vieja de un proyecto (`/proyectos/{número}`, por `legacy_id`), `/blog` y `/contacto` (la de `/contacto` se quitó en E5e: ahora es la página de contacto). E7-2, importación de solo lectura: estructura de la base anterior confirmada y plan aprobado el 2026-12-13.

## E5d (pedido del 2026-12-13; planeado y aprobado el mismo día: ver `docs/specs/fase-1-plan.md`; entregado y aprobado por el dueño tras la revisión en pantalla del 2026-12-13)

Página pública de asesores (`/asesores`, "Nuestro equipo") con "Asesores" en el menú, orden y hasta 3 destacados desde "Orden de los asesores en el sitio" (solo administrador), foto vertical 4:5 recortada desde arriba, botones "Llamar" y "Correo" (también en las fichas), redirección 301 de `/agentes` y redes sociales de la empresa en el pie. Las fotos de asesor cuadradas que ya estén cargadas se ven recortadas hasta volver a subirlas.

## E5c + E6 (pedido del 2026-12-08; planeado y aprobado el mismo día: ver `docs/specs/fase-1-plan.md`; entregado con E5c-3 y aprobado por el dueño tras la revisión en pantalla del 2026-12-13)

Confianza, conversión y rediseño del sitio público según el diseño v2 aprobado el 2026-12-08. Va después de E5b porque depende de lo que E5b trae: el correo general, la política de datos publicada y los ajustes del sitio. Antes de escribir código: plan detallado, sin código, con la división en commits (sugerencia: datos y panel; solicitudes de visita; rediseño visual), y esperar la aprobación del dueño del producto.

**Cambio de plan** (anotarlo con fecha en `docs/specs/fase-1-plan.md`): E6 se une a E5c; el formulario "Agende su visita" es el formulario de contacto de E6.

**A. Datos nuevos del proyecto.** Se editan en el panel (administrador y editor) y todos son opcionales. En el sitio, cada bloque aparece solo si tiene datos. Nada de datos reales en el repositorio.
1. Resumen corto (máximo 280 caracteres), además de la descripción completa.
2. Servicios e infraestructura, separados de las amenidades: lista fija (agua, energía, vías internas, saneamiento, internet, gas), con un detalle de texto por proyecto ("Acueducto veredal en cada lote"). Proponer el modelo.
3. Seguridad jurídica:
   - tipo de escritura (individual, en trámite u otra, con texto);
   - número y fecha de la licencia de parcelación;
   - "el precio incluye" (lista corta).

   Lo legal lo edita solo el administrador.
4. Tiempos de llegada: lugares con su tiempo ("El pueblo · 1 h"), ordenables.
5. Brochure en PDF (validado por contenido, tamaño desde `config/media.php`) y masterplan como imagen (`PhotoProcessor`, ampliable en el sitio).
6. Tamaño de los lotes del proyecto: se CALCULA de las unidades disponibles (mínimo y máximo de `area_m2`); no se escribe a mano.

**B. Solicitudes de visita o contacto (antes E6).**
- **Formulario "Agende su visita"** en la ficha del proyecto y en la de la unidad:
  - campos: nombre, celular (`ColombianPhone`), correo opcional, preferencia (este fin de semana, entre semana, que me llamen) y mensaje opcional;
  - casilla de autorización de la Ley 1581, enlazada a la política vigente; se guardan la versión aceptada y la fecha;
  - si no hay política publicada, el formulario no se muestra.
- **Antispam:** campo trampa y límite por IP, sin servicios externos (nada de reCAPTCHA).
- **Panel "Solicitudes":**
  - estado (nueva, contactada, cerrada) con nota;
  - las ven el administrador y el asesor asignado. Se asignan automáticamente al primer asesor del proyecto, y el administrador puede cambiarlo;
  - datos personales con la misma regla que los clientes de las separaciones.
- **Aviso por correo** al correo general (E5b) y al asesor asignado, por cola, procesada desde `schedule:run` (sin procesos permanentes en el hosting).
- **Plazo de conservación** de las solicitudes: proponerlo para la política. (Entregado en E6: 24 meses desde el último movimiento. Texto sugerido para que el abogado lo incluya en la política: "Las solicitudes de visita se conservan hasta dos años después de su última gestión y luego se eliminan. El titular puede pedir antes su eliminación". También debe nombrar el aviso por correo al asesor asignado.)

**C. Rediseño visual según la v2.** Con la marca actual: mismas fuentes y colores, sin serif ni paleta nueva.

Principios:
- imagen protagonista;
- títulos muy grandes (h1 de 72 a 84 px en escritorio y de 38 px en celular);
- mucho aire;
- líneas finas en vez de cajas con borde;
- un solo acento por pantalla: el azul principal, en acciones y precios;
- microinteracciones suaves (zoom leve de la foto de las tarjetas, elevación de las tarjetas de lotes), respetando `prefers-reduced-motion`.

Por pantalla:
- **Encabezado:** logo, menú y botón "Agendar visita" (fondo noche). (Entregado en E5c-2.)
- **Inicio** (entregado en E5c-2, con el presupuesto en `config/catalog.php` y las amenidades destacadas en las tarjetas):
  - título grande a la izquierda y texto corto a la derecha;
  - debajo, la portada del proyecto destacado a todo el ancho (radio de 28 px), con el buscador de 3 campos (ubicación, tamaño del lote, presupuesto) en una barra en píldora que flota sobre el borde inferior de la imagen;
  - franja de cifras de confianza, tomadas de los ajustes del sitio (si no hay cifras, no aparece);
  - tarjetas de proyecto sin borde: foto 4:3, zona · municipio, nombre, "Lotes de X a Y m²", "Desde $ X" y "N disponibles";
  - "Comprar su lote en tres pasos", con 01/02/03 y una línea superior;
  - bloque "Camine el terreno antes de decidir", con "Agendar visita" y WhatsApp.
- **Ficha del proyecto** (entregado en E5c-3):
  - nombre grande, con "Agendar visita", WhatsApp y "Brochure";
  - galería: portada grande y 2 fotos más;
  - franja de ficha técnica: tamaño de los lotes, precio desde, disponibles, primer tiempo de llegada y escritura;
  - resumen con "Leer la descripción completa";
  - Servicios e infraestructura;
  - masterplan, y los lotes como tarjetas (filtros: disponibles, por tamaño, todos);
  - amenidades con su estado;
  - Seguridad jurídica;
  - Cómo llegar: el mapa tras el clic, más los tiempos de llegada;
  - al lado, el formulario de visita sobre fondo noche y las condiciones de venta.
- **Ficha de la unidad** (entregado en E5c-3):
  - precio grande con su cálculo (área × valor del m²);
  - plan de pagos con una barra de proporciones (separación, resto de la inicial, saldo) y los meses de cada tramo;
  - bloque "¿Este es su lote?", con visita y WhatsApp;
  - "El precio incluye".
- **Celular:** foto a todo el ancho, con el contenido en una lámina redondeada que sube sobre ella, y una barra fija abajo con "Agendar visita" y WhatsApp. (Entregado en E5c-3.)
- **Catálogo:** filtro por tamaño del lote (sobre las unidades disponibles), en la URL como los demás (entregado en E5c-1; el rediseño lo lleva al buscador del inicio).

El plan debe incluir:
- tablas y columnas;
- pantallas y permisos;
- pruebas, incluidas las de privacidad de las solicitudes, las del antispam y las que comprueban que un bloque vacío no se muestra;
- rendimiento en hosting compartido;
- migraciones que debe aplicar el dueño del producto;
- riesgos.
