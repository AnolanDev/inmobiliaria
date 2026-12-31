# Guía de despliegue en cPanel

Esta guía es para el dueño del producto. Explica, paso a paso, cómo instalar el sistema en el hosting, cómo subir una versión nueva, cómo volver a la anterior y qué hacer si algo falla. El porqué de cada decisión está en `docs/specs/fase-1-plan.md` (E8a).

## Antes de empezar

### Marcadores

Esta guía nunca usa datos reales. Donde veas un marcador, escribe el valor de tu cuenta, **solo en cPanel o en la Terminal**, nunca en el repositorio:

| Marcador | Qué es |
|---|---|
| `<usuario>` | El usuario de la cuenta de cPanel. En los comandos solo aparece en la protección (puntos 3.4 y 7), y ahí se deja tal cual |
| `CUENTA_` | El prefijo que cPanel antepone a bases y usuarios de base de datos |
| `CUENTA_<base>` | La base de datos del sitio (en E8a, la desechable `CUENTA_inmo_e8a`) |
| `<subdominio>` | El subdominio de pruebas, por ejemplo `pruebas.<dominio-marca>` |
| `<dominio-marca>` | El dominio normal de la marca |
| `<usuario-de-prueba>` | El usuario de la protección del sitio de pruebas (punto 1.3) |
| `vX.Y.Z` | La versión del paquete, por ejemplo `v1.0.0-rc.3` |

### Reglas

- `public_html` y el dominio principal de la cuenta son de **otro negocio**. Nunca se tocan: ni su carpeta, ni su `.htaccess`, ni sus subdominios, ni sus tareas cron.
- **Nunca** pegues en el chat, en un issue o en un correo:
  - contraseñas;
  - el contenido de `shared/.env`;
  - rutas de la cuenta (lo que muestra `echo "$HOME"`);
  - líneas del log que tengan datos de personas.
- **Sí** puedes pegar la salida de los scripts de `deploy/` y la de `app:doctor`: nunca muestran rutas de la cuenta, nombres de la base ni valores del `.env`. Si pegas la salida de `curl`, cambia antes el nombre del subdominio por `<subdominio>`.
- **Artisan siempre con `/opt/alt/php83/usr/bin/php`.** El `php` normal del hosting es php-cgi y no sirve para Artisan.
- **La carpeta personal** se escribe siempre `~` o `$HOME`, nunca `/home/<usuario>`: en algunos servidores está en otra ruta. `echo "$HOME"` muestra la de tu cuenta.
- **La Terminal** está en cPanel, en "Avanzado" → "Terminal".
  - Copia y pega los comandos de esta guía tal como están, cambiando solo los marcadores. La excepción es `<usuario>` en los comandos de los puntos 3.4 y 7, que se escribe tal cual.
  - Las líneas que empiezan con `#` son explicaciones y no hace falta copiarlas.
- **Para ver si un script terminó bien**, escribe `echo $?` justo después: `0` es correcto.

### Cómo queda la cuenta

```
~/inmobiliaria/                 la instalación (fuera de public_html)
  releases/vX.Y.Z/              cada versión, en su propia carpeta (quedan la activa y la anterior)
  current -> releases/vX.Y.Z    enlace a la versión activa; el subdominio apunta a current/public
  shared/.env                   la configuración (permisos 600; solo la editas tú)
  shared/storage/               fotos, videos, brochures, sesiones y logs (sobreviven a cada versión)
  shared/htaccess-staging       la protección con contraseña (solo hasta E8c)
  backups/                      copias de la base antes de cada migración (las 3 últimas)
  uploads/                      donde subes los paquetes (se vacía al instalar)
~/proteccion-inmobiliaria/      carpeta vacía: solo sirve para crear la contraseña de la protección
```

## 1. Preparar la cuenta (una sola vez)

### 1.1 Base de datos y usuarios

Sigue la sección "cPanel: replicar los dos usuarios" de `docs/database-users.md`. En E8a la base es la desechable `inmo_e8a`, que en cPanel queda como `CUENTA_inmo_e8a`; la definitiva se crea en E8b.

No olvides el último paso de esa sección: el `ALTER DATABASE` en phpMyAdmin. Las bases nacen en `latin1`, y si no se cambia, `app:doctor` lo marca como falla.

### 1.2 Cuenta de correo del remitente

1. Entra a "Correo electrónico" → "Cuentas de correo electrónico" → "Crear".
2. Crea la cuenta que enviará los avisos del sitio (invitaciones, solicitudes de visita).
   - Créala en `<dominio-marca>`, que usa el correo del hosting: el remitente debe ser una cuenta de ese dominio.
3. Anota su servidor SMTP y su puerto: los vas a necesitar en el punto 3.3. El servidor es `mail.<dominio-marca>` y el puerto, normalmente, 465; cPanel los muestra en "Conectar dispositivos".
4. **Revisa el SPF**, el registro DNS que dice quién puede enviar correo del dominio. Está en "Email Deliverability" (entregabilidad del correo).
   - El hosting envía por MailChannels, así que el SPF de `<dominio-marca>` debe incluir `include:relay.mailchannels.net`. Sin eso, los avisos pueden llegar a correo no deseado o ser rechazados. Verificado el 2026-12-27: ya lo incluye.
   - **No uses el botón "Repair"** (reparar) sin revisar antes el SPF que propone: podría reemplazar el registro por uno sin ese `include`.

### 1.3 Contraseña de la protección del sitio de pruebas

Hasta E8c, el sitio de pruebas pide un usuario y una contraseña antes de mostrar cualquier cosa. El archivo de contraseñas lo crea cPanel:

1. **Crea la carpeta.** En el "Administrador de archivos", crea en tu carpeta personal (no dentro de `public_html` ni de `inmobiliaria`) una carpeta vacía llamada `proteccion-inmobiliaria`.
2. **Protégela.**
   - En "Privacidad de directorios", entra a esa carpeta.
   - Marca "Proteger con contraseña este directorio", escribe como nombre `Sitio de pruebas` y guarda.
3. **Crea el usuario.** En la misma pantalla, crea `<usuario-de-prueba>` con una contraseña larga, generada con el generador de cPanel o con un gestor de contraseñas. Es la que escribirás en el navegador para ver el sitio de pruebas y la que darás a quien revise el contenido.

cPanel guarda el archivo en `~/.htpasswds/proteccion-inmobiliaria/passwd`, que es la ruta que espera la plantilla de la protección.

**No protejas la carpeta `inmobiliaria`.** cPanel escribiría un `.htaccess` dentro de ella, que se aplicaría a todo el sitio y no se quitaría en E8c.

"Privacidad de directorios" sí muestra carpetas fuera de `public_html` (comprobado en E8a-5). Si algún día no lo hiciera, detente y avísale a Claude.

## 2. Armar el paquete (en el computador)

El paquete se arma en el computador, nunca en el CI: Flux tiene licencia propietaria y no se puede repartir. Normalmente lo arma Claude cuando se lo pides:

1. **El tag.** Se crea un tag `vX.Y.Z` sobre un commit con el CI en verde. Crear el tag y hacer el push necesitan tu aprobación.
2. **El paquete.** `deploy/build.sh vX.Y.Z` deja dos archivos en `dist/`: `inmobiliaria-vX.Y.Z.tar.gz` y `inmobiliaria-vX.Y.Z.tar.gz.sha256`.

