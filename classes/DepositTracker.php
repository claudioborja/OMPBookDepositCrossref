<?php

namespace APP\plugins\importexport\OMPBookDepositCrossref\classes;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use stdClass;

final class DepositTracker
{
    public const TABLE = 'omp_crossref_deposit_batches';
    public const PAGE_SIZE = 10;
    public const PENDING = ['sending', 'queued', 'unconfirmed'];
    private const MAX_AGE = 7 * 86400;

    public function isAvailable(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    private function at(int $seconds = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $seconds);
    }

    private function record(int $contextId, string $environment, string $batchId): Builder
    {
        return DB::table(self::TABLE)->where('context_id', $contextId)->where('environment', $environment)->where('batch_id', $batchId);
    }

    public function find(int $contextId, string $environment, string $batchId): ?stdClass
    {
        return $this->record($contextId, $environment, $batchId)->first();
    }

    public function paginate(int $contextId, int $page): array
    {
        $rows = DB::table(self::TABLE)->where('context_id', $contextId);
        $lastPage = max(1, (int) ceil($rows->count() / self::PAGE_SIZE));
        $page = min($page, $lastPage);
        return [
            'items' => $rows->orderByDesc('id')->forPage($page, self::PAGE_SIZE)->get(),
            'page' => $page,
            'lastPage' => $lastPage,
        ];
    }

    public function clearHistory(int $contextId): void
    {
        DB::table(self::TABLE)->where('context_id', $contextId)->delete();
    }

    public function begin(int $contextId, string $batchId, string $environment): void
    {
        DB::table(self::TABLE)->insert([
            'context_id' => $contextId,
            'batch_id' => $batchId,
            'filename' => $batchId . '.xml',
            'environment' => $environment,
            'state' => 'sending',
            'created_at' => $this->at(),
            // If the request stops before it can record the HTTP reply, poll by filename.
            'next_check_at' => $this->at(120),
        ]);
    }

    public function trackExisting(int $contextId, string $batchId, string $environment): void
    {
        DB::table(self::TABLE)->insertOrIgnore([
            'context_id' => $contextId,
            'batch_id' => $batchId,
            'filename' => $batchId . '.xml',
            'environment' => $environment,
            'state' => 'unconfirmed',
            'created_at' => $this->at(),
            'next_check_at' => $this->at(),
        ]);
    }

    public function recordSubmissionReply(int $contextId, string $environment, string $batchId, ?int $status, ?string $submissionId): void
    {
        $state = match (true) {
            $status !== null && $status >= 200 && $status < 300 => 'queued',
            $status === null || $status >= 500 => 'unconfirmed',
            default => 'rejected',
        };
        $this->record($contextId, $environment, $batchId)->where('state', 'sending')->update([
            'state' => $state,
            'submission_id' => $submissionId,
            'submission_http' => $status,
            'next_check_at' => $state === 'rejected' ? null : $this->at(60),
        ]);
    }

    public function due(int $limit = 3): iterable
    {
        $now = $this->at();
        return DB::table(self::TABLE)->whereIn('state', self::PENDING)
            ->where('next_check_at', '<=', $now)
            ->where(static fn (Builder $q) => $q->whereNull('checking_until')->orWhere('checking_until', '<=', $now))
            ->orderBy('next_check_at')->limit($limit)->get();
    }

    /**
     * Lease a batch before querying Crossref so manual checks and the task runner do not overlap.
     */
    public function refresh(stdClass $batch, string $loginId, string $password, bool $manual = false): void
    {
        $now = $this->at();
        $lease = $this->at(60);
        $states = $manual ? [...self::PENDING, 'expired'] : self::PENDING;
        $record = $this->record((int) $batch->context_id, $batch->environment, $batch->batch_id)->where('id', $batch->id);
        $claim = (clone $record)->whereIn('state', $states)
            ->where(static fn (Builder $q) => $q->whereNull('checking_until')->orWhere('checking_until', '<=', $now));

        if (!$manual) {
            $claim->where('next_check_at', '<=', $now);
        }
        if ($claim->update(['checking_until' => $lease]) !== 1) {
            return;
        }

        $batch = $record->first();
        if (!$batch) {
            return;
        }

        $result = $this->query($batch, $loginId, $password);
        $update = [
            'attempts' => $batch->attempts + 1,
            'checked_at' => $this->at(),
            'checking_until' => null,
            'lookup_http' => $result['http'],
        ];
        if ($result['report'] !== null) {
            $report = $result['report'];
            $report['diagnostics'] = json_encode($report['diagnostics'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $update += $report + ['state' => 'completed', 'next_check_at' => null];
        } elseif (strtotime($batch->created_at . ' UTC') <= time() - self::MAX_AGE) {
            $update += ['state' => 'expired', 'next_check_at' => null];
        } else {
            // Back off for older batches and temporary service or credential errors.
            $delay = match (true) {
                in_array($result['http'], [401, 403, 429], true) || $loginId === '' || $password === '' => 3600,
                $batch->attempts >= 12 => 1800,
                $batch->attempts >= 3 => 600,
                default => 300,
            };
            $update += ['next_check_at' => $this->at($delay)];
        }
        $record->where('checking_until', $lease)->update($update);
    }

    private function query(stdClass $batch, string $loginId, string $password): array
    {
        if ($loginId === '' || $password === '') {
            return ['http' => null, 'report' => null];
        }
        $endpoint = $batch->environment === 'live'
            ? 'https://doi.crossref.org/servlet/submissionDownload'
            : 'https://test.crossref.org/servlet/submissionDownload';

        try {
            $response = Http::asForm()->accept('application/xml, text/xml')
                ->withOptions(['allow_redirects' => false, 'stream' => true, 'read_timeout' => 6])
                ->connectTimeout(4)->timeout(8)->post($endpoint, [
                    'usr' => $loginId,
                    'pwd' => $password,
                    'file_name' => $batch->filename,
                    'type' => 'result',
                ]);
        } catch (ConnectionException) {
            return ['http' => null, 'report' => null];
        }

        $stream = $response->toPsrResponse()->getBody();
        $report = null;
        try {
            if ($response->successful()) {
                $body = '';
                $deadline = microtime(true) + 8;
                while (!$stream->eof() && strlen($body) <= SubmissionReport::MAX_BYTES && microtime(true) < $deadline) {
                    $chunk = $stream->read(min(16384, SubmissionReport::MAX_BYTES + 1 - strlen($body)));
                    if ($chunk === '') {
                        break;
                    }
                    $body .= $chunk;
                }
                if ($stream->eof()) {
                    $report = SubmissionReport::parse($body, $batch->batch_id, $batch->submission_id);
                }
            }
        } catch (\RuntimeException) {
            // An incomplete response is retried by the scheduler.
        } finally {
            $stream->close();
        }
        return ['http' => $response->status(), 'report' => $report];
    }
}
