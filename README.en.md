# OMP Book Deposit Crossref

[Español](README.md)

Export published books and chapters from Open Monograph Press as Crossref 5.4.0 XML. Download the batch for manual upload or submit it to the Crossref test or production service from OMP.

Developed by Claudio Borja at [SOFTECAPPS S.A.S.](https://softecsa.com). [GPL v3](LICENSE).

## Install or update

1. Back up the installation and database.
2. Install the package from `dist/` through **Settings → Plugins**, or deploy its `OMPBookDepositCrossref` directory under `plugins/importexport/`. For a manual update, register the new version with the OMP upgrade mechanism and verify that the plugin appears under **Tools → Import/Export**.
3. Open **OMP Book Deposit Crossref** as a press manager or site administrator.

Version 1.2 targets **OMP 3.5.0-7**. It requires PHP 8.1 or newer with DOM and libxml. Direct deposit also requires cURL. OMP 3.4.0-8 and 3.5.0-4 were tested with the original exporter. End-to-end compatibility for version 1.2 on those older versions has yet to be verified.

## Search, select, and export

The list requests **10 published books per page, newest record first** from the OMP API and retains the standard OMP search and editorial filters. The selection persists across pages and filters, with a limit of 100 books per batch.

**Export XML** validates and downloads the batch. Each selected book must be published, belong to the current press, and have a DOI or at least one chapter with a DOI. Invalid batches show an error before download.

The XML supports standalone books, edited volumes, series with an ISSN, and chapters. It includes contributor roles, ORCID, affiliations, JATS abstracts, ISBNs, pages, and book references when available. A series without an ISSN is exported as a standalone book. The [official XSD](https://www.crossref.org/schemas/crossref5.4.0.xsd) is validated locally.

## Configure direct deposit

The separate **Settings** screen saves the Crossref username and environment for the press. Set the password in the PHP process environment. Use the actual numeric press ID as the suffix.

For **Login ID**, enter `email/role` for personal credentials. For shared credentials, enter the role assigned by Crossref. The field is case-sensitive.

| Environment | Example variable for press 1 |
| --- | --- |
| Test | `OMP_CROSSREF_TEST_PASSWORD_1` |
| Production | `OMP_CROSSREF_LIVE_PASSWORD_1` |

Set these variables in the protected service configuration and reload PHP. For PHP-FPM, expose the variables to the pool through its `env[]` directive. The settings screen shows whether the password is available for the saved environment. Update the username when switching environments if your accounts differ.

When upgrading from the 1.1 direct-deposit branch, configure the new secret on the server and then save the settings screen. Saving clears the legacy password from the active database. Older backups may still contain it. Rotate credentials previously used in that branch.

## Submit and track a batch

1. Configure the test environment first and select the books.
2. Download XML if you want to inspect the batch before submission.
3. Choose **Submit to test** or **Submit to production**. Production requires explicit confirmation.
4. Keep the displayed batch ID. An HTTP 2xx response signals receipt for processing. Confirm registration in the [Crossref submission log](https://www.crossref.org/documentation/register-maintain-records/verify-your-registration/). If the connection fails, look up the batch before retrying.

Direct deposit uses [Crossref HTTPS XML submission](https://www.crossref.org/documentation/register-maintain-records/direct-deposit-xml/https-post/). See [schemas/NOTICE.md](schemas/NOTICE.md) for schema attribution.

AI tools assisted with development and technical review.
