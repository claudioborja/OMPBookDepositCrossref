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

The list requests **10 published books per page, newest record first** from the OMP API and retains the standard OMP search and editorial filters. The selection persists across pages and filters, with a limit of 100 books per batch. Split larger selections across several batches.

**Export XML** validates and downloads the batch. Each selected book must be published, belong to the current press, and have a DOI or at least one chapter with a DOI. Invalid batches show an error before download.

The book and chapter language comes from the OMP **Submission Language** field. The abstract uses that language if it is available and is tagged with the language of the exported text.

For an already registered book DOI, the plugin checks the public Crossref title and preserves it if it matches a title in OMP. The batch identifies any book whose titles do not match. This lookup uses the public API without deposit credentials.

The XML supports standalone books, edited volumes, series with an ISSN, and chapters. It includes contributor roles, ORCID, affiliations, JATS abstracts, ISBNs, pages, and book references when available. A series without an ISSN is exported as a standalone book. The [official XSD](https://www.crossref.org/schemas/crossref5.4.0.xsd) is validated locally.

## Configure direct deposit

The **Settings** screen lets you save the Crossref Login ID, environment, and password. The plugin encrypts the password with the OMP application key and stores it for the selected environment. Use Settings to replace or remove it. Leave the password field blank to keep the current password.

For **Login ID**, enter `email/role` for personal credentials. For shared credentials, enter the role assigned by Crossref. The field is case sensitive. If your Login ID differs between environments, update it when switching environments.

Passwords previously configured through environment variables remain available until you save or remove a password through Settings. If you used the 1.1 branch with a real password, enter it again. Saving clears the legacy password field in the active database.

## Submit and track a batch

1. Configure the test environment first and select the books.
2. Download XML if you want to inspect the batch before submission.
3. Choose **Submit to test** or **Submit to production**. Production requires explicit confirmation.
4. Keep the displayed batch ID. An HTTP 2xx response signals receipt for processing. Confirm registration in the [Crossref submission log](https://www.crossref.org/documentation/register-maintain-records/verify-your-registration/). If the connection fails, look up the batch before retrying.

Each new XML file uses a 17-digit UTC version and a separate batch identifier. If Crossref rejects a batch because of its submission version, generate a new XML file before resubmitting.

Direct deposit uses [Crossref HTTPS XML submission](https://www.crossref.org/documentation/register-maintain-records/direct-deposit-xml/https-post/). See [schemas/NOTICE.md](schemas/NOTICE.md) for schema attribution.

AI tools assisted with development and technical review.
