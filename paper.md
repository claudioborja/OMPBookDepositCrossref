---
title: "OMP Book Deposit Crossref for validated book and chapter metadata deposits"
tags:
  - PHP
  - scholarly publishing
  - open access
  - metadata
  - digital object identifiers
authors:
  - name: Claudio Xavier Borja Saltos
    orcid: "0009-0008-6938-9399"
    affiliation: 1
affiliations:
  - name: "SOFTECAPPS S.A.S., Ecuador"
    index: 1
date: 30 December 2026
bibliography: paper.bib
---

# Summary

A scholarly book and each of its chapters may have their own digital object identifier (DOI). To register these identifiers, an editorial team submits metadata about the work to Crossref and verifies whether Crossref has accepted each record. OMP Book Deposit Crossref integrates these steps into Open Monograph Press (OMP), a publishing system for scholarly books [@pkpomp]. The plugin generates and validates a deposit file from published books and chapters. Editors may download the file for manual submission or submit it directly through OMP and track the batch outcome. If Crossref reports an issue, the editor can associate it with the submitted records and return to the catalog to make corrections. The software is available under GPL v3 [@borjadeposit].

# Statement of need

Editorial Unión Científica initiated the project after its staff were unable to identify a tool that met their requirements for the deposit workflow in OMP. The staff sought to select published books, review the resulting metadata, and track the registration outcome within the publishing system. This work forms part of a broader process in open-access book publishing. Metadata created by a press is reused by services that support discovery, citation, and distribution. Conventions for describing works and identifying contributors help these services interpret records from different publishers [@hillensteiner2025].

A book catalog contains relationships that determine a press’s deposit requirements. An edited volume may have editors at the book level, with distinct authors and page ranges assigned to its chapters. A series may have its own ISSN, while ISBNs identify specific publication formats. The chapter DOI must be associated with the relevant chapter and its landing page. Crossref represents these distinctions in its markup for books and chapters [@crossrefbooks]. For a multilingual press, the language used in the editorial dashboard is also distinct from the language of the work. The export must preserve the latter when a staff member works in a different interface language.

The second requirement concerns the process following a batch’s departure from OMP. An upload acknowledgment confirms that Crossref has received a file. Processing determines which records have been registered or updated, while the submission log reports the outcome [@crossreflogs]. In a batch containing multiple chapters, an error may affect one record while the others are processed successfully. Editors need access to record-level results to determine which corrections are necessary and which records can be considered complete. These requirements informed the development of a workflow that integrates metadata preparation and deposit monitoring for the batch selected by the press.

# State of the field

Table \ref{tab:deposit-workflows} compares where editors initiate each workflow, how the metadata is transferred and where editors can check the outcome.

+------------------------+-------------------------------------+----------------------------------------+
| Option                 | Entry point and submission          | Result available to editors            |
+========================+=====================================+========================================+
| Manual Crossref        | Upload an XML file through the      | Batch processing report by email or in |
| deposit                | Crossref administration tool.       | the administration tool.               |
+------------------------+-------------------------------------+----------------------------------------+
| OJSBR Crossref plugin  | Direct deposit or XML export from   | Deposit status and Crossref response   |
|                        | the OMP DOI management interface.   | for each book or chapter in OMP.       |
+------------------------+-------------------------------------+----------------------------------------+
| Thoth plugin for OMP   | Register and synchronize books and  | Registration status in the OMP         |
|                        | chapters from OMP to Thoth.         | publication workflow and a link to the |
|                        |                                     | record in Thoth.                       |
+------------------------+-------------------------------------+----------------------------------------+
| OMP Book Deposit       | Select a batch in OMP, download the | Batch status and final diagnostics for |
| Crossref               | validated XML or submit it directly | individual records in the OMP deposit  |
|                        | to Crossref.                        | history.                               |
+------------------------+-------------------------------------+----------------------------------------+

: Workflows for depositing and synchronizing book and chapter metadata \label{tab:deposit-workflows}

*Sources.* [@crossreflogs; @ojsbrcrossref; @thothomp; @borjadeposit]. Comparison prepared with assistance from OpenAI Codex (GPT-6).

