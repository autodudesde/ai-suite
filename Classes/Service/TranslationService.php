<?php

declare(strict_types=1);

namespace AutoDudes\AiSuite\Service;

use AutoDudes\AiSuite\Domain\Model\Dto\ProvenanceContext;
use AutoDudes\AiSuite\Domain\Repository\BackgroundTaskRepository;
use AutoDudes\AiSuite\Domain\Repository\PagesRepository;
use AutoDudes\AiSuite\Domain\Repository\TranslationRepository;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Form\FormDataCompiler;
use TYPO3\CMS\Backend\Form\FormDataGroup\TcaDatabaseRecord;
use TYPO3\CMS\Backend\Form\Utility\FormEngineUtility;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class TranslationService
{
    /** @var list<string> */
    protected array $consideredTextRenderTypes = [
        'input',
        'text',
        'flex',
        'textTable',
    ];

    /** @var list<string> */
    private array $translatableMetadataFields = [
        'title',
        'subtitle',
        'seo_title',
        'description',
        'keywords',
        'og_title',
        'og_description',
        'twitter_title',
        'twitter_description',
    ];

    /** @var array<string, list<array{0: string, 1: string, 2: array<string, mixed>}>> */
    private array $inlineParentCandidates = [];

    public function __construct(
        protected readonly ContentService $contentService,
        protected readonly UriBuilder $uriBuilder,
        protected readonly UuidService $uuidService,
        protected readonly SiteFinder $siteFinder,
        protected readonly ExtensionConfiguration $extensionConfiguration,
        protected readonly IconService $iconService,
        protected readonly SiteService $siteService,
        protected readonly FlexFormTranslationService $flexFormTranslationService,
        protected readonly PagesRepository $pagesRepository,
        protected readonly FlashMessageService $flashMessageService,
        protected readonly BackgroundTaskRepository $backgroundTaskRepository,
        protected readonly LoggerInterface $logger,
        protected readonly TranslationRepository $translationRepository,
        protected readonly TcaCompatibilityService $tcaCompatibilityService,
        protected readonly LocalizationService $localizationService,
        protected readonly BackendUserService $backendUserService,
        protected readonly WorkspaceContextService $workspaceContextService,
        protected readonly ProvenanceCaptureService $provenanceCapture,
        protected readonly LinkTitleService $linkTitleService,
        protected readonly InheritedSlugService $inheritedSlugService,
    ) {}

    /**
     * @param array<string, mixed> $defaultValues
     *
     * @return array<string, mixed>
     */
    public function fetchTranslationFields(?ServerRequestInterface $request, array $defaultValues, int $ceSrcLangUid, string $table): array
    {
        $request ??= $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (null === $request) {
            return [];
        }
        $formData = $this->getFormData($request, $defaultValues, $ceSrcLangUid, $table);
        $translateFields = [];
        $this->getAllFieldsFromTableTypes($table, $formData, $translateFields);

        return $this->contentService->cleanupRequestField($translateFields, $table);
    }

    /**
     * @param array<string, mixed> $formData
     * @param array<string, mixed> $translateFields
     */
    public function checkSingleField(
        array $formData,
        string $fieldName,
        array &$translateFields
    ): void {
        if (!is_array($formData['processedTca']['columns'][$fieldName] ?? null) || in_array($fieldName, ContentService::IGNORED_TCA_FIELDS)) {
            return;
        }
        $cType = $formData['databaseRow']['CType'] ?? '';
        if ($this->isWithheldPlainHtml((string) ($formData['tableName'] ?? ''), $fieldName, (string) (is_array($cType) ? ($cType[0] ?? '') : $cType))) {
            return;
        }
        $parameterArray = [];
        $parameterArray['fieldConf'] = $formData['processedTca']['columns'][$fieldName];

        $fieldIsExcluded = $parameterArray['fieldConf']['exclude'] ?? false;
        $fieldNotExcludable = $this->backendUserService->getBackendUser()?->check('non_exclude_fields', $formData['tableName'].':'.$fieldName) ?? false;
        if ($fieldIsExcluded && !$fieldNotExcludable) {
            return;
        }

        $tsConfig = $formData['pageTsConfig']['TCEFORM.'][$formData['tableName'].'.'][$fieldName.'.'] ?? [];
        $parameterArray['fieldTSConfig'] = is_array($tsConfig) ? $tsConfig : [];

        if ($parameterArray['fieldTSConfig']['disabled'] ?? false) {
            return;
        }

        $parameterArray['fieldConf']['config'] = FormEngineUtility::overrideFieldConf($parameterArray['fieldConf']['config'], $parameterArray['fieldTSConfig']);

        if ('inline' === $parameterArray['fieldConf']['config']['type']) {
            return;
        }
        if ('flex' === $parameterArray['fieldConf']['config']['type']) {
            return;
        }
        $fieldType = $parameterArray['fieldConf']['config']['type'] ?? '';
        if ('link' === $fieldType) {
            $title = $this->linkTitleService->extractTitle((string) ($formData['databaseRow'][$fieldName] ?? ''));
            if ('' !== $title) {
                $translateFields[$fieldName] = $title;
            }

            return;
        }
        if (!empty($parameterArray['fieldConf']['config']['renderType'])) {
            $renderType = $parameterArray['fieldConf']['config']['renderType'];
        } else {
            $renderType = $fieldType;
        }
        if (in_array($renderType, $this->consideredTextRenderTypes, true) || in_array($fieldType, $this->consideredTextRenderTypes, true)) {
            $fieldValue = $formData['databaseRow'][$fieldName] ?? '';
            $containerConfiguration = $formData['processedTca']['containerConfiguration'] ?? [];
            $isContainerElement = false;
            $cType = $formData['databaseRow']['CType'][0] ?? '';
            foreach ($containerConfiguration as $containerValue) {
                if (array_key_exists('cType', $containerValue) && $containerValue['cType'] === $cType) {
                    $isContainerElement = true;
                }
            }
            if (!empty($fieldValue) || $isContainerElement) {
                $translateFields[$fieldName] = $fieldValue;
            }
        }
    }

    /**
     * @param mixed $table
     * @param mixed $id
     * @param mixed $lUid_OnPage
     * @param mixed $returnUrl
     * @param mixed $pageId
     * @param mixed $flagIcon
     *
     * @throws ExtensionConfigurationPathDoesNotExistException
     * @throws ExtensionConfigurationExtensionNotConfiguredException
     * @throws RouteNotFoundException
     * @throws SiteNotFoundException
     */
    public function buildTranslateButton(
        $table,
        $id,
        $lUid_OnPage,
        $returnUrl,
        $pageId,
        $flagIcon = ''
    ): string {
        $params = [];
        $uuid = $this->uuidService->generateUuid();
        $site = $this->siteFinder->getSiteByPageId($pageId);
        $params['redirect'] = $returnUrl;
        $params['cmd'] = $this->buildLocalizationCommand((string) $table, (int) $id, (int) $lUid_OnPage);
        $params['cmd']['localization'][0]['aiSuite']['srcLangIsoCode'] = $this->siteService->getIsoCodeByLanguageId($site->getDefaultLanguage()->getLanguageId(), $pageId);
        $params['cmd']['localization'][0]['aiSuite']['destLangIsoCode'] = $this->siteService->getIsoCodeByLanguageId($lUid_OnPage, $pageId);
        $params['cmd']['localization'][0]['aiSuite']['destLangId'] = $lUid_OnPage;
        $params['cmd']['localization'][0]['aiSuite']['srcLangId'] = $site->getDefaultLanguage()->getLanguageId();
        $params['cmd']['localization'][0]['aiSuite']['rootPageId'] = $this->siteService->getSiteRootPageId($pageId);
        $params['cmd']['localization'][0]['aiSuite']['translateAi'] = 'AI_SUITE_MODEL';
        $params['cmd']['localization'][0]['aiSuite']['uuid'] = $uuid;
        $params['cmd']['localization'][0]['aiSuite']['pageId'] = $pageId;
        $href = (string) $this->uriBuilder->buildUriFromRoute('tce_db', $params);
        $title = $this->localizationService->translate('aiSuite.translateRecord');

        $lC = $flagIcon
            ? $this->iconService->getIcon($flagIcon, 'small', 'tx-aisuite-extension')->render()
            : $this->iconService->getIcon('tx-aisuite-extension', 'small')->render();

        return '<a href="#" '
            .'class="btn btn-default t3js-action-localize ai-suite-record-localization" '
            .'data-href="'.htmlspecialchars($href).'" '
            .'data-page-id="'.$pageId.'" '
            .'data-uuid="'.$uuid.'" '
            .'title="'.$title.'">'
            .$lC.'</a> ';
    }

    /**
     * @param array<int, array<string, mixed>> $sysLanguages
     *
     * @return list<array<string, mixed>>
     */
    public function getAvailableTargetLanguages(array $sysLanguages, int $pageId): array
    {
        $availableTargetLanguages = [];

        foreach ($sysLanguages as $language) {
            $languageUid = (int) $language['uid'];
            if (0 === $languageUid || -1 === $languageUid) {
                continue;
            }
            if (!$this->pagesRepository->checkPageTranslationExists($pageId, $languageUid)) {
                $availableTargetLanguages[] = $language;
            }
        }

        return $availableTargetLanguages;
    }

    /**
     * @return array<string, mixed>
     */
    public function collectPageTranslatableContent(int $pageUid, int $sourceLanguageUid, string $translationScope, int $targetLanguageUid = 0, ?ServerRequestInterface $request = null): array
    {
        $translatableContent = [];

        switch ($translationScope) {
            case 'metadata':
                $translatableContent['pages'] = $this->collectPageMetadataFields($pageUid, $sourceLanguageUid);

                break;

            case 'content':
                $translatableContent = $this->collectPageContentElementFields($pageUid, $sourceLanguageUid, $targetLanguageUid, $request);

                break;

            case 'all':
                $translatableContent = $this->collectPageContentElementFields($pageUid, $sourceLanguageUid, $targetLanguageUid, $request);
                $translatableContent['pages'] = $this->collectPageMetadataFields($pageUid, $sourceLanguageUid);

                break;
        }

        if (empty($translatableContent)) {
            throw new \RuntimeException('No translatable content found for the specified scope '.$translationScope.' and page.');
        }

        if ('all' === $translationScope) {
            $hasContent = false;
            foreach ($translatableContent as $section) {
                if (!empty($section)) {
                    $hasContent = true;

                    break;
                }
            }
            if (!$hasContent) {
                throw new \RuntimeException('No translatable content found in any section (metadata, content).');
            }
        }

        return $translatableContent;
    }

    /**
     * @param array<string, string> $skipped
     *
     * @param-out array<string, string> $skipped
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function collectTranslatableFieldsWithMapping(
        int $pageUid,
        int $sourceLanguageUid,
        int $targetLanguageUid,
        string $translationScope,
        ?ServerRequestInterface $request = null,
        array &$skipped = [],
    ): array {
        $translateFields = [];

        if ('content' !== $translationScope) {
            $translatedPageUid = $this->findOrCreateLocalization('pages', $pageUid, $targetLanguageUid, 'l10n_parent');
            if (null !== $translatedPageUid) {
                $metadataFields = $this->collectPageMetadataFields($pageUid, $sourceLanguageUid);
                if (!empty($metadataFields)) {
                    $translateFields['pages'][$translatedPageUid] = $metadataFields;
                }
            }
        }

        if ('metadata' !== $translationScope) {
            $contentElements = $this->translationRepository->getElementsOnPage($pageUid, $sourceLanguageUid);
            foreach ($contentElements as $contentElement) {
                $sourceUid = (int) $contentElement['uid'];

                try {
                    $elementFields = $this->collectRecordTreeTranslatableFields(
                        'tt_content',
                        $sourceUid,
                        $targetLanguageUid,
                        $request,
                        $skipped,
                    );
                } catch (\Throwable $e) {
                    $skipped['tt_content:'.$sourceUid] = $e->getMessage();
                    $this->logger->warning('Skipped a content element while collecting the translatable fields of a page', [
                        'pageUid' => $pageUid,
                        'sourceUid' => $sourceUid,
                        'error' => $e->getMessage(),
                    ]);

                    continue;
                }

                foreach ($elementFields as $childTable => $records) {
                    foreach ($records as $translatedUid => $fields) {
                        $translateFields[$childTable][$translatedUid] = $fields;
                    }
                }
            }
        }

        if (empty($translateFields)) {
            throw new \RuntimeException('No translatable content found for the specified scope and page.');
        }

        return $translateFields;
    }

    /**
     * @param array<string, string> $skipped
     *
     * @param-out array<string, string> $skipped
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function collectRecordTreeTranslatableFields(
        string $table,
        int $uid,
        int $targetLanguageUid,
        ?ServerRequestInterface $request = null,
        array &$skipped = [],
    ): array {
        $translatedUid = $this->findOrCreateLocalization($table, $uid, $targetLanguageUid);
        if (null === $translatedUid) {
            $skipped[$table.':'.$uid] = 'no translation record could be created for it';

            return [];
        }

        $this->synchronizeChildren($table, $uid, $targetLanguageUid);

        $translateFields = [];
        foreach ($this->collectContentElementSourceUids($table, $uid) as $childTable => $sourceUids) {
            foreach ($sourceUids as $sourceUid) {
                $isParent = $childTable === $table && $sourceUid === $uid;

                try {
                    $childTranslatedUid = $isParent
                        ? $translatedUid
                        : $this->findOrCreateLocalization($childTable, $sourceUid, $targetLanguageUid);
                    if (null === $childTranslatedUid) {
                        $skipped[$childTable.':'.$sourceUid] = 'no translation record could be created for it';

                        continue;
                    }

                    $fields = $this->fetchTranslationFields(
                        $request,
                        ['sys_language_uid' => $targetLanguageUid],
                        $sourceUid,
                        $childTable,
                    );
                } catch (\Throwable $e) {
                    $skipped[$childTable.':'.$sourceUid] = $e->getMessage();
                    $this->logger->warning('Skipped a record while collecting a translatable record tree', [
                        'table' => $childTable,
                        'sourceUid' => $sourceUid,
                        'error' => $e->getMessage(),
                    ]);

                    continue;
                }

                $fields = array_filter($fields, static function ($field) {
                    return !\is_array($field) || isset($field['data']);
                });
                if (!empty($fields)) {
                    $translateFields[$childTable][$childTranslatedUid] = $fields;
                }
            }
        }

        return $translateFields;
    }

    /**
     * @param list<array<string, mixed>>                                             $tasks
     * @param null|\Closure(string, int, array<string, mixed>): array<string, mixed> $prepareFields
     *
     * @return array{applied: int, skipped: int, failed: int, errors: string[]}
     */
    public function applyBatchTranslationResults(array $tasks, ?\Closure $prepareFields = null): array
    {
        $applied = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];

        foreach ($tasks as $task) {
            $status = (string) ($task['status'] ?? '');
            if ('finished' !== $status) {
                if ('pending' === $status) {
                    ++$skipped;
                } else {
                    ++$failed;
                    $errors[] = $this->describeUnusableTask($task, $status);
                }

                continue;
            }

            $answer = json_decode((string) ($task['answer'] ?? ''), true);
            $translationData = $answer['body']['translationResults'] ?? [];
            if (empty($translationData)) {
                ++$skipped;

                continue;
            }

            $pageUid = (int) $task['table_uid'];
            $targetLanguageUid = (int) $task['sys_language_uid'];
            $translationScope = $task['column'] ?? 'all';

            try {
                $datamap = [];

                if ('content' !== $translationScope && isset($translationData['pages'])) {
                    $translatedPageUid = $this->findOrCreateLocalization('pages', $pageUid, $targetLanguageUid, 'l10n_parent');
                    if (null !== $translatedPageUid) {
                        foreach ($this->translatableMetadataFields as $field) {
                            if (isset($translationData['pages'][$field])) {
                                $datamap['pages'][$translatedPageUid][$field] = $translationData['pages'][$field];
                            }
                        }
                        if (isset($datamap['pages'][$translatedPageUid])) {
                            $datamap['pages'][$translatedPageUid] = $this->claimTranslatedFields('pages', $datamap['pages'][$translatedPageUid], $translatedPageUid);
                        }
                    }
                }

                $contentData = $translationData;
                unset($contentData['pages']);

                if ('metadata' !== $translationScope && !empty($contentData)) {
                    $this->ensureParentContentElementsLocalized($contentData, $targetLanguageUid);

                    foreach ($contentData as $table => $elements) {
                        $parentField = 'tt_content' === $table ? 'l18n_parent' : 'l10n_parent';
                        foreach ($elements as $sourceUid => $fields) {
                            $translatedUid = $this->findOrCreateLocalization($table, (int) $sourceUid, $targetLanguageUid, $parentField);
                            if (null !== $translatedUid) {
                                $datamap[$table][$translatedUid] = $this->claimTranslatedFields($table, $fields, $translatedUid);
                            }
                        }
                    }
                }

                if (null !== $prepareFields) {
                    foreach ($datamap as $table => $records) {
                        foreach ($records as $uid => $fields) {
                            $prepared = $prepareFields((string) $table, (int) $uid, $fields);
                            if ([] === $prepared) {
                                unset($datamap[$table][$uid]);
                            } else {
                                $datamap[$table][$uid] = $prepared;
                            }
                        }
                        if ([] === $datamap[$table]) {
                            unset($datamap[$table]);
                        }
                    }
                }

                if (empty($datamap)) {
                    ++$failed;
                    $message = sprintf('Page %d: no target record could be localized.', $pageUid);
                    $errors[] = $message;
                    $this->markTranslationTaskAsError($task, $message);
                    $this->logger->warning('Batch translation applied nothing', [
                        'uuid' => $task['uuid'],
                        'pageUid' => $pageUid,
                    ]);

                    continue;
                }

                $this->executeDataHandler($datamap, []);
                ++$applied;

                $this->backgroundTaskRepository->deleteByUuid($task['uuid']);
            } catch (\Throwable $e) {
                ++$failed;
                $errors[] = sprintf('Page %d: %s', $pageUid, $e->getMessage());
                $this->markTranslationTaskAsError($task, $e->getMessage());
                $this->logger->error('Failed to apply batch translation', [
                    'uuid' => $task['uuid'],
                    'pageUid' => $pageUid,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['applied' => $applied, 'skipped' => $skipped, 'failed' => $failed, 'errors' => $errors];
    }

    public function getPageIdFromRequest(ServerRequestInterface $request): int
    {
        $queryParams = $request->getQueryParams();
        $parsedBody = $request->getParsedBody();

        $parsedBodyArray = is_array($parsedBody) ? $parsedBody : [];
        $directId = $queryParams['id'] ?? $parsedBodyArray['id'] ?? null;
        if (null !== $directId) {
            return (int) $directId;
        }

        $editPages = $queryParams['edit']['pages'] ?? $parsedBodyArray['edit']['pages'] ?? null;
        if ($editPages && is_array($editPages)) {
            $pageIds = array_keys($editPages);

            return (int) $pageIds[0];
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $backgroundTasks
     */
    public function addTranslationNotifications(array $backgroundTasks, int $pageId): string
    {
        $taskData = $backgroundTasks['translation'][$pageId] ?? null;
        if (!$taskData) {
            return '';
        }

        $status = $taskData['status'] ?? '';
        if ('' === $status) {
            return '';
        }

        $uuid = $taskData['uuid'] ?? '';
        $flashMessageQueue = $this->flashMessageService->getMessageQueueByIdentifier('core.template.flashMessages');

        $notificationConfig = [
            'pending' => [
                'message' => 'aiSuite.notification.translation.pending.message',
                'title' => 'aiSuite.notification.translation.pending.title',
                'severity' => ContextualFeedbackSeverity::NOTICE,
            ],
            'task-error' => [
                'message' => 'aiSuite.notification.translation.failed.message',
                'title' => 'aiSuite.notification.translation.failed.title',
                'severity' => ContextualFeedbackSeverity::ERROR,
            ],
        ];

        if (isset($notificationConfig[$status])) {
            $config = $notificationConfig[$status];
            $message = GeneralUtility::makeInstance(
                FlashMessage::class,
                $this->localizationService->translate($config['message']),
                $this->localizationService->translate($config['title']),
                $config['severity']
            );
            $flashMessageQueue->addMessage($message);

            if (!empty($uuid)) {
                return ('pending' === $status ? 'pending__' : 'error__').$uuid;
            }
        }

        return '';
    }

    /**
     * @return array<string, mixed>
     */
    public function processFinishedTranslationTasksForPage(int $pageUid): array
    {
        $processedCount = 0;
        $errorCount = 0;

        if ($this->workspaceContextService->getWorkspaceId() > 0) {
            return [
                'success' => true,
                'processedCount' => 0,
                'errorCount' => 0,
                'message' => '',
            ];
        }

        try {
            $finishedTasks = array_merge(
                $this->backgroundTaskRepository->findTranslationTasksForPage($pageUid, 'finished'),
                $this->backgroundTaskRepository->findContentElementTranslationTasksForPage($pageUid, 'finished')
            );

            if (empty($finishedTasks)) {
                return [
                    'success' => true,
                    'processedCount' => 0,
                    'errorCount' => 0,
                    'message' => '',
                ];
            }

            foreach ($finishedTasks as $task) {
                if ($this->processTranslationTask($task)) {
                    ++$processedCount;
                } else {
                    ++$errorCount;
                }
            }

            $success = 0 === $errorCount;
            $message = $this->buildResultMessage($processedCount, $errorCount);

            return [
                'success' => $success,
                'processedCount' => $processedCount,
                'errorCount' => $errorCount,
                'message' => $message,
            ];
        } catch (\Exception $e) {
            $this->logger->error('Error processing finished translation tasks for page', [
                'pageUid' => $pageUid,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'processedCount' => $processedCount,
                'errorCount' => $errorCount + 1,
                'message' => 'Error processing translation tasks: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @param array<array-key, mixed> $writtenFields
     *
     * @throws \Exception
     */
    public function regenerateInheritedSlugs(string $table, int $uid, array $writtenFields): bool
    {
        $slugFields = $this->inheritedSlugService->inheritedSlugFields($table, $uid, $writtenFields);
        if ([] === $slugFields) {
            return false;
        }

        $this->executeDataHandler([$table => [$uid => array_fill_keys($slugFields, '')]], []);

        return true;
    }

    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $copyMappingArray
     * @param array<string, mixed> $row
     */
    public function copyRecord_procBasedOnFieldType(array &$copyMappingArray, string $table, int $uid, string $value, array $row, array $conf, int $language = 0): void
    {
        $relationFieldType = $this->getRelationFieldType($conf);
        if ($this->isReferenceField($conf) || 'mm' === $relationFieldType) {
            $this->copyRecord_processManyToMany($copyMappingArray, $table, $uid, $value, $conf, $language);
        } elseif (false !== $relationFieldType) {
            $this->copyRecord_processRelation($copyMappingArray, $table, $uid, $value, $row, $conf, $language);
        }
    }

    /**
     * @param array<string, mixed> $task
     */
    /**
     * @param array<string, mixed> $task
     */
    public function processTranslationTask(array $task): bool
    {
        $uuid = (string) ($task['uuid'] ?? '');

        try {
            $taskAnswer = json_decode((string) ($task['answer'] ?? ''), true);
            $responseData = is_array($taskAnswer) && is_array($taskAnswer['body'] ?? null) ? $taskAnswer['body'] : [];
            $translationData = $this->extractTranslationResults($responseData);
            [$translationData, $untranslated] = $this->stripUntranslatedRecords($responseData, $translationData);
            if (empty($translationData)) {
                throw new \RuntimeException([] === $untranslated
                    ? 'Invalid or empty translation result format'
                    : 'The model returned no usable translation for: '.implode(', ', $untranslated));
            }
            $this->provenanceCapture->begin(ProvenanceContext::translated(
                ProvenanceContext::FEATURE_TRANSLATION,
                (string) ($task['model'] ?? ''),
            ));

            try {
                $skipped = $this->applyTranslationResult($task, $translationData);
            } finally {
                $this->provenanceCapture->end();
            }
            $this->backgroundTaskRepository->deleteByUuid($uuid);
            if ([] !== $untranslated) {
                $this->addUntranslatedWarning($untranslated);
            }
            if ([] !== $skipped) {
                $this->addSkippedWarning($skipped);
            }
            $this->logger->info('Successfully processed translation task', ['uuid' => $uuid]);

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Error processing translation task: '.$e->getMessage(), [
                'uuid' => $uuid,
                'error' => $e->getMessage(),
            ]);
            $this->markTranslationTaskAsError($task, $e->getMessage());

            return false;
        }
    }

    /**
     * @param null|list<string> $changedFields
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function prepareContentElementForTranslation(int $sourceUid, int $targetLanguageUid, ?ServerRequestInterface $request = null, ?array $changedFields = null): array
    {
        $parentField = $this->tcaCompatibilityService->getTranslationOriginPointerFieldName('tt_content') ?? 'l18n_parent';
        $existing = $this->translationRepository->getRecordTranslation($sourceUid, $targetLanguageUid, 'tt_content', $parentField);
        $wasNew = null === $existing;

        $translatableContent = [];
        if ($wasNew) {
            $copyMappingArray = [];
            $this->localize($copyMappingArray, 'tt_content', $sourceUid, $targetLanguageUid);
            foreach ($copyMappingArray as $table => $uidMapping) {
                foreach (array_keys($uidMapping) as $relatedSourceUid) {
                    $fields = $this->fetchTranslationFields($request, ['sys_language_uid' => $targetLanguageUid], (int) $relatedSourceUid, $table);
                    if (count($fields) > 0) {
                        $translatableContent[$table][(int) $relatedSourceUid] = $fields;
                    }
                }
            }
            $translatedUid = 0;
        } else {
            $sourceTree = $this->collectContentElementSourceUids('tt_content', $sourceUid);
            $childHadTranslation = null === $changedFields ? [] : $this->snapshotExistingChildTranslations($sourceTree, $sourceUid, $targetLanguageUid);

            $this->synchronizeChildren('tt_content', $sourceUid, $targetLanguageUid);

            foreach ($sourceTree as $table => $uids) {
                foreach ($uids as $relatedSourceUid) {
                    $isParent = 'tt_content' === $table && $relatedSourceUid === $sourceUid;
                    if (null !== $changedFields && !$isParent && isset($childHadTranslation[$table.':'.$relatedSourceUid])) {
                        continue;
                    }
                    $fields = $this->fetchTranslationFields($request, ['sys_language_uid' => $targetLanguageUid], $relatedSourceUid, $table);
                    if (null !== $changedFields && $isParent) {
                        $fields = array_intersect_key($fields, array_flip($changedFields));
                    }
                    if (count($fields) > 0) {
                        $translatableContent[$table][$relatedSourceUid] = $fields;
                    }
                }
            }
            $translatedUid = (int) $existing['uid'];
        }

        $sourceRecord = BackendUtility::getRecord('tt_content', $sourceUid, 'hidden');
        $sourceHidden = 1 === (int) ($sourceRecord['hidden'] ?? 0);
        if ($sourceHidden && $translatedUid > 0 && null !== BackendUtility::getRecord('tt_content', $translatedUid, 'uid')) {
            $this->executeDataHandler(['tt_content' => [$translatedUid => ['hidden' => 1]]], []);
        }

        return $translatableContent;
    }

    /**
     * @param array<string, mixed> $translationData
     *
     * @return list<string>
     */
    public function applyContentElementAutoTranslation(int $sourceUid, int $targetLanguageUid, array $translationData): array
    {
        $sourcePid = (int) (BackendUtility::getRecordWSOL('tt_content', $sourceUid)['pid'] ?? -1);
        $refused = [];
        $translationData = $this->restrictToRecords($translationData, $this->recordsOfPage($sourcePid, $translationData), $refused);

        return array_values(array_unique(array_merge($refused, $this->applyContentElementTranslations($targetLanguageUid, $translationData))));
    }

    /**
     * @param list<string> $skipped
     */
    public function addSkippedWarning(array $skipped): void
    {
        $this->addTranslationWarning('aiSuite.translation.elementsSkipped', $skipped);
    }

    /**
     * @param list<string> $untranslated
     */
    public function addUntranslatedWarning(array $untranslated): void
    {
        $this->addTranslationWarning('aiSuite.translation.partiallyUntranslated', $untranslated);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    public function claimTranslatedFields(string $table, array $fields, ?int $targetUid = null): array
    {
        $columnConfigs = $this->tcaCompatibilityService->getColumnConfigs($table);
        $targetRow = null !== $targetUid && $targetUid > 0 ? (BackendUtility::getRecord($table, $targetUid) ?? []) : [];
        $refused = [];
        foreach (array_keys($fields) as $field) {
            if (!$this->isTranslatableColumn((string) $field, $columnConfigs)
                || $this->isWithheldPlainHtml($table, (string) $field, (string) ($targetRow['CType'] ?? ''))
            ) {
                $refused[] = (string) $field;
                unset($fields[$field]);
            }
        }
        if ([] !== $refused) {
            $this->logger->warning('Dropped translated values for fields that are not translatable', [
                'table' => $table,
                'uid' => $targetUid,
                'fields' => $refused,
            ]);
        }

        $fields = $this->completeBareCarriageReturns($fields);
        $fields = $this->linkTitleService->restoreLinks($table, $fields, $targetRow);

        if (null !== $targetUid && $targetUid > 0) {
            foreach ($this->inheritedSlugService->inheritedSlugFields($table, $targetUid, $fields) as $slugField) {
                $fields[$slugField] = '';
            }
        }

        $languageState = [];
        foreach (array_keys($fields) as $field) {
            $field = (string) $field;
            if (true === ($columnConfigs[$field]['behaviour']['allowLanguageSynchronization'] ?? false)) {
                $languageState[$field] = 'custom';
            }
        }

        if ([] !== $languageState) {
            $fields['l10n_state'] = $languageState;
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $responseData
     *
     * @return array<string, mixed>
     */
    public function extractTranslationResults(array $responseData): array
    {
        $translationResults = $responseData['translationResults'] ?? [];
        if (is_string($translationResults)) {
            $translationResults = json_decode($translationResults, true);
        }

        return is_array($translationResults) ? $translationResults : [];
    }

    /**
     * @param array<string, mixed> $responseData
     * @param array<string, mixed> $translationData
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public function stripUntranslatedRecords(array $responseData, array $translationData): array
    {
        $untranslated = $responseData['untranslated'] ?? [];
        if (is_string($untranslated)) {
            $untranslated = json_decode($untranslated, true);
        }
        if (!is_array($untranslated) || [] === $untranslated) {
            return [$translationData, []];
        }

        $removed = [];
        foreach ($untranslated as $entry) {
            if (!is_string($entry) && !is_int($entry)) {
                continue;
            }
            [$table, $uid] = array_pad(explode(':', (string) $entry, 2), 2, null);
            if (!array_key_exists($table, $translationData)) {
                continue;
            }
            if (null === $uid) {
                unset($translationData[$table]);
                $removed[] = $table;

                continue;
            }
            if (is_array($translationData[$table]) && array_key_exists((int) $uid, $translationData[$table])) {
                unset($translationData[$table][(int) $uid]);
                $removed[] = $table.':'.$uid;
                if ([] === $translationData[$table]) {
                    unset($translationData[$table]);
                }
            }
        }

        return [$translationData, $removed];
    }

    public function findOrCreateLocalization(string $table, int $sourceUid, int $targetLanguageUid, ?string $parentField = null): ?int
    {
        $sourceUid = $this->resolveLiveUid($table, $sourceUid);
        $existingUid = $this->findLocalizationUid($table, $sourceUid, $targetLanguageUid, $parentField);
        if (null !== $existingUid) {
            return $existingUid;
        }

        $this->provenanceCapture->begin(ProvenanceContext::translated());

        try {
            $dh = GeneralUtility::makeInstance(DataHandler::class);
            $dh->start([], $this->buildLocalizationCommand($table, $sourceUid, $targetLanguageUid));
            $dh->process_cmdmap();
        } finally {
            $this->provenanceCapture->end();
        }

        $translatedUid = $dh->copyMappingArray_merged[$table][$sourceUid] ?? null;
        if (null !== $translatedUid) {
            return (int) $translatedUid;
        }

        return $this->findLocalizationUid($table, $sourceUid, $targetLanguageUid, $parentField);
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function buildLocalizationCommand(string $table, int $uid, int $targetLanguageUid, int $depth = 0): array
    {
        $uid = $this->resolveLiveUid($table, $uid);
        $parent = 'pages' === $table || $depth >= 10 ? null : $this->resolveInlineParent($table, $uid);
        if (null === $parent || !$this->tcaCompatibilityService->isLanguageAware($parent[0])) {
            return [$table => [$uid => ['localize' => $targetLanguageUid]]];
        }

        [$parentTable, $parentUid, $parentField] = $parent;
        $cmdmap = null !== $this->findLocalizationUid($parentTable, $parentUid, $targetLanguageUid)
            ? []
            : $this->buildLocalizationCommand($parentTable, $parentUid, $targetLanguageUid, $depth + 1);
        $cmdmap[$parentTable][$parentUid]['inlineLocalizeSynchronize'] = [
            'field' => $parentField,
            'language' => $targetLanguageUid,
            'ids' => [$uid],
        ];

        return $cmdmap;
    }

    public function resolveLiveUid(string $table, int $uid): int
    {
        if ($uid <= 0) {
            return $uid;
        }

        return (int) (BackendUtility::getLiveVersionIdOfRecord($table, $uid) ?? $uid);
    }

    protected function findLocalizationUid(string $table, int $uid, int $targetLanguageUid, ?string $parentField = null): ?int
    {
        $parentField ??= 'pages' === $table
            ? 'l10n_parent'
            : ($this->tcaCompatibilityService->getTranslationOriginPointerFieldName($table) ?? 'l18n_parent');
        $translation = $this->translationRepository->getRecordTranslation($uid, $targetLanguageUid, $table, $parentField);

        return null !== $translation ? (int) $translation['uid'] : null;
    }

    /**
     * @param array<string, mixed> $task
     */
    protected function markTranslationTaskAsError(array $task, string $error): void
    {
        $uuid = (string) ($task['uuid'] ?? '');
        if ('' === $uuid) {
            return;
        }

        try {
            $this->backgroundTaskRepository->updateStatus([
                $uuid => [
                    'status' => 'task-error',
                    'error' => $error,
                    'answer' => $task['answer'] ?? '',
                ],
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to mark translation task as error', [
                'uuid' => $uuid,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param array<string, array<int, int>> $sourceTree
     *
     * @return array<string, true>
     */
    protected function snapshotExistingChildTranslations(array $sourceTree, int $sourceUid, int $targetLanguageUid): array
    {
        $snapshot = [];
        foreach ($sourceTree as $table => $uids) {
            foreach ($uids as $uid) {
                if ('tt_content' === $table && $uid === $sourceUid) {
                    continue;
                }
                $childParentField = $this->tcaCompatibilityService->getTranslationOriginPointerFieldName($table) ?? 'l10n_parent';
                if (null !== $this->translationRepository->getRecordTranslation($uid, $targetLanguageUid, $table, $childParentField)) {
                    $snapshot[$table.':'.$uid] = true;
                }
            }
        }

        return $snapshot;
    }

    protected function synchronizeChildren(string $table, int $sourceUid, int $targetLanguageUid): void
    {
        foreach ($this->getLocalizableRelationFields($table) as $field) {
            try {
                $cmdmap = [
                    $table => [
                        $sourceUid => [
                            'inlineLocalizeSynchronize' => [
                                'field' => $field,
                                'language' => $targetLanguageUid,
                                'action' => 'synchronize',
                            ],
                        ],
                    ],
                ];
                $this->provenanceCapture->begin(ProvenanceContext::translated());

                try {
                    $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
                    $dataHandler->start([], $cmdmap);
                    $dataHandler->process_cmdmap();
                } finally {
                    $this->provenanceCapture->end();
                }
                if (!empty($dataHandler->errorLog)) {
                    $this->logger->warning('Failed to synchronize child records', [
                        'table' => $table,
                        'sourceUid' => $sourceUid,
                        'field' => $field,
                        'errors' => $dataHandler->errorLog,
                    ]);
                }
            } catch (\Throwable $e) {
                $this->logger->warning('Failed to synchronize child records', [
                    'table' => $table,
                    'sourceUid' => $sourceUid,
                    'field' => $field,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param array<string, array<int, int>> $collected
     *
     * @return array<string, array<int, int>>
     */
    protected function collectContentElementSourceUids(string $table, int $uid, array $collected = []): array
    {
        if ($uid <= 0 || isset($collected[$table][$uid])) {
            return $collected;
        }
        $row = BackendUtility::getRecordWSOL($table, $uid);
        if (!is_array($row)) {
            return $collected;
        }
        $collected[$table][$uid] = $uid;

        foreach ($this->tcaCompatibilityService->getColumnConfigs($table) as $field => $conf) {
            if (false === $this->getRelationFieldType($conf)) {
                continue;
            }
            $foreignTable = (string) ($conf['foreign_table'] ?? '');
            if ('' === $foreignTable || !$this->tcaCompatibilityService->isLanguageAware($foreignTable)) {
                continue;
            }
            $mmTable = !empty($conf['MM']) ? (string) $conf['MM'] : '';
            $dbAnalysis = $this->createRelationHandlerInstance();
            $dbAnalysis->start((string) ($row[$field] ?? ''), $foreignTable, $mmTable, $uid, $table, $conf);
            foreach ($dbAnalysis->itemArray as $item) {
                $collected = $this->collectContentElementSourceUids((string) $item['table'], (int) $item['id'], $collected);
            }
        }

        return $collected;
    }

    /**
     * @return list<string>
     */
    protected function getLocalizableRelationFields(string $table): array
    {
        $fields = [];
        foreach ($this->tcaCompatibilityService->getColumnConfigs($table) as $field => $conf) {
            if (false === $this->getRelationFieldType($conf)) {
                continue;
            }
            $foreignTable = (string) ($conf['foreign_table'] ?? '');
            if ('' !== $foreignTable && $this->tcaCompatibilityService->isLanguageAware($foreignTable)) {
                $fields[] = (string) $field;
            }
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $formData
     * @param array<string, mixed> $translateFields
     */
    protected function getAllFieldsFromTableTypes(string $table, array $formData, array &$translateFields, bool $extendendMode = true): void
    {
        $types = $this->tcaCompatibilityService->getTypes($table);

        if (empty($types)) {
            return;
        }

        if ('tt_content' === $table) {
            $typeValue = $this->resolveContentTypeValue($formData);
            $itemList = (string) ($types[$typeValue]['showitem'] ?? '');
            if ('' === $itemList) {
                $this->logger->warning('Content type has no showitem configuration, no field is translatable', [
                    'cType' => $typeValue,
                ]);

                return;
            }

            $allFields = GeneralUtility::trimExplode(',', $itemList, true);
            $this->iterateOverFieldsArray($allFields, $translateFields, $formData, $table);

            return;
        }

        foreach ($types as $typeConfig) {
            if (!empty($typeConfig['showitem'])) {
                $typeFields = GeneralUtility::trimExplode(',', $typeConfig['showitem'], true);
                $this->iterateOverFieldsArray($typeFields, $translateFields, $formData, $table);
            }
        }
    }

    /**
     * @param array<string, mixed> $formData
     */
    protected function resolveContentTypeValue(array $formData): string
    {
        $recordTypeValue = (string) ($formData['recordTypeValue'] ?? '');
        if ('' !== $recordTypeValue) {
            return $recordTypeValue;
        }

        $cType = $formData['databaseRow']['CType'] ?? '';

        return is_array($cType) ? (string) ($cType[0] ?? '') : (string) $cType;
    }

    /**
     * @return array<string, mixed>
     */
    protected function explodeSingleFieldShowItemConfiguration(string $field): array
    {
        $fieldArray = GeneralUtility::trimExplode(';', $field);
        if (empty($fieldArray[0])) {
            throw new \RuntimeException($this->localizationService->translate('aiSuite.error.field.mustNotBeEmpty'), 1426448465);
        }

        return [
            'fieldName' => $fieldArray[0],
            'fieldLabel' => !empty($fieldArray[1]) ? $fieldArray[1] : null,
            'paletteName' => !empty($fieldArray[2]) ? $fieldArray[2] : null,
        ];
    }

    /**
     * @param array<string, mixed> $formData
     * @param array<string, mixed> $translateFields
     */
    protected function createPaletteContentArray(
        string $paletteName,
        array &$translateFields,
        array $formData,
        string $table
    ): void {
        if (!empty($paletteName)) {
            $fieldsArray = GeneralUtility::trimExplode(',', $this->tcaCompatibilityService->getPaletteShowitem($table, $paletteName), true);
            foreach ($fieldsArray as $fieldString) {
                $fieldArray = $this->explodeSingleFieldShowItemConfiguration($fieldString);
                $fieldName = $fieldArray['fieldName'];
                if ('--linebreak--' === $fieldName) {
                    continue;
                }
                $this->checkSingleField($formData, $fieldName, $translateFields);
            }
        }
    }

    /**
     * @param array<string, mixed> $defaultValues
     *
     * @return array<string, mixed>
     */
    protected function getFormData(ServerRequestInterface $request, array $defaultValues, int $ceSrcLangUid, string $table): array
    {
        $formDataCompiler = GeneralUtility::makeInstance(FormDataCompiler::class);
        $formDataCompilerInput = [
            'request' => $request,
            'tableName' => $table,
            'vanillaUid' => $ceSrcLangUid,
            'command' => 'edit',
            'returnUrl' => '',
            'defaultValues' => $defaultValues,
        ];

        return $formDataCompiler->compile($formDataCompilerInput, GeneralUtility::makeInstance(TcaDatabaseRecord::class));
    }

    /**
     * @param list<string>         $fieldsArray
     * @param array<string, mixed> $formData
     * @param array<string, mixed> $translateFields
     *
     * @throws ExtensionConfigurationPathDoesNotExistException
     * @throws ExtensionConfigurationExtensionNotConfiguredException
     */
    protected function iterateOverFieldsArray(
        array $fieldsArray,
        array &$translateFields,
        array $formData,
        string $table
    ): void {
        foreach ($fieldsArray as $fieldString) {
            $fieldConfiguration = $this->explodeSingleFieldShowItemConfiguration($fieldString);
            $fieldName = $fieldConfiguration['fieldName'];
            if ('--palette--' === $fieldName) {
                $this->createPaletteContentArray($fieldConfiguration['paletteName'] ?? '', $translateFields, $formData, $table);
            } elseif (
                $this->extensionConfiguration->get('ai_suite', 'translateFlexFormFields')
                && ('pi_flexform' === $fieldName || ($formData['processedTca']['columns'][$fieldName]['config']['type'] ?? '') === 'flex')
            ) {
                $this->flexFormTranslationService->convertFlexFormToTranslateFields($formData, $translateFields, $fieldName);
            } else {
                if (!is_array($formData['processedTca']['columns'][$fieldName] ?? null)) {
                    continue;
                }
                $this->checkSingleField($formData, $fieldName, $translateFields);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function collectPageMetadataFields(int $pageUid, int $sourceLanguageUid): array
    {
        $pageRecord = $this->pagesRepository->getPageRecord($pageUid, $sourceLanguageUid);
        if (!$pageRecord) {
            return [];
        }

        $metadataFields = [];
        foreach ($this->translatableMetadataFields as $field) {
            if (!empty($pageRecord[$field])) {
                $metadataFields[$field] = $pageRecord[$field];
            }
        }

        return $metadataFields;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws Exception
     */
    protected function collectPageContentElementFields(int $pageUid, int $sourceLanguageUid, int $targetLanguageUid = 0, ?ServerRequestInterface $request = null): array
    {
        $contentElements = $this->translationRepository->getElementsOnPage($pageUid, $sourceLanguageUid);

        if ($targetLanguageUid > 0) {
            $contentElements = $this->filterUntranslatedContentElements($contentElements, $pageUid, $targetLanguageUid);
        }

        $translatableContent = [];

        foreach ($contentElements as $contentElement) {
            $copyMappingArray = [];
            $this->localize($copyMappingArray, 'tt_content', $contentElement['uid'], $targetLanguageUid);
            foreach ($copyMappingArray as $table => $uidMapping) {
                if (!array_key_exists($table, $translatableContent)) {
                    $translatableContent[$table] = [];
                }
                foreach ($uidMapping as $sourceUid => $translatedUid) {
                    $fields = $this->fetchTranslationFields(
                        $request,
                        [
                            'sys_language_uid' => $targetLanguageUid,
                        ],
                        (int) $sourceUid,
                        $table
                    );
                    if (count($fields) > 0) {
                        $translatableContent[$table][$sourceUid] = $fields;
                    }
                }
            }
        }

        return $translatableContent;
    }

    /**
     * @param list<array<string, mixed>> $sourceElements
     *
     * @return list<array<string, mixed>>
     *
     * @throws Exception
     */
    protected function filterUntranslatedContentElements(array $sourceElements, int $pageUid, int $targetLanguageUid): array
    {
        if (empty($sourceElements)) {
            return $sourceElements;
        }

        $targetElements = $this->translationRepository->getTranslatedElementsOnPage($pageUid, $targetLanguageUid);
        $translatedParentUids = array_column($targetElements, 'l18n_parent');

        return array_values(array_filter($sourceElements, function ($element) use ($translatedParentUids) {
            return !in_array((int) $element['uid'], $translatedParentUids);
        }));
    }

    /**
     * @param array<string, mixed> $task
     * @param array<string, mixed> $translationData
     *
     * @return list<string>
     *
     * @throws Exception
     * @throws \Exception
     */
    protected function applyTranslationResult(array $task, array $translationData): array
    {
        if ('content-element-translation' === ($task['scope'] ?? '')) {
            return $this->applyContentElementAutoTranslation((int) $task['table_uid'], (int) $task['sys_language_uid'], $translationData);
        }

        $pageUid = (int) $task['table_uid'];
        $targetLanguageUid = (int) $task['sys_language_uid'];
        $translationScope = $task['column']; // This contains the translation scope

        $existingTranslation = $this->pagesRepository->checkPageTranslationExists($pageUid, $targetLanguageUid);

        if (!$existingTranslation) {
            $this->executeLocalizationCommand('pages', $pageUid, $targetLanguageUid);
        }

        $translatedPageUid = $this->pagesRepository->getPageTranslationUid($pageUid, $targetLanguageUid);

        if (!$translatedPageUid) {
            throw new \Exception('Could not create or find page translation');
        }

        $pageData = isset($translationData['pages']) ? ['pages' => $translationData['pages']] : [];
        $skipped = [];
        $translationData = $pageData + $this->restrictToRecords($translationData, $this->recordsOfPage($pageUid, $translationData), $skipped);

        switch ($translationScope) {
            case 'metadata':
                $this->applyPageMetadataTranslation($translatedPageUid, $translationData);

                break;

            case 'content':
                $skipped = $this->ensurePageContentLocalized($pageUid, $targetLanguageUid);
                $skipped = array_merge($skipped, $this->applyContentElementTranslations($targetLanguageUid, $translationData));

                break;

            case 'all':
                $skipped = $this->ensurePageContentLocalized($pageUid, $targetLanguageUid);
                $skipped = array_merge($skipped, $this->applyCompletePageTranslation($translatedPageUid, $targetLanguageUid, $translationData));

                break;

            default:
                throw new \Exception('Unknown translation scope: '.$translationScope);
        }
        BackendUtility::setUpdateSignal('updatePageTree', $pageUid);

        return array_values(array_unique($skipped));
    }

    /**
     * @param array<string, mixed> $translationData
     *
     * @throws \Exception
     */
    protected function applyPageMetadataTranslation(int $translatedPageUid, array $translationData): void
    {
        $datamap = [];
        foreach ($this->translatableMetadataFields as $field) {
            if (isset($translationData['pages'][$field])) {
                $datamap['pages'][$translatedPageUid][$field] = $translationData['pages'][$field];
            }
        }

        if (!empty($datamap)) {
            $datamap['pages'][$translatedPageUid] = $this->claimTranslatedFields('pages', $datamap['pages'][$translatedPageUid], $translatedPageUid);
            $this->executeDataHandler($datamap, []);
        }
    }

    /**
     * @param array<string, mixed> $translationData
     *
     * @return list<string>
     */
    protected function applyContentElementTranslations(int $targetLanguageUid, array $translationData): array
    {
        $datamap = [];
        $alreadyTranslatedUids = [];
        $skipped = [];

        $sortedTranslationData = [];
        if (isset($translationData['tt_content'])) {
            $sortedTranslationData['tt_content'] = $translationData['tt_content'];
            unset($translationData['tt_content']);
        }
        $sortedTranslationData = array_merge($sortedTranslationData, $translationData);

        $this->ensureParentContentElementsLocalized($sortedTranslationData, $targetLanguageUid);

        foreach ($sortedTranslationData as $table => $elements) {
            if (!is_array($elements)) {
                continue;
            }
            foreach ($elements as $rawSourceUid => $element) {
                $sourceUid = (int) $rawSourceUid;

                try {
                    if (isset($alreadyTranslatedUids[$table][$sourceUid])) {
                        $datamap[$table][$alreadyTranslatedUids[$table][$sourceUid]] = $this->claimTranslatedFields($table, (array) $element, $alreadyTranslatedUids[$table][$sourceUid]);

                        continue;
                    }

                    $languageParentField = $this->tcaCompatibilityService->getTranslationOriginPointerFieldName($table)
                        ?? ('tt_content' === $table ? 'l18n_parent' : 'l10n_parent');
                    $existingTranslation = $this->translationRepository->getRecordTranslation($sourceUid, $targetLanguageUid, $table, $languageParentField);
                    if (null !== $existingTranslation) {
                        $datamap[$table][(int) $existingTranslation['uid']] = $this->claimTranslatedFields($table, (array) $element, (int) $existingTranslation['uid']);
                        $alreadyTranslatedUids[$table][$sourceUid] = (int) $existingTranslation['uid'];

                        continue;
                    }

                    $translatedUidMapping = $this->executeLocalizationCommand($table, $sourceUid, $targetLanguageUid);
                    foreach ($translatedUidMapping as $mappedTable => $uidMapping) {
                        if (!is_array($uidMapping)) {
                            continue;
                        }
                        foreach ($uidMapping as $rawSrcUid => $rawDestUid) {
                            $srcUid = (int) $rawSrcUid;
                            $destUid = (int) $rawDestUid;
                            $alreadyTranslatedUids[$mappedTable][$srcUid] = $destUid;
                            if (isset($sortedTranslationData[$mappedTable][$srcUid])) {
                                $datamap[$mappedTable][$destUid] = $this->claimTranslatedFields($mappedTable, (array) $sortedTranslationData[$mappedTable][$srcUid], $destUid);
                            }
                        }
                    }

                    // A successful localization can still produce no target record
                    if (!isset($alreadyTranslatedUids[$table][$sourceUid])) {
                        $skipped[] = $table.':'.$sourceUid;
                        $this->logger->warning('No target record for translation', [
                            'table' => $table,
                            'sourceUid' => $sourceUid,
                            'targetLanguageUid' => $targetLanguageUid,
                        ]);
                    }
                } catch (\Throwable $e) {
                    $skipped[] = $table.':'.$sourceUid;
                    $this->logger->warning('Failed to translate content element', [
                        'table' => $table,
                        'sourceUid' => $sourceUid,
                        'targetLanguageUid' => $targetLanguageUid,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
        if (count($datamap) > 0) {
            $this->executeDataHandler($datamap, []);
        }

        return $skipped;
    }

    /**
     * @return list<string>
     */
    protected function ensurePageContentLocalized(int $pageUid, int $targetLanguageUid): array
    {
        $skipped = [];
        $parentField = $this->tcaCompatibilityService->getTranslationOriginPointerFieldName('tt_content') ?? 'l18n_parent';

        foreach ($this->translationRepository->getElementsOnPage($pageUid, 0) as $element) {
            $sourceUid = (int) ($element['uid'] ?? 0);
            if ($sourceUid <= 0) {
                continue;
            }

            try {
                if (null === $this->findOrCreateLocalization('tt_content', $sourceUid, $targetLanguageUid, $parentField)) {
                    $skipped[] = 'tt_content:'.$sourceUid;
                }
            } catch (\Throwable $e) {
                $skipped[] = 'tt_content:'.$sourceUid;
                $this->logger->warning('Failed to localize content element', [
                    'sourceUid' => $sourceUid,
                    'targetLanguageUid' => $targetLanguageUid,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $skipped;
    }

    /**
     * @param array<string, mixed> $translationData
     */
    protected function ensureParentContentElementsLocalized(array $translationData, int $targetLanguageUid): void
    {
        $parentUids = [];
        foreach ($translationData as $table => $elements) {
            if ('tt_content' === $table || 'pages' === $table || !is_array($elements)) {
                continue;
            }
            foreach (array_keys($elements) as $sourceUid) {
                $parentUid = $this->resolveContentElementUid($table, (int) $sourceUid);
                if ($parentUid > 0) {
                    $parentUids[$parentUid] = $parentUid;
                }
            }
        }
        foreach ($parentUids as $parentUid) {
            try {
                $this->findOrCreateLocalization('tt_content', $parentUid, $targetLanguageUid, 'l18n_parent');
            } catch (\Throwable $e) {
                $this->logger->warning('Failed to localize parent content element', [
                    'parentUid' => $parentUid,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    protected function resolveContentElementUid(string $table, int $uid): int
    {
        $guard = 0;
        while ('tt_content' !== $table && $uid > 0 && $guard < 10) {
            ++$guard;
            $parent = $this->resolveInlineParent($table, $uid);
            if (null === $parent) {
                return 0;
            }
            [$table, $uid] = $parent;
        }

        return 'tt_content' === $table ? $uid : 0;
    }

    /**
     * @return null|array{0: string, 1: int, 2: string}
     */
    protected function resolveInlineParent(string $childTable, int $childUid): ?array
    {
        $candidates = $this->getInlineParentCandidates($childTable);
        if ([] === $candidates) {
            return null;
        }
        $childRow = BackendUtility::getRecordWSOL($childTable, $childUid);
        if (!is_array($childRow)) {
            return null;
        }
        foreach ($candidates as [$parentTable, $parentField, $config]) {
            $foreignTableField = (string) ($config['foreign_table_field'] ?? '');
            if ('' !== $foreignTableField && ($childRow[$foreignTableField] ?? '') !== $parentTable) {
                continue;
            }
            foreach ((array) ($config['foreign_match_fields'] ?? []) as $matchField => $matchValue) {
                if ((string) ($childRow[$matchField] ?? '') !== (string) $matchValue) {
                    continue 2;
                }
            }
            $parentUid = $this->resolveLiveUid($parentTable, (int) ($childRow[$config['foreign_field']] ?? 0));
            if ($parentUid > 0) {
                return [$parentTable, $parentUid, $parentField];
            }
        }

        return null;
    }

    /**
     * @return list<array{0: string, 1: string, 2: array<string, mixed>}>
     */
    protected function getInlineParentCandidates(string $childTable): array
    {
        if (isset($this->inlineParentCandidates[$childTable])) {
            return $this->inlineParentCandidates[$childTable];
        }
        $candidates = [];
        foreach ($this->tcaCompatibilityService->getAllTableNames() as $parentTable) {
            foreach ($this->tcaCompatibilityService->getColumnConfigs($parentTable) as $field => $config) {
                if (
                    in_array($config['type'] ?? '', ['inline', 'file'], true)
                    && ($config['foreign_table'] ?? '') === $childTable
                    && !empty($config['foreign_field'])
                ) {
                    $candidates[] = [$parentTable, (string) $field, $config];
                }
            }
        }

        return $this->inlineParentCandidates[$childTable] = $candidates;
    }

    /**
     * @param array<string, mixed> $translationData
     *
     * @return list<string>
     *
     * @throws \Exception
     */
    protected function applyCompletePageTranslation(int $translatedPageUid, int $targetLanguageUid, array $translationData): array
    {
        if (isset($translationData['pages'])) {
            $this->applyPageMetadataTranslation($translatedPageUid, $translationData);
        }
        unset($translationData['pages']);

        return empty($translationData) ? [] : $this->applyContentElementTranslations($targetLanguageUid, $translationData);
    }

    protected function buildResultMessage(int $processedCount, int $errorCount): string
    {
        if (0 === $processedCount && 0 === $errorCount) {
            return '';
        }

        $messages = [];
        if ($processedCount > 0) {
            $messages[] = 1 === $processedCount
                ? 'Successfully processed 1 translation task'
                : "Successfully processed {$processedCount} translation tasks";
        }
        if ($errorCount > 0) {
            $messages[] = 1 === $errorCount
                ? '1 task failed'
                : "{$errorCount} tasks failed";
        }

        return implode(', ', $messages).'.';
    }

    /**
     * @param array<string, mixed> $cmdmap
     * @param array<string, mixed> $datamap
     *
     * @throws \Exception
     */
    protected function executeDataHandler(array $datamap, array $cmdmap): void
    {
        $this->provenanceCapture->begin(ProvenanceContext::translated());

        try {
            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start($datamap, $cmdmap);
            $dataHandler->process_datamap();
            $dataHandler->process_cmdmap();
        } finally {
            $this->provenanceCapture->end();
        }

        if (!empty($dataHandler->errorLog)) {
            throw new \Exception('DataHandler error: '.implode(', ', $dataHandler->errorLog));
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \Exception
     */
    protected function executeLocalizationCommand(string $table, int $uid, int $targetLanguageUid): array
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $cmd = $this->buildLocalizationCommand($table, $uid, $targetLanguageUid);

        $this->provenanceCapture->begin(ProvenanceContext::translated());

        try {
            $dataHandler->start([], $cmd);
            $dataHandler->process_cmdmap();
        } finally {
            $this->provenanceCapture->end();
        }

        if (!empty($dataHandler->errorLog)) {
            throw new \Exception("Error creating {$table} translation: ".implode(', ', $dataHandler->errorLog));
        }

        $copyMapping = $dataHandler->copyMappingArray_merged;
        if (!isset($copyMapping[$table][$uid])) {
            $createdUid = $this->findLocalizationUid($table, $uid, $targetLanguageUid);
            if (null !== $createdUid) {
                $copyMapping[$table][$uid] = $createdUid;
            }
        }

        return $copyMapping;
    }

    /**
     * @param array<string, mixed> $copyMappingArray
     */
    protected function localize(array &$copyMappingArray, string $table, int $uid, int $language): void
    {
        if (!$this->tcaCompatibilityService->hasTable($table) || !$uid) {
            return;
        }

        if (!$this->tcaCompatibilityService->isLanguageAware($table)) {
            return;
        }

        $languageFieldName = $this->tcaCompatibilityService->getLanguageFieldName($table);
        $translationOriginPointerFieldName = $this->tcaCompatibilityService->getTranslationOriginPointerFieldName($table);
        if (null === $languageFieldName || null === $translationOriginPointerFieldName) {
            return;
        }

        $row = BackendUtility::getRecordWSOL($table, $uid);
        BackendUtility::workspaceOL($table, $row, $this->workspaceContextService->getWorkspaceId());
        if (!is_array($row)) {
            return;
        }
        $pageRecord = [];
        if ('pages' === $table) {
            $pageRecord = $row;
        } elseif ((int) $row['pid'] > 0) {
            $pageRecord = BackendUtility::getRecordWSOL('pages', $row['pid']);
            if (!is_array($pageRecord)) {
                return;
            }
        }
        if ([] === $pageRecord && 0 === $row['pid'] && !($this->backendUserService->getBackendUser()?->isAdmin() || BackendUtility::isRootLevelRestrictionIgnored($table))
        ) {
            return;
        }

        [$pageId] = BackendUtility::getTSCpid($table, $uid, '');
        $siteLanguage = $this->getSiteLanguageForPage((int) $pageId, $language);
        if (null === $siteLanguage) {
            return;
        }

        if (0 !== (int) $row[$translationOriginPointerFieldName]
            && $row[$languageFieldName] > 0) {
            $localizationParentRecord = BackendUtility::getRecordWSOL(
                $table,
                $row[$translationOriginPointerFieldName]
            );
            if (null === $localizationParentRecord || 0 !== (int) $localizationParentRecord[$languageFieldName]) {
                return;
            }
        }

        if (0 !== (int) $row[$translationOriginPointerFieldName]
            && 0 === (int) $row[$languageFieldName]) {
            return;
        }

        $overrideValues = [];
        $overrideValues[$languageFieldName] = $language;
        if (0 === (int) $row[$languageFieldName]) {
            $overrideValues[$translationOriginPointerFieldName] = $uid;
        }
        $translationSourceFieldName = $this->tcaCompatibilityService->getTranslationSourceFieldName($table);
        if (null !== $translationSourceFieldName) {
            $overrideValues[$translationSourceFieldName] = $uid;
        }
        $subSchemaDivisorFieldName = $this->tcaCompatibilityService->getSubSchemaDivisorFieldName($table);
        if (null !== $subSchemaDivisorFieldName) {
            $overrideValues[$subSchemaDivisorFieldName] = $row[$subSchemaDivisorFieldName] ?? null;
        }
        foreach ($this->tcaCompatibilityService->getPrefixLanguageTitleFields($table) as $fieldName) {
            if ('' !== (string) ($row[$fieldName] ?? '')) {
                $overrideValues[$fieldName] = $row[$fieldName] ?? null;
            }
        }
        foreach ($this->tcaCompatibilityService->getMMFieldsNeedingZeroOverride($table) as $fieldName) {
            $overrideValues[$fieldName] = 0;
        }

        if ('pages' !== $table) {
            $this->copyRecord($copyMappingArray, $table, $uid, $overrideValues, '', $language);
        }
    }

    /**
     * @param array<string, mixed> $copyMappingArray
     * @param array<string, mixed> $overrideValues
     */
    protected function copyRecord(array &$copyMappingArray, string $table, int $uid, array $overrideValues = [], string $excludeFields = '', int $language = 0, bool $ignoreLocalization = false): void
    {
        $uid = ($origUid = $uid);
        if (!$this->tcaCompatibilityService->hasTable($table) || 0 === $uid) {
            return;
        }

        $row = BackendUtility::getRecordWSOL($table, $uid);
        if (!is_array($row)) {
            return;
        }
        BackendUtility::workspaceOL($table, $row, $this->workspaceContextService->getWorkspaceId());
        if (!is_array($row)) {
            return;
        }
        $pageRecord = [];
        if ('pages' === $table) {
            $pageRecord = $row;
        } elseif ((int) $row['pid'] > 0) {
            $pageRecord = BackendUtility::getRecordWSOL('pages', $row['pid']);
            if (!is_array($pageRecord)) {
                return;
            }
        }
        if ([] === $pageRecord && 0 === $row['pid'] && !($this->backendUserService->getBackendUser()?->isAdmin() || BackendUtility::isRootLevelRestrictionIgnored($table))
        ) {
            return;
        }

        $fullLanguageCheckNeeded = 'pages' !== $table;
        $backendUser = $this->backendUserService->getBackendUser();
        if (!$ignoreLocalization && ($language <= 0 || !$backendUser?->checkLanguageAccess($language)) && !$backendUser?->recordEditAccessInternals($table, $row, false, $this->tcaCompatibilityService->getRecordEditAccessDeletedArgument(), $fullLanguageCheckNeeded)) {
            return;
        }

        $nonFields = array_unique(GeneralUtility::trimExplode(',', 'uid,perms_userid,perms_groupid,perms_user,perms_group,perms_everybody,t3ver_oid,t3ver_wsid,t3ver_state,t3ver_stage,'.$excludeFields, true));
        BackendUtility::workspaceOL($table, $row, $this->workspaceContextService->getWorkspaceId());
        if (!is_array($row)) {
            return;
        }
        if (BackendUtility::isTableWorkspaceEnabled($table)
            && $this->workspaceContextService->getWorkspaceId() > 0
            && $this->tcaCompatibilityService->isDeletePlaceholderState($row['t3ver_state'] ?? 0)
        ) {
            return;
        }
        $row = BackendUtility::purgeComputedPropertiesFromRecord($row);

        foreach ($row as $field => $value) {
            if (!in_array($field, $nonFields, true)) {
                if (array_key_exists($field, $overrideValues)) {
                    continue;
                }
                $conf = $this->tcaCompatibilityService->getFieldConfiguration($table, $field);
                $this->copyRecord_procBasedOnFieldType($copyMappingArray, $table, $uid, (string) ($value ?? ''), $row, $conf, $language);
            }
        }
        $copyMappingArray[$table][$origUid] = 1;
    }

    protected function getSiteLanguageForPage(int $pageId, int $languageId): ?SiteLanguage
    {
        try {
            $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($pageId);

            return $site->getLanguageById($languageId);
        } catch (\InvalidArgumentException|SiteNotFoundException $e) {
            $sites = GeneralUtility::makeInstance(SiteFinder::class)->getAllSites();
            foreach ($sites as $site) {
                try {
                    return $site->getLanguageById($languageId);
                } catch (\InvalidArgumentException $e) {
                    continue;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $copyMappingArray
     * @param array<string, mixed> $row
     */
    protected function copyRecord_processRelation(
        array &$copyMappingArray,
        string $table,
        int $uid,
        string $value,
        array $row,
        array $conf,
        int $language
    ): void {
        $dbAnalysis = $this->createRelationHandlerInstance();
        $dbAnalysis->start($value, $conf['foreign_table'], '', $uid, $table, $conf);
        $languageFieldName = $this->tcaCompatibilityService->getLanguageFieldName($table);
        foreach ($dbAnalysis->itemArray as $k => $v) {
            if ($language > 0 && $this->tcaCompatibilityService->isLanguageAware($table) && null !== $languageFieldName && $language != ($row[$languageFieldName] ?? 0)) {
                $this->localize($copyMappingArray, $v['table'], $v['id'], $language);
            }
        }
    }

    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $copyMappingArray
     */
    protected function copyRecord_processManyToMany(array &$copyMappingArray, string $table, int $uid, string $value, array $conf, int $language): void
    {
        $allowedTables = 'group' === $conf['type'] ? $conf['allowed'] : $conf['foreign_table'];
        $allowedTablesArray = GeneralUtility::trimExplode(',', $allowedTables, true);
        $mmTable = !empty($conf['MM']) ? $conf['MM'] : '';

        $dbAnalysis = $this->createRelationHandlerInstance();
        $dbAnalysis->start($value, $allowedTables, $mmTable, $uid, $table, $conf);

        if ($language > 0 && '' === $mmTable && !empty($conf['localizeReferencesAtParentLocalization'])) {
            $localizeTables = [];
            foreach ($allowedTablesArray as $allowedTable) {
                $localizeTables[$allowedTable] = $this->tcaCompatibilityService->isLanguageAware($allowedTable);
            }

            foreach ($dbAnalysis->itemArray as $index => $item) {
                if (empty($localizeTables[$item['table']])) {
                    continue;
                }

                $recordLocalization = BackendUtility::getRecordLocalization($item['table'], $item['id'], $language);
                if (!$recordLocalization) {
                    $this->localize($copyMappingArray, $item['table'], $item['id'], $language);
                }
            }
        }
    }

    protected function createRelationHandlerInstance(): RelationHandler
    {
        $isWorkspacesLoaded = ExtensionManagementUtility::isLoaded('workspaces');
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);
        $relationHandler->setWorkspaceId($this->workspaceContextService->getWorkspaceId());
        $relationHandler->setUseLiveReferenceIds($isWorkspacesLoaded);
        $relationHandler->setUseLiveParentIds($isWorkspacesLoaded);

        return $relationHandler;
    }

    /**
     * @param array<string, mixed> $conf
     */
    protected function getRelationFieldType(array $conf): bool|string
    {
        if (
            empty($conf['foreign_table'])
            || !in_array($conf['type'] ?? '', ['inline', 'file'], true)
            || ('file' === $conf['type'] && !($conf['foreign_field'] ?? false))
        ) {
            return false;
        }
        if ($conf['foreign_field'] ?? false) {
            return 'field';
        }
        if ($conf['MM'] ?? false) {
            return 'mm';
        }

        return 'list';
    }

    /**
     * @param array<string, mixed> $conf
     */
    protected function isReferenceField(array $conf): bool
    {
        if (!isset($conf['type'])) {
            return false;
        }

        return ('group' === $conf['type']) || (('select' === $conf['type'] || 'category' === $conf['type']) && !empty($conf['foreign_table']));
    }

    /**
     * @param array<string, mixed>           $translationData
     * @param array<string, array<int, int>> $allowed
     * @param list<string>                   $refused
     *
     * @return array<string, mixed>
     */
    private function restrictToRecords(array $translationData, array $allowed, array &$refused): array
    {
        $restricted = [];
        foreach ($translationData as $table => $records) {
            if ('pages' === $table || !is_array($records)) {
                continue;
            }
            foreach ($records as $uid => $fields) {
                if (isset($allowed[$table][(int) $uid])) {
                    $restricted[$table][$uid] = $fields;
                } else {
                    $refused[] = $table.':'.$uid;
                }
            }
        }
        if ([] !== $refused) {
            $this->logger->warning('Dropped translated records that were not part of the translated content', ['records' => $refused]);
        }

        return $restricted;
    }

    /**
     * @param array<string, mixed> $translationData
     *
     * @return array<string, array<int, int>>
     */
    private function recordsOfPage(int $pageUid, array $translationData): array
    {
        $allowed = [];
        foreach ($translationData as $table => $records) {
            if ('pages' === $table || !is_array($records)) {
                continue;
            }
            foreach (array_keys($records) as $uid) {
                $row = BackendUtility::getRecordWSOL((string) $table, (int) $uid);
                if (is_array($row) && (int) ($row['pid'] ?? -1) === $pageUid) {
                    $allowed = 'tt_content' === $table
                        ? $this->collectContentElementSourceUids('tt_content', (int) $uid, $allowed)
                        : $allowed + [(string) $table => []];
                    $allowed[(string) $table][(int) $uid] = (int) $uid;
                }
            }
        }

        return $allowed;
    }

    private function isWithheldPlainHtml(string $table, string $field, string $cType): bool
    {
        if ('tt_content' !== $table || 'bodytext' !== $field || 'html' !== $cType) {
            return false;
        }

        try {
            return !(bool) $this->extensionConfiguration->get('ai_suite', 'translatePlainHtml');
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * @param array<string, array<string, mixed>> $columnConfigs
     */
    private function isTranslatableColumn(string $field, array $columnConfigs): bool
    {
        if (!isset($columnConfigs[$field]) || in_array($field, ContentService::IGNORED_TCA_FIELDS, true)) {
            return false;
        }
        $type = (string) ($columnConfigs[$field]['type'] ?? '');

        return 'link' === $type || in_array($type, $this->consideredTextRenderTypes, true);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private function completeBareCarriageReturns(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->completeBareCarriageReturns($value);
            } elseif (is_string($value) && str_contains($value, "\r")) {
                $values[$key] = preg_replace('/\r(?!\n)/', "\r\n", $value) ?? $value;
            }
        }

        return $values;
    }

    /**
     * @param list<string> $records
     */
    private function addTranslationWarning(string $xlfKey, array $records): void
    {
        $flashMessage = GeneralUtility::makeInstance(
            FlashMessage::class,
            $this->localizationService->translate($xlfKey, [
                (string) count($records),
                implode(', ', $records),
            ]),
            '',
            ContextualFeedbackSeverity::WARNING,
            true
        );
        $this->flashMessageService
            ->getMessageQueueByIdentifier('core.template.flashMessages')
            ->addMessage($flashMessage)
        ;
    }

    /**
     * @param array<string, mixed> $task
     */
    private function describeUnusableTask(array $task, string $status): string
    {
        $reason = trim((string) ($task['error'] ?? ''));

        return sprintf(
            'Task %s: %s',
            (string) ($task['uuid'] ?? 'unknown'),
            '' !== $reason ? $reason : sprintf('not applied, status is "%s"', $status),
        );
    }
}