El script se detiene en estos casos:
- el paquete trae algo que nunca debe llevar (`.env`, pruebas, `storage`, `node_modules`, `public/hot`, `public/storage`, `public/robots.txt`);
- falta algo imprescindible, como `public/build/.htaccess`;
- llega a 12.000 archivos o a 60 MB.

Al terminar, muestra el peso y la cantidad de archivos. La medición de E8a-3 dio 10,6 MB y 10.235 archivos.

En la primera subida (E8a-5) se instaló `v1.0.0-rc.2` y después `v1.0.0-rc.3`. No uses `v1.0.0-rc.1`: no se puede instalar en este hosting.

## 3. Primera instalación

### 3.1 Subir el paquete

1. En el "Administrador de archivos", crea en tu carpeta personal la carpeta `inmobiliaria` y, dentro, la carpeta `uploads`.
2. Entra a esa carpeta y sube **los dos archivos**: el `.tar.gz` y su `.sha256`.
   - Antes de elegir los archivos, revisa que la ruta que muestra la pantalla de subida termine en `inmobiliaria/uploads`. Es fácil subirlos a otra carpeta por error.
   - Para comprobarlo, `ls ~/inmobiliaria/uploads` en la Terminal debe mostrar los dos.

### 3.2 Primera ejecución: crea la configuración

La primera vez todavía no existe `current`, así que el instalador se saca del mismo paquete. En la Terminal:

```bash
mkdir -p ~/inmobiliaria/instalador
tar -xzf ~/inmobiliaria/uploads/inmobiliaria-vX.Y.Z.tar.gz -C ~/inmobiliaria/instalador deploy
bash ~/inmobiliaria/instalador/deploy/deploy.sh ~/inmobiliaria/uploads/inmobiliaria-vX.Y.Z.tar.gz
```

El script:
- verifica el paquete;
- crea `shared/`, `backups/`, `uploads/` y `releases/`;
- crea `shared/.env` con permisos 600, con `APP_KEY` y `PASSKEYS_USER_HANDLE_SECRET` ya generadas;
- se detiene con "Listo. Complete shared/.env…".

Todavía no instala nada.

### 3.3 Completar `shared/.env`

Ábrelo con el editor del "Administrador de archivos" (activa "Mostrar archivos ocultos") o con `nano ~/inmobiliaria/shared/.env` en la Terminal. Completa:

| Variable | Valor |
|---|---|
| `APP_NAME` | El nombre comercial, entre comillas si tiene espacios |
| `APP_URL` | `https://<subdominio>` |
| `DB_DATABASE` | `CUENTA_inmo_e8a` (en E8b, `CUENTA_<base>`) |
| `DB_USERNAME` | `CUENTA_inmobiliaria_app` |
| `DB_PASSWORD` | La contraseña de `CUENTA_inmobiliaria_app` |
| `DB_OWNER_USERNAME` | `CUENTA_inmobiliaria_owner` (**sin** su contraseña) |
| `MAIL_HOST` | `mail.<dominio-marca>` (punto 1.2) |
| `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Los de la cuenta de correo del punto 1.2; el remitente es esa misma cuenta |
| `MAIL_PORT` | Viene en 465; cámbialo solo si cPanel indica otro puerto SMTP |

Lo demás ya viene listo:
- `APP_ENV=staging` y `APP_DEBUG=false`;
- `DB_HOST=localhost` (en el hosting, `localhost` sí es correcto);
- `APP_KEY` y `PASSKEYS_USER_HANDLE_SECRET`: nunca las cambies;
- logs, sesión, caché y cola.

Reglas del archivo:
- Una contraseña con `$` o `#` va entre comillas simples: `DB_PASSWORD='…'`.
- **Nunca** agregues `DB_OWNER_PASSWORD` ni `DB_OWNER_URL`. El script pide esa contraseña solo mientras migra, y si la encuentra en el `.env` se niega a activar.
- Nunca agregues `DB_CHARSET` ni `DB_COLLATION`.

Para comprobar los permisos, y que en `DB_OWNER_USERNAME` quedó el nombre del usuario y no una contraseña pegada en el campo equivocado:

```bash
ls -l ~/inmobiliaria/shared/.env
#   debe empezar con -rw-------  (600: solo la cuenta lo lee)
grep '^DB_OWNER_USERNAME=' ~/inmobiliaria/shared/.env
#   debe terminar en _inmobiliaria_owner
```

El segundo comando muestra solo esa línea. No pegues su salida en el chat: lleva el prefijo de la cuenta y, si hubo un error, una contraseña.

### 3.4 La protección: `shared/htaccess-staging`

Copia la plantilla y pon en ella la ruta del archivo de contraseñas del punto 1.3. En la Terminal:

```bash
sed "s|/home/<usuario>/|$HOME/|" ~/inmobiliaria/instalador/deploy/htaccess-staging.example > ~/inmobiliaria/shared/htaccess-staging
test -f ~/.htpasswds/proteccion-inmobiliaria/passwd && echo "El archivo de contraseñas existe"
```

Escribe `<usuario>` **tal cual**, con los signos `<` y `>`: el comando lo cambia solo por tu carpeta personal (`$HOME`), aunque no esté en `/home`.

Si el segundo comando no responde "El archivo de contraseñas existe", vuelve al punto 1.3.

El sitio nunca queda en línea sin protección. Mientras sea de pruebas, si falta `shared/htaccess-staging` o todavía tiene el marcador `<usuario>`, el script no activa nada.

### 3.5 Segunda ejecución: instala

```bash
bash ~/inmobiliaria/instalador/deploy/deploy.sh ~/inmobiliaria/uploads/inmobiliaria-vX.Y.Z.tar.gz
```

El script anuncia cada paso antes de hacerlo:
1. Extrae la versión y comprueba el servidor (`app:doctor --pre`).
2. Pide la contraseña del usuario dueño de la base, `CUENTA_inmobiliaria_owner`.
   - **Mientras la escribes no se ve nada, ni siquiera asteriscos**: escríbela (o pégala) y presiona Enter.
   - La usa para copiar la base en `backups/` y para migrar, y no la guarda en ningún archivo.
3. Guarda la caché, activa la versión y corre `app:doctor`.

**La primera vez es normal que termine con "AVISO: … app:doctor encontró fallas"** y código 3: el cron todavía no existe (punto 3.8). Cualquier otra falla de `app:doctor` sí hay que revisarla.

Después borra el instalador, que ya no hace falta:

```bash
rm -rf ~/inmobiliaria/instalador
```

### 3.6 El primer administrador

```bash
cd ~/inmobiliaria/current
/opt/alt/php83/usr/bin/php artisan users:create
```

Pide nombre, correo, rol (elige administrador) y contraseña. La contraseña no se ve mientras la escribes.

### 3.7 Subdominio y certificado

Se crea **después** de la primera instalación: si `current` no existe todavía, cPanel crearía una carpeta real en su lugar.

1. **Crea el subdominio.** En "Dominios" → "Crear un nuevo dominio":
   - escribe `<subdominio>`;
   - **desmarca "Share document root" (compartir la raíz del documento) ANTES de enviar.** Viene marcada, con la carpeta del dominio principal, que es de otro negocio, y después no se puede cambiar;
   - al desmarcarla aparece el campo de la raíz del documento: escribe `inmobiliaria/current/public`.
