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

use AutoDudes\AiSuite\Enumeration\GenerationLibraryEnumeration;
use AutoDudes\AiSuite\Factory\SettingsFactory;
use AutoDudes\AiSuite\Onboarding\ExtensionSettingsWriter;
use AutoDudes\AiSuite\Service\AiSuiteContext;
use AutoDudes\AiSuite\Service\LibraryService;
use AutoDudes\AiSuite\Service\SendRequestService;
use AutoDudes\AiSuite\Service\SettingsConfirmationService;
use AutoDudes\AiSuite\Service\SettingsService;
use AutoDudes\AiSuite\Service\TranslationService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Exception;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

#[AsController]
class SettingsController extends AbstractBackendController
{
    private const KIND_AUDIT = 'audit';
    private const KIND_VISION = 'vision';
    private const KIND_TEXT = 'text';

    /**
     * @var array<string, array{string, string, string}>
     */
    private const MODEL_SETTINGS = [
        'auditDefaultTextModel' => [GenerationLibraryEnumeration::METADATA, 'createMetadata', self::KIND_AUDIT],
        'metadataAutogenerateModel' => [GenerationLibraryEnumeration::METADATA, 'createMetadata', self::KIND_VISION],
        'autoTranslateModel' => [GenerationLibraryEnumeration::TRANSLATE, 'translate', self::KIND_TEXT],
        'easyLanguageLibrary' => [GenerationLibraryEnumeration::RTE_CONTENT, 'editContent', self::KIND_TEXT],
    ];

    public function __construct(
        ModuleTemplateFactory $moduleTemplateFactory,
        UriBuilder $uriBuilder,
        PageRenderer $pageRenderer,
        FlashMessageService $flashMessageService,
        SendRequestService $requestService,
        TranslationService $translationService,
        EventDispatcher $eventDispatcher,
        AiSuiteContext $aiSuiteContext,
        protected readonly ExtensionConfiguration $extensionConfiguration,
        protected readonly SettingsFactory $settingsFactory,
        protected readonly SettingsService $settingsService,
        protected readonly ExtensionSettingsWriter $settingsWriter,
        protected readonly SettingsConfirmationService $settingsConfirmation,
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

    /**
     * @throws Exception
     * @throws ExtensionConfigurationPathDoesNotExistException
     * @throws ExtensionConfigurationExtensionNotConfiguredException
     * @throws RouteNotFoundException
     */
    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $routeIdentifier = $request->getAttribute('route')?->getOption('_identifier') ?? '';
        if ('ai_suite_settings_save' === $routeIdentifier) {
            return $this->saveAction($request);
        }

        return $this->indexAction($request);
    }

    /**
     * @throws ExtensionConfigurationPathDoesNotExistException
     * @throws ExtensionConfigurationExtensionNotConfiguredException
     * @throws RouteNotFoundException
     */
    public function indexAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->initialize($request);

        $definitions = $this->settingsFactory->parseExtConfTemplate();
        $extConf = $this->extensionConfiguration->get('ai_suite');
        $isAdmin = $this->isAdmin();
        $settings = $this->decorateModelSettings($this->settingsService->buildSettingsForView($definitions, $extConf, $isAdmin));

        $this->view->assignMultiple([
            'settings' => $settings,
            'adminOnlyFieldsLocked' => !$isAdmin,
            'categories' => $this->settingsService->buildCategoryTree($definitions, $settings),
            'currentAction' => 'settings',
        ]);

