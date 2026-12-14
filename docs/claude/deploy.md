# Deploy: Macro (cPanel) y Bar777 (CloudPanel)

Detalle movido desde `CLAUDE.md` (sin cambios de contenido). `CLAUDE.md` indica cuándo leer este archivo.

### Deployment a producción — Cliente Macro (Sedacosmetica)

**Servidor propio del cliente Macro (Sedacosmetica):** `sedvouco@bh7104` — CentOS, cPanel, **requiere PHP 8.3 o superior** (`/opt/cpanel/ea-php83/root/usr/bin/php`; el `ea-php82` anterior ya no alcanza: `PHP_BIN` de `~/deploy-nominapp.conf` y el cron deben apuntar al mismo binario 8.3, y `deploy.sh verificar` lo comprueba), Node 16 (sin RAM suficiente para Vite build). Esta sección aplica únicamente a la instalación de Macro; ver la sección siguiente para Bar777 (infraestructura de TechForge, mecanismo distinto).

**Limitación Node 16:** Vite 6 + Rollup requieren Node ≥18 y ~512MB RAM para compilar. El servidor falla con `RangeError: WebAssembly.instantiate(): Out of memory`. **Solución permanente: buildear en la PC con `Preparar-Build.ps1 -SinSubir` y subir `build.tar.gz` a mano por el Administrador de archivos de cPanel** (no hay SSH desde fuera del hosting).

**Deploy manual (sin automatización posible):** el hosting de Macro (cPanel, recursos limitados) no permite disparar el deploy automáticamente. El antiguo mecanismo vía webhook (`public/deploy.php`, disparado por GitHub Actions en push a `main`) fue removido del repo (commit `0b1cd93`). **En Macro no hay acceso SSH desde fuera del hosting (confirmado dic. 2026): todo se hace desde la terminal web y el Administrador de archivos de cPanel.** Eso significa que el build se arma en la PC con `Preparar-Build.ps1 -Servidor <usuario@dominio> -SinSubir` (el `-Servidor` es obligatorio aunque no se use), se sube `build.tar.gz` a mano a la carpeta personal del usuario y se corre `~/deploy-nominapp.sh verificar` y `actualizar` en la terminal de cPanel; nunca indicar `scp` ni `rsync` para Macro. `deploy.sh actualizar` ejecuta en orden los mismos pasos que antes corría el webhook (más la publicación de assets de Livewire y Filament):
1. `artisan down`
2. `git pull origin main`
3. `composer install --no-dev --optimize-autoloader`
4. `artisan migrate --force`
5. `artisan optimize:clear && optimize && filament:optimize`
6. `artisan queue:restart`
7. `artisan up`

Si un paso falla, `deploy.sh` vuelve solo al commit anterior cuando la base todavía no cambió, y deja el sitio en mantenimiento si falló después de migrar: ahí hay que diagnosticar y usar `deploy.sh restaurar [--db]` (ver «Script de deploy para servidores cPanel»).

**Antes de deployar manualmente a Macro verificar:**
- El motor por defecto del servidor es **MyISAM**: poner `DB_ENGINE=InnoDB` en el `.env` **antes** de migrar (`config/database.php` lo lee; vacío o sin definir deja el del servidor). Sin eso la primera migración falla con «Specified key was too long» y deja la tabla a medias. No hace falta cron de cola (nada usa `ShouldQueue`): solo el del programador
- Si hay nuevas variables de entorno (`.env`), agregarlas al servidor antes de correr el deploy
- Si hay cambios en assets frontend (Blade, JS, CSS), armar el build en la PC con Preparar-Build.ps1 -Servidor <usuario@dominio> -SinSubir y subir uild.tar.gz a la carpeta personal del usuario por el Administrador de archivos antes de correr ctualizar.