2. **Revisa la raíz** en la lista de "Dominios": debe decir `inmobiliaria/current/public`. cPanel acepta esa ruta aunque pase por el enlace `current` (comprobado en E8a-5). Si dice otra cosa, detente y avísale a Claude.
3. **Pide el certificado.** En "Estado de SSL/TLS", ejecuta "AutoSSL" para el subdominio. Puede tardar unos minutos.

### 3.8 El cron

En "Trabajos de cron", agrega **una línea nueva**, sin tocar las que ya existen (son de otros sitios):

- Configuración común: "Una vez por minuto".
- Comando:

```
/opt/alt/php83/usr/bin/php "$HOME/inmobiliaria/current/artisan" schedule:run >> /dev/null 2>&1
```

Cópiala tal cual: el cron reemplaza `$HOME` por tu carpeta personal. Si `app:doctor` dice que falta el cron, escribe en lugar de `$HOME` la ruta que muestra `echo "$HOME"` en la Terminal. No des por hecho que es `/home/<usuario>`.

La línea apunta a `current`: no hay que editarla al subir una versión nueva. Sin ella no se envían correos ni vencen las separaciones.

### 3.9 Comprobar

1. **Corre `app:doctor`.** Espera dos o tres minutos para que el cron corra, y luego:

   ```bash
   cd ~/inmobiliaria/current
   /opt/alt/php83/usr/bin/php artisan app:doctor
   ```

   Todo debe salir correcto. Si algo falla, pega la salida en el chat.
2. **Entra al sitio.** En el navegador, abre `https://<subdominio>/login`.
   - Primero el navegador pide `<usuario-de-prueba>` y su contraseña; después aparece el ingreso del sistema.
   - Entra con el administrador y configura el doble factor **con código (aplicación de autenticación)**. En el subdominio no registres passkeys: no servirían después del cambio de dominio (E8c).
3. **Mira la página "Servidor"** del panel (`/panel/servidor`): muestra el PHP de la web, que puede ser distinto del de consola.
4. **Haz las comprobaciones con `curl`** del punto 6.

5. **Sube una foto grande y un video** desde el panel.
6. **Anota el uso de disco y de archivos** (punto 10).

En E8a-5 (2026-12-29), `app:doctor`, las comprobaciones con `curl`, la foto y el video salieron bien. La página "Servidor" mostró SAPI `litespeed`, límite de subida de 64M, HTTPS sí y opcache apagado (se activa en E8b).

## 4. Versiones siguientes

**Despliega y vuelve atrás en horas de poco movimiento.** Al cambiar de versión, los scripts reinician el PHP de la web de **toda la cuenta**, incluidos los otros sitios. No cambia sus archivos ni sus datos, pero sus primeras páginas pueden tardar un poco más, y la documentación de LiteSpeed no dice si una petición en curso termina o se corta.

1. Claude arma el paquete (punto 2) y tú subes los dos archivos. Revisa que la ruta termine en `inmobiliaria/uploads` (punto 3.1).
2. En la Terminal:

   ```bash
   bash ~/inmobiliaria/current/deploy/deploy.sh ~/inmobiliaria/uploads/inmobiliaria-vX.Y.Z.tar.gz
   ```

La contraseña del dueño solo se pide si la versión trae migraciones. En ese caso:
- el sitio queda en mantenimiento mientras se copia la base y se migra (en general, segundos);
- al cambiar de versión, vuelve a subir solo.

Al terminar, quedan la versión nueva y la anterior; las más viejas se borran solas, y el paquete subido también.

| Código (`echo $?`) | Qué significa |
|---|---|
| `0` | La versión nueva está activa y `app:doctor` no encontró fallas. |
| `3` | La versión nueva está activa, pero algo falló después del cambio: `app:doctor`, reiniciar el PHP de la web, subir el sitio, reiniciar la cola o borrar una versión vieja. El mensaje dice qué; revísalo o vuelve atrás (punto 8). |
| Otro | La versión nueva **no** quedó activa: el sitio sigue en la anterior (y en línea), y la carpeta de la versión nueva se borró. El mensaje dice por qué. La excepción es una migración fallida: el sitio queda en mantenimiento a propósito (punto 9). |

Casos frecuentes con código "Otro":

- **Contraseña del dueño mal escrita.** Falla la copia de la base ("La copia de la base falló: no se migró nada."), antes de migrar: la base no cambió y el sitio vuelve a subir solo. Ejecuta el mismo comando otra vez; el paquete sigue en `uploads/`.
- **"Access denied" aunque la contraseña esté bien.** Puede que `DB_OWNER_USERNAME` esté mal escrito o tenga una contraseña pegada por error. Revísalo sin mostrar las contraseñas de los demás campos, y no pegues la salida en el chat:

  ```bash
  grep '^DB_OWNER_USERNAME=' ~/inmobiliaria/shared/.env
  ```

  Corrígelo en `shared/.env` y ejecuta el mismo comando otra vez.
- **Cancelaste con Ctrl+C** antes del cambio de versión (por ejemplo, cuando pide la contraseña). El sitio vuelve a subir en la versión anterior y la nueva se borra. La excepción es un Ctrl+C mientras migra, que cuenta como migración fallida (punto 9).
- **"current existe y no es un enlace simbólico".** Casi siempre pasa porque el subdominio se creó antes de la primera instalación y cPanel hizo una carpeta real. En el "Administrador de archivos", mira `~/inmobiliaria/current`:
  - si es una carpeta con solo `public/` vacía (la que crea cPanel), bórrala y ejecuta el mismo comando otra vez;
  - si tiene cualquier otra cosa, detente y avísale a Claude.

### 4.1 Comprobar que la versión cambia de inmediato

Cada proceso de PHP recuerda durante 2 minutos a qué carpeta apunta `current`. Por eso los scripts renuevan `~/.lsphp_restart.txt`, y LiteSpeed reinicia PHP con la siguiente petición. Esta prueba lo confirma sin iniciar sesión: compara el JavaScript principal que pide la página de ingreso con el de la versión activa. Solo sirve si ese archivo tiene un nombre distinto en las dos versiones. En rc.3 es `app-CnkiUgfl.js` y en rc.4, `app-C74AmPDF.js` (comprobado en los dos paquetes; el CSS se llama igual en ambos y no sirve).

**Antes de empezar, deja el sitio en reposo más de 2 minutos:** cierra todas sus pestañas (también las del panel) y no lo abras. Los 2 minutos corren desde que PHP memorizó la ruta, no desde el paso 1: si la memorizó antes, podría vencer sola en medio de la prueba y parecería que el reinicio funciona.

1. **Justo antes de cambiar de versión**, corre esto. `curl` pide la contraseña de la protección una sola vez y hace 20 peticiones, para dejar procesos de PHP con la versión anterior en memoria:

   ```bash
   curl -s -u <usuario-de-prueba> 'https://<subdominio>/login?n=[1-20]' | grep -o 'assets/app-[^"]*\.js' | sort | uniq -c
   ```

