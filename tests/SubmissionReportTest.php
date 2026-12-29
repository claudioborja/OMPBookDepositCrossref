<?php

use APP\plugins\importexport\OMPBookDepositCrossref\classes\SubmissionReport;

require __DIR__ . '/../classes/SubmissionReport.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$batchId = 'omp_20261229205104178119';
$xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<doi_batch_diagnostic status="completed">
  <submission_id>1784234886</submission_id>
  <batch_id>omp_20261229205104178119</batch_id>
  <record_diagnostic status="Success"><doi>10.1234/example.1</doi><msg>Updated</msg></record_diagnostic>
  <record_diagnostic status="Warning"><doi>10.1234/example.2</doi><msg>Updated with warning</msg></record_diagnostic>
  <record_diagnostic status="Failure"><doi>10.1234/example.3</doi><msg>Invalid metadata</msg></record_diagnostic>
  <batch_data><record_count>3</record_count><success_count>1</success_count><warning_count>1</warning_count><failure_count>1</failure_count></batch_data>
</doi_batch_diagnostic>
XML;
$data = SubmissionReport::parse($xml, $batchId, null);
check($data !== null && $data['submission_id'] === '1784234886', 'Matching diagnostic parsed');
check($data['record_count'] === 3 && $data['failure_count'] === 1, 'Totals match');
check($data['diagnostics'][2]['doi'] === '10.1234/example.3', 'Failed DOI retained');
check(SubmissionReport::parse($xml, 'another-batch', null) === null, 'Unrelated batch rejected');
check(SubmissionReport::parse($xml, $batchId, '999') === null, 'Unrelated submission rejected');
check(SubmissionReport::parse(str_replace('completed', 'queued', $xml), $batchId, null) === null, 'Queued report is not final');
check(SubmissionReport::parse(str_replace(' status="completed"', '', $xml), $batchId, null) !== null, 'Complete legacy diagnostic without a status attribute accepted');
check(SubmissionReport::parse(str_replace('<batch_id>omp_20261229205104178119</batch_id>', '<batch_id/>', $xml), $batchId, '1784234886') !== null, 'Invalid XML deposit can be found by filename');
check(SubmissionReport::parse(str_replace('<failure_count>1</failure_count>', '', $xml), $batchId, null) === null, 'Absent counters do not imply success');
check(SubmissionReport::parse('<html>No results available</html>', $batchId, null) === null, 'Non-XML diagnostic ignored');
check(SubmissionReport::parse(str_replace('<doi_batch_diagnostic', '<!DOCTYPE doi_batch_diagnostic><doi_batch_diagnostic', $xml), $batchId, null) === null, 'DOCTYPE rejected');
echo "Submission report tests passed.\n";
