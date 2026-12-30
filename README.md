# OMP Book Deposit Crossref

[English](README.en.md)

Exporta metadatos de libros y capítulos publicados en Open Monograph Press a XML Crossref 5.4.0. Puedes descargar el lote para subirlo manualmente o enviarlo a los entornos de pruebas y producción de Crossref desde OMP.

Licencia [GPL v3](LICENSE).

## Créditos

- **Claudio Xavier Borja Saltos** — [SOFTECAPPS S.A.S.](https://softecsa.com)

  Desarrollo de software, arquitectura, implementación y pruebas técnicas.

  [ORCID 0009-0008-6938-9399](https://orcid.org/0009-0008-6938-9399)

- **Jorge Alexander Briceño Carrasquel, PhD** — Editorial Unión Científica EUC S.A.S.

  Conceptualización, definición de requisitos editoriales, asesoramiento sobre metadatos científicos, validación funcional y evaluación de los flujos de trabajo editoriales.

  [ORCID 0000-0002-0692-1228](https://orcid.org/0000-0002-0692-1228)

Este proyecto surge de la colaboración entre SOFTECAPPS S.A.S. y Editorial Unión Científica EUC S.A.S., como contribución a la infraestructura de publicación científica abierta.

## Capturas de pantalla

Capturas del plugin en OMP 3.5.0-7, tomadas con Playwright y datos ficticios.

![Selección de libros, exportación XML y envío al entorno de pruebas](docs/screenshots/seleccion-y-deposito.png)

<details>
<summary>Libros y exportación XML</summary>

![Panel de filtros de monografías abierto](docs/screenshots/filtros-de-libros.png)

![Segunda página del listado con la selección conservada](docs/screenshots/paginacion-de-libros.png)

![Mensaje de validación al exportar sin seleccionar libros](docs/screenshots/validacion-de-exportacion.png)

</details>

<details>
<summary>Configuración y confirmación del envío</summary>

![Configuración de la conexión de prueba a Crossref](docs/screenshots/configuracion-crossref.png)

![Aviso de configuración guardada](docs/screenshots/configuracion-guardada.png)

![Error al elegir simultáneamente quitar y reemplazar la contraseña](docs/screenshots/error-de-configuracion.png)

![Exportación disponible con el envío directo pendiente de configuración](docs/screenshots/deposito-sin-configurar.png)

![Confirmación de envío al entorno de producción](docs/screenshots/confirmacion-de-produccion.png)

</details>

<details>
<summary>Historial y resultados de Crossref</summary>

![Historial con lotes procesados y pendientes](docs/screenshots/historial-de-depositos.png)

![Segunda página del historial de depósitos](docs/screenshots/paginacion-del-historial.png)

![Lote pendiente con aviso de reintento](docs/screenshots/lote-pendiente.png)

![Lote procesado correctamente](docs/screenshots/lote-aceptado.png)

![Resultado parcial con diagnóstico por DOI](docs/screenshots/resultado-del-lote.png)

![Lote rechazado por Crossref con el código HTTP](docs/screenshots/lote-rechazado.png)

</details>

<details>
<summary>Consulta y limpieza del historial</summary>

![Formulario de consulta y vinculación de lotes para el administrador](docs/screenshots/consultar-lote.png)

![Formulario de consulta de lotes vinculados para el gestor](docs/screenshots/consulta-como-gestor.png)

![Confirmación para vaciar el historial](docs/screenshots/confirmar-limpieza.png)

![Historial vacío tras confirmar la limpieza](docs/screenshots/historial-vacio.png)

</details>

## Instalar o actualizar

1. Haz un respaldo de la instalación y la base de datos.
2. Instala el paquete de `dist/` desde **Configuración → Plugins** o despliega su carpeta `OMPBookDepositCrossref` en `plugins/importexport/`. Si lo actualizas manualmente, registra la versión con el mecanismo de actualización de OMP y verifica que aparezca en **Herramientas → Importar/Exportar**.
3. Abre **OMP Book Deposit Crossref** como gestor de la editorial o administrador del sitio.

La versión [1.4.0.1](https://github.com/claudioborja/OMPBookDepositCrossref/releases/tag/v1.4.0.1) incluye el texto completo de la licencia GPL. Mantiene el código y la compatibilidad de 1.4.0.0.

La versión [1.4.0.0](dist/OMPBookDepositCrossref-1.4.0.0.tar.gz) limita y reparte las consultas de seguimiento entre editoriales y protege la incorporación de lotes anteriores.

## Matriz de compatibilidad con OMP

| Versión de OMP | Plugin 1.4.0.0 | Evidencia |
|---|---|---|
| **3.5.0-7 LTS** | **Verificado** | Actualización del plugin desde 1.3.1.0, interfaz, permisos y cola de seguimiento probados en OMP con PHP 8.2 y MariaDB. |
| 3.5.0-4 | Pendiente | El exportador XML original se probó en esta versión. |
| Otros parches de 3.5.0 | Pendiente | La compatibilidad del plugin actual requiere una prueba en el parche específico. |
| 3.4.0-8 y 3.4.0-13 | Incompatible | Sus versiones de PKP-LIB carecen de `HasTaskScheduler`. El exportador original se probó en 3.4.0-8. |
| 3.3.0-25 LTS | Incompatible | Su versión de PKP-LIB carece de `HasTaskScheduler`. |
| OMP 3.6, rama de desarrollo | Pendiente | La integración del plugin actual aún requiere pruebas. |

Las pruebas de la versión actual cubren la generación y validación XML con el esquema Crossref 5.4.0. Las pruebas de depósito y seguimiento usaron respuestas simuladas de Crossref. Las pruebas del exportador original constan en el [README histórico](https://github.com/claudioborja/OMPBookDepositCrossref/blob/e9fa466f251d2bcd0081cf8e11e50233ae88da2c/README.md#compatibilidad-verificada).

OMP 3.5 requiere **PHP 8.2 o superior**, con `mbstring`, `xml` e `intl`. El plugin usa DOM y libxml para validar el XML, cURL para el depósito directo y el programador de tareas de OMP para el seguimiento automático. [Requisitos de OMP 3.5](https://github.com/pkp/pkp-docs/blob/main/admin-guide/en/getting-started.md#system-requirements) · [Cambios del programador](https://github.com/pkp/pkp-docs/blob/main/dev/release-notebooks/en/3.5-release-notebook.md) · [Versiones publicadas por PKP](https://pkp.sfu.ca/software/omp/download/)

## Buscar, seleccionar y exportar

El listado solicita **10 libros publicados por página, con el último registro primero** mediante la API de OMP. Conserva el buscador y los filtros editoriales del panel de OMP. La selección se mantiene al cambiar de página o filtro. El contador muestra la selección completa, con un límite de 100 libros por lote. Para procesar más, selecciona y envía varios lotes.

**Exportar XML** valida el lote y lo descarga. El plugin comprueba que cada libro publicado pertenezca a la editorial activa y que tenga DOI propio o al menos un capítulo con DOI. Un lote inválido muestra el error antes de descargarlo.

El XML incluye monografías, volúmenes colectivos, series con ISSN y capítulos. Cuando existen, incorpora contribuyentes, ORCID, afiliaciones, resúmenes JATS, ISBN, páginas y referencias del libro. El plugin quita etiquetas como «ISBN» y separadores al exportar el identificador. Una serie sin ISSN se exporta como libro independiente. El [esquema oficial](https://www.crossref.org/schemas/crossref5.4.0.xsd) se valida localmente.

## Idioma del libro y título registrado

- **Idioma del envío.** El atributo `language` del libro y sus capítulos toma el valor de **Submission Language** de ese libro en OMP. Un libro en español se exporta con `language="es"` con cualquier idioma de interfaz de OMP. Si el libro carece de ese valor, se usa el idioma principal de la editorial.
- **Resumen.** Se usa el resumen en el idioma del envío cuando está disponible. Si se exporta una traducción alternativa, `xml:lang` indica el idioma del texto incluido.
- **Título registrado.** Para un DOI de libro ya registrado, el plugin consulta la API pública de Crossref y conserva el título registrado si coincide con una variante en OMP. Así, un libro puede conservar su título registrado en inglés y llevar `language="es"`. Si el título registrado difiere de todas las variantes, el lote identifica el libro que debe revisarse.

La consulta de títulos requiere acceso HTTPS a `api.crossref.org` desde el servidor de OMP y usa el DOI público sin enviar credenciales de depósito.

## Configurar el depósito directo

La pantalla **Configuración** permite guardar el Login ID, el entorno y la contraseña de Crossref. El plugin cifra la contraseña con la clave de la aplicación de OMP y la guarda para el entorno elegido. La contraseña se puede reemplazar o quitar desde el formulario. Déjala vacía si quieres conservar la que ya está configurada.

En **Login ID**, escribe `correo/rol` si usas credenciales personales. Si tu editorial usa credenciales compartidas, escribe el rol asignado por Crossref. El campo distingue mayúsculas y minúsculas. El plugin guarda un Login ID por entorno.

Las contraseñas configuradas antes mediante las variables de entorno siguen disponibles hasta que guardes o quites una contraseña desde el formulario. Si usaste la rama 1.1 con una contraseña real, vuelve a introducirla. Al guardar se vacía el campo histórico de contraseña de la base activa.

## Enviar y seguir un lote

1. Configura primero el entorno de pruebas y selecciona los libros.
2. Descarga el XML si quieres revisarlo antes del envío.
3. Usa **Enviar a pruebas** o **Enviar a producción**. Producción requiere marcar la confirmación del lote.
4. Abre el detalle del lote en **Historial de depósitos**. El HTTP 2xx indica recepción para procesamiento. El resultado final aparece cuando Crossref publica su informe.

Cada XML nuevo usa una versión numérica de 17 dígitos en UTC y un identificador de lote independiente. Si Crossref rechaza un lote por la versión del envío, genera un XML nuevo antes de reenviar.

El envío usa el [depósito XML por HTTPS de Crossref](https://www.crossref.org/documentation/register-maintain-records/direct-deposit-xml/https-post/). La licencia y procedencia de los esquemas se indican en [schemas/NOTICE.md](schemas/NOTICE.md).

## Seguimiento de depósitos

El historial muestra los lotes más recientes primero, con 10 por página. El detalle indica el entorno, el identificador de Crossref, los totales de éxitos, avisos y fallos, y los mensajes de diagnóstico por registro. El informe puede incluir un error de todo el lote. Los estados de los DOI de OMP se gestionan por separado.

Con el programador de tareas de OMP activo, el plugin revisa los lotes pendientes cada cinco minutos. Prioriza las editoriales que llevan más tiempo sin una revisión y da un turno a cada editorial seleccionada antes de usar los cupos que sobren. Cada editorial puede tener hasta 50 lotes pendientes. Las consultas manuales respetan el intervalo de reintento del lote y se limitan a una por minuto por editorial. La consulta usa el [servicio de informes de Crossref](https://support.crossref.org/hc/en-us/articles/217515926-Using-HTTPS-to-retrieve-logs) y las credenciales guardadas para el entorno del lote. Tras siete días sin informe final, puedes seguir consultándolo con **Actualizar estado**. En **Consultar lote**, indica el nombre del XML y el entorno donde se envió. Un administrador del sitio debe confirmar que cada lote externo pertenece a la editorial antes de incorporarlo. Esta aprobación también se aplica a entradas antiguas cuya procedencia no quedó registrada. Una vez vinculado, los gestores de esa editorial pueden consultarlo. La consulta recupera el informe de Crossref sin reenviar el depósito.

En la pestaña **Historial**, usa **Vaciar historial** y confirma. OMP elimina las entradas visibles de esa editorial en ambos entornos y deja de consultar los lotes pendientes. Los depósitos ya enviados permanecen en Crossref y se pueden consultar otra vez por su nombre de archivo.

La instalación o actualización mediante OMP prepara las tablas de seguimiento. Desde la versión 1.4.0.0, la actualización también elimina el campo de contraseña en texto plano de la versión 1.1.

## Pruebas automatizadas

Ejecuta las pruebas con PHP CLI y la extensión DOM desde la raíz del repositorio.

```sh
php -d allow_url_fopen=0 tests/CrossrefXmlTest.php
php -d allow_url_fopen=0 tests/SubmissionReportTest.php
```

La primera prueba ejecuta el generador del plugin con datos ficticios de OMP y valida el XML contra el XSD de Crossref 5.4.0 incluido en `schemas/`. Cubre libros, capítulos, series, ISBN, idioma y metadatos inválidos. La segunda verifica la lectura de los informes de depósito. Las pruebas no requieren acceso a OMP ni credenciales de Crossref.

El desarrollo y la revisión técnica contaron con apoyo de herramientas de IA.

## Seguridad

Reporta vulnerabilidades de forma privada mediante la pestaña [Security de GitHub](https://github.com/claudioborja/OMPBookDepositCrossref/security/advisories/new).