2. Despliega o vuelve atrás.
3. **Apenas termine,** repite el mismo comando y mira cuál es el archivo de la versión activa:

   ```bash
   curl -s -u <usuario-de-prueba> 'https://<subdominio>/login?n=[1-20]' | grep -o 'assets/app-[^"]*\.js' | sort | uniq -c
   grep -o 'assets/app-[^"]*\.js' ~/inmobiliaria/current/public/build/manifest.json | sort -u
   ```

- **Bien:** `curl` muestra un solo nombre, distinto del de antes e igual al del segundo comando. El número de la izquierda no importa.
- **No cuenta si pasaron más de 2 minutos entre el paso 1 y el 3:** la memoria pudo vencer sola. Pasa con facilidad si la versión trae migraciones. En ese caso, repite la prueba con un cambio sin migraciones, como el del punto 13.4, paso 6.
- **Mal:** aparece el nombre de antes, solo o mezclado con el nuevo. Sigue el punto 4.2.
- **Si no aparece nada**, la contraseña no era correcta o el sitio no responde: no cuenta como prueba.

### 4.2 Si la versión no cambia de inmediato

1. Espera 2 minutos completos y repite el comando. Sin el reinicio, la versión nueva debe aparecer sola en ese plazo.
2. Mira si el archivo se renovó: la fecha debe ser la del cambio de versión.

   ```bash
   stat -c '%y' ~/.lsphp_restart.txt 2>/dev/null || echo "no existe"
   ```

   Si no existe o la fecha es vieja, renuévalo a mano. Repetir solo el `curl` no prueba nada, porque los 2 minutos ya pasaron: haz otra vez el punto 4.1 completo con otro cambio de versión sin migraciones (punto 13.4, paso 6). Si aparece un error, no lo pegues en el chat sin quitarle la ruta:

   ```bash
   touch ~/.lsphp_restart.txt && echo "renovado"
   ```

3. Si la fecha es correcta y aun así no cambió, el hosting no hace caso a ese archivo. Busca en cPanel el administrador de caché de LiteSpeed ("LiteSpeed Web Cache Manager") y, en su página avanzada, el reinicio del PHP de la cuenta. Si no está, pregúntale al soporte del hosting cómo reiniciar el PHP de **tu cuenta** (LiteSpeed, "detached mode").
4. **No actives opcache** hasta resolverlo. Si ya estaba activo, desmárcalo. Mientras tanto se puede seguir desplegando: basta contar con esos 2 minutos.
5. **No uses `pkill lsphp`:** detiene de golpe el PHP de todos los sitios de la cuenta.

## 5. Cambiar el `.env` después

1. Edita `~/inmobiliaria/shared/.env`.
2. Guarda la configuración en caché otra vez:

   ```bash
   cd ~/inmobiliaria/current
   (umask 077 && /opt/alt/php83/usr/bin/php artisan optimize)
   /opt/alt/php83/usr/bin/php artisan app:doctor
   ```

Mientras no corras `optimize`, el sitio sigue usando la configuración anterior.

El `umask 077` deja la caché con permisos 600. La caché guarda las mismas contraseñas que el `.env`, y si otros usuarios del servidor pudieran leerla, `app:doctor` lo marca como falla.

## 6. Comprobaciones con `curl`

Se hacen en la Terminal, con el sitio ya en línea (puntos 3.7 y 3.8). Con `-u <usuario-de-prueba>`, `curl` pide la contraseña de la protección sin mostrarla.

### 6.1 Sin contraseña no se ve nada (401)

```bash
curl -s -o /dev/null -w '%{http_code}\n' https://<subdominio>/
curl -s -o /dev/null -w '%{http_code}\n' https://<subdominio>/login
curl -s -o /dev/null -w '%{http_code}\n' https://<subdominio>/up
```

Las tres deben responder `401`. Con la contraseña:

```bash
curl -s -o /dev/null -w '%{http_code}\n' -u <usuario-de-prueba> https://<subdominio>/login
```

Debe responder `200`. Si responde `500`, primero comprueba que el archivo de contraseñas existe (el `test -f` del punto 3.4): una ruta errada en `AuthUserFile` también da `500`. Si existe, el servidor web no aceptó la protección: usa la variante B (punto 7).

### 6.2 `/.well-known/` se ve sin contraseña

AutoSSL valida el certificado en `/.well-known/`, así que esa carpeta debe verse sin contraseña. La prueba usa un archivo real, porque una dirección que no existe pasa a Laravel y ahí sí se pide contraseña:

```bash
mkdir -p ~/inmobiliaria/current/public/.well-known
echo ok > ~/inmobiliaria/current/public/.well-known/prueba.txt
curl -s -w '\n%{http_code}\n' https://<subdominio>/.well-known/prueba.txt
rm ~/inmobiliaria/current/public/.well-known/prueba.txt
```

Debe mostrar `ok` y `200`. Si muestra `401`, usa la variante B (punto 7).

AutoSSL deja la carpeta `public/.well-known/acme-challenge` dentro de la versión activa. Es normal: no hay que borrarla.

### 6.3 lscache nunca guarda páginas

```bash
curl -sI -u <usuario-de-prueba> https://<subdominio>/login | grep -i x-litespeed-cache
```

Hazlo dos veces seguidas: la cabecera puede no aparecer, o decir `miss` o `no-cache`, pero **nunca `hit`**. En E8a-5 respondió `no-cache`.

### 6.4 Los archivos de `/build/` se guardan un año (`immutable`)

Los nombres de esos archivos cambian en cada versión. Primero busca uno:

```bash
ls ~/inmobiliaria/current/public/build/assets | head -5
```

Elige uno que termine en `.css` y pon su nombre en lugar de `<archivo>.css`:

```bash
curl -sI -u <usuario-de-prueba> https://<subdominio>/build/assets/<archivo>.css | grep -i -E 'cache-control|x-robots-tag'
```

Debe mostrar dos cabeceras:
- `cache-control: public, max-age=31536000, immutable`
- `x-robots-tag: noindex, nofollow`

### 6.5 Las fotos subidas no son `immutable`

1. Sube una foto a un proyecto desde el panel.
2. En el navegador, haz clic derecho sobre la foto → "Copiar dirección de la imagen".
3. Pégala, entre comillas simples, en lugar de `<dirección-de-la-foto>`:

   ```bash
   curl -sI -u <usuario-de-prueba> '<dirección-de-la-foto>' | grep -i -E 'cache-control|x-robots-tag'
   ```

Puede mostrar cualquier `cache-control`, **menos `immutable`**: una foto se puede reemplazar sin cambiar de nombre. En E8a-5 mostró `max-age=604800` (7 días). Debe mostrar `x-robots-tag: noindex, nofollow`.

## 7. Variante B de la protección (Apache 2.4)

**No hizo falta:** la plantilla (variante A) funciona en el LiteSpeed del hosting, comprobado en E8a-5. Esta variante queda solo por si el hosting cambia.

La plantilla usa `Satisfy any` y `Allow from env`, la sintaxis clásica de Apache.

**Cuándo usar esta variante.** Si en el punto 6 pasa cualquiera de estas cosas:
- el sitio responde `500`;
- `/.well-known/` pide contraseña;
- el sitio no pide contraseña.

En esos casos, LiteSpeed no aceptó esa sintaxis. Esta variante usa solo la de Apache 2.4.

**Cómo aplicarla:**

