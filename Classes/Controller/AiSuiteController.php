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

namespace AutoDudes\AiSuite\Controller;

use AutoDudes\AiSuite\Controller\Trait\AjaxResponseTrait;
use AutoDudes\AiSuite\Domain\Repository\RequestsRepository;
use AutoDudes\AiSuite\Factory\SettingsFactory;
use AutoDudes\AiSuite\Onboarding\OnboardingConnection;
use AutoDudes\AiSuite\Onboarding\OnboardingProgress;
use AutoDudes\AiSuite\Onboarding\OnboardingStepCollector;
use AutoDudes\AiSuite\Service\AiSuiteContext;
use AutoDudes\AiSuite\Service\SendRequestService;
use AutoDudes\AiSuite\Service\TranslationService;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

#[AsController]
class AiSuiteController extends AbstractBackendController
{
    use AjaxResponseTrait;

    /** @var array<string, mixed> */
    protected array $extConf;

    public function __construct(
        ModuleTemplateFactory $moduleTemplateFactory,
        UriBuilder $uriBuilder,
        PageRenderer $pageRenderer,
        FlashMessageService $flashMessageService,
        SendRequestService $requestService,
        TranslationService $translationService,
        EventDispatcher $eventDispatcher,
        AiSuiteContext $aiSuiteContext,
        protected readonly RequestsRepository $requestsRepository,
        protected readonly SettingsFactory $settingsFactory,
        protected readonly LoggerInterface $logger,
        protected readonly OnboardingStepCollector $onboardingStepCollector,
        protected readonly OnboardingProgress $onboardingProgress,
        protected readonly OnboardingConnection $onboardingConnection,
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
        $this->extConf = $this->settingsFactory->mergeExtConfAndUserGroupSettings();
    }

    /**
     * @throws RouteNotFoundException
     * @throws PropagateResponseException
     */
    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $this->initialize($request);
        $this->aiSuiteContext->sessionService->handleRedirectBySessionRoute([
            'ai_suite_workflow_pages_prepare',
            'ai_suite_workflow_filereferences_prepare',
            'ai_suite_workflow_pages_translation_prepare',
            'ai_suite_global_instructions',
            'ai_suite_prompt_manage_customprompttemplates',
        ]);

        return $this->dashboardAction();
    }

    public function dashboardAction(): ResponseInterface
    {
        try {
            if (empty($this->extConf['aiSuiteApiKey'])) {
                $this->requestsRepository->deleteRequests();
                $this->view->addFlashMessage(
                    $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.missingAiSuiteApiKey.message'),
                    $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.missingAiSuiteApiKey.title'),
                    ContextualFeedbackSeverity::NOTICE
                );
            }
            $state = $this->onboardingConnection->remember($this->requestService->sendDataRequest('getRequestsState'));
            $freeRequests = -1;
            $paidRequests = -1;
            $aboRequests = -1;
            $modelType = '-';
            if ($state['ok']) {
                $freeRequests = $state['data']['free_requests'] ?? -1;
                $paidRequests = $state['data']['paid_requests'] ?? -1;
                $aboRequests = $state['data']['abo_requests'] ?? -1;
                $modelType = $state['data']['model_type'] ?? '';
                $this->requestsRepository->setRequests($freeRequests, $paidRequests, $aboRequests, $modelType, $this->extConf['aiSuiteApiKey']);
            } else {
                $this->requestsRepository->deleteRequests($this->extConf['aiSuiteApiKey']);
                $this->view->addFlashMessage(
                    $state['message'],
                    $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.warningFetchingCreditsState.title'),
                    ContextualFeedbackSeverity::WARNING
                );
            }
            $backendUserService = $this->aiSuiteContext->backendUserService;
            $this->view->assignMultiple([
                'paidRequests' => $paidRequests,
                'aboRequests' => (int) $modelType - $aboRequests.' / '.$modelType,
                'modelType' => $modelType,
                'cardPermissions' => [
                    'globalSettingsSection' => $backendUserService->checkPermissions('tx_aisuite_features:enable_global_settings'),
                    'workflowSection' => $backendUserService->checkPermissions('tx_aisuite_features:enable_massaction_generation'),
                    'backgroundTaskSection' => $backendUserService->checkPermissions('tx_aisuite_features:enable_background_task_handling'),
                    'manageGlobalInstructions' => $backendUserService->checkPermissions('tx_aisuite_features:enable_global_instructions_button'),
                    'managePromptTemplates' => $backendUserService->checkPermissions('tx_aisuite_features:enable_prompt_template_button'),
                    'createPagetree' => $backendUserService->checkPermissions('tx_aisuite_features:enable_pages_generation'),
                    'agencySection' => $backendUserService->checkPermissions('tx_aisuite_features:enable_agency'),
                    'auditSection' => $backendUserService->checkPermissions('tx_aisuite_features:enable_audit'),
                    'statisticsSection' => $backendUserService->checkPermissions('tx_aisuite_features:enable_statistics'),
                    'provenanceSection' => $backendUserService->checkPermissions('tx_aisuite_features:enable_provenance_overview'),
                ],
                // Not built in the template: the backend URI ViewHelpers differ between the supported majors
                'aboutUri' => (string) $this->uriBuilder->buildUriFromRoute('web_aisuite.about'),
            ]);
            BackendUtility::setUpdateSignal('updateTopbar');
            if ($backendUserService->getBackendUser()?->isAdmin() ?? false) {
                $this->assignOnboarding();
            }
        } catch (\Throwable $e) {
            $this->logger->error($e->getMessage());
            $this->view->addFlashMessage(
                $e->getMessage(),
                $this->aiSuiteContext->localizationService->translate('aiSuite.error.default.title'),
                ContextualFeedbackSeverity::ERROR
            );
        }

        return $this->view->renderResponse('AiSuite/Dashboard');
    }

    public function getStatusAction(ServerRequestInterface $request): ResponseInterface
    {
        $response = new Response();

        $backendUser = $this->aiSuiteContext->backendUserService->getBackendUser();
        $lang = $backendUser?->user['lang'] ?? 'default';
        if ('default' === $lang || '' === $lang) {
            $langIsoCode = 'en';
        } else {
            $langIsoCode = $lang;
        }

        $answer = $this->requestService->sendDataRequest(
            'requestStatusUpdate',
            [
                'uuid' => ((array) $request->getParsedBody())['uuid'],
            ],
            '',
            $langIsoCode,
        );
        if ('Error' === $answer->getType()) {
            $this->logError($answer->getResponseData()['message'], $response, 503);

            return $response;
        }
        $response->getBody()->write(
            (string) json_encode(
                [
                    'success' => true,
                    'output' => $answer->getResponseData()['status'],
                ]
            )
        );

        return $response;
    }

    private function assignOnboarding(): void
    {
        try {
            $steps = $this->onboardingStepCollector->steps();
            $done = \count(array_filter($steps, fn ($step): bool => OnboardingProgress::DONE === $this->onboardingProgress->status($step)));
        } catch (DbalException $e) {
            $this->logger->warning('The setup card is left out until the database schema of the AI Suite is up to date', ['exception' => $e->getMessage()]);

            return;
        }
        $this->view->assign('onboarding', [
            'uri' => (string) $this->uriBuilder->buildUriFromRoute(OnboardingController::ROUTE),
            'done' => $done,
            'total' => \count($steps),
            'complete' => $done === \count($steps),
        ]);
    }
}
