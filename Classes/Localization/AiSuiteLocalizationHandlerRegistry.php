<?php

declare(strict_types=1);

namespace AutoDudes\AiSuite\Localization;

use AutoDudes\AiSuite\Domain\Repository\PagesRepository;
use AutoDudes\AiSuite\Enumeration\GenerationLibraryEnumeration;
use AutoDudes\AiSuite\Localization\Handler\DynamicAiLocalizationHandler;
use AutoDudes\AiSuite\Localization\Handler\NoModelsAvailableHandler;
use AutoDudes\AiSuite\Service\BackendUserService;
use AutoDudes\AiSuite\Service\ByomIconService;
use AutoDudes\AiSuite\Service\ByomModelService;
use AutoDudes\AiSuite\Service\LibraryService;
use AutoDudes\AiSuite\Service\LocalizationService;
use AutoDudes\AiSuite\Service\SendRequestService;
use AutoDudes\AiSuite\Service\SiteService;
use AutoDudes\AiSuite\Utility\ByomIdentifierUtility;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Localization\LocalizationHandlerInterface;
use TYPO3\CMS\Backend\Localization\LocalizationHandlerRegistry;
use TYPO3\CMS\Backend\Localization\LocalizationInstructions;
use TYPO3\CMS\Core\Imaging\IconRegistry;

class AiSuiteLocalizationHandlerRegistry extends LocalizationHandlerRegistry
{
    /** @var array<string, array<string, LocalizationHandlerInterface>> */
    private array $dynamicHandlers = [];

    public function __construct(
        private readonly LocalizationHandlerRegistry $inner,
        private readonly SendRequestService $sendRequestService,
        private readonly BackendUserService $backendUserService,
        private readonly SiteService $siteService,
        private readonly PagesRepository $pagesRepository,
        private readonly LocalizationService $localizationService,
        private readonly LoggerInterface $logger,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly IconRegistry $iconRegistry,
        private readonly ByomModelService $byomModelService,
    ) {
        parent::__construct([], $this->eventDispatcher);
    }

    public function getAvailableHandlers(LocalizationInstructions $instructions): array
    {
        $coreHandlers = $this->inner->getAvailableHandlers($instructions);

        $dynamicHandlers = $this->getDynamicHandlers($this->byomModelService->scopePageOf($instructions->mainRecordType, $instructions->recordUid));
        $availableDynamic = [];
        foreach ($dynamicHandlers as $handler) {
            if ($handler->isAvailable($instructions)) {
                $availableDynamic[$handler->getIdentifier()] = $handler;
            }
        }

        if (empty($availableDynamic)) {
            $noModelsHandler = new NoModelsAvailableHandler();
            $availableDynamic[$noModelsHandler->getIdentifier()] = $noModelsHandler;
        }

        return array_merge($coreHandlers, $availableDynamic);
    }

    public function hasHandler(string $identifier): bool
    {
        if (isset($this->getDynamicHandlers(null)[$identifier])) {
            return true;
        }

        if ('ai-suite-no-models' === $identifier) {
            return true;
        }

        return $this->inner->hasHandler($identifier);
    }

    public function getHandler(string $identifier): LocalizationHandlerInterface
    {
        $dynamicHandlers = $this->getDynamicHandlers(null);
        if (isset($dynamicHandlers[$identifier])) {
            return $dynamicHandlers[$identifier];
        }

        if ('ai-suite-no-models' === $identifier) {
            return new NoModelsAvailableHandler();
        }

        return $this->inner->getHandler($identifier);
    }

    /**
     * @return array<string, LocalizationHandlerInterface>
     */
    private function getDynamicHandlers(?int $pageId): array
    {
        $cacheKey = null === $pageId ? 'all' : 'page-'.$pageId;
        if (isset($this->dynamicHandlers[$cacheKey])) {
            return $this->dynamicHandlers[$cacheKey];
        }

        $handlers = [];

        try {
            $librariesAnswer = $this->sendRequestService->sendLibrariesRequest(
                GenerationLibraryEnumeration::TRANSLATE,
                'translate',
                ['text'],
                $pageId,
            );

            if ('Error' === $librariesAnswer->getType()) {
                $this->logger->warning('Could not fetch AI Suite translation libraries for localization handlers');

                return $this->dynamicHandlers[$cacheKey] = $handlers;
            }

            $libraries = $librariesAnswer->getResponseData()['textGenerationLibraries'] ?? [];

            foreach ($libraries as $library) {
                $identifier = $library['model_identifier'] ?? '';
                if ('' === $identifier || LibraryService::isVisionLibrary($library)) {
                    continue;
                }

                $handlers[$identifier] = new DynamicAiLocalizationHandler(
                    $this->siteService,
                    $this->backendUserService,
                    $this->pagesRepository,
                    $this->localizationService,
                    $this->logger,
                    $identifier,
                    $library['name'] ?? $identifier,
                    $library['info'] ? strip_tags($library['info']) : '',
                    ByomIdentifierUtility::isByom($identifier) ? ByomIconService::iconIdentifier($identifier, $this->iconRegistry) : 'tx-aisuite-model-'.$identifier
                );
            }
        } catch (\Throwable $e) {
            $this->logger->error('Error fetching AI Suite translation libraries: '.$e->getMessage());
        }

        return $this->dynamicHandlers[$cacheKey] = $handlers;
    }
}