1. Reemplaza **todo** el contenido de `~/inmobiliaria/shared/htaccess-staging` por:

   ```apache
   # Staging protection, Apache 2.4 syntax: password for everything,
   # except /.well-known/ (AutoSSL).
   AuthType Basic
   AuthName "Sitio de pruebas"
   AuthUserFile "/home/<usuario>/.htpasswds/proteccion-inmobiliaria/passwd"

   SetEnvIf Request_URI "^/\.well-known/" WELL_KNOWN
   <RequireAny>
       Require env WELL_KNOWN
       Require valid-user
   </RequireAny>

   <IfModule mod_headers.c>
       Header always set X-Robots-Tag "noindex, nofollow"
   </IfModule>
   ```

   Deja `<usuario>` tal cual: el paso 2 lo cambia por tu carpeta personal, como en el punto 3.4.
2. Cambia el marcador y vuelve a armar el `.htaccess` de la versión activa, igual que lo hacen los scripts (la protección primero, luego el `.htaccess` de la versión, con permisos 644):

   ```bash
   cd ~/inmobiliaria
   sed -i "s|/home/<usuario>/|$HOME/|" shared/htaccess-staging
   grep -v '^[[:space:]]*#' shared/htaccess-staging | grep -q '<usuario>' && echo "ERROR: todavía tiene <usuario>"
   { cat shared/htaccess-staging; printf '\n'; cat current/deploy/public.htaccess; } > current/public/.htaccess.tmp && chmod 644 current/public/.htaccess.tmp && mv current/public/.htaccess.tmp current/public/.htaccess
   ```

   Si la segunda línea muestra "ERROR", revisa el archivo antes de seguir.
3. Repite los puntos 6.1 y 6.2.
4. Cuéntale a Claude cuál de las dos funcionó, para dejar esa en la plantilla del repositorio (`deploy/htaccess-staging.example`). Hasta entonces, cada versión nueva toma la protección de `shared/htaccess-staging`, así que la variante B se conserva.

## 8. Volver a la versión anterior

Si la versión nueva se porta mal:

```bash
bash ~/inmobiliaria/current/deploy/rollback.sh
```

- Pregunta antes de cambiar nada: escribe `si` para continuar.
- Vuelve a armar el `.htaccess` de la versión anterior con la protección de ese momento, guarda su caché, la activa, reinicia el PHP de la web de toda la cuenta y corre `app:doctor`. Tarda segundos. Como al desplegar, hazlo en horas de poco movimiento, salvo una urgencia.
- **El esquema de la base no vuelve atrás**: por eso las migraciones de una versión solo agregan (la versión anterior funciona con el esquema nuevo).
- Si hay más de una versión anterior, indica a cuál volver: `rollback.sh vX.Y.Z`.

### 8.1 Regresar a una versión posterior

`deploy.sh` la rechazaría, porque su carpeta ya está en `releases/`: se usa `rollback.sh` con su número. **Corre el script de la versión de destino, no el de `current`:**

```bash
bash ~/inmobiliaria/releases/vX.Y.Z/deploy/rollback.sh vX.Y.Z; echo "codigo: $?"
```

- **Por qué:** cada versión trae sus propios scripts, y `current` apunta a la versión anterior. Los de `v1.0.0-rc.3` y anteriores no reinician el PHP de la web: el regreso funciona, pero la versión vieja puede seguir saliendo hasta 2 minutos.
- Si la versión activa ya tiene el reinicio (`v1.0.0-rc.4` o posterior), el de `current` también sirve. Ante la duda, usa siempre el de destino.
- El script encuentra la instalación por su propia ubicación y lee en `current` cuál es la versión activa, así que da igual desde qué carpeta lo ejecutes.

Las dos direcciones se probaron en E8a-5, antes de que existiera el reinicio.

## 9. Una migración falla a medias

En MariaDB, una migración que falla a la mitad no se deshace sola. Por eso el script deja el sitio **en mantenimiento a propósito** y no intenta arreglar nada.

Una contraseña del dueño mal escrita **no** llega aquí: falla antes, en la copia de la base, y el sitio vuelve a subir solo (punto 4).

1. **No subas el sitio ni ejecutes nada más todavía.** La base puede haber quedado a medias, incluso si el error parece de permisos.
2. **Pega en el chat la salida del script.** El log del día está en `~/inmobiliaria/shared/storage/logs/`, y los errores del PHP de consola que lanzan los scripts, en `php-cli.log`, en esa misma carpeta; si hace falta una parte, revisa antes que no tenga datos de personas. Con Claude se decide entre:
   - **una versión nueva que corrija la migración**: es lo normal si la base quedó en un estado que la versión anterior sigue entendiendo;
   - **restaurar la copia que se hizo antes de migrar.** La más reciente es la primera que muestra `ls -t ~/inmobiliaria/backups`. Para restaurarla:

     ```bash
     gunzip -c ~/inmobiliaria/backups/<archivo>.sql.gz | mysql -u CUENTA_inmobiliaria_owner -p CUENTA_<base>
     ```

     - `-p` pide la contraseña del dueño sin mostrarla.
     - La copia recrea sus tablas, con sus triggers. Si la migración fallida alcanzó a crear una tabla nueva, esa tabla no está en la copia: Claude te dirá cuál borrar en phpMyAdmin.
     - Después, sube el sitio:

       ```bash
       cd ~/inmobiliaria/current
       /opt/alt/php83/usr/bin/php artisan up
       ```
     - Este procedimiento se prueba en E8b con una copia manual y una base desechable (punto 13.10).

## 10. Archivos (inodos) y espacio

La cuenta admite 250.000 archivos (inodos). El uso se ve en cPanel, en "Estadísticas" → "Uso de archivos". Para contar solo los de la instalación:

```bash
find ~/inmobiliaria | wc -l
```

Cada versión ocupa unos 12.500 inodos:
- 10.235 archivos y 1.469 carpetas, medidos en E8a-3;
- unas 800 vistas compiladas, que cada versión guarda dentro de su carpeta.

Con las dos que se conservan, unos 25.000. En E8a-5 (2026-12-29) la instalación con dos versiones midió 24.988 archivos y 183 MB, y la cuenta quedó en 90.160 de 250.000 archivos (36 %).

**Archivos `error_log`.** El PHP de consola del hosting escribe sus errores en un archivo `error_log` en la carpeta desde donde se ejecuta. Los scripts lo evitan con `php-cli.log` (punto 9), pero un comando de Artisan escrito a mano puede dejar uno en `current`. No afecta al sitio y se va con la versión; antes de pegarlo en el chat, revisa que no tenga rutas ni datos de personas.

**Antes de la importación de E8b:**
- revisa el uso de archivos con lo que mida el `--dry-run`. Cada foto importada deja dos archivos: la versión web y la miniatura;
- la papelera ya se vació (2026-12-29) y la carpeta del WordPress abandonado no existe. Su base sigue y se borra en la limpieza final, después de E8c.

## 11. Videos

- **Lo recomendado:** el enlace de YouTube o Vimeo. No ocupa espacio en el servidor.
- **Si subes un `.mp4`:** comprímelo antes con HandBrake, con el preset "Fast 720p30". Un video sin comprimir puede pasar del límite de subida y gasta disco y transferencia.

## 12. Tareas tuyas en GitHub

