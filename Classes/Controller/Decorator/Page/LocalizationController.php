<?php

declare(strict_types=1);

namespace AutoDudes\AiSuite\Controller\Decorator\Page;

use AutoDudes\AiSuite\Domain\Repository\PagesRepository;
use AutoDudes\AiSuite\Service\LocalizationService;
use AutoDudes\AiSuite\Service\MetadataService;
use AutoDudes\AiSuite\Service\SiteService;
use AutoDudes\AiSuite\Utility\ByomIdentifierUtility;
use B13\Container\Service\RecordLocalizeSummaryModifier;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class LocalizationController extends \TYPO3\CMS\Backend\Controller\Page\LocalizationController implements LoggerAwareInterface
{
    use LoggerAwareTrait;
    public const ACTION_LOCALIZE_OPEN_AI = 'localizeChatGPT';
    public const ACTION_LOCALIZE_ANTHROPIC = 'localizeAnthropic';
    public const ACTION_LOCALIZE_GOOGLE_TRANSLATE = 'localizeGoogleTranslate';
    public const ACTION_LOCALIZE_DEEPL = 'localizeDeepl';
    public const ACTION_LOCALIZE_AISUITETEXTULTIMATE = 'localizeAiSuiteTextUltimate';

    public const ACTION_LOCALIZE_MITTWALDMINISTRAL14B = 'localizeMittwaldMinistral14B';
    public const ACTION_COPY_OPEN_AI = 'copyFromLanguageChatGPT';
    public const ACTION_COPY_ANTHROPIC = 'copyFromLanguageAnthropic';
    public const ACTION_COPY_GOOGLE_TRANSLATE = 'copyFromLanguageGoogleTranslate';
    public const ACTION_COPY_DEEPL = 'copyFromLanguageDeepl';
    public const ACTION_COPY_AISUITETEXTULTIMATE = 'copyFromLanguageAiSuiteTextUltimate';
    public const ACTION_COPY_MITTWALDMINISTRAL14B = 'copyFromLanguageMittwaldMinistral14B';

    // Whole page translation actions
    public const ACTION_LOCALIZE_WHOLE_PAGE_OPEN_AI = 'localizeWholePageChatGPT';
    public const ACTION_LOCALIZE_WHOLE_PAGE_ANTHROPIC = 'localizeWholePageAnthropic';
    public const ACTION_LOCALIZE_WHOLE_PAGE_GOOGLE_TRANSLATE = 'localizeWholePageGoogleTranslate';
    public const ACTION_LOCALIZE_WHOLE_PAGE_DEEPL = 'localizeWholePageDeepl';
    public const ACTION_LOCALIZE_WHOLE_PAGE_AISUITETEXTULTIMATE = 'localizeWholePageAiSuiteTextUltimate';
    public const ACTION_LOCALIZE_WHOLE_PAGE_MITTWALDMINISTRAL14B = 'localizeWholePageMittwaldMinistral14B';

    protected MetadataService $metadataService;
    protected LocalizationService $localizationService;

    protected PagesRepository $pagesRepository;

    public function __construct()
    {
        parent::__construct();
        $this->metadataService = GeneralUtility::makeInstance(MetadataService::class);
        $this->localizationService = GeneralUtility::makeInstance(LocalizationService::class);
        $this->pagesRepository = GeneralUtility::makeInstance(PagesRepository::class);
    }

    public function getRecordLocalizeSummary(ServerRequestInterface $request): ResponseInterface
    {
        $response = parent::getRecordLocalizeSummary($request);

        if (ExtensionManagementUtility::isLoaded('container')) {
            $payload = json_decode($response->getBody()->getContents(), true);
            $recordLocalizeSummaryModifier = GeneralUtility::makeInstance(RecordLocalizeSummaryModifier::class);
            $payload = $recordLocalizeSummaryModifier->rebuildPayload($payload);

            $payload = $this->enhanceLocalizationSummary($payload, $request);

            return new JsonResponse($payload);
        }

        $payload = json_decode($response->getBody()->getContents(), true);
        $payload = $this->enhanceLocalizationSummary($payload, $request);

        return new JsonResponse($payload);
    }

    public function localizeRecords(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();

        if (!isset($params['pageId'], $params['srcLanguageId'], $params['destLanguageId'], $params['action'], $params['uidList'])) {
            return new JsonResponse(null, 400);
        }

        $isWholePageTranslation = $this->isWholePageTranslationAction($params['action']);
        if ($isWholePageTranslation) {
            $params['action'] = str_replace('localizeWholePage', 'localize', $params['action']);
        }

        if (
            $params['action'] !== static::ACTION_COPY
            && $params['action'] !== static::ACTION_LOCALIZE
            && $params['action'] !== static::ACTION_LOCALIZE_OPEN_AI
            && $params['action'] !== static::ACTION_LOCALIZE_ANTHROPIC
            && $params['action'] !== static::ACTION_LOCALIZE_GOOGLE_TRANSLATE
            && $params['action'] !== static::ACTION_LOCALIZE_DEEPL
            && $params['action'] !== static::ACTION_LOCALIZE_AISUITETEXTULTIMATE
            && $params['action'] !== static::ACTION_LOCALIZE_MITTWALDMINISTRAL14B
            && $params['action'] !== static::ACTION_COPY_OPEN_AI
            && $params['action'] !== static::ACTION_COPY_ANTHROPIC
            && $params['action'] !== static::ACTION_COPY_GOOGLE_TRANSLATE
            && $params['action'] !== static::ACTION_COPY_DEEPL
            && $params['action'] !== static::ACTION_COPY_AISUITETEXTULTIMATE
            && $params['action'] !== static::ACTION_COPY_MITTWALDMINISTRAL14B
            && $params['action'] !== static::ACTION_LOCALIZE_WHOLE_PAGE_OPEN_AI
            && $params['action'] !== static::ACTION_LOCALIZE_WHOLE_PAGE_ANTHROPIC
            && $params['action'] !== static::ACTION_LOCALIZE_WHOLE_PAGE_GOOGLE_TRANSLATE
            && $params['action'] !== static::ACTION_LOCALIZE_WHOLE_PAGE_DEEPL
            && $params['action'] !== static::ACTION_LOCALIZE_WHOLE_PAGE_AISUITETEXTULTIMATE
            && $params['action'] !== static::ACTION_LOCALIZE_WHOLE_PAGE_MITTWALDMINISTRAL14B
            && !$this->isOwnModelAction($params['action'], 'localize')
            && !$this->isOwnModelAction($params['action'], 'copyFromLanguage')
        ) {
            $response = new Response('php://temp', 400, ['Content-Type' => 'application/json; charset=utf-8']);
            $response->getBody()->write('Invalid action "'.$params['action'].'" called.');

            return $response;
        }

        $params['uidList'] = $this->filterInvalidUids(
            (int) $params['pageId'],
            (int) $params['destLanguageId'],
            $this->getSourceLanguageId($params['srcLanguageId']),
            $params['uidList']
        );

        if (!$isWholePageTranslation && empty($params['uidList'])
            && !in_array($params['action'], [static::ACTION_COPY, static::ACTION_LOCALIZE], true)
        ) {
            $this->addFlashMessage(
                $this->localizationService->translate('aiSuite.translation.nothingSelected'),
                ContextualFeedbackSeverity::WARNING
            );

            return new JsonResponse([]);
        }

        if ($isWholePageTranslation && empty($params['uidList'])) {
            $pageMetadata = $this->metadataService->collectPageMetadataFields((int) $params['pageId']);
            if (empty($pageMetadata)) {
                $this->logger?->warning('Whole page translation: no content elements and no page metadata found', [
                    'pageId' => $params['pageId'],
                    'srcLanguageId' => $params['srcLanguageId'],
                    'destLanguageId' => $params['destLanguageId'],
                ]);
                $this->addFlashMessage(
                    $this->localizationService->translate('aiSuite.translation.wholePageNoContentElements'),
                    ContextualFeedbackSeverity::WARNING
                );

                return new JsonResponse([]);
            }
        }

        $this->process($params, $isWholePageTranslation);

        return new JsonResponse([]);
    }

    /**
     * Return source language ID from source language string.
     */
    public function getSourceLanguageId(string $srcLanguage): int
    {
        $langParam = explode('-', $srcLanguage);
        if (count($langParam) > 1) {
            return (int) $langParam[1];
        }

        return (int) $langParam[0];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    protected function enhanceLocalizationSummary(array $payload, ServerRequestInterface $request): array
    {
        $params = $request->getQueryParams();

        if (!isset($params['pageId'], $params['languageId'])) {
            return $payload;
        }

        $pageId = (int) $params['pageId'];
        $srcLanguageId = (int) $params['languageId'];
        $destLanguageId = (int) $params['destLanguageId'];

        try {
            $payload['pageMetadata'] = $this->metadataService->getPageMetadataForTranslation($pageId);
            $payload['pageTranslationNecessary'] = !$this->pagesRepository->checkPageTranslationExists($pageId, $destLanguageId);
        } catch (\Exception $e) {
            $payload['pageTranslationNecessary'] = false;
        }

        return $payload;
    }

    /**
     * Processes the localization actions.
     *
     * @param array<string, mixed> $params
     */
    protected function process($params, bool $wholePageMode = false): void
    {
        $destLanguageId = (int) $params['destLanguageId'];
        $srcLanguageId = (int) $params['srcLanguageId'];
        $pageId = (int) $params['pageId'];

        $cmd = [];

        if ($wholePageMode && !$this->pagesRepository->checkPageTranslationExists($pageId, $destLanguageId)) {
            $cmd['pages'][$pageId] = ['localize' => $destLanguageId];
        }

        $cmd['tt_content'] = [];

        if (isset($params['uidList']) && is_array($params['uidList'])) {
            foreach ($params['uidList'] as $currentUid) {
                if (
                    $params['action'] === static::ACTION_LOCALIZE
                    || $params['action'] === static::ACTION_LOCALIZE_OPEN_AI
                    || $params['action'] === static::ACTION_LOCALIZE_ANTHROPIC
                    || $params['action'] === static::ACTION_LOCALIZE_GOOGLE_TRANSLATE
                    || $params['action'] === static::ACTION_LOCALIZE_DEEPL
                    || $params['action'] === static::ACTION_LOCALIZE_AISUITETEXTULTIMATE
                    || $params['action'] === static::ACTION_LOCALIZE_MITTWALDMINISTRAL14B
                    || $this->isOwnModelAction($params['action'], 'localize')
                ) {
                    $cmd['tt_content'][$currentUid] = [
                        'localize' => $destLanguageId,
                    ];

                    if ($params['action'] === static::ACTION_LOCALIZE_OPEN_AI
                        || $params['action'] === static::ACTION_LOCALIZE_ANTHROPIC
                        || $params['action'] === static::ACTION_LOCALIZE_GOOGLE_TRANSLATE
                        || $params['action'] === static::ACTION_LOCALIZE_DEEPL
                        || $params['action'] === static::ACTION_LOCALIZE_AISUITETEXTULTIMATE
                        || $params['action'] === static::ACTION_LOCALIZE_MITTWALDMINISTRAL14B
                        || $this->isOwnModelAction($params['action'], 'localize')
                    ) {
                        $siteService = GeneralUtility::makeInstance(SiteService::class);
                        $cmd['localization'][0]['aiSuite']['translateAi'] = str_replace('localize', '', $params['action']);
                        $cmd['localization'][0]['aiSuite']['srcLangIsoCode'] = $siteService->getIsoCodeByLanguageId($srcLanguageId, $pageId);
                        $cmd['localization'][0]['aiSuite']['destLangIsoCode'] = $siteService->getIsoCodeByLanguageId($destLanguageId, $pageId);
                        $cmd['localization'][0]['aiSuite']['destLangId'] = $destLanguageId;
                        $cmd['localization'][0]['aiSuite']['srcLangId'] = $srcLanguageId;
                        $cmd['localization'][0]['aiSuite']['uuid'] = $params['uuid'];
                        $cmd['localization'][0]['aiSuite']['rootPageId'] = $siteService->getSiteRootPageId($pageId);
                        $cmd['localization'][0]['aiSuite']['pageId'] = $pageId;
                    }
                } else {
                    $cmd['tt_content'][$currentUid] = [
                        'copyToLanguage' => $destLanguageId,
                    ];
                    if ($params['action'] === static::ACTION_COPY_OPEN_AI
                        || $params['action'] === static::ACTION_COPY_ANTHROPIC
                        || $params['action'] === static::ACTION_COPY_GOOGLE_TRANSLATE
                        || $params['action'] === static::ACTION_COPY_DEEPL
                        || $params['action'] === static::ACTION_COPY_AISUITETEXTULTIMATE
                        || $params['action'] === static::ACTION_COPY_MITTWALDMINISTRAL14B
                        || $this->isOwnModelAction($params['action'], 'copyFromLanguage')
                    ) {
                        $siteService = GeneralUtility::makeInstance(SiteService::class);
                        $cmd['localization'][0]['aiSuite']['translateAi'] = str_replace('copyFromLanguage', '', $params['action']);
                        $cmd['localization'][0]['aiSuite']['srcLangIsoCode'] = $siteService->getIsoCodeByLanguageId($srcLanguageId, $pageId);
                        $cmd['localization'][0]['aiSuite']['destLangIsoCode'] = $siteService->getIsoCodeByLanguageId($destLanguageId, $pageId);
                        $cmd['localization'][0]['aiSuite']['destLangId'] = $destLanguageId;
                        $cmd['localization'][0]['aiSuite']['srcLangId'] = $srcLanguageId;
                        $cmd['localization'][0]['aiSuite']['uuid'] = $params['uuid'];
                        $cmd['localization'][0]['aiSuite']['rootPageId'] = $siteService->getSiteRootPageId($pageId);
                        $cmd['localization'][0]['aiSuite']['pageId'] = $pageId;
                    }
                }
            }
        }

        if ($wholePageMode && !isset($cmd['localization'][0]['aiSuite']) && $this->isAiLocalizeAction($params['action'])) {
            $siteService = GeneralUtility::makeInstance(SiteService::class);
            $cmd['localization'][0]['aiSuite'] = [
                'translateAi' => str_replace('localize', '', $params['action']),
                'srcLangIsoCode' => $siteService->getIsoCodeByLanguageId($srcLanguageId, $pageId),
                'destLangIsoCode' => $siteService->getIsoCodeByLanguageId($destLanguageId, $pageId),
                'destLangId' => $destLanguageId,
                'srcLangId' => $srcLanguageId,
                'uuid' => $params['uuid'] ?? '',
                'rootPageId' => $siteService->getSiteRootPageId($pageId),
                'pageId' => $pageId,
            ];
        }

        if ($wholePageMode && isset($cmd['localization'][0]['aiSuite'])) {
            $cmd['localization'][0]['aiSuite']['wholePageMode'] = true;
        }

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], $cmd);
        $dataHandler->process_cmdmap();

        $unprocessedRecords = $this->findUnprocessedRecords($cmd, $dataHandler);
        if ([] !== $unprocessedRecords) {
            $this->logger?->error('Content element localization failed', [
                'pageId' => $pageId,
                'srcLanguageId' => $srcLanguageId,
                'destLanguageId' => $destLanguageId,
                'unprocessedRecords' => $unprocessedRecords,
                'errors' => $dataHandler->errorLog,
            ]);
            $this->addFlashMessage(
                $this->localizationService->translate('aiSuite.translation.contentElementLocalizationFailed'),
                ContextualFeedbackSeverity::ERROR
            );
        } elseif ([] !== $dataHandler->errorLog) {
            $this->logger?->warning('DataHandler reported problems while localizing', [
                'pageId' => $pageId,
                'srcLanguageId' => $srcLanguageId,
                'destLanguageId' => $destLanguageId,
                'errors' => $dataHandler->errorLog,
            ]);
        }
    }

    /**
     * @param array<string, array<int|string, mixed>> $cmd
     *
     * @return array<string, list<int|string>>
     */
    protected function findUnprocessedRecords(array $cmd, DataHandler $dataHandler): array
    {
        $unprocessedRecords = [];
        foreach (['pages', 'tt_content'] as $table) {
            foreach (array_keys($cmd[$table] ?? []) as $uid) {
                if (!isset($dataHandler->copyMappingArray_merged[$table][$uid])) {
                    $unprocessedRecords[$table][] = $uid;
                }
            }
        }

        return $unprocessedRecords;
    }

    protected function isWholePageTranslationAction(string $action): bool
    {
        return in_array($action, [
            self::ACTION_LOCALIZE_WHOLE_PAGE_OPEN_AI,
            self::ACTION_LOCALIZE_WHOLE_PAGE_ANTHROPIC,
            self::ACTION_LOCALIZE_WHOLE_PAGE_GOOGLE_TRANSLATE,
            self::ACTION_LOCALIZE_WHOLE_PAGE_DEEPL,
            self::ACTION_LOCALIZE_WHOLE_PAGE_AISUITETEXTULTIMATE,
            self::ACTION_LOCALIZE_WHOLE_PAGE_MITTWALDMINISTRAL14B,
        ]) || $this->isOwnModelAction($action, 'localizeWholePage');
    }

    protected function isAiLocalizeAction(string $action): bool
    {
        return in_array($action, [
            self::ACTION_LOCALIZE_OPEN_AI,
            self::ACTION_LOCALIZE_ANTHROPIC,
            self::ACTION_LOCALIZE_GOOGLE_TRANSLATE,
            self::ACTION_LOCALIZE_DEEPL,
            self::ACTION_LOCALIZE_AISUITETEXTULTIMATE,
            self::ACTION_LOCALIZE_MITTWALDMINISTRAL14B,
        ]) || $this->isOwnModelAction($action, 'localize');
    }

    protected function isOwnModelAction(string $action, string $prefix): bool
    {
        if (!str_starts_with($action, $prefix)) {
            return false;
        }
        $parsed = ByomIdentifierUtility::parse(substr($action, \strlen($prefix)));

        return null !== $parsed && ByomIdentifierUtility::TEXT === $parsed[0];
    }

    protected function addFlashMessage(string $message, ContextualFeedbackSeverity $severity): void
    {
        $flashMessage = GeneralUtility::makeInstance(
            FlashMessage::class,
            $message,
            '',
            $severity,
            true
        );
        GeneralUtility::makeInstance(FlashMessageService::class)
            ->getMessageQueueByIdentifier()
            ->addMessage($flashMessage)
        ;
    }
}
