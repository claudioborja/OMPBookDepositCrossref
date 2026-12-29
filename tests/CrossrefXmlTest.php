<?php

use APP\facades\Repo;
use APP\plugins\importexport\OMPBookDepositCrossref\OMPBookDepositCrossrefPlugin;
use APP\submission\Submission;
use CrossrefXmlTest\Author;
use CrossrefXmlTest\ChapterResults;
use CrossrefXmlTest\IdentificationCode;
use CrossrefXmlTest\PublicationRecords;
use CrossrefXmlTest\Record;
use CrossrefXmlTest\Records;
use PKP\db\DAORegistry;
use PKP\submission\PKPSubmission;

require __DIR__ . '/fixtures/OmpXmlFixtures.php';
require __DIR__ . '/../OMPBookDepositCrossrefPlugin.php';

function same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
    }
}

function rejects(callable $generate, string $reason): void
{
    try {
        $generate();
    } catch (DomainException $error) {
        same(true, str_starts_with($error->getMessage(), 'plugins.importexport.OMPBookDepositCrossref.' . $reason), 'Rejection reason: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException("Expected generation to reject the batch with {$reason}");
}

function xpathFor(string $xml): DOMXPath
{
    $document = new DOMDocument();
    same(true, $document->loadXML($xml, LIBXML_NONET), 'The generated batch is well-formed XML');
    $xpath = new DOMXPath($document);
    $xpath->registerNamespace('cr', 'http://www.crossref.org/schema/5.4.0');
    $xpath->registerNamespace('jats', 'http://www.ncbi.nlm.nih.gov/JATS1');
    return $xpath;
}

date_default_timezone_set('UTC');

$author = new Author();
$book = [
    'id' => 101,
    'submissionId' => 11,
    'status' => PKPSubmission::STATUS_PUBLISHED,
    'doi' => '10.5555/xml-test.book',
    'title' => ['es_EC' => "Edici\u{00f3}n & metadatos", 'en' => 'Editing & metadata'],
    'subtitle' => ['es_EC' => 'Casos', 'en' => 'Case studies'],
    'abstract' => ['en' => '<p>Deposit &amp; validation</p>'],
    'authors' => [$author],
    'seriesId' => 7,
    'seriesPosition' => '4',
    'datePublished' => '2026-01-02',
    'citationsRaw' => 'R. Author. XML & books. https://doi.org/10.5555/xml-test.reference.',
];
$chapter = [
    'id' => 201,
    'doi' => '10.5555/xml-test.chapter',
    'title' => ['es_EC' => "Cap\u{00ed}tulo <uno>"],
    'authors' => [$author],
    'abstract' => ['es_EC' => '<p>Resumen</p>'],
    'sequence' => 1,
    'datePublished' => '2026-02-03',
    'pages' => 'pp. 15-29',
];

$context = new Record(['id' => 1, 'primaryLocale' => 'en', 'publisherInstitution' => 'Press & Research', 'contactEmail' => 'depositor@example.org']);
$request = new class {
    public function url(?string $context, string $page, string $operation, array $path): string
    {
        return 'https://example.org/' . implode('/', [$page, $operation, ...$path]) . '?source=omp&view=xml';
    }
};

$plugin = new class extends OMPBookDepositCrossrefPlugin {
    public array $registeredTitles = ['10.5555/xml-test.book' => 'Editing & metadata'];

    public function generate(array $ids, Record $context, object $request): array
    {
        return $this->buildCrossrefBatchXml($ids, $context, $request);
    }

    protected function getRegisteredBookTitles(array $dois): array
    {
        // Keep the actual XML generation and validation offline.
        return $this->registeredTitles;
    }
};

$makeSubmission = static fn (array $publication, string $locale, int $workType = 0) => new Record([
    'currentPublication' => new Record($publication),
    'locale' => $locale,
    'status' => PKPSubmission::STATUS_PUBLISHED,
    'workType' => $workType,
]);
$edited = $makeSubmission($book, 'es_EC', Submission::WORK_TYPE_EDITED_VOLUME);
$chapterOnly = $makeSubmission([
    'id' => 102,
    'doi' => '',
    'status' => PKPSubmission::STATUS_PUBLISHED,
    'title' => ['en' => 'Chapters & books'],
    'datePublished' => '2026-01-02',
    'seriesId' => 8,
], '');
$setSubmissions = static function (Record $first, Record $second) {
    Repo::$submissions = new Records([1 => [11 => $first, 12 => $second]]);
};
$setSubmissions($edited, $chapterOnly);
Repo::$sections = new Records([1 => [
    7 => new Record(['title' => ['en' => 'Studies & editions'], 'onlineISSN' => '2049-3630', 'printISSN' => '0378-5955']),
    8 => new Record(['onlineISSN' => '', 'printISSN' => '']),
]]);

$setChapters = static function (array $chapters) {
    DAORegistry::$daos['ChapterDAO'] = new class($chapters) {
        public function __construct(private array $chapters)
        {
        }

        public function getByPublicationId(int $publicationId): ChapterResults
        {
            return new ChapterResults($this->chapters[$publicationId] ?? []);
        }
    };
};
$secondChapter = new Record(array_replace($chapter, ['id' => 203, 'doi' => '10.5555/xml-test.chapter-only', 'datePublished' => '']));
$chapters = [
    101 => [new Record($chapter), new Record(['doi' => ''])],
    102 => [$secondChapter],
];
$setChapters($chapters);
$makeFormat = static fn (bool $physical, array $codes) => new Record([
    'physicalFormat' => $physical,
    'identificationCodes' => $codes,
]);
$formats = [
    $makeFormat(false, [
        new IdentificationCode('15', 'ISBN-13: 978-0-306-40615-7'),
        new IdentificationCode('15', '9780306406157'),
        new IdentificationCode('06', 'ignored product code'),
    ]),
    $makeFormat(true, [new IdentificationCode('02', 'ISBN: 0-8044-2957-x')]),
];
DAORegistry::$daos['PublicationFormatDAO'] = new PublicationRecords([101 => $formats]);

$batch = $plugin->generate([11, 12], $context, $request);
$xml = xpathFor($batch['xml']);
$schema = __DIR__ . '/../schemas/crossref5.4.0.xsd';
same(true, $xml->document->schemaValidate($schema), 'A real generated multi-book batch passes the bundled Crossref XSD');
same('5.4.0', $xml->evaluate('string(/cr:doi_batch/@version)'), 'Schema version');
$timestamp = $xml->evaluate('string(//cr:timestamp)');
same(1, preg_match('/^[0-9]{17}$/D', $timestamp), 'Crossref submission timestamp has 17 digits');
same(1, preg_match('/^omp_' . $timestamp . '_[a-f0-9]{16}$/D', $batch['id']), 'Batch identifier is distinct from the submission version');
same($batch['id'], $xml->evaluate('string(//cr:doi_batch_id)'), 'Returned batch ID matches XML');
same('Press & Research', $xml->evaluate('string(//cr:depositor_name)'), 'Publisher text survives XML escaping');
same(2.0, $xml->evaluate('count(//cr:book)'), 'Both books are exported');
same('edited_book', $xml->evaluate('string(//cr:book[1]/@book_type)'), 'Edited book type');
same('editor', $xml->evaluate('string(//cr:book_series_metadata//cr:person_name/@contributor_role)'), 'Editor role on the book');
same(2.0, $xml->evaluate('count(//cr:series_metadata/cr:issn)'), 'Both series ISSNs are exported');
same('4', $xml->evaluate('string(//cr:book_series_metadata/cr:volume)'), 'Series volume');
same('Editing & metadata', $xml->evaluate('string(//cr:book_series_metadata/cr:titles/cr:title)'), 'Registered title variant is retained');
same('Case studies', $xml->evaluate('string(//cr:book_series_metadata/cr:titles/cr:subtitle)'), 'Subtitle matches the title variant');
same('es', $xml->evaluate('string(//cr:book_series_metadata/@language)'), 'Book language follows the submission');
same('en', $xml->evaluate('string(//cr:book_series_metadata/jats:abstract/@xml:lang)'), 'Translated abstract keeps its own language');
same('Deposit & validation', $xml->evaluate('string(//cr:book_series_metadata/jats:abstract/jats:p)'), 'Abstract HTML is converted to escaped JATS text');
same('https://orcid.org/0000-0002-1825-0097', $xml->evaluate('string(//cr:book_series_metadata//cr:ORCID)'), 'ORCID is exported');
same(2.0, $xml->evaluate('count(//cr:isbn)'), 'Equivalent ISBNs for the same format are deduplicated');
same('9780306406157', $xml->evaluate('string(//cr:isbn[@media_type="electronic"])'), 'Decorated ISBN-13 is normalized');
same('080442957X', $xml->evaluate('string(//cr:isbn[@media_type="print"])'), 'ISBN-10 check character is preserved');
same('10.5555/xml-test.reference', $xml->evaluate('string(//cr:citation/cr:doi)'), 'Citation DOI excludes trailing punctuation');
same('en', $xml->evaluate('string(//cr:book_metadata/@language)'), 'Press language is used for a submission with no language');
same(1.0, $xml->evaluate('count(//cr:book_metadata/cr:noisbn)'), 'A series without ISSNs uses standard book metadata and noisbn');
same(0.0, $xml->evaluate('count(//cr:book_metadata/cr:doi_data)'), 'A chapter-only deposit omits the book DOI');
same(2.0, $xml->evaluate('count(//cr:content_item)'), 'A chapter without a DOI is skipped');
same('es', $xml->evaluate('string((//cr:content_item)[1]/@language)'), 'Chapter language follows the submission');
same("Cap\u{00ed}tulo <uno>", $xml->evaluate('string((//cr:content_item)[1]/cr:titles/cr:title)'), 'Chapter title survives XML escaping');
same('author', $xml->evaluate('string((//cr:content_item)[1]//cr:person_name/@contributor_role)'), 'Chapter contributors retain the author role');
same('15', $xml->evaluate('string((//cr:content_item)[1]/cr:pages/cr:first_page)'), 'Chapter first page');
same('29', $xml->evaluate('string((//cr:content_item)[1]/cr:pages/cr:last_page)'), 'Chapter last page');
same('02', $xml->evaluate('string((//cr:content_item)[1]/cr:publication_date/cr:month)'), 'Chapter-specific publication date is used');
same('01', $xml->evaluate('string((//cr:content_item)[2]/cr:publication_date/cr:month)'), 'Chapter without a date uses the book date');
same('https://example.org/catalog/book/11/chapter/201?source=omp&view=xml', $xml->evaluate('string((//cr:content_item)[1]/cr:doi_data/cr:resource)'), 'Catalog URLs keep their query parameters');

$generate = static fn (array $ids = [11, 12]) => $plugin->generate($ids, $context, $request);
$setSubmissions($makeSubmission(array_replace($book, ['doi' => 'invalid-doi']), 'es_EC'), $chapterOnly);
rejects($generate, 'invalidXml');
$setSubmissions($edited, $chapterOnly);

DAORegistry::$daos['PublicationFormatDAO'] = new PublicationRecords([
    101 => [$makeFormat(false, [new IdentificationCode('15', '9780306406157 / 9789907955224')])],
]);
rejects($generate, 'invalidIsbn');
DAORegistry::$daos['PublicationFormatDAO'] = new PublicationRecords([101 => $formats]);

$duplicateChapter = new Record(array_replace($chapter, ['doi' => '10.5555/XML-TEST.BOOK']));
$setChapters([101 => [$duplicateChapter], 102 => [$secondChapter]]);
rejects($generate, 'duplicateDoi');
$setChapters([101 => $chapters[101]]);
rejects($generate, 'bookWithoutDoi');
$setChapters($chapters);

$setSubmissions($makeSubmission(array_replace($book, ['status' => 1]), 'es_EC'), $chapterOnly);
rejects($generate, 'bookUnavailable');
$setSubmissions($edited, $chapterOnly);

$plugin->registeredTitles = ['10.5555/xml-test.book' => 'A different registered title'];
rejects($generate, 'bookTitleMismatch');

echo "Crossref XML generation and schema validation tests passed.\n";