**Secreto de Dependabot `BRAND_GUARD_TERMS`.** Dependabot abre cada lunes pull requests con actualizaciones de dependencias. Esos pull requests no reciben los secretos de Actions, así que sin este secreto fallan el check obligatorio `tests`. Para crearlo:

1. En el repositorio, entra a "Settings" → "Secrets and variables" → "Dependabot" → "New repository secret".
2. Nombre: `BRAND_GUARD_TERMS`. Valor: el mismo que tiene el secreto de Actions con ese nombre.

Hazlo antes de que `.github/dependabot.yml` llegue a `main`, que es cuando Dependabot empieza a abrir pull requests.

## 13. Base definitiva e importación de la página anterior (E8b)

El orden y los motivos están en el plan (E8b). Aquí, los comandos. Marcadores: `<base>` (definitiva), `<base_e8a>` (la desechable), `<base_anterior>` (la de la página anterior), `<usuario_lectura>`, `<base_prueba>` y `<panel_anterior>` (la carpeta del panel anterior, dentro de tu carpeta personal).

Las copias manuales van en `~/respaldos-e8b`, **nunca en `~/inmobiliaria/backups`**: `activate.sh` borra allí todas menos las 3 últimas.

### 13.1 Base definitiva (cPanel)

1. En "Bases de datos MySQL", crea la base y agrégale los dos usuarios que ya existen:
   - `CUENTA_inmobiliaria_owner`, con todos los privilegios;
   - `CUENTA_inmobiliaria_app`, solo con `SELECT`, `INSERT`, `UPDATE` y `DELETE`.
