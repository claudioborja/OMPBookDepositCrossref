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
    public const PRESS_TABLE = 'omp_crossref_tracking_presses';
    public const PAGE_SIZE = 10;
    public const MAX_PENDING = 50;
    private const MANUAL_INTERVAL = 60;
    public const PENDING = ['sending', 'queued', 'unconfirmed'];
    private const MAX_AGE = 7 * 86400;

    public function isAvailable(): bool
    {
        return Schema::hasTable(self::PRESS_TABLE) && Schema::hasColumn(self::TABLE, 'ownership_verified');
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
        return $this->record($contextId, $environment, $batchId)->where('ownership_verified', true)->first();
    }

    public function paginate(int $contextId, int $page): array
    {
        $rows = DB::table(self::TABLE)->where('context_id', $contextId)->where('ownership_verified', true);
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
        DB::table(self::TABLE)->where('context_id', $contextId)->where('ownership_verified', true)->delete();
    }

    // All paths adding verified pending work serialize on the same press row.
    private function lockPress(int $contextId): Builder
    {
        DB::table(self::PRESS_TABLE)->insertOrIgnore(['context_id' => $contextId]);
        $press = DB::table(self::PRESS_TABLE)->where('context_id', $contextId);
        (clone $press)->lockForUpdate()->first();
        return $press;
    }

    private function atPendingLimit(int $contextId): bool
    {
        return DB::table(self::TABLE)->where('context_id', $contextId)->where('ownership_verified', true)
            ->whereIn('state', self::PENDING)->count() >= self::MAX_PENDING;
    }

    public function begin(int $contextId, string $batchId, string $environment): bool
    {
        return DB::transaction(function () use ($contextId, $batchId, $environment) {
            $this->lockPress($contextId);
            if ($this->atPendingLimit($contextId)) {
                return false;
            }
            DB::table(self::TABLE)->insert([
                'context_id' => $contextId,
                'batch_id' => $batchId,
                'filename' => $batchId . '.xml',
                'environment' => $environment,
                'state' => 'sending',
                'ownership_verified' => true,
                'created_at' => $this->at(),
                // Poll by filename if the request stops before recording the HTTP reply.
                'next_check_at' => $this->at(120),
            ]);
            return true;
        }, 3);
    }

    /** The site administrator has attested that an external batch belongs to this press. */
    public function approveExisting(int $contextId, string $batchId, string $environment): bool
    {
        return DB::transaction(function () use ($contextId, $batchId, $environment) {
            $this->lockPress($contextId);
            $record = $this->record($contextId, $environment, $batchId);
            $existing = $record->first();
            if ($existing && $existing->ownership_verified) {
                return true;
            }
            if ((!$existing || in_array($existing->state, self::PENDING, true)) && $this->atPendingLimit($contextId)) {
                return false;
            }
            if ($existing) {
                $record->update(['ownership_verified' => true]);
            } else {
                DB::table(self::TABLE)->insert([
                    'context_id' => $contextId,
                    'batch_id' => $batchId,
                    'filename' => $batchId . '.xml',
                    'environment' => $environment,
                    'state' => 'unconfirmed',
                    'ownership_verified' => true,
                    'created_at' => $this->at(),
                    'next_check_at' => $this->at(),
                ]);
            }
            return true;
        }, 3);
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

    private function dueBatches(string $now): Builder
    {
        return DB::table(self::TABLE)->where('ownership_verified', true)->whereIn('state', self::PENDING)
            ->where('next_check_at', '<=', $now)
            ->where(static fn (Builder $query) => $query->whereNull('checking_until')->orWhere('checking_until', '<=', $now));
    }

    public function due(int $limit = 3): iterable
    {
        $now = $this->at();
        $contexts = $this->dueBatches($now)->select('context_id')->distinct();
        $contextIds = DB::query()->fromSub($contexts, 'due_presses')
            ->leftJoin(self::PRESS_TABLE . ' as queue', 'queue.context_id', '=', 'due_presses.context_id')
            ->orderByRaw('CASE WHEN queue.last_automatic_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('queue.last_automatic_at')->orderBy('due_presses.context_id')
            ->limit($limit)->pluck('due_presses.context_id');

        $selected = [];
        foreach ($contextIds as $contextId) {
            $batch = $this->dueBatches($now)->where('context_id', $contextId)
                ->orderBy('next_check_at')->orderBy('id')->first();
            if ($batch) {
                $selected[] = $batch->id;
                yield $batch;
            }
        }

        // Use spare slots after giving each eligible press its first turn.
        if ($selected && count($selected) < $limit) {
            $spare = $this->dueBatches($now)->whereNotIn('id', $selected)
                ->orderBy('next_check_at')->orderBy('id')->limit($limit - count($selected))->get();
            foreach ($spare as $batch) {
                yield $batch;
            }
        }
    }

    /**
     * Lease a batch before querying Crossref so manual checks and the task runner do not overlap.
     */
    public function refresh(stdClass $batch, string $loginId, string $password, bool $manual = false): bool
    {
        $now = $this->at();
        $lease = $this->at(60);
        $states = $manual ? [...self::PENDING, 'expired'] : self::PENDING;
        $contextId = (int) $batch->context_id;
        $record = $this->record($contextId, $batch->environment, $batch->batch_id)
            ->where('id', $batch->id)->where('ownership_verified', true);
        $claimed = DB::transaction(function () use ($record, $contextId, $states, $manual, $now, $lease) {
            $press = $this->lockPress($contextId);
            if ($manual && (clone $press)->where('next_manual_at', '>', $now)->exists()) {
                return false;
            }
            $claim = (clone $record)->whereIn('state', $states)
                ->where(static fn (Builder $query) => $query->whereNull('checking_until')->orWhere('checking_until', '<=', $now))
                ->where(static function (Builder $query) use ($now, $manual) {
                    $query->where('next_check_at', '<=', $now);
                    if ($manual) {
                        $query->orWhere(static fn (Builder $expired) => $expired->where('state', 'expired')->whereNull('next_check_at'));
                    }
                });
            if ($claim->update(['checking_until' => $lease]) !== 1) {
                return false;
            }
            $press->update($manual ? ['next_manual_at' => $this->at(self::MANUAL_INTERVAL)] : ['last_automatic_at' => $now]);
            return true;
        }, 3);
        if (!$claimed || !($batch = $record->first())) {
            return false;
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
            $update += ['state' => 'expired', 'next_check_at' => $this->at(3600)];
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
        return true;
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
