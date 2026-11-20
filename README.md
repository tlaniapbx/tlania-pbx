```
  ___               _          _ 
 |_ _|___ ___  __ _| |__   ___| |
  | |/ __/ __|/ _` | '_ \ / _ \ |
  | |\__ \__ \ (_| | |_) |  __/ |
 |___|___/___/\__,_|_.__/ \___|_|
```

Tlania es una distribución y una interfaz gráfica de código abierto para sistemas de comunicaciones unificadas, basada en [Issabel](https://www.issabel.org/ "Sitio de Issabel").

Usa como núcleo el software de PBX de código abierto [Asterisk©](http://www.asterisk.org/ "Página de Asterisk").

PBX
----

Módulos de PBX de la interfaz de Issabel: consola de Asterisk, conferencias, carga masiva de
extensiones, festival, editor de archivos, monitoreo (grabaciones de llamadas), códigos QR,
grabaciones, voicemail y el inicio de sesión único (SSO) hacia issabelPBX (`/admin`).

Modernización (rama `modernization`)
----

Este fork porta el módulo a **AlmaLinux 10 + PHP 8.5 (Remi) + MariaDB 11.8 + Asterisk 24**,
junto con los forks `framework`, `firstboot`, `config_helpers` e `issabelPBX`.

**Empaquetado (EL10):**

- Las dependencias son paquetes, no rutas (`procps-ng` en lugar de `/sbin/pidof`, `util-linux`
  para `runuser`/`setsid`).
- `festival` y `picotts` no existen para EL10 ni EPEL 10, así que son `Suggests`: el módulo
  festival muestra "no instalado" y los AGI de voz siguen la llamada sin él. Festival se maneja
  con una unidad systemd (`festival.service`, deshabilitada por defecto), no con SysV.
- `issabel-my_extension` e `issabel-system` ya están portados en sus propios forks, pero no
  figuran como dependencias hasta que haya un repositorio EL10 firmado que los publique (los
  paquetes el8 tienen una firma SHA1 que EL10 rechaza).
- Se eliminaron `/bin/asterisk.reload` (secreto de AMI fijo), las migraciones de 1.6 y la
  configuración de chan_sip.

**Lo que ejecuta root:** el `%post` ya no hace `chown -R` de `/var/www/html` ni usa archivos
fijos en `/tmp`. `setup/installer.php` corre como el usuario `asterisk` (`setsid -w runuser`,
sin shell), usa PDO para SQLite y escribe con archivo temporal y renombrado. El archivo de SSO
no viaja en el paquete bajo `/var/www/html/admin` (rpm crearía ese directorio como root antes
de que issabelPBX lo llene): `installer.php` lo copia cuando issabelPBX ya está instalado. El
código de los módulos queda de root, de solo lectura para el servidor web.

**Asterisk 24:**

- Conferencias con **ConfBridge** en lugar de MeetMe (eliminado en Asterisk 21): listar,
  silenciar, expulsar e invitar por AMI. Las conferencias programadas conservan su tabla de
  reservas; el acceso por teléfono pasa por `issabel-conference-booking.agi` (sala, PIN y
  horario, en la zona horaria del servidor) y el contexto `[issabel-conference-booking]`, al que
  hay que apuntar un código de servicio o un destino personalizado.
- La intervención de llamadas (`intervenir.agi`) usa `ChanSpy` en lugar de MeetMe.
- La carga masiva de extensiones crea dispositivos **PJSIP** (una fila `sip` se traduce) con
  las mismas claves que guarda la interfaz de issabelPBX, y recarga como lo hace issabelPBX.
  El CSV descargado entrecomilla cada celda (RFC 4180), así que un identificador de llamada
  o una clave con comillas o comas se vuelve a cargar sin cambios.

**PHP 8.5 y seguridad:**

- Constructores PHP4 de voicemail convertidos; avisos de `E_ALL` corregidos en todos los
  módulos; contraseñas de las conexiones a la base codificadas (caracteres especiales).
- SSO: cookie de sesión `HttpOnly`, `SameSite=Lax` y `Secure` en HTTPS; `unserialize` sin
  objetos; registro de auditoría saneado.
- Editor de archivos y consola de Asterisk solo para administradores. El editor solo acepta
  `*.conf` dentro de `/etc/asterisk`. La consola solo acepta comandos de consulta y rechaza los
  que muestran secretos (`pjsip show auth`, `database show`).

**Pruebas:** `tests/` tiene scripts PHP y bash (`php tests/<archivo>.php`,
`bash tests/packaging_test.sh`). La capa de docker `pbxmodule` (repositorio de trabajo) instala
el RPM sobre la imagen de issabelPBX para probarlo en vivo.

License
----

GPLv2 or Later

>This program is free software; you can redistribute it and/or
>modify it under the terms of the GNU General Public License
>as published by the Free Software Foundation; either version 2
>of the License, or (at your option) any later version.

>This program is distributed in the hope that it will be useful,
>but WITHOUT ANY WARRANTY; without even the implied warranty of
>MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
>GNU General Public License for more details.

>You should have received a copy of the GNU General Public License
>along with this program; if not, write to the Free Software
>Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.

### jQuery 3 (noviembre 2026)

Requiere `issabel-framework >= 5.0.0-11` (jQuery 3.7.1, jQuery UI 1.14.2). Se reemplazó jquery.ibutton por un interruptor on/off propio compatible con jQuery 3, las gráficas de monitoring usan el Chart.js 4 del framework y se modernizó el código jQuery de los módulos. El modal de DataTables Responsive de monitoring enlaza el cierre con `.on("click")`, sin avisos de jquery-migrate.
- Carga masiva: la actualización de extensiones IAX compara el id como texto (MariaDB estricto).
- Con el acceso directo a issabelPBX desactivado, `/admin/config.php` sin sesión de Issabel redirige al login de Issabel (antes el login propio de issabelPBX seguía funcionando).
- Carga masiva: al reimportar un equipo PJSIP existente, cada ajuste que el CSV no trae conserva el valor guardado (antes volvía al valor por defecto y se perdía lo configurado en la interfaz).

Créditos y licencia
----

Tlania está basada en [Issabel](https://www.issabel.org/) y es software de código abierto. Este repositorio conserva las licencias y los avisos de copyright del software original (ver el archivo `LICENSE`, la etiqueta `License` del paquete y las cabeceras de cada archivo).

La modernización de esta versión (AlmaLinux 10, PHP 8.5, Asterisk 24 y MariaDB 11.8) fue realizada por **Evert Daniel Romero Garrido** ([taniapbx@gmail.com](mailto:taniapbx@gmail.com)).
