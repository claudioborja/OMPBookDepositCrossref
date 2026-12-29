<?php

namespace APP\plugins\importexport\OMPBookDepositCrossref;

use APP\components\listPanels\SubmissionsListPanel;
use APP\facades\Repo;
use APP\plugins\importexport\OMPBookDepositCrossref\classes\HardenDepositTracking;
use APP\plugins\importexport\OMPBookDepositCrossref\classes\DepositTracker;
use APP\plugins\importexport\OMPBookDepositCrossref\classes\PollCrossrefDeposits;
use PKP\plugins\interfaces\HasTaskScheduler;
use PKP\scheduledTask\PKPScheduler;
use PKP\plugins\ImportExportPlugin;
use PKP\submission\PKPSubmission;
use PKP\security\Role;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use PKP\core\PKPApplication;
use APP\template\TemplateManager;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\EncryptException;
use Illuminate\Encryption\MissingAppKeyException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

class OMPBookDepositCrossrefPlugin extends ImportExportPlugin implements HasTaskScheduler
{
    /**
     * @see Plugin::register()
     */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success && $this->getEnabled()) {
            $this->addLocaleData();
        }
        return $success;
    }

    /**
     * Get the name of this plugin. The name must be unique within
     * its category.
     * @return String name of plugin
     */
    public function getName()
    {
        return 'OMPBookDepositCrossrefPlugin';
    }

    public function getDisplayName()
    {
        return __('plugins.importexport.OMPBookDepositCrossref.displayName');
    }

    public function getDescription()
    {
        return __('plugins.importexport.OMPBookDepositCrossref.description');
    }

    public function getInstallMigration(): HardenDepositTracking
    {
        return new HardenDepositTracking();
    }

    public function registerSchedules(PKPScheduler $scheduler): void
    {
        $scheduler->addSchedule(new PollCrossrefDeposits($this))
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->when(fn () => (new DepositTracker())->isAvailable());
    }

    public function pollPendingDeposits(): void
    {
        $tracker = new DepositTracker();
        if (!$tracker->isAvailable()) {
            return;
        }

        foreach ($tracker->due() as $batch) {
            $this->refreshDeposit($tracker, $batch);
        }
    }

    private const MAX_BOOKS = 100;
    private const TRANSLATION = 'plugins.importexport.OMPBookDepositCrossref.';

    public function display($args, $request)
    {
        parent::display($args, $request);
        $template = TemplateManager::getManager($request);
        $context = $request->getContext();
        if (!$context) {
            throw new NotFoundHttpException();
        }

        $operation = array_shift($args);
        $contextId = (int) $context->getId();
        $environment = $this->getSetting($contextId, 'crossrefEnvironment') === 'live' ? 'live' : 'test';
        $loginId = $this->getLoginId($contextId, $environment);
        $assetUrl = $request->getBaseUrl() . '/' . $this->getPluginPath();
        $template->addStyleSheet('ompBookDepositCrossref', $assetUrl . '/styles.css?v=' . filemtime(__DIR__ . '/styles.css'), ['contexts' => ['backend']]);
        $template->assign([
            'savedEnvironment' => $environment,
            'savedLoginId' => $loginId,
            'passwordConfigured' => $this->getPassword($contextId, $environment) !== '',
            'settingsSaved' => $request->getUserVar('settingsSaved') === '1',
            'settingsError' => '',
            'maxBooks' => self::MAX_BOOKS,
        ]);

        switch ($operation) {
            case null:
            case '':
            case 'index':
                $apiUrl = $request->getDispatcher()->url($request, PKPApplication::ROUTE_API, $context->getPath(), '_submissions');
                $panel = new SubmissionsListPanel('submissions', __('common.publications'), [
                    'apiUrl' => $apiUrl,
                    'count' => 10,
                    'getParams' => [
                        'status' => PKPSubmission::STATUS_PUBLISHED,
                        'orderBy' => 'id',
                        'orderDirection' => 'DESC',
                    ],
                    'lazyLoad' => true,
                ]);
                $config = $panel->getConfig();
                $config['allowSubmissions'] = false;
                if (isset($config['filters'])) {
                    $config['filters'] = array_slice($config['filters'], 1);
                }
                $template->setState(['components' => ['submissions' => $config]]);
                $template->assign([
                    'pageComponent' => 'ImportExportPage',
                    'catalogBookUrl' => $request->url(null, 'catalog', 'book', ['__crossref_book_id__']),
                ]);
                $template->display($this->getTemplateResource('index.tpl'));
                return;

            case 'history':
            case 'lookupBatch':
            case 'clearHistory':
            case 'batch':
            case 'trackExisting':
            case 'refreshBatch':
                $this->displayTracking($operation, $request, $contextId, $environment, $template);
                return;

            case 'settings':
                header('Cache-Control: no-store');
                $template->display($this->getTemplateResource('settings.tpl'));
                return;

            case 'saveSettingsBounce':
                $this->requirePost($request);
                try {
                    $this->saveSettings($context, $request);
                } catch (\DomainException $error) {
                    http_response_code(422);
                    header('Cache-Control: no-store');
                    $template->assign('settingsError', $error->getMessage());
                    $template->display($this->getTemplateResource('settings.tpl'));
                    return;
                }
                $request->redirect(null, null, null, ['plugin', $this->getName(), 'settings'], ['settingsSaved' => 1]);
                return;

            case 'exportSubmissionsBounce':
            case 'depositSubmissionsBounce':
                $this->requirePost($request);
                try {
                    $ids = $this->readSelection($request->getUserVar('selectedSubmissions'));
                    if ($operation === 'exportSubmissionsBounce') {
                        $this->exportSubmissions($ids, $context, $request);
                    } else {
                        $this->depositSubmissions($ids, $context, $request);
                    }
                } catch (\DomainException $error) {
                    http_response_code(422);
                    $this->renderResult($template, ['message' => $error->getMessage()]);
                }
                return;

            default:
                throw new NotFoundHttpException();
        }
    }

    private function displayTracking(string $operation, $request, int $contextId, string $environment, $template): void
    {
        header('Cache-Control: no-store');
        $tracker = new DepositTracker();
        if (!$tracker->isAvailable()) {
            $this->renderResult($template, ['message' => __(self::TRANSLATION . 'trackingNeedsUpgrade')]);
            return;
        }

        if ($operation === 'clearHistory') {
            try {
                $this->requirePost($request);
            } catch (AccessDeniedHttpException | MethodNotAllowedHttpException) {
                $request->redirect(null, null, null, ['plugin', $this->getName(), 'history'], ['clearRejected' => '1']);
                return;
            }
            $tracker->clearHistory($contextId);
            $request->redirect(null, null, null, ['plugin', $this->getName(), 'history'], ['historyCleared' => '1']);
            return;
        }

        if ($operation === 'history' || $operation === 'lookupBatch') {
            $isHistory = $operation === 'history';
            $template->assign([
                'isHistory' => $isHistory,
                'canApproveExternalBatch' => !$isHistory && $this->canApproveExternalBatch($request),
                'trackingPluginName' => $this->getName(),
            ]);
            if ($isHistory) {
                $page = filter_var($request->getUserVar('historyPage'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
                $history = $tracker->paginate($contextId, $page);
                $history['items'] = $history['items']->map($this->presentBatch(...))->all();
                $template->assign($history + [
                    'confirmClear' => $request->getUserVar('confirmClear') === '1',
                    'clearRejected' => $request->getUserVar('clearRejected') === '1',
                    'historyCleared' => $request->getUserVar('historyCleared') === '1',
                ]);
            }
            $template->display($this->getTemplateResource('history.tpl'));
            return;
        }

        if ($operation === 'trackExisting' || $operation === 'refreshBatch') {
            $this->requirePost($request);
        }
        $batchId = $request->getUserVar('batchId');
        $environment = $request->getUserVar('trackingEnvironment') ?? $environment;
        if ($operation === 'trackExisting' && is_string($batchId)) {
            $batchId = preg_replace('/\.xml\z/i', '', $batchId);
            $environment = $request->getUserVar('trackEnvironment');
        }
        if (!is_string($batchId) || !preg_match('/\Aomp_[0-9]{14,20}(?:_[a-f0-9]{16})?\z/', $batchId)
            || !in_array($environment, ['live', 'test'], true)) {
            $this->renderResult($template, ['message' => __(self::TRANSLATION . 'invalidTrackingBatch')]);
            return;
        }

        $batch = $tracker->find($contextId, $environment, $batchId);
        if (!$batch && $operation === 'trackExisting') {
            if (!$this->canApproveExternalBatch($request) || $request->getUserVar('confirmBatchOwnership') !== '1') {
                $this->renderResult($template, ['message' => __(self::TRANSLATION . 'ownershipApprovalRequired')]);
                return;
            }
            if (!$tracker->approveExisting($contextId, $batchId, $environment)) {
                $this->renderResult($template, ['message' => __(self::TRANSLATION . 'pendingQueueLimit', ['limit' => DepositTracker::MAX_PENDING])]);
                return;
            }
            $batch = $tracker->find($contextId, $environment, $batchId);
        }
        if (!$batch) {
            throw new NotFoundHttpException();
        }

        $canRefresh = in_array($batch->state, [...DepositTracker::PENDING, 'expired'], true);
        if ($operation !== 'batch') {
            $params = ['batchId' => $batchId, 'trackingEnvironment' => $environment];
            if ($canRefresh && !$this->refreshDeposit($tracker, $batch, true)) {
                $params['checkDeferred'] = '1';
            }
            $request->redirect(null, null, null, ['plugin', $this->getName(), 'batch'], $params);
            return;
        }

        $template->assign([
            'batch' => $this->presentBatch($batch),
            'diagnostics' => json_decode($batch->diagnostics ?? '[]', true) ?: [],
            'canRefresh' => $canRefresh,
            'checkDeferred' => $canRefresh && $request->getUserVar('checkDeferred') === '1',
        ]);
        $template->display($this->getTemplateResource('batch.tpl'));
    }

    private function canApproveExternalBatch($request): bool
    {
        return $request->getUser()?->hasRole([Role::ROLE_ID_SITE_ADMIN], PKPApplication::SITE_CONTEXT_ID) ?? false;
    }

    private function presentBatch(\stdClass $batch): array
    {
        $state = $batch->state;
        if ($state === 'completed') {
            $state = match (true) {
                $batch->failure_count > 0 && ($batch->success_count > 0 || $batch->warning_count > 0) => 'partial',
                $batch->failure_count > 0 => 'failed',
                $batch->warning_count > 0 => 'warnings',
                $batch->success_count > 0 => 'success',
                default => 'completed',
            };
        }
        return (array) $batch + ['trackingStateKey' => self::TRANSLATION . 'trackingState.' . $state];
    }

    private function refreshDeposit(DepositTracker $tracker, \stdClass $batch, bool $manual = false): bool
    {
        $contextId = (int) $batch->context_id;
        $environment = $batch->environment;
        return $tracker->refresh($batch, $this->getLoginId($contextId, $environment), $this->getPassword($contextId, $environment), $manual);
    }

    private function getLoginId(int $contextId, string $environment): string
    {
        $stored = $this->getSetting($contextId, 'crossref' . ucfirst($environment) . 'LoginId');
        if ($stored === null && $environment === ($this->getSetting($contextId, 'crossrefEnvironment') === 'live' ? 'live' : 'test')) {
            $stored = $this->getSetting($contextId, 'crossrefLoginId');
        }

        return trim((string) $stored);
    }

    private function requirePost($request): void
    {
        if (!$request->isPost()) {
            throw new MethodNotAllowedHttpException(['POST']);
        }
        if (!$request->checkCSRF()) {
            throw new AccessDeniedHttpException();
        }
    }

    private function readSelection($values): array
    {
        if (!is_array($values) || !$values || count($values) > self::MAX_BOOKS) {
            throw new \DomainException(__(self::TRANSLATION . 'selectionRequired', ['limit' => self::MAX_BOOKS]));
        }
        $ids = [];
        foreach ($values as $value) {
            if ((!is_int($value) && !is_string($value)) || !filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                throw new \DomainException(__(self::TRANSLATION . 'invalidSelection'));
            }
            $ids[] = (int) $value;
        }

        return array_values(array_unique($ids));
    }

    protected function exportSubmissions($submissionIds, $context, $request)
    {
        $batch = $this->buildCrossrefBatchXml($submissionIds, $context, $request);
        $this->outputXmlDownload($batch);
    }

    protected function buildCrossrefBatchXml($submissionIds, $context, $request)
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<doi_batch version=\"5.4.0\" xmlns=\"http://www.crossref.org/schema/5.4.0\" xmlns:jats=\"http://www.ncbi.nlm.nih.gov/JATS1\" xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\" xsi:schemaLocation=\"http://www.crossref.org/schema/5.4.0 https://www.crossref.org/schemas/crossref5.4.0.xsd\">\n";

        $xml .= "  <head>\n";
        // Crossref uses a numeric version. Follow its UTC millisecond format and use a separate batch ID.
        $timestamp = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('YmdHisv');
        $batchId = 'omp_' . $timestamp . '_' . bin2hex(random_bytes(8));
        $xml .= "    <doi_batch_id>" . $batchId . "</doi_batch_id>\n";
        $xml .= "    <timestamp>" . $timestamp . "</timestamp>\n";
        $xml .= "    <depositor>\n";
        $depositorName = $context->getData('publisherInstitution') ?: $context->getLocalizedName();
        $xml .= "      <depositor_name>" . $this->xmlEscape($depositorName) . "</depositor_name>\n";
        $xml .= "      <email_address>" . $this->xmlEscape((string) $context->getData('contactEmail')) . "</email_address>\n";
        $xml .= "    </depositor>\n";
        $xml .= "    <registrant>" . $this->xmlEscape($depositorName) . "</registrant>\n";
        $xml .= "  </head>\n";
        $xml .= "  <body>\n";

        $chapterDao = \PKP\db\DAORegistry::getDAO('ChapterDAO');

        $books = [];
        foreach ($submissionIds as $submissionId) {
            $submission = Repo::submission()->get($submissionId, (int) $context->getId());
            $publication = $submission?->getCurrentPublication();
            if (!$publication || (int) $submission->getData('status') !== PKPSubmission::STATUS_PUBLISHED
                || (int) $publication->getData('status') !== PKPSubmission::STATUS_PUBLISHED) {
                throw new \DomainException(__(self::TRANSLATION . 'bookUnavailable', ['id' => $submissionId]));
            }
            $books[$submissionId] = [$submission, $publication, trim((string) $publication->getDoi())];
        }
        $registeredTitles = $this->getRegisteredBookTitles(array_column($books, 2));

        foreach ($books as $submissionId => [$submission, $publication, $bookDoi]) {
            $datePublished = $publication->getData('datePublished');

            $chaptersResult = $chapterDao->getByPublicationId($publication->getId());
            $chapters = [];
            $hasChapterDoi = false;
            while ($chapter = $chaptersResult->next()) {
                $chapters[] = $chapter;
                if (trim((string) $chapter->getDoi()) !== '') {
                    $hasChapterDoi = true;
                }
            }

            if ($bookDoi === '' && !$hasChapterDoi) {
                throw new \DomainException(__(self::TRANSLATION . 'bookWithoutDoi', ['id' => $submissionId]));
            }

            // OMP's Submission Language is stored on the submission, not the publication version.
            $submissionLocale = $submission->getData('locale') ?: $context->getPrimaryLocale();
            $bookLanguage = $this->getLanguageCode($submissionLocale);

            // Detect OMP series; use book_series_metadata when series has an ISSN (required by XSD).
            $seriesId = $publication->getData('seriesId');
            $series = null;
            if ($seriesId) {
                $series = \APP\facades\Repo::section()->get((int) $seriesId, (int) $context->getId());
                if ($series && !$series->getOnlineISSN() && !$series->getPrintISSN()) {
                    $series = null; // ISSN required for series_metadata â€” fall back to book_metadata
                }
            }

            $workType = $submission->getData('workType');
            $bookType = ($workType === \APP\submission\Submission::WORK_TYPE_EDITED_VOLUME) ? 'edited_book' : 'monograph';

            $xml .= "    <book book_type=\"{$bookType}\">\n";

            if ($series) {
                $xml .= "      <book_series_metadata language=\"{$bookLanguage}\">\n";
                $xml .= "        <series_metadata>\n";
                $xml .= "          <titles>\n";
                $xml .= "            <title>" . $this->xmlEscape($series->getLocalizedTitle()) . "</title>\n";
                $xml .= "          </titles>\n";
                // Emit ISSNs without media_type to match Crossref webform reference format.
                if ($series->getPrintISSN()) {
                    $xml .= "          <issn>" . $this->xmlEscape($series->getPrintISSN()) . "</issn>\n";
                }
                if ($series->getOnlineISSN()) {
                    $xml .= "          <issn>" . $this->xmlEscape($series->getOnlineISSN()) . "</issn>\n";
                }
                $xml .= "        </series_metadata>\n";
            } else {
                $xml .= "      <book_metadata language=\"{$bookLanguage}\">\n";
            }
            
            // Contributors: editors for edited volumes, authors otherwise
            $bookContributorRole = ($workType === \APP\submission\Submission::WORK_TYPE_EDITED_VOLUME) ? 'editor' : 'author';
            $xml .= $this->buildContributorsXml($publication->getData('authors'), '        ', $bookContributorRole);

            [$bookTitle, $bookSubtitle] = $this->getDepositBookTitle(
                $publication,
                $submissionLocale,
                $registeredTitles[strtolower($bookDoi)] ?? null,
                $submissionId
            );
            $xml .= "        <titles>\n";
            $xml .= "          <title>" . $this->xmlEscape($bookTitle) . "</title>\n";
            if ($bookSubtitle) {
                $xml .= "          <subtitle>" . $this->xmlEscape($bookSubtitle) . "</subtitle>\n";
            }
            $xml .= "        </titles>\n";

            $abstractLocale = null;
            $abstract = $publication->getLocalizedData('abstract', $submissionLocale, $abstractLocale);
            $xml .= $this->buildJatsAbstractXml($abstract, '        ', $abstractLocale ?? $submissionLocale);

            // Volume number (from series position, only valid in book_series_metadata)
            if ($series) {
                $seriesPosition = trim((string) $publication->getData('seriesPosition'));
                if ($seriesPosition !== '') {
                    $xml .= "        <volume>" . $this->xmlEscape($seriesPosition) . "</volume>\n";
                }
            }

            // Publication date
            $xml .= $this->buildPublicationDateXml($datePublished, '        ', 'online');
            
            // ISBN (from publication formats) and Publisher
            $isbns = $this->collectIsbnsFromPublicationFormats($publication, $context);
            if (empty($isbns)) {
                $xml .= "        <noisbn reason=\"monograph\" />\n";
            } else {
                foreach ($isbns as $isbn) {
                    $xml .= "        <isbn media_type=\"" . $this->xmlEscape($isbn['mediaType']) . "\">" . $this->xmlEscape($isbn['value']) . "</isbn>\n";
                }
            }
            $xml .= "        <publisher>\n";
            $xml .= "          <publisher_name>" . $this->xmlEscape($depositorName) . "</publisher_name>\n";
            $xml .= "        </publisher>\n";
            
            // DOI for the book
            if ($bookDoi !== '') {
                $xml .= "        <doi_data>\n";
                $xml .= "          <doi>" . $this->xmlEscape($bookDoi) . "</doi>\n";
                $url = $request->url(null, 'catalog', 'book', [$submissionId]);
                $xml .= "          <resource>" . $this->xmlEscape($url) . "</resource>\n";
                $xml .= "        </doi_data>\n";
            }

            $xml .= $this->buildCitationListXmlForPublication($publication, '        ');

            if ($series) {
                $xml .= "      </book_series_metadata>\n";
            } else {
                $xml .= "      </book_metadata>\n";
            }
            
            // Chapters
            foreach ($chapters as $chapter) {
                $chapterDoi = trim((string) $chapter->getDoi());
                if ($chapterDoi === '') {
                    continue;
                }

                // OMP chapters share the language of their parent submission.
                $xml .= "      <content_item component_type=\"chapter\" language=\"{$bookLanguage}\">\n";

                // XSD sequence for content_item:
                // contributors â†’ titles â†’ abstract â†’ component_number â†’ publication_date â†’ pages â†’ doi_data

                // Chapter contributors
                $xml .= $this->buildContributorsXml($chapter->getAuthors(), '        ');

                // Chapter Title
                $xml .= "        <titles>\n";
                $xml .= "          <title>" . $this->xmlEscape($chapter->getLocalizedTitle()) . "</title>\n";
                if ($chapter->getLocalizedSubtitle()) {
                    $xml .= "          <subtitle>" . $this->xmlEscape($chapter->getLocalizedSubtitle()) . "</subtitle>\n";
                }
                $xml .= "        </titles>\n";

                $chapterAbstractLocale = null;
                $chapterAbstract = $chapter->getLocalizedData('abstract', $submissionLocale, $chapterAbstractLocale);
                $xml .= $this->buildJatsAbstractXml($chapterAbstract, '        ', $chapterAbstractLocale ?? $submissionLocale);

                // Chapter sequence number (after abstract per XSD)
                $chapterSequence = $chapter->getSequence();
                if ($chapterSequence !== null && $chapterSequence !== '') {
                    $xml .= "        <component_number>" . $this->xmlEscape((string) $chapterSequence) . "</component_number>\n";
                }

                // Chapter date (chapter-specific if available, otherwise book date)
                $chapterDate = $chapter->getDatePublished() ?: $datePublished;
                $xml .= $this->buildPublicationDateXml($chapterDate, '        ', 'online');

                // Chapter pages
                $xml .= $this->buildPagesXml($chapter->getPages(), '        ');
                
                // Chapter DOI
                $xml .= "        <doi_data>\n";
                $xml .= "          <doi>" . $this->xmlEscape($chapterDoi) . "</doi>\n";
                $url = $request->url(null, 'catalog', 'book', [$submissionId, 'chapter', $chapter->getId()]);
                $xml .= "          <resource>" . $this->xmlEscape($url) . "</resource>\n";
                $xml .= "        </doi_data>\n";
                
                $xml .= "      </content_item>\n";
            }
            
            $xml .= "    </book>\n";
        }

        $xml .= "  </body>\n";
        $xml .= "</doi_batch>\n";

        $this->validateXml($xml);

        return ['id' => $batchId, 'xml' => $xml];
    }

    /** Read title metadata from Crossref's public API. No deposit credentials are used. */
    protected function getRegisteredBookTitles(array $dois): array
    {
        $dois = array_values(array_unique(array_filter(array_map('strtolower', $dois))));
        if (!$dois) {
            return [];
        }
        $grouped = [];
        $single = [];
        foreach ($dois as $doi) {
            // Commas are structural separators in the works filter.
            if (str_contains($doi, ',')) {
                $single[] = $doi;
            } else {
                $grouped[] = $doi;
            }
        }

        $client = Http::acceptJson()->withUserAgent('OMPBookDepositCrossref (+https://github.com/claudioborja/OMPBookDepositCrossref)')
            ->withOptions(['allow_redirects' => false])->connectTimeout(3)->timeout(8);
        $titles = [];
        try {
            foreach (array_chunk($grouped, 40) as $index => $chunk) {
                if ($index > 0) {
                    // The public Crossref search pool allows one list request per second.
                    usleep(1100000);
                }
                $response = $client->get('https://api.crossref.org/works', [
                    'filter' => implode(',', array_map(static fn ($doi) => 'doi:' . $doi, $chunk)),
                    'rows' => count($chunk),
                    'select' => 'DOI,title',
                ]);
                $items = $response->json('message.items');
                if (!$response->successful() || !is_array($items)) {
                    throw new \DomainException(__(self::TRANSLATION . 'crossrefTitlesUnavailable'));
                }
                foreach ($items as $item) {
                    $doi = strtolower((string) ($item['DOI'] ?? ''));
                    if (in_array($doi, $chunk, true) && is_string($item['title'][0] ?? null) && $item['title'][0] !== '') {
                        $titles[$doi] = $item['title'][0];
                    }
                }
            }
            foreach ($single as $doi) {
                $path = implode('/', array_map('rawurlencode', explode('/', $doi)));
                $response = $client->get('https://api.crossref.org/works/' . $path);
                if ($response->status() === 404) {
                    continue;
                }
                $item = $response->json('message');
                if (!$response->successful() || !is_array($item)) {
                    throw new \DomainException(__(self::TRANSLATION . 'crossrefTitlesUnavailable'));
                }
                if (strtolower((string) ($item['DOI'] ?? '')) === $doi && is_string($item['title'][0] ?? null) && $item['title'][0] !== '') {
                    $titles[$doi] = $item['title'][0];
                }
            }
        } catch (ConnectionException) {
            throw new \DomainException(__(self::TRANSLATION . 'crossrefTitlesUnavailable'));
        }

        return $titles;
    }

    private function getDepositBookTitle($publication, string $locale, ?string $registeredTitle, int $submissionId): array
    {
        if ($registeredTitle === null) {
            return [$publication->getLocalizedTitle($locale), $publication->getLocalizedSubTitle($locale)];
        }
        $normalize = static function (string $title): string {
            $text = html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return trim(preg_replace('/[\s\p{Z}]+/u', ' ', $text) ?? $text);
        };
        $registered = $normalize($registeredTitle);
        foreach (array_keys((array) $publication->getData('title')) as $language) {
            if ($normalize($publication->getLocalizedTitle($language)) === $registered) {
                // Keep Crossref's registered title and pair it with the corresponding OMP subtitle.
                return [$registeredTitle, $publication->getLocalizedSubTitle($language)];
            }
        }

        throw new \DomainException(__(self::TRANSLATION . 'bookTitleMismatch', [
            'id' => $submissionId,
            'title' => $registeredTitle,
        ]));
    }

    private function validateXml(string $xml): void
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $document = new \DOMDocument();
            if (!$document->loadXML($xml, LIBXML_NONET)
                || !$document->schemaValidate(__DIR__ . '/schemas/crossref5.4.0.xsd')) {
                $errors = libxml_get_errors();
                $detail = $errors ? trim($errors[0]->message) : '';
                throw new \DomainException(__(self::TRANSLATION . 'invalidXml', ['detail' => $detail]));
            }

            $xpath = new \DOMXPath($document);
            $xpath->registerNamespace('cr', 'http://www.crossref.org/schema/5.4.0');
            $seen = [];
            foreach ($xpath->query('//cr:doi_data/cr:doi') as $doi) {
                $value = strtolower($doi->textContent);
                if (isset($seen[$value])) {
                    throw new \DomainException(__(self::TRANSLATION . 'duplicateDoi', ['doi' => $doi->textContent]));
                }
                $seen[$value] = true;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function outputXmlDownload(array $batch): void
    {
        header('Content-Type: application/xml; charset=UTF-8');
        header('Content-Disposition: attachment; filename="crossref_books_' . $batch['id'] . '.xml"');
        header('Cache-Control: no-store');
        echo $batch['xml'];
    }

    private function passwordSettingName(string $environment): string
    {
        return $environment === 'live' ? 'crossrefLivePasswordEncrypted' : 'crossrefTestPasswordEncrypted';
    }

    private function getPassword(int $contextId, string $environment): string
    {
        $stored = $this->getSetting($contextId, $this->passwordSettingName($environment));
        if ($stored === null) {
            // Keep existing installations working until the manager saves or removes a password.
            $name = 'OMP_CROSSREF_' . strtoupper($environment) . '_PASSWORD_' . $contextId;
            $password = getenv($name);
            return $password === false ? '' : $password;
        }
        if (!is_string($stored) || $stored === '') {
            return '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException | MissingAppKeyException) {
            return '';
        }
    }

    private function saveSettings($context, $request): void
    {
        $environment = $request->getUserVar('crossrefEnvironment');
        $loginId = $request->getUserVar('crossrefLoginId');
        // PKP trims getUserVar() values. Preserve the exact password submitted via POST.
        $password = $_POST['crossrefPassword'] ?? '';
        $removePassword = ($_POST['removeCrossrefPassword'] ?? null) === '1';

        if (!in_array($environment, ['test', 'live'], true) || !is_string($loginId) || strlen($loginId) > 255
            || !is_string($password) || strlen($password) > 1024 || str_contains($password, "\0")) {
            throw new \DomainException(__(self::TRANSLATION . 'invalidSettings'));
        }
        if ($password !== '' && $removePassword) {
            throw new \DomainException(__(self::TRANSLATION . 'conflictingPasswordChange'));
        }

        $encrypted = null;
        if ($password !== '') {
            try {
                $encrypted = Crypt::encryptString($password);
            } catch (EncryptException | MissingAppKeyException) {
                throw new \DomainException(__(self::TRANSLATION . 'passwordSaveError'));
            }
        }

        $contextId = (int) $context->getId();
        DB::transaction(function () use ($contextId, $environment, $loginId, $encrypted, $removePassword) {
            // Keep the previous Login ID available to the scheduler when switching environments.
            $previous = $this->getSetting($contextId, 'crossrefEnvironment') === 'live' ? 'live' : 'test';
            if ($previous !== $environment && $this->getSetting($contextId, 'crossref' . ucfirst($previous) . 'LoginId') === null) {
                $this->updateSetting($contextId, 'crossref' . ucfirst($previous) . 'LoginId', $this->getLoginId($contextId, $previous), 'string');
            }
            $this->updateSetting($contextId, 'crossrefEnvironment', $environment, 'string');
            $this->updateSetting($contextId, 'crossrefLoginId', trim($loginId), 'string');
            $this->updateSetting($contextId, 'crossref' . ucfirst($environment) . 'LoginId', trim($loginId), 'string');
            if ($encrypted !== null || $removePassword) {
                $this->updateSetting($contextId, $this->passwordSettingName($environment), $encrypted ?? '', 'string');
            }
            if ($this->getSetting($contextId, 'crossrefLoginPasswd') !== null) {
                $this->updateSetting($contextId, 'crossrefLoginPasswd', '', 'string');
            }
        });
    }

    private function depositSubmissions(array $submissionIds, $context, $request): void
    {
        $contextId = (int) $context->getId();
        $environment = $this->getSetting($contextId, 'crossrefEnvironment') === 'live' ? 'live' : 'test';
        $loginId = $this->getLoginId($contextId, $environment);
        $password = $this->getPassword($contextId, $environment);
        if ($loginId === '' || $password === '') {
            throw new \DomainException(__(self::TRANSLATION . 'depositMissingCredentials'));
        }
        if ($request->getUserVar('depositEnvironment') !== $environment
            || ($environment === 'live' && $request->getUserVar('confirmLive') !== '1')) {
            throw new \DomainException(__(self::TRANSLATION . 'confirmEnvironment'));
        }

        $tracker = new DepositTracker();
        if (!$tracker->isAvailable()) {
            throw new \DomainException(__(self::TRANSLATION . 'trackingNeedsUpgrade'));
        }

        $batch = $this->buildCrossrefBatchXml($submissionIds, $context, $request);
        if (!$tracker->begin($contextId, $batch['id'], $environment)) {
            throw new \DomainException(__(self::TRANSLATION . 'pendingQueueLimit', ['limit' => DepositTracker::MAX_PENDING]));
        }
        $result = $this->sendBatch($batch, $loginId, $password, $environment);
        $tracker->recordSubmissionReply($contextId, $environment, $batch['id'], $result['status'], $result['submissionId']);
        $request->redirect(null, null, null, ['plugin', $this->getName(), 'batch'], ['batchId' => $batch['id'], 'trackingEnvironment' => $environment]);
    }

    protected function sendBatch(array $batch, string $loginId, string $password, string $environment): array
    {
        if (!function_exists('curl_init')) {
            throw new \DomainException(__(self::TRANSLATION . 'depositCurlUnavailable'));
        }
        $endpoint = $environment === 'live'
            ? 'https://doi.crossref.org/servlet/deposit'
            : 'https://test.crossref.org/servlet/deposit';

        $curl = curl_init($endpoint);
        if ($curl === false) {
            throw new \DomainException(__(self::TRANSLATION . 'depositConnectionError'));
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'operation' => 'doMDUpload',
                'login_id' => $loginId,
                'login_passwd' => $password,
                'fname' => new \CURLStringFile($batch['xml'], $batch['id'] . '.xml', 'application/xml'),
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 45,
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        unset($curl);

        $submissionId = null;
        if (is_string($response) && preg_match('/submission\s*(?:id|identifier)\s*[:=#]\s*([0-9]{1,20})(?![0-9])/i', strip_tags($response), $match)) {
            $submissionId = $match[1];
        }
        $message = $response === false
            ? 'depositUncertain'
            : ($status >= 200 && $status < 300 ? 'depositQueued' : 'depositHttpError');

        return [
            'message' => __(self::TRANSLATION . $message),
            'environment' => $environment,
            'batchId' => $batch['id'],
            'status' => $status ?: null,
            'submissionId' => $submissionId,
        ];
    }

    private function renderResult($template, array $result): void
    {
        header('Cache-Control: no-store');
        $template->assign('result', $result);
        $template->display($this->getTemplateResource('result.tpl'));
    }

    /**
     * Escape text for XML nodes.
     */
    protected function xmlEscape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }

    /**
     * Normalize locale values to a Crossref-compatible language code (2 letters when possible).
     */
    protected function getLanguageCode($locale)
    {
        $locale = (string) $locale;
        if ($locale === '') {
            return 'en';
        }

        $locale = str_replace('-', '_', $locale);
        $parts = explode('_', $locale);
        $language = strtolower($parts[0]);
        return preg_match('/^[a-z]{2,3}$/D', $language) ? $language : 'en';
    }

    /**
     * Build a contributors block using author data from OMP.
     * @param string $role  Crossref contributor_role value ("author" or "editor")
     */
    protected function buildContributorsXml($authors, $indent = '        ', $role = 'author')
    {
        if (empty($authors)) {
            return '';
        }

        $xml = '';
        $contributorsXml = '';
        $sequence = 'first';

        foreach ($authors as $author) {
            $givenName = trim((string) $author->getLocalizedGivenName());
            $surname = trim((string) $author->getLocalizedFamilyName());
            if ($givenName === '' && $surname === '') {
                continue;
            }

            // Crossref requires a surname. A single name belongs in that field.
            if ($surname === '') {
                $surname = $givenName;
                $givenName = '';
            }

            $contributorsXml .= "{$indent}  <person_name sequence=\"{$sequence}\" contributor_role=\"{$role}\">\n";
            if ($givenName !== '') {
                $contributorsXml .= "{$indent}    <given_name>" . $this->xmlEscape($givenName) . "</given_name>\n";
            }
            if ($surname !== '') {
                $contributorsXml .= "{$indent}    <surname>" . $this->xmlEscape($surname) . "</surname>\n";
            }

            $affiliation = method_exists($author, 'getLocalizedAffiliation') ? trim((string) $author->getLocalizedAffiliation()) : '';
            if ($affiliation !== '') {
                $contributorsXml .= "{$indent}    <affiliations>\n";
                $contributorsXml .= "{$indent}      <institution>\n";
                $contributorsXml .= "{$indent}        <institution_name>" . $this->xmlEscape($affiliation) . "</institution_name>\n";
                $contributorsXml .= "{$indent}      </institution>\n";
                $contributorsXml .= "{$indent}    </affiliations>\n";
            }

            $orcid = method_exists($author, 'getOrcid') ? trim((string) $author->getOrcid()) : '';
            if ($orcid !== '') {
                $contributorsXml .= "{$indent}    <ORCID>" . $this->xmlEscape($orcid) . "</ORCID>\n";
            }

            $contributorsXml .= "{$indent}  </person_name>\n";
            $sequence = 'additional';
        }

        if ($contributorsXml === '') {
            return '';
        }

        $xml .= "{$indent}<contributors>\n";
        $xml .= $contributorsXml;
        $xml .= "{$indent}</contributors>\n";
        return $xml;
    }

    /**
     * Build Crossref-compatible JATS abstract XML from plain or HTML text.
     * @param string $locale  Locale string (e.g. "es_EC") for the xml:lang attribute
     */
    protected function buildJatsAbstractXml($abstract, $indent = '        ', $locale = '')
    {
        $abstract = trim((string) $abstract);
        if ($abstract === '') {
            return '';
        }

        $plainTextAbstract = trim(htmlspecialchars_decode(strip_tags($abstract)));
        if ($plainTextAbstract === '') {
            return '';
        }

        $langAttr = '';
        $lang = $this->getLanguageCode($locale);
        if ($lang !== '') {
            $langAttr = ' xml:lang="' . $this->xmlEscape($lang) . '"';
        }

        return "{$indent}<jats:abstract{$langAttr}><jats:p>" . $this->xmlEscape($plainTextAbstract) . "</jats:p></jats:abstract>\n";
    }

    /**
     * Build publication_date with year and optional month/day.
     */
    protected function buildPublicationDateXml($dateString, $indent = '        ', $mediaType = null)
    {
        $dateString = trim((string) $dateString);
        if ($dateString === '') {
            return '';
        }

        $timestamp = strtotime($dateString);
        if ($timestamp === false) {
            return '';
        }

        $xml = '';
        $mediaTypeAttr = $mediaType ? ' media_type="' . $this->xmlEscape($mediaType) . '"' : '';
        $xml .= "{$indent}<publication_date{$mediaTypeAttr}>\n";
        $month = date('m', $timestamp);
        $day = date('d', $timestamp);
        if ($month !== '00') {
            $xml .= "{$indent}  <month>{$month}</month>\n";
        }
        if ($day !== '00') {
            $xml .= "{$indent}  <day>{$day}</day>\n";
        }
        $xml .= "{$indent}  <year>" . date('Y', $timestamp) . "</year>\n";

        $xml .= "{$indent}</publication_date>\n";
        return $xml;
    }

    /**
     * Build pages XML (first_page/last_page) from chapter pages text.
     */
    protected function buildPagesXml($pages, $indent = '        ')
    {
        $pages = trim((string) $pages);
        if ($pages === '') {
            return '';
        }

        $firstSegment = trim(explode(',', $pages)[0]);
        if ($firstSegment === '') {
            return '';
        }

        // Remove common prefixes like "pp." or "p." when present.
        $firstSegment = preg_replace('/^(?:pp?|p[a?]gs?)\.?\s+(?=\d|[ivxlcdm])/iu', '', $firstSegment);
        $firstPage = '';
        $lastPage = '';

        if (preg_match('/^([[:alnum:]]+)\s*[-â€“]{1,2}\s*([[:alnum:]]+)$/u', $firstSegment, $matches)) {
            $firstPage = $matches[1];
            $lastPage = $matches[2];
        } elseif (preg_match('/^([[:alnum:]]+)$/u', $firstSegment, $matches)) {
            $firstPage = $matches[1];
        }

        if ($firstPage === '') {
            return '';
        }

        $xml = "{$indent}<pages>\n";
        $xml .= "{$indent}  <first_page>" . $this->xmlEscape($firstPage) . "</first_page>\n";
        if ($lastPage !== '') {
            $xml .= "{$indent}  <last_page>" . $this->xmlEscape($lastPage) . "</last_page>\n";
        }
        $xml .= "{$indent}</pages>\n";
        return $xml;
    }

    /**
     * Collect ISBN values from publication format identification codes.
     */
    protected function collectIsbnsFromPublicationFormats($publication, $context)
    {
        /** @var \APP\publicationFormat\PublicationFormatDAO $publicationFormatDao */
        $publicationFormatDao = \PKP\db\DAORegistry::getDAO('PublicationFormatDAO');
        $publicationFormats = $publicationFormatDao->getByPublicationId($publication->getId(), $context ? $context->getId() : null);

        $isbns = [];
        foreach ($publicationFormats as $publicationFormat) {
            $mediaType = $publicationFormat->getPhysicalFormat() ? 'print' : 'electronic';
            $identificationCodesResult = $publicationFormat->getIdentificationCodes();
            $identificationCodes = is_array($identificationCodesResult)
                ? $identificationCodesResult
                : ($identificationCodesResult?->toArray() ?? []);
            foreach ($identificationCodes as $identificationCode) {
                if (!is_object($identificationCode) || !method_exists($identificationCode, 'getValue') || !method_exists($identificationCode, 'getCode')) {
                    continue;
                }

                $value = trim((string) $identificationCode->getValue());
                if ($value === '') {
                    continue;
                }

                $onixCode = str_pad(trim((string) $identificationCode->getCode()), 2, '0', STR_PAD_LEFT);
                // ONIX List 5 assigns 02 to ISBN-10 and 15 to ISBN-13.
                if (!in_array($onixCode, ['02', '15'], true)) {
                    continue;
                }

                $value = $this->normalizeIsbn($value);
                if ($value === null) {
                    throw new \DomainException(__(self::TRANSLATION . 'invalidIsbn', [
                        'id' => $publication->getData('submissionId'),
                    ]));
                }

                $isbns[$value . '|' . $mediaType] = [
                    'value' => $value,
                    'mediaType' => $mediaType,
                ];
            }
        }

        return array_values($isbns);
    }

    private function normalizeIsbn(string $value): ?string
    {
        $value = preg_replace('/^\s*ISBN(?:[\h-]*(?:10|13)(?=[\h:\x{FF1A}]))?\h*[:\x{FF1A}]?\h*/iu', '', $value);
        if ($value === null) {
            return null;
        }
        $digits = preg_replace('/[\s\p{Z}\p{Pd}\x{2212}]+/u', '', $value);
        if ($digits === null) {
            return null;
        }
        $digits = strtoupper($digits);

        return preg_match('/\A(?:97[89][0-9]{10}|[0-9]{9}[0-9X])\z/', $digits) ? $digits : null;
    }

    /**
     * Build citation_list XML for a publication from DB-backed citations.
     */
    protected function buildCitationListXmlForPublication($publication, $indent = '        ')
    {
        $citationTexts = [];

        /** @var \PKP\citation\CitationDAO $citationDao */
        $citationDao = \PKP\db\DAORegistry::getDAO('CitationDAO');
        if ($citationDao) {
            $parsedCitations = $citationDao->getByPublicationId((int) $publication->getId())->toArray();
            foreach ($parsedCitations as $citation) {
                $raw = trim((string) $citation->getRawCitation());
                if ($raw !== '') {
                    $citationTexts[] = $raw;
                }
            }
        }

        // Fallback to citationsRaw when parsed citations table is empty.
        if (empty($citationTexts)) {
            $rawCitations = trim((string) $publication->getData('citationsRaw'));
            if ($rawCitations !== '') {
                $citationTexts = preg_split('/(?:\r\n|\r|\n)/', $rawCitations, -1, PREG_SPLIT_NO_EMPTY);
            }
        }

        if (empty($citationTexts)) {
            return '';
        }

        $xml = "{$indent}<citation_list>\n";
        $index = 1;
        foreach ($citationTexts as $citationText) {
            $citationText = trim((string) $citationText);
            if ($citationText === '') {
                continue;
            }

            $key = 'ref' . $index;
            $xml .= "{$indent}  <citation key=\"" . $this->xmlEscape($key) . "\">\n";
            $xml .= "{$indent}    <unstructured_citation>" . $this->xmlEscape($citationText) . "</unstructured_citation>\n";

            // Add DOI when one is present in the citation text.
            $citationDoi = $this->extractDoiFromText($citationText);
            if ($citationDoi !== '') {
                $xml .= "{$indent}    <doi>" . $this->xmlEscape($citationDoi) . "</doi>\n";
            }

            $xml .= "{$indent}  </citation>\n";
            $index++;
        }
        $xml .= "{$indent}</citation_list>\n";

        return $xml;
    }

    /**
     * Try to extract a DOI string from an arbitrary citation text.
     */
    protected function extractDoiFromText($text)
    {
        $text = trim((string) $text);
        if ($text === '') {
            return '';
        }

        if (preg_match('/10\.\d{4,9}\/[\-._;()\/:A-Z0-9]+/i', $text, $matches)) {
            return rtrim($matches[0], '.,; ');
        }

        return '';
    }

    /**
     * Execute import/export tasks using the command-line interface.
     */
    public function executeCLI($scriptName, &$args)
    {
        die("Esta funciÃ³n de CLI aÃºn no estÃ¡ implementada.\n");
    }

    /**
     * Display the command-line usage information
     */
    public function usage($scriptName)
    {
        echo "Usage: php tools/importExport.php OMPBookDepositCrossrefPlugin [argumentos...]\n";
    }
}
