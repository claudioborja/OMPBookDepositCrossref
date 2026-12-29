# OMP Book Deposit Crossref

[English](README.en.md)

Exporta metadatos de libros y capítulos publicados en Open Monograph Press a XML Crossref 5.4.0. Puedes descargar el lote para subirlo manualmente o enviarlo a los entornos de pruebas y producción de Crossref desde OMP.

Desarrollado por Claudio Borja en [SOFTECAPPS S.A.S.](https://softecsa.com). Licencia [GPL v3](LICENSE).

## Instalar o actualizar

1. Haz un respaldo de la instalación y la base de datos.
2. Instala el paquete de `dist/` desde **Configuración → Plugins** o despliega su carpeta `OMPBookDepositCrossref` en `plugins/importexport/`. Si lo actualizas manualmente, registra la versión con el mecanismo de actualización de OMP y verifica que aparezca en **Herramientas → Importar/Exportar**.
3. Abre **OMP Book Deposit Crossref** como gestor de la editorial o administrador del sitio.

La versión 1.2 se orienta a OMP **3.5.0-7**. Requiere PHP 8.1 o superior con DOM y libxml. Para depósito directo habilita también cURL. OMP 3.4.0-8 y 3.5.0-4 se probaron con el exportador original. La compatibilidad integral de la versión 1.2 con esas versiones anteriores queda pendiente.

## Buscar, seleccionar y exportar

El listado solicita **10 libros publicados por página, con el último registro primero** mediante la API de OMP. Conserva el buscador y los filtros editoriales del panel de OMP. La selección se mantiene al cambiar de página o filtro. El contador muestra la selección completa, con un límite de 100 libros por lote.

**Exportar XML** valida el lote y lo descarga. El plugin comprueba que cada libro publicado pertenezca a la editorial activa y que tenga DOI propio o al menos un capítulo con DOI. Un lote inválido muestra el error antes de descargarlo.

El XML incluye monografías, volúmenes colectivos, series con ISSN y capítulos. Cuando existen, incorpora contribuyentes, ORCID, afiliaciones, resúmenes JATS, ISBN, páginas y referencias del libro. Una serie sin ISSN se exporta como libro independiente. El [esquema oficial](https://www.crossref.org/schemas/crossref5.4.0.xsd) se valida localmente.

## Configurar el depósito directo

La pantalla **Configuración** abre por separado y guarda el usuario y el entorno de Crossref de la editorial. Configura la contraseña en el entorno del proceso PHP, con el ID numérico real de la editorial al final del nombre.

En **Login ID**, escribe `correo/rol` si usas credenciales personales. Si tu editorial usa credenciales compartidas, escribe el rol asignado por Crossref. El campo distingue mayúsculas y minúsculas.

| Entorno | Variable de entorno para la editorial 1 |
| --- | --- |
| Pruebas | `OMP_CROSSREF_TEST_PASSWORD_1` |
| Producción | `OMP_CROSSREF_LIVE_PASSWORD_1` |

Define las variables en la configuración protegida del servicio que ejecuta PHP y recarga ese servicio. En PHP-FPM pueden exponerse al pool con su directiva `env[]`. La pantalla de configuración muestra si la contraseña está disponible para el entorno guardado. Si el usuario de Crossref cambia entre entornos, actualízalo al cambiar de entorno.

Al migrar desde la rama de depósito directo 1.1, configura primero el secreto en el servidor y luego guarda la pantalla de ajustes. Al guardar se vacía la contraseña heredada en la base activa. El secreto anterior puede seguir en respaldos históricos. Rótalo si utilizaste esa rama con una contraseña real.

## Enviar y seguir un lote

1. Configura primero el entorno de pruebas y selecciona los libros.
2. Descarga el XML si quieres revisarlo antes del envío.
3. Usa **Enviar a pruebas** o **Enviar a producción**. Producción requiere marcar la confirmación del lote.
4. Anota el identificador que muestra el plugin. Una respuesta HTTP 2xx indica recepción para procesamiento. Confirma el registro con el [informe de Crossref](https://www.crossref.org/documentation/register-maintain-records/verify-your-registration/). Si la conexión falla, busca el lote antes de reenviarlo.

El envío usa el [depósito XML por HTTPS de Crossref](https://www.crossref.org/documentation/register-maintain-records/direct-deposit-xml/https-post/). La licencia y procedencia de los esquemas se indican en [schemas/NOTICE.md](schemas/NOTICE.md).

El desarrollo y la revisión técnica contaron con apoyo de herramientas de IA.