2. En phpMyAdmin:

   ```sql
   ALTER DATABASE `CUENTA_<base>` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

La base de E8a no se borra todavía: es tu vuelta atrás.

### 13.2 Usuario de solo lectura (cPanel y Terminal)

Crea `CUENTA_<usuario_lectura>` y agrégalo solo a `CUENTA_<base_anterior>`, marcando **solo `SELECT`**. Compruébalo con el cliente `mysql`:

```bash
mysql --no-defaults -u CUENTA_<usuario_lectura> -p CUENTA_<base_anterior>
```

```sql
SELECT TABLE_SCHEMA, PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES;
SELECT COUNT(*) FROM projects;
UPDATE projects SET name = name WHERE 1 = 0;
DELETE FROM projects WHERE 1 = 0;
CREATE TABLE prueba_permiso (id INT);
```

- La primera debe mostrar una sola fila, con `SELECT`, y la segunda debe funcionar.
- Las tres últimas deben dar **ERROR 1142**. `WHERE 1 = 0` evita tocar datos aunque sobrara el permiso.
- Si `CREATE TABLE` funciona, detente, corrige el permiso y borra esa tabla en phpMyAdmin.
- No uses `SHOW GRANTS`: muestra el hash de la contraseña.

### 13.3 Archivos de la página anterior

```bash
RUTA="$(realpath -e ~/<panel_anterior>/storage/app/public)" && echo "$RUTA" && find "$RUTA" -type f | wc -l
```

Debe mostrar la ruta y un número mayor que 0. Si dice que no existe o el número es 0, `<panel_anterior>` no es la carpeta correcta. Esa ruta, completa, es `LEGACY_STORAGE_PATH`. No la pegues en el chat.

### 13.4 Pasar a la base definitiva

El sitio usa la configuración en caché: editar el `.env` no lo cambia hasta activar la versión nueva. **No ejecutes `optimize` entre medio.**

1. Copia la base de E8a:

   ```bash
   mkdir -p ~/respaldos-e8b && chmod 700 ~/respaldos-e8b
   (set -o pipefail; umask 077; mysqldump --no-defaults --default-character-set=utf8mb4 --single-transaction --routines --triggers --no-tablespaces -u CUENTA_inmobiliaria_owner -p CUENTA_<base_e8a> | gzip > ~/respaldos-e8b/base-e8a.sql.gz); echo "codigo: $?"
   gzip -t ~/respaldos-e8b/base-e8a.sql.gz && echo "copia completa"
   ```

2. Con `nano ~/inmobiliaria/shared/.env`, cambia `DB_DATABASE` a `CUENTA_<base>` y agrega `LEGACY_DB_DATABASE`, `LEGACY_DB_USERNAME`, `LEGACY_DB_PASSWORD` y `LEGACY_STORAGE_PATH`. `LEGACY_VIDEO_OVERRIDES_PATH` es opcional: la carpeta de los videos comprimidos.
3. Sube el paquete y despliega como en el punto 4. Pide la contraseña del dueño y aplica todas las migraciones. **El código 3 es normal si la única falla es el cron:** la base nueva todavía no tiene su latido.

   **Aquí se prueba el cambio inmediato de versión**, con opcache todavía apagado: haz el punto 4.1 antes y después de desplegar. No se puede mirar en `/panel/servidor`, porque la base nueva todavía no tiene usuarios. El nombre debe pasar de inmediato de `app-CnkiUgfl.js` a `app-C74AmPDF.js`. Como la base definitiva está vacía, este despliegue aplica todas las migraciones: es posible que tarde más de 2 minutos y no cuente: la prueba que decide es la del paso 6.
4. Aparta los archivos de prueba. **Es obligatorio antes de importar:** los proyectos nuevos empiezan otra vez en el número 1 y compartirían carpeta con ellos.

   ```bash
   mv ~/inmobiliaria/shared/storage/app/public ~/respaldos-e8b/public-e8a
   mv ~/inmobiliaria/shared/storage/app/private ~/respaldos-e8b/private-e8a
   mkdir ~/inmobiliaria/shared/storage/app/public ~/inmobiliaria/shared/storage/app/private
   ```

5. Dos o tres minutos después, crea el administrador y revisa:

   ```bash
   cd ~/inmobiliaria/current
   /opt/alt/php83/usr/bin/php artisan users:create
   /opt/alt/php83/usr/bin/php artisan app:doctor
   ```

   Configura el doble factor con código, sin passkeys: dependen del dominio y no servirían después de E8c. Entra a `/panel/servidor`: la versión debe ser `v1.0.0-rc.4`.
6. **Prueba que decide si el cambio de versión es inmediato**, antes de importar y con opcache todavía apagado. Ninguno de los dos cambios migra, así que tardan segundos. Haz el punto 4.1 completo con cada uno, **incluido el reposo de más de 2 minutos antes de cada cambio**:

   ```bash
   bash ~/inmobiliaria/current/deploy/rollback.sh v1.0.0-rc.3; echo "codigo: $?"
   ```

   ```bash
   bash ~/inmobiliaria/releases/v1.0.0-rc.4/deploy/rollback.sh v1.0.0-rc.4; echo "codigo: $?"
   ```

   **El segundo corre desde `releases/v1.0.0-rc.4`, no desde `current`:** en ese momento `current` es rc.3, y su `rollback.sh` no reinicia el PHP de la web. Con él, el cambio podría tardar 2 minutos y la prueba parecería fallar sin que el reinicio tenga la culpa (punto 8.1). Termina siempre con rc.4 activa: compruébalo en `/panel/servidor`.

### 13.5 Prueba sin escribir nada

```bash
cd ~/inmobiliaria/current
(umask 077; /opt/alt/php83/usr/bin/php artisan legacy:import --dry-run > ~/respaldos-e8b/prueba.log 2>&1); tail -n 3 ~/respaldos-e8b/prueba.log
```

El reporte trae nombres de asesores y rutas de archivos: no lo pegues completo en el chat. Este filtro los quita; revisa el resultado antes de pegarlo:

```bash
LC_ALL=C sed -E 's/^- (\[[0-9]+\/[0-9]+\] )?.* \(n\.º ([0-9]+)\)$/- \1n.º \2/; /versión "/!s/"[^"]*"/"…"/g; s/^(    · Foto )"[^"]*"/\1"…"/; s/: .* no existe\.$/: … no existe./; s/(según sus inmuebles\): ).*/\1…/' ~/respaldos-e8b/prueba.log > ~/respaldos-e8b/prueba-para-claude.txt
less ~/respaldos-e8b/prueba-para-claude.txt
```

### 13.6 Copia antes de importar

```bash
(set -o pipefail; umask 077; mysqldump --no-defaults --default-character-set=utf8mb4 --single-transaction --routines --triggers --no-tablespaces -u CUENTA_inmobiliaria_owner -p CUENTA_<base> | gzip > ~/respaldos-e8b/antes-de-importar.sql.gz); echo "codigo: $?"
gzip -t ~/respaldos-e8b/antes-de-importar.sql.gz && echo "copia completa"
test ! -e ~/respaldos-e8b/app-antes && cp -a ~/inmobiliaria/shared/storage/app ~/respaldos-e8b/app-antes && echo "archivos copiados"
```

Debe decir `codigo: 0`, `copia completa` y `archivos copiados`. Si no, no importes.

### 13.7 Importación real

```bash
cd ~/inmobiliaria/current
LOG=~/respaldos-e8b/importacion-$(date +%Y%m%d-%H%M%S).log
(umask 077; nohup setsid flock -n ~/respaldos-e8b/import.lock bash -c 'umask 022; nice -n 10 /opt/alt/php83/usr/bin/php -d memory_limit=512M artisan legacy:import; echo "codigo: $?"' > "$LOG" 2>&1 < /dev/null &)
```

Sigue aunque cierres la Terminal, y cada ejecución deja su propio log. Cada asesor y cada proyecto aparece al terminarlo, con un contador (`[3/14]`):

```bash
tail -f "$(ls -t ~/respaldos-e8b/importacion-*.log | head -n 1)"
```

Sal de `tail` con Ctrl+C: la importación no se detiene. Mientras corre, no edites nada en el panel ni subas otra versión.

**Duración estimada para 14 proyectos:** de 5 a 20 minutos con unas 15 fotos por proyecto, y hasta 40 si todos tuvieran el máximo de 40 fotos. Es un cálculo a partir de 0,5 a 0,9 segundos por foto en el computador, suponiendo que el hosting sea de 2 a 4 veces más lento.

| Última línea | Qué hacer |
|---|---|
| `codigo: 0` | Terminó bien: sigue con el punto 13.8. |
| `codigo: 1` | Algo no se importó por un error: repite los mismos comandos. Si el log solo dice que configures las `LEGACY_*`, corrige antes el `.env` (punto 5). |
| `codigo: 137`, o ninguna y ya no corre | Se cortó: repite los mismos comandos. |
| Otro código | Pega en el chat las últimas líneas del log, sin nombres ni rutas. |

- **Repetirla es seguro:** lo que ya entró no cambia ni se duplica, y continúa con lo que falta. El proyecto que estaba a medias se importa completo; pueden quedar algunos archivos sueltos de ese intento, que no estorban.
- Para saber si sigue corriendo: `pgrep -f 'artisan legacy:import' > /dev/null && echo "sigue" || echo "terminó"`.
- Un proyecto que falló y entra en la repetición queda al final del orden: se acomoda en "Orden en el sitio", después de verificar.
- Si el mismo elemento falla dos veces, no insistas: pega en el chat solo el texto de su error.
- Una foto que falta o que no se puede procesar no es un error: queda anotada en el log y no se vuelve a intentar. Se sube a mano.

### 13.8 Verificación, justo después de importar

**Antes de asignar asesores y antes de editar nada en el panel:**

```bash
cd ~/inmobiliaria/current
/opt/alt/php83/usr/bin/php artisan legacy:verify; echo "codigo: $?"
```

Compara lo importado con la base anterior, siempre por su número anterior, nunca por nombre ni posición: nombres de proyectos y asesores, fotos, videos y asesores asignados. Solo lee.

| Código | Qué significa |
|---|---|
| `0` | "0 diferencias": todo cuadra. |
| `1` | Hay diferencias. No sigas: pega la salida en el chat. |
| `2` | No se pudo comparar (faltan las `LEGACY_*` o falló la conexión). |

- **Qué debes ver en el resumen:** `Proyectos: 14 → 14`, `Asesores activos: 11 → 11` y `Asignaciones: 0 → 0`. La base anterior no tiene inmuebles (`properties` está vacía), así que la importación no asigna ningún asesor.
- **Solo vale en este momento.** Después, cada asesor que asignes a mano aparecería como diferencia, porque la base anterior no tiene con qué respaldarlo. Lo mismo pasa con un nombre o un video que cambies.
- **Puedes pegar toda la salida en el chat:** usa números, sin nombres, teléfonos, correos ni rutas.
- **"Avisos" no son diferencias:** son cosas que la importación deja fuera por regla. Si a un proyecto le faltan fotos o su video, el motivo está en el log de la importación.
- No abre las fotos: comprueba de qué proyecto viene cada una, no cómo se ve. La foto de cada asesor no se compara, porque la importación no guarda de dónde salió: revísala en el panel.

### 13.9 Deshacer y empezar de nuevo

Solo si la verificación encuentra diferencias que no se puedan corregir, y **antes de empezar a editar en el panel**: también borraría ese trabajo. Una importación que se corta no necesita esto: se repite. La página anterior no cambia nunca.

**Revisa bien el nombre de la base antes de presionar Enter:** la copia reemplaza sus tablas.

```bash
cd ~/inmobiliaria/current
/opt/alt/php83/usr/bin/php artisan down
gunzip -c ~/respaldos-e8b/antes-de-importar.sql.gz | mysql --no-defaults -u CUENTA_inmobiliaria_owner -p CUENTA_<base>
mv ~/inmobiliaria/shared/storage/app ~/respaldos-e8b/app-fallida-$(date +%Y%m%d-%H%M%S)
cp -a ~/respaldos-e8b/app-antes ~/inmobiliaria/shared/storage/app
/opt/alt/php83/usr/bin/php artisan up
```

Si algún comando muestra un error, detente ahí y avísale a Claude. Si todo sale bien, repite desde el punto 13.7.

### 13.10 Prueba de restauración

1. La copia que hizo `activate.sh` en 13.4 es de la base vacía: solo sirve para comprobar el juego de caracteres. Debe dar 1 o más:

   ```bash
   gunzip -c "$(ls -t ~/inmobiliaria/backups/*.sql.gz | head -n 1)" | grep -c 'SET NAMES utf8mb4'
   ```

2. Haz la copia con datos:

   ```bash
   (set -o pipefail; umask 077; mysqldump --no-defaults --default-character-set=utf8mb4 --single-transaction --routines --triggers --no-tablespaces -u CUENTA_inmobiliaria_owner -p CUENTA_<base> | gzip > ~/respaldos-e8b/despues-de-importar.sql.gz); echo "codigo: $?"
   gzip -t ~/respaldos-e8b/despues-de-importar.sql.gz && echo "copia completa"
   ```

3. En cPanel, crea `CUENTA_<base_prueba>`, agrega solo al usuario dueño y hazle el mismo `ALTER DATABASE` de 13.1.
4. Restaura en ella, revisando el nombre:

   ```bash
   gunzip -c ~/respaldos-e8b/despues-de-importar.sql.gz | mysql --no-defaults -u CUENTA_inmobiliaria_owner -p CUENTA_<base_prueba>
   ```

5. En phpMyAdmin:

   ```sql
   SELECT DEFINER, COUNT(*) FROM information_schema.TRIGGERS
   WHERE TRIGGER_SCHEMA = 'CUENTA_<base_prueba>' GROUP BY DEFINER;

   SELECT (SELECT COUNT(*) FROM `CUENTA_<base>`.projects) AS proyectos,
          (SELECT COUNT(*) FROM `CUENTA_<base_prueba>`.projects) AS proyectos_copia,
          (SELECT COUNT(*) FROM `CUENTA_<base>`.project_media) AS fotos,
          (SELECT COUNT(*) FROM `CUENTA_<base_prueba>`.project_media) AS fotos_copia;
   ```

   Deben salir 16 triggers con un solo DEFINER, `CUENTA_inmobiliaria_owner@localhost`, y los conteos iguales. Mira también que una descripción con emojis se lea bien.
6. Borra `CUENTA_<base_prueba>`.

### 13.11 opcache

Después de importar y antes de revisar el contenido, en horas de poco movimiento, y **solo si la prueba del punto 13.4, paso 6, salió bien**. Es de toda la cuenta: también cambia los otros sitios.

1. **Antes:** por cada sitio de la cuenta, anota una página y una acción (un formulario o el ingreso) y comprueba que funcionan. Mira también "Uso de recursos".
2. **Activa** en cPanel, "Seleccionar versión de PHP", la extensión `opcache`, con `validate_timestamps=1`, `revalidate_freq=2`, `memory_consumption=128`, `interned_strings_buffer=16`, `max_accelerated_files=20000` y `enable_cli=0`. Si cPanel no deja cambiar alguna, avísale a Claude antes de seguir.
3. **Comprueba** en `/panel/servidor` que opcache aparece activo y que la versión es `v1.0.0-rc.4`. Deja esa página abierta, sin recargarla.

   **En los pasos 4 y 6, deja primero el sitio en reposo más de 2 minutos.** Luego recarga la página varias veces justo antes de ejecutar el comando** y otra vez apenas termine. Si entre las dos pasan más de 2 minutos, no cuenta: repite con otro cambio de versión.
4. **Vuelve a rc.3** y recarga la página varias veces: la versión debe pasar de inmediato a `v1.0.0-rc.3`, sin alternar.

   ```bash
   bash ~/inmobiliaria/current/deploy/rollback.sh v1.0.0-rc.3; echo "codigo: $?"
   ```

5. **Borra la carpeta de rc.4** (si prefieres regresar sin reinstalar, no la borres: usa el comando del punto 8.1 y salta al paso 7), porque `deploy.sh` no instala una versión que ya está en `releases/`. El comando comprueba antes que `current` no apunte a ella:

   ```bash
   cd ~
   ACTIVA="$(realpath -e ~/inmobiliaria/current)" && VIEJA="$(realpath -e ~/inmobiliaria/releases/v1.0.0-rc.4)" && if [ "$ACTIVA" = "$VIEJA" ]; then echo "NO se borró: current apunta a rc.4"; else rm -rf -- ~/inmobiliaria/releases/v1.0.0-rc.4 && echo "borrada; activa: $(basename "$ACTIVA")"; fi
   ```

   Debe decir `borrada; activa: v1.0.0-rc.3`. Con cualquier otra respuesta, no sigas.
6. **Sube otra vez** el paquete de rc.4 y su `.sha256` a `inmobiliaria/uploads` (`deploy.sh` los borró al terminar) y despliega. Al recargar, la versión debe ser `v1.0.0-rc.4` de inmediato. Aquí sí se usa el `deploy.sh` de `current` (rc.3), porque la activación la hace el script que viene en el paquete de rc.4, que sí reinicia el PHP.

   ```bash
   bash ~/inmobiliaria/current/deploy/deploy.sh ~/inmobiliaria/uploads/inmobiliaria-v1.0.0-rc.4.tar.gz; echo "codigo: $?"
   ```

7. **Repite la revisión de los otros sitios** en el momento, a las 24 y a las 72 horas. Si algo falla en ellos, desmarca la extensión. Si la versión no cambia de inmediato, sigue el punto 4.2.

### 13.12 Revisión del contenido

Quién la hace y desde cuándo se define después de importar.

- **Asignar los asesores a mano en el panel**, proyecto por proyecto: la importación no asigna ninguno. Solo después de `legacy:verify`.
- **Proyectos:** cantidad y orden; nombres, tildes, emojis y saltos de línea; zona y municipio.
- **Fotos repetidas:** revisar que ninguna foto esté dos veces en la galería, sobre todo la portada. Si la página anterior solo tenía la portada en tamaño reducido y la misma imagen completa en la galería, entran las dos y `legacy:verify` no lo detecta. Borra la de menor calidad; si la que queda no es la portada, márcala como portada.
- **Fotos y videos:** portada, orden, que ninguna esté girada, y que cada video sea el correcto y se reproduzca. También la foto de cada asesor.
- **Lo que no se importa y se carga a mano:** financiación, valor del m², unidades (por CSV), amenidades, servicios, tiempos de llegada, datos jurídicos, brochure, plano general y ubicación en el mapa.
- **Asesores:** entran privados. Cada uno se hace público con su autorización firmada.
- **Antes de publicar el primer proyecto:** los ajustes del sitio y la política de datos.

### 13.13 Cierre

- **Cuando la revisión confirme fotos y videos, antes de E8c:** quita las `LEGACY_*` de `shared/.env`, guarda la configuración otra vez (punto 5) y borra `CUENTA_<usuario_lectura>` en cPanel y la carpeta de los videos comprimidos, si la usaste. Desde ahí, `legacy:import` y `legacy:verify` ya no funcionan.
- **Borra la base de E8a** en cPanel. Los usuarios se conservan.
- **Al cerrar E8b**, borra `~/respaldos-e8b`, salvo `despues-de-importar.sql.gz`, que se guarda hasta E8c. Esa carpeta tiene datos personales.

## 14. Lo que viene después

E8a terminó el 2026-12-29 con la primera subida (E8a-5). Sigue E8b.

- **E8b:**
  - base definitiva, con migraciones y `users:create` otra vez con estos mismos scripts;
  - la importación de la página anterior y su verificación con `legacy:verify` (punto 13);
  - activar opcache, con la revisión de los otros sitios de la cuenta;
  - la revisión del contenido, que empieza por asignar los asesores a mano;
  - las copias de seguridad del hosting y una restauración de prueba.
- **E8c:**
  - cambio de dominio;
  - borrar `shared/htaccess-staging` y volver a armar el `.htaccess`;
  - `APP_ENV=production`.

Cada paso está en `docs/specs/fase-1-plan.md`.
