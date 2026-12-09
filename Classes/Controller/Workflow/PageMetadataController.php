<?php

declare(strict_types=1);

/*
 *
 * This file is part of the "ai_suite" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 *
 */

namespace AutoDudes\AiSuite\Controller\Workflow;

use AutoDudes\AiSuite\Controller\AbstractBackendController;
use AutoDudes\AiSuite\Controller\Trait\AjaxResponseTrait;
use AutoDudes\AiSuite\Domain\Model\Dto\ProvenanceContext;
use AutoDudes\AiSuite\Domain\Repository\BackgroundTaskRepository;
use AutoDudes\AiSuite\Domain\Repository\PagesRepository;
use AutoDudes\AiSuite\Enumeration\GenerationLibraryEnumeration;
use AutoDudes\AiSuite\Service\AiSuiteContext;
use AutoDudes\AiSuite\Service\CliCommandAvailabilityService;
use AutoDudes\AiSuite\Service\PromptTemplateScopeService;
use AutoDudes\AiSuite\Service\SendRequestService;
use AutoDudes\AiSuite\Service\TaskEngineLinkService;
use AutoDudes\AiSuite\Service\TranslationService;
use AutoDudes\AiSuite\Service\ViewFactoryService;
use AutoDudes\AiSuite\Service\WorkflowProcessingService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\PageRenderer;

#[AsController]
class PageMetadataController extends AbstractBackendController
{
    use AjaxResponseTrait;

    public function __construct(
        ModuleTemplateFactory $moduleTemplateFactory,
        UriBuilder $uriBuilder,
        PageRenderer $pageRenderer,
        FlashMessageService $flashMessageService,
        SendRequestService $requestService,
        TranslationService $translationService,
        EventDispatcher $eventDispatcher,
        AiSuiteContext $aiSuiteContext,
        protected readonly WorkflowProcessingService $workflowProcessingService,
        protected readonly LoggerInterface $logger,
        protected readonly PageRepository $pageRepository,
        protected readonly PagesRepository $pagesRepository,
        protected readonly BackgroundTaskRepository $backgroundTaskRepository,
        protected readonly ViewFactoryService $viewFactoryService,
        protected readonly CliCommandAvailabilityService $cliCommandAvailabilityService,
        protected readonly PromptTemplateScopeService $promptTemplateScopeService,
        protected readonly TaskEngineLinkService $taskEngineLinkService,
    ) {
        parent::__construct(
            $moduleTemplateFactory,
            $uriBuilder,
            $pageRenderer,
            $flashMessageService,
            $requestService,
            $translationService,
            $eventDispatcher,
            $aiSuiteContext,
        );
    }