**Script de deploy para servidores cPanel (`scripts/cpanel/`):** `deploy.sh` (servidor; modos `verificar`, `actualizar`, `restaurar [--db]`, `logs` (rota `storage/logs/cron.log` por encima de `LOG_MAX_MB`; `actualizar` también lo hace y `verificar` avisa de `cron.log` grande, `LOG_LEVEL=debug` y `APP_DEBUG=true` en producción); se copia a un temporal antes de ejecutarse porque `git pull` puede reemplazarlo; lee `~/deploy-nominapp.conf`, fuera del repo; recupera solo el sitio si falla antes de migrar y lo deja en mantenimiento si falla después) y `Preparar-Build.ps1` (PC; arma `build.tar.gz` con `public/build/commit.txt` y lo sube por `scp`; va en ASCII). Guía: `docs/deploy-cpanel.md`. Mantenerlos en ASCII y sin nombres de clientes ni hosts. `verificar` también comprueba que `PHP_BIN` cumpla lo que exigen `vendor/composer/platform_check.php` y el `composer.json` de `origin/<rama>` (`check_php_requirements()`): antes un `PHP_BIN` viejo pasaba la verificación y `artisan down` fallaba recién al actualizar. La lista de commits pendientes usa `git log -15` (con `pipefail`, `| head -15` abortaba con código 141 si había más de 15). Un test (`CpanelDeployScriptsTest`) también exige que `composer.lock` coincida con `composer.json`.

**Variables de entorno requeridas en producción:**
- `GOOGLE_MAPS_API_KEY` — requerida por `cheesegrits/filament-google-maps` para el mapa de sucursales

**Scheduler configurado** (`crontab -l`):
```
* * * * * cd /ruta/nominapp && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> storage/logs/cron.log 2>&1
```
Tareas activas: las define `routes/console.php` (unas 40, dic. 2026; `php artisan schedule:list` las muestra con su horario). Antes figuraban acá solo 6 y la lista quedó vieja: no repetirla, consultar el archivo.

### Deployment a Bar777 (VPS TechForge — CloudPanel)

Distinto del servidor cPanel de arriba. Bar777 corre en un VPS de TechForge (`144.202.33.145`, CloudPanel), con su propio site user y checkout del repo (la instancia Arca ya no existe).

**Mecanismo:** GitHub Actions se conecta directo por SSH y ejecuta el deploy él mismo (no hay webhook ni script server-side como `deploy.php`). La lógica del pipeline vive en un **workflow reusable** compartido: `nextup-py/deploy-actions/.github/workflows/laravel-deploy.yml`. El `deploy.yml` de este repo (`nominapp`) es solo un caller con un job por instancia (`deploy-bar777`, `deploy-nextup-demo`), disparado manualmente vía `workflow_dispatch` eligiendo la instancia.

**Usuario SSH dedicado:** `bar777-deploy` (usuario SSH separado del site user original de CloudPanel, creados en Sites → SSH/FTP → Add User). Tiene su propia clave SSH y está en el grupo Unix del site user (acceso a archivos vía permisos de grupo, no por ser dueño).

**Deploy Key de solo lectura:** `git pull` en el servidor se autentica con una Deploy Key de solo lectura del repo (guardada en `~/.ssh/id_ed25519` de `bar777-deploy`). Es independiente de la clave SSH que usa GitHub Actions para conectarse al servidor.

**Pasos del deploy** (job `deploy`, corre después de que pasa el job `test` con Pest + MySQL de servicio):
1. `artisan down`
2. `git pull origin main`
3. `composer install --no-dev --optimize-autoloader`
4. `artisan storage:link` (idempotente)
5. `npm ci` + build de Vite con ruta absoluta (`node_modules/.bin/vite build`, no `npm run build`, por riesgo de PATH en shell no interactiva)
6. Backup de BD (`mysqldump` + rotación de 7)
7. `artisan migrate --force`
8. `livewire:publish --assets`, `filament:assets`, `optimize:clear`, `optimize`, `filament:optimize`, `queue:restart`
9. `artisan up`
10. Rollback automático (`trap ERR`) al SHA anterior si cualquier paso falla
11. Tag de release best-effort (`|| true` — la Deploy Key es de solo lectura, no puede pushear tags)
12. Health check HTTP post-deploy

**Secrets** (Repository secrets en `nominapp`, prefijados `BAR777_*` / `NEXTUP_DEMO_*` — no Environment secrets, porque un job que llama a un reusable workflow no puede tener `environment:` seteado): `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`, `DEPLOY_PATH`, `APP_URL`.

**Documentación completa** (arquitectura, gotchas encontrados, decisiones de diseño): ver `nominapp-pipeline-deploy-ssh-reusable-workflow.md` en Drive, carpeta `05-Infraestructura`.
