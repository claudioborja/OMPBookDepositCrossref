<?php

namespace APP\plugins\importexport\OMPBookDepositCrossref\classes;

use DOMDocument;
use DOMElement;

final class SubmissionReport
{
    public const MAX_BYTES = 2_000_000;

    /**
     * Return a final diagnostic scoped to this batch. Crossref may omit the
     * batch ID for XML it could not parse, even when queried by exact filename.
     */
    public static function parse(string $body, string $batchId, ?string $knownSubmissionId): ?array
    {
        if ($body === '' || strlen($body) > self::MAX_BYTES || stripos($body, '<!DOCTYPE') !== false) {
            return null;
        }

        $document = new DOMDocument();
        if (!@$document->loadXML($body, LIBXML_NONET) || $document->doctype) {
            return null;
        }
        $root = $document->documentElement;
        if ($root?->localName !== 'doi_batch_diagnostic') {
            return null;
        }

        $status = strtolower(trim($root->getAttribute('status')));
        if ($status !== '' && $status !== 'completed') {
            return null;
        }
        $submissionId = self::value($root, 'submission_id');
        $returnedBatch = self::value($root, 'batch_id');
        if (!preg_match('/\A[0-9]{1,20}\z/', $submissionId)
            || ($knownSubmissionId !== null && $knownSubmissionId !== $submissionId)
            || ($returnedBatch !== '' && $returnedBatch !== $batchId)) {
            return null;
        }

        $totals = self::child($root, 'batch_data');
        if (!$totals) {
            return null;
        }
        $report = ['submission_id' => $submissionId];
        foreach (['record_count', 'success_count', 'warning_count', 'failure_count'] as $key) {
            $count = self::value($totals, $key);
            if (!preg_match('/\A[0-9]{1,9}\z/', $count)) {
                return null;
            }
            $report[$key] = (int) $count;
        }

        $diagnostics = [];
        foreach ($root->childNodes as $row) {
            if (!$row instanceof DOMElement || $row->localName !== 'record_diagnostic') {
                continue;
            }
            $diagnostics[] = [
                'doi' => mb_substr(self::value($row, 'doi'), 0, 255),
                'status' => mb_substr(trim($row->getAttribute('status')), 0, 40),
                'message' => mb_substr(self::value($row, 'msg'), 0, 2000),
            ];
        }
        $report['diagnostics'] = $diagnostics;

        return $report;
    }

    private static function child(DOMElement $root, string $name): ?DOMElement
    {
        foreach ($root->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === $name) {
                return $node;
            }
        }
        return null;
    }

    private static function value(DOMElement $root, string $name): string
    {
        return trim(self::child($root, $name)?->textContent ?? '');
    }
}