EUC organized its editorial work around a batch that could contain several books and their chapters. That choice makes the batch a shared reference for the XML reviewed in OMP, the deposit sent to Crossref and the result received after the editor's session ends. The following section explains how the plugin maintains that connection.

# Software design

The generator processes publication records and maps monographs, edited volumes, and chapters to Crossref’s book model. For example, volume editors are represented at the book level, while chapter authors remain associated with their respective chapters. The exporter derives the language from the book’s submission record. If the record does not specify a language, the exporter uses the press’s primary language. A translated abstract may retain its own language. If an ISBN field contains a label or separators, the generator normalizes the value for deposit. These rules enable reviewers to examine the relationship between the catalog record and the XML through test fixtures [@borjadeposit].

Updating an existing DOI raises a question of record identity. When the registered title matches one of the title variants recorded in OMP, the generator can preserve that variant, including in a multilingual catalog. If no variant matches, the export flags the book for editorial review. This approach enables editors to assess discrepancies before depositing an update that could conflict with a title already held by Crossref. The deposit language continues to describe the work, even when the title variant retained for an update is in another language.

A single generator supports both the download and direct-submission workflows. It validates the output locally against the bundled Crossref 5.4.0 schema [@crossrefschema; @borjadeposit]. Editors can review the downloadable XML, and the direct-deposit workflow begins with the same validation step. This step checks field-level and structural constraints. After submission, Crossref performs registry checks, including checks that depend on metadata already held by the registry. These two types of checks inform different editorial actions. XML errors can be corrected before submission, whereas conflicts with existing registry entries require investigation in light of the diagnostic returned by Crossref.

For direct deposits, OMP records the batch identifier, destination environment, and press associated with each submission. A scheduled task monitors the processing status. The report parser verifies that the returned diagnostic corresponds to the expected submission and retains record-level messages for review. The history differentiates between batches awaiting processing and those with a final report. Test and production submissions are tracked separately. In installations with multiple presses, the tracking queue limits the workload assigned to each press, and a previously submitted batch may be imported into the history only after a site administrator confirms that it belongs to the relevant press [@borjadeposit]. These measures ensure that each report remains associated with the editorial team and environment responsible for the deposit.

# Research impact statement

Editorial Unión Científica has deployed the plugin in its production OMP installation in Ecuador. In one submission, Crossref reported that the ISBN was already associated with another title. The report identified a conflict with an existing registry record and provided the editor with a specific issue to investigate. This case illustrates the distinction between validating the XML structure and achieving successful registration. It documents use at a single press. The available records do not support an estimate of time savings or a registration success rate.

The archived release includes two automated tests that reviewers can run locally without an OMP installation or Crossref credentials [@borjadeposit]. Both tests passed on a fresh checkout of version 1.4.0.0 using PHP 8.4.26, with PHP URL file access disabled. The XML test uses two books and two deposited chapters to verify the schema, contributor roles, ISBN normalization, and language selection. The report test uses a completed batch containing one success, one warning, and one failure. It verifies that the parser retains the failed record’s DOI and excludes results associated with another batch. The release documentation also records a separate integration check on OMP 3.5.0-7. Together, these checks enable reviewers to distinguish reproducible behavior on the supplied fixtures from the operating conditions of a production press.

# AI usage disclosure

OpenAI Codex assisted with implementation, refactoring, test preparation, and documentation. OpenAI Codex (GPT-6) assisted with drafting and revising this manuscript. Claudio Xavier Borja Saltos led the software architecture and technical testing. The technical statements in the manuscript were verified against the source code, the archived release, and the results of rerunning both automated test suites.

# Acknowledgements

Jorge Alexander Briceño Carrasquel identified the need at Editorial Unión Científica, contributed ideas to the editorial workflow, and requested modifications during the development process. The software was developed collaboratively by SOFTECAPPS S.A.S. and Editorial Unión Científica EUC S.A.S. The project received no dedicated funding. Editorial Unión Científica contributed to defining the requirements and currently uses the plugin. The author declares no additional financial interests.

# References