    public function pagesPrepareExecuteAction(ServerRequestInterface $request): ResponseInterface
    {
        $response = new Response();

        try {
            $librariesAnswer = $this->requestService->sendLibrariesRequest(GenerationLibraryEnumeration::METADATA, 'createMetadata', ['text'], (int) (((array) $request->getParsedBody())['workflowPagesPrepare']['startFromPid'] ?? 0));
            if ('Error' === $librariesAnswer->getType()) {
                return $this->jsonError($response, $librariesAnswer->getResponseData()['message']);
            }
            $textGenerationLibraries = $librariesAnswer->getResponseData()['textGenerationLibraries'];
            $textGenerationLibraries = $this->aiSuiteContext->libraryService->filterNonVisionLibraries($textGenerationLibraries);
            $params['textGenerationLibraries'] = $this->aiSuiteContext->libraryService->prepareLibraries($textGenerationLibraries);
            $params['paidRequestsAvailable'] = $librariesAnswer->getResponseData()['paidRequestsAvailable'];

            $workflowData = ((array) $request->getParsedBody())['workflowPagesPrepare'];
            $pageId = (int) $workflowData['startFromPid'];
            $availableLanguages = $this->aiSuiteContext->siteService->getAvailableLanguages(true, $pageId);
            $currentSysLanguage = $workflowData['sysLanguage'];
            $sysLanguageToUse = $currentSysLanguage;
            $notification = '';
            $this->aiSuiteContext->siteService->updateSelectedSysLanguage($availableLanguages, $sysLanguageToUse, $notification, $currentSysLanguage);

            $workflowData['sysLanguage'] = $sysLanguageToUse;
            $workflowData['showOnlyEmpty'] = (array_key_exists('showOnlyEmpty', $workflowData) && $workflowData['showOnlyEmpty']);
            $workflowData['includeHidden'] = true;
            $foundPageUids = $this->pageRepository->getPageIdsRecursive(
                [(int) $workflowData['startFromPid']],
                (int) $workflowData['depth']
            );
            $foundPageUids = $this->aiSuiteContext->backendUserService->filterPageUidsByEditAccess($foundPageUids);
            $pageMetadataColumns = $this->aiSuiteContext->metadataService->getMetadataColumns();
            $params['column'] = $workflowData['column'];
            $params['columnName'] = $pageMetadataColumns[$workflowData['column']];
            $params['pages'] = $this->pagesRepository->fetchNecessaryPageData($workflowData, array_values($foundPageUids));
            $pagesUids = array_column($params['pages'], 'uid');
            if (count($pagesUids) > 0) {
                $alreadyPendingPages = $this->backgroundTaskRepository->fetchAlreadyPendingEntries($pagesUids, 'pages', $params['column']);

                $params['alreadyPendingPages'] = array_reduce($alreadyPendingPages, function ($carry, $item) {
                    $carry[$item['table_uid']] = $item['status'] ?? 'pending';

                    return $carry;
                }, []);
                $params['taskEngineLinks'] = $this->taskEngineLinkService->buildLinks($alreadyPendingPages, TaskEngineLinkService::FILTER_PAGE);
            }
            $params['globalInstructions'] = $this->aiSuiteContext->globalInstructionService->buildGlobalInstruction('pages', 'metadata', $pageId);
            $params['promptTemplates'] = $this->aiSuiteContext->promptTemplateService->getAllPromptTemplates(
                PromptTemplateScopeService::SCOPE_METADATA,
                $this->promptTemplateScopeService->buildMetadataType('pages', (string) $workflowData['column']),
                (int) (explode('__', (string) $workflowData['sysLanguage'])[1] ?? 0)
            );
            $params['cliExecutionAvailable'] = $this->cliCommandAvailabilityService->isCliExecutionAvailable('page');

            $output = $this->viewFactoryService->renderTemplate(
                $request,
                'PagesPrepareExecute',
                'EXT:ai_suite/Resources/Private/Templates/Ajax/Workflow/',
                $params
            );

            return $this->jsonSuccess($response, [
                'parentUuid' => $this->aiSuiteContext->uuidService->generateUuid(),
                'content' => $output,
                'availableSysLanguages' => $availableLanguages,
                'selectedSysLanguage' => $sysLanguageToUse,
                'notification' => $notification,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Error while pagesPrepareExecuteAction: '.$e->getMessage());

            return $this->jsonError($response, $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.backgroundTask.errorPagesPrepareExecuteAction'));
        }
    }

    public function pagesExecuteAction(ServerRequestInterface $serverRequest): ResponseInterface
    {
        $response = new Response();

        $workflowData = $this->validateParsedBody($serverRequest, 'workflowPagesExecute', $response);
        if ($workflowData instanceof Response) {
            return $workflowData;
        }

        $pages = (array) json_decode((string) $workflowData['pages'], true);
        $guard = $this->aiSuiteContext->workflowSelectionGuard;
        if (!$guard->mayUsePageMetadataColumn((string) ($workflowData['column'] ?? '')) || !$guard->mayEditPages(array_keys($pages))) {
            return $this->jsonError($response, $this->aiSuiteContext->localizationService->translate('aiSuite.error.workflow.selectionNotAllowed'), 403);
        }
        $languageParts = explode('__', $workflowData['sysLanguage']);
        $handledByCli = $this->resolveHandledByCli((bool) ($workflowData['handledByCli'] ?? false), 'page');

        $result = $this->workflowProcessingService->processPageMetadataGeneration(
            $workflowData,
            $pages,
            $languageParts,
            $this->aiSuiteContext->metadataService->fetchPageContent(...),
            handledByCli: $handledByCli,
        );

        $payload = $result['payload'];
        $bulkPayload = $result['bulkPayload'];
        $failedPages = $result['failedPages'];

        $errorMessage = $this->workflowProcessingService->sendWorkflowRequest(
            $payload,
            $bulkPayload,
            $workflowData['parentUuid'],
            'page',
            'metadata',
            $languageParts[0],
            'text',
            $workflowData['textAiModel'],
            $this->requestService,
            $this->backgroundTaskRepository,
            pageId: (int) array_key_first($pages),
        );
        if (null !== $errorMessage) {
            return $this->logError($errorMessage, $response, 503);
        }

        return $this->jsonSuccess($response, [
            'message' => $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.workflow.processing.pages'),
            'failedPages' => $failedPages,
        ]);
    }

    public function pagesUpdateAction(ServerRequestInterface $serverRequest): ResponseInterface
    {
        $response = new Response();

        try {
            $workflowData = ((array) $serverRequest->getParsedBody())['workflowPagesExecute'];
            $pages = json_decode($workflowData['pages'], true);

            $datamap = [];
            foreach ($pages as $pageUid => $pageMetadataFieldValue) {
                $datamap['pages'][$pageUid] = [
                    $workflowData['column'] => $pageMetadataFieldValue,
                ];
            }
            // Named explicitly: refineModel() has no answer to read the model from in this request
            $this->aiSuiteContext->provenanceCapture->begin(
                ProvenanceContext::generated(
                    ProvenanceContext::FEATURE_METADATA,
                    (string) ($workflowData['textAiModel'] ?? ''),
                )
            );

            try {
                $this->executeDataHandler($datamap);
            } finally {
                $this->aiSuiteContext->provenanceCapture->end();
            }

            return $this->jsonSuccess($response);
        } catch (\Throwable $e) {
            $this->logger->error($e->getMessage());

            return $this->jsonError($response, $this->aiSuiteContext->localizationService->translate('aiSuite.notification.generation.pageUpdateError'));
        }
    }
}