        return $this->view->renderResponse('Settings/Overview');
    }

    /**
     * @throws Exception
     * @throws ExtensionConfigurationPathDoesNotExistException
     * @throws ExtensionConfigurationExtensionNotConfiguredException
     * @throws RouteNotFoundException
     */
    public function saveAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = (array) ($request->getParsedBody() ?? []);
        $submittedSettings = (array) ($body['settings'] ?? []);

        $definitions = $this->settingsFactory->parseExtConfTemplate();
        $storedConf = $this->settingsWriter->readStored('ai_suite');
        $newConf = [];
        $isAdmin = $this->isAdmin();

        foreach ($definitions as $key => $definition) {
            $formKey = str_replace('.', '_', $key);

            if (!$isAdmin && $this->settingsService->isAdminOnlyField($key)) {
                $current = $this->settingsService->getNestedValue($storedConf, $key);
                $this->settingsService->setNestedValue($newConf, $key, '' !== $current ? $current : ($definition['default'] ?? ''));

                continue;
            }

            if ($this->settingsService->isMaskedField($key)) {
                $submittedValue = $submittedSettings[$formKey] ?? '';
                if (SettingsService::MASK_PLACEHOLDER === $submittedValue) {
                    $this->settingsService->setNestedValue($newConf, $key, $this->settingsService->getNestedValue($storedConf, $key));

                    continue;
                }
            }

            if ('boolean' === $definition['type']) {
                $this->settingsService->setNestedValue($newConf, $key, isset($submittedSettings[$formKey]) ? '1' : '0');
            } else {
                $this->settingsService->setNestedValue($newConf, $key, $submittedSettings[$formKey] ?? ($definition['default'] ?? ''));
            }
        }

        if (!SendRequestService::isHttpsUrl((string) ($newConf['aiSuiteServer'] ?? ''))) {
            $this->flashMessageService->getMessageQueueByIdentifier('ai_suite.template.flashMessages')->enqueue(new FlashMessage(
                $this->aiSuiteContext->localizationService->translate('aiSuite.error.serverNotHttpsNotSaved'),
                '',
                ContextualFeedbackSeverity::ERROR,
            ));

            return $this->indexAction($request);
        }
        $this->settingsConfirmation->requireFor($request, $this->changedKeys($definitions, $newConf, $submittedSettings, $isAdmin));

        try {
            $this->extensionConfiguration->set('ai_suite', $newConf);

            $flashMessage = new FlashMessage(
                $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.settings.saveSuccess'),
                '',
                ContextualFeedbackSeverity::OK,
            );
        } catch (\Exception) {
            $flashMessage = new FlashMessage(
                $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.settings.saveError'),
                '',
                ContextualFeedbackSeverity::ERROR,
            );
        }

        $this->flashMessageService->getMessageQueueByIdentifier('ai_suite.template.flashMessages')->enqueue($flashMessage);

        return $this->indexAction($request);
    }

    protected function isAdmin(): bool
    {
        return true === $this->aiSuiteContext->backendUserService->getBackendUser()?->isAdmin();
    }

    /**
     * @param array<string, array<string, mixed>> $settings
     *
     * @return array<string, array<string, mixed>>
     */
    protected function decorateModelSettings(array $settings): array
    {
        $librariesByRequest = [];
        foreach (self::MODEL_SETTINGS as $key => [$libraryType, $targetEndpoint, $kind]) {
            if (!isset($settings[$key])) {
                continue;
            }
            $requestKey = $libraryType.'|'.$targetEndpoint;
            if (!array_key_exists($requestKey, $librariesByRequest)) {
                $librariesByRequest[$requestKey] = $this->textLibraries($libraryType, $targetEndpoint);
            }
            $libraries = $this->aiSuiteContext->libraryService->prepareLibraries(array_values(array_filter(
                $librariesByRequest[$requestKey],
                static fn (array $library): bool => match ($kind) {
                    self::KIND_AUDIT => LibraryService::isAuditLibrary($library),
                    self::KIND_VISION => LibraryService::isVisionLibrary($library),
                    default => !LibraryService::isVisionLibrary($library),
                },
            )));
            if ([] === $libraries) {
                continue;
            }

            $current = (string) ($settings[$key]['value'] ?? '');
            $options = self::KIND_AUDIT === $kind
                ? ['' => $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.settings.auditModel.perRun')]
                : [];
            foreach ($libraries as $library) {
                $options[(string) $library['model_identifier']] = (string) ($library['name'] ?? $library['model_identifier']);
            }
            if ('' !== $current && !array_key_exists($current, $options)) {
                $options[$current] = $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.settings.model.unavailable', [$current]);
            }

            $settings[$key]['type'] = 'select';
            $settings[$key]['options'] = $options;
            $settings[$key]['currentValue'] = $current;
        }

        return $settings;
    }

    /**
     * @param array<string, array<string, mixed>> $definitions
     * @param array<string, mixed>                $newConf
     * @param array<string, mixed>                $submittedSettings
     *
     * @return list<string>
     */
    private function changedKeys(array $definitions, array $newConf, array $submittedSettings, bool $isAdmin): array
    {
        $effectiveConf = $this->extensionConfiguration->get('ai_suite');
        $effectiveConf = \is_array($effectiveConf) ? $effectiveConf : [];
        $changed = [];
        foreach ($definitions as $key => $definition) {
            if (!$isAdmin && $this->settingsService->isAdminOnlyField($key)) {
                continue;
            }
            if ($this->settingsService->isMaskedField($key) && SettingsService::MASK_PLACEHOLDER === ($submittedSettings[str_replace('.', '_', $key)] ?? '')) {
                continue;
            }
            $new = $this->settingsService->getNestedValue($newConf, $key);
            $current = $this->settingsService->getNestedValue($effectiveConf, $key);
            $differs = 'boolean' === $definition['type']
                ? (bool) $new !== (bool) $current
                : trim(\is_scalar($new) ? (string) $new : '') !== trim(\is_scalar($current) ? (string) $current : '');
            if ($differs) {
                $changed[] = (string) $key;
            }
        }

        return $changed;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function textLibraries(string $libraryType, string $targetEndpoint): array
    {
        try {
            $librariesAnswer = $this->requestService->sendLibrariesRequest($libraryType, $targetEndpoint, ['text']);
        } catch (\Throwable) {
            return [];
        }
        if ('Error' === $librariesAnswer->getType()) {
            return [];
        }
        $libraries = $librariesAnswer->getResponseData()['textGenerationLibraries'] ?? [];

        return array_values(array_filter(is_array($libraries) ? $libraries : [], 'is_array'));
    }
}
