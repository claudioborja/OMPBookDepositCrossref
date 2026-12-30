# OMP Book Deposit Crossref

[Español](README.md)

Export published books and chapters from Open Monograph Press as Crossref 5.4.0 XML. Download the batch for manual upload or submit it to the Crossref test or production service from OMP.

Licensed under [GPL v3](LICENSE).

## Credits

- **Claudio Xavier Borja Saltos** — [SOFTECAPPS S.A.S.](https://softecsa.com)

  Software development, architecture, implementation, and technical testing.

  [ORCID 0009-0008-6938-9399](https://orcid.org/0009-0008-6938-9399)

- **Jorge Alexander Briceño Carrasquel, PhD** — Editorial Unión Científica EUC S.A.S.

  Conceptualization, definition of editorial requirements, guidance on scholarly metadata, functional validation, and evaluation of editorial workflows.

  [ORCID 0000-0002-0692-1228](https://orcid.org/0000-0002-0692-1228)

This project grew out of a collaboration between SOFTECAPPS S.A.S. and Editorial Unión Científica EUC S.A.S. to contribute to open scholarly publishing infrastructure.

## Screenshots

Captured with Playwright in OMP 3.5.0-7 using sample data. The screenshots show the Spanish interface.

![Book selection, XML export, and submission to the test environment](docs/screenshots/seleccion-y-deposito.png)

<details>
<summary>Books and XML export</summary>

![Monograph filters panel open](docs/screenshots/filtros-de-libros.png)

![Second page of the book list with the selection preserved](docs/screenshots/paginacion-de-libros.png)

![Validation message when exporting without selecting books](docs/screenshots/validacion-de-exportacion.png)

</details>

<details>
<summary>Settings and deposit confirmation</summary>

![Crossref test connection settings](docs/screenshots/configuracion-crossref.png)

![Settings saved message](docs/screenshots/configuracion-guardada.png)

![Validation message when both password actions are selected](docs/screenshots/error-de-configuracion.png)

![XML export controls before direct deposit is configured](docs/screenshots/deposito-sin-configurar.png)

![Production deposit confirmation control](docs/screenshots/confirmacion-de-produccion.png)

</details>

<details>
<summary>Deposit history and Crossref results</summary>

![History showing processed and pending deposits](docs/screenshots/historial-de-depositos.png)

![Second page of the deposit history](docs/screenshots/paginacion-del-historial.png)

![Pending batch with retry feedback](docs/screenshots/lote-pendiente.png)

![Successfully processed batch](docs/screenshots/lote-aceptado.png)

![Partial result with diagnostics by DOI](docs/screenshots/resultado-del-lote.png)

![Rejected batch with the Crossref HTTP status](docs/screenshots/lote-rechazado.png)

</details>

<details>
<summary>Batch lookup and history cleanup</summary>

![Administrator form to look up and link a batch](docs/screenshots/consultar-lote.png)

![Press manager form to look up linked batches](docs/screenshots/consulta-como-gestor.png)

![Clear history confirmation](docs/screenshots/confirmar-limpieza.png)

![Empty history after clearing it](docs/screenshots/historial-vacio.png)

</details>

## Install or update

1. Back up the installation and database.
2. Install the package from `dist/` through **Settings → Plugins**, or deploy its `OMPBookDepositCrossref` directory under `plugins/importexport/`. For a manual update, register the new version with the OMP upgrade mechanism and verify that the plugin appears under **Tools → Import/Export**.
3. Open **OMP Book Deposit Crossref** as a press manager or site administrator.

Version [1.4.0.1](https://github.com/claudioborja/OMPBookDepositCrossref/releases/tag/v1.4.0.1) includes the full GPL license text. It retains the code and compatibility of 1.4.0.0.

Version [1.4.0.0](dist/OMPBookDepositCrossref-1.4.0.0.tar.gz) shares tracking capacity across presses and protects the import of earlier deposits.

## OMP compatibility matrix

| OMP version | Plugin 1.4.0.0 | Evidence |
|---|---|---|
| **3.5.0-7 LTS** | **Verified** | Plugin upgrade from 1.3.1.0, interface, permissions, and tracking queue tested in OMP with PHP 8.2 and MariaDB. |
| 3.5.0-4 | Pending | The original XML exporter was tested on this release. |
| Other 3.5.0 patches | Pending | The current plugin needs testing on the specific patch release. |
| 3.4.0-8 and 3.4.0-13 | Incompatible | Their PKP-LIB versions lack `HasTaskScheduler`. The original exporter was tested on 3.4.0-8. |
| 3.3.0-25 LTS | Incompatible | Its PKP-LIB version lacks `HasTaskScheduler`. |
| OMP 3.6 development branch | Pending | The current plugin still needs integration testing. |

Tests for the current release cover XML generation and validation against Crossref schema 5.4.0. Deposit and tracking tests used simulated Crossref responses. Original exporter tests are recorded in the [historical README](https://github.com/claudioborja/OMPBookDepositCrossref/blob/e9fa466f251d2bcd0081cf8e11e50233ae88da2c/README.md#compatibilidad-verificada).

OMP 3.5 requires **PHP 8.2 or later** with `mbstring`, `xml`, and `intl`. The plugin uses DOM and libxml for XML validation, cURL for direct deposit, and the OMP task scheduler for automatic tracking. [OMP 3.5 requirements](https://github.com/pkp/pkp-docs/blob/main/admin-guide/en/getting-started.md#system-requirements) · [Scheduler changes](https://github.com/pkp/pkp-docs/blob/main/dev/release-notebooks/en/3.5-release-notebook.md) · [Official OMP releases](https://pkp.sfu.ca/software/omp/download/)

## Search, select, and export

The list requests **10 published books per page, newest record first** from the OMP API and retains the standard OMP search and editorial filters. The selection persists across pages and filters, with a limit of 100 books per batch. Split larger selections across several batches.

**Export XML** validates and downloads the batch. Each selected book must be published, belong to the current press, and have a DOI or at least one chapter with a DOI. Invalid batches show an error before download.

The XML supports standalone books, edited volumes, series with an ISSN, and chapters. It includes contributor roles, ORCID, affiliations, JATS abstracts, ISBNs, pages, and book references when available. The exporter removes labels such as “ISBN” and separators from the identifier. A series without an ISSN is exported as a standalone book. The [official XSD](https://www.crossref.org/schemas/crossref5.4.0.xsd) is validated locally.

## Submission language and registered title

- **Submission language.** The book and chapter `language` attribute comes from the book's **Submission Language** field in OMP. A Spanish book exports as `language="es"` in every OMP interface language. If the submission has no language, the exporter uses the press's primary language.
- **Abstract.** The abstract in the submission language is preferred when available. If the exporter uses another translation, `xml:lang` identifies the language of the text included.
- **Registered title.** For an already registered book DOI, the plugin checks the public Crossref API and preserves the registered title if it matches a title variant in OMP. A book can therefore retain its registered English title while exporting with `language="es"`. If none of the titles match, the batch reports the book that needs review.

The title lookup requires HTTPS access to `api.crossref.org` from the OMP server and uses the public DOI without sending deposit credentials.

## Configure direct deposit

The **Settings** screen lets you save the Crossref Login ID, environment, and password. The plugin encrypts the password with the OMP application key and stores it for the selected environment. Use Settings to replace or remove it. Leave the password field blank to keep the current password.

For **Login ID**, enter `email/role` for personal credentials. For shared credentials, enter the role assigned by Crossref. The field is case sensitive. The plugin stores a Login ID for each environment.

Passwords previously configured through environment variables remain available until you save or remove a password through Settings. If you used the 1.1 branch with a real password, enter it again. Saving clears the legacy password field in the active database.

## Submit and track a batch

1. Configure the test environment first and select the books.
2. Download XML if you want to inspect the batch before submission.
3. Choose **Submit to test** or **Submit to production**. Production requires explicit confirmation.
4. Open the batch details in **Deposit history**. HTTP 2xx indicates receipt for processing. The final result appears once Crossref publishes its report.

Each new XML file uses a 17-digit UTC version and a separate batch identifier. If Crossref rejects a batch because of its submission version, generate a new XML file before resubmitting.

Direct deposit uses [Crossref HTTPS XML submission](https://www.crossref.org/documentation/register-maintain-records/direct-deposit-xml/https-post/). See [schemas/NOTICE.md](schemas/NOTICE.md) for schema attribution.

## Deposit tracking

The history lists the most recent batches first, with 10 per page. Batch details show the environment, Crossref submission ID, success, warning and failure counts, and diagnostic messages by record. The report can include a batch-level error. OMP DOI statuses are managed separately.

When the OMP task scheduler is enabled, the plugin checks pending batches every five minutes. It prioritizes presses that have waited longest and gives each selected press a turn before using any spare slots. Each press can have up to 50 pending batches. Manual checks obey each batch's retry interval and are limited to one per minute per press. It uses the [Crossref reporting service](https://support.crossref.org/hc/en-us/articles/217515926-Using-HTTPS-to-retrieve-logs) and the credentials saved for the batch's environment. After seven days without a final report, you can continue checking with **Refresh status**. Open the **Look up a batch** tab and enter the XML filename and environment. A site administrator must confirm that an external batch belongs to the press before importing it. Earlier entries without recorded ownership require the same approval. Once linked, the press's managers can check its reports. A lookup retrieves the Crossref report without resubmitting the deposit.

On the **History** tab, choose **Clear history** and confirm. OMP removes the press's visible history entries for both environments and stops checking pending batches. Submissions already sent remain in Crossref and can be looked up again by filename.

Installing or upgrading the plugin through OMP prepares the tracking tables. As of version 1.4.0.0, upgrades also remove the legacy plaintext password field from version 1.1.

## Automated tests

Run the tests from the repository root with PHP CLI and the DOM extension installed.

```sh
php -d allow_url_fopen=0 tests/CrossrefXmlTest.php
php -d allow_url_fopen=0 tests/SubmissionReportTest.php
```

The first test runs the plugin generator with fixture OMP records and checks its XML against the Crossref 5.4.0 XSD bundled in `schemas/`. It covers books, chapters, series, ISBNs, languages, and rejected metadata. The second test checks deposit report parsing. The tests require neither an OMP installation nor Crossref credentials.

AI tools assisted with development and technical review.

## Security

Report vulnerabilities privately using [GitHub Security](https://github.com/claudioborja/OMPBookDepositCrossref/security/advisories/new).
