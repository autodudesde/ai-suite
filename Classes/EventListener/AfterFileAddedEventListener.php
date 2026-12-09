<?php

declare(strict_types=1);

namespace AutoDudes\AiSuite\EventListener;

use AutoDudes\AiSuite\Service\BackendUserService;
use AutoDudes\AiSuite\Service\ImageMimeTypeService;
use AutoDudes\AiSuite\Service\MetadataService;
use AutoDudes\AiSuite\Service\WorkflowProcessingService;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Resource\Event\AfterFileAddedEvent;

#[AsEventListener(
    identifier: 'tx-ai-suite/after-file-added-event-listener',
    event: AfterFileAddedEvent::class,
)]
class AfterFileAddedEventListener
{
    public function __construct(
        private readonly MetadataService $metadataService,
        private readonly BackendUserService $backendUserService,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly WorkflowProcessingService $workflowProcessingService,
        private readonly ImageMimeTypeService $imageMimeTypeService,
    ) {}

    /**
     * @throws ExtensionConfigurationPathDoesNotExistException
     * @throws ExtensionConfigurationExtensionNotConfiguredException
     */
    public function __invoke(AfterFileAddedEvent $event): void
    {
        $file = $event->getFile();

        if (!$this->imageMimeTypeService->isSupported($file->getMimeType())) {
            return;
        }

        if (!$this->backendUserService->canEditFileMetadata($file->getUid())) {
            return;
        }

        $extConf = $this->extensionConfiguration->get('ai_suite');
        if (!(bool) $extConf['metadataAutogenerateAlternative'] && !(bool) $extConf['metadataAutogenerateTitle']) {
            return;
        }
        if ('taskEngine' === $extConf['metadataAutogenerateApproach']) {
            $this->workflowProcessingService->handleMetadaGenerationAfterFileAdded($file, $extConf);
        } else {
            $fileMetadata = $file->getMetaData();
            $fileMetadataUid = (int) $fileMetadata->offsetGet('uid');
            $this->metadataService->generateAndSaveMetadataDirectly($file, $fileMetadataUid, $extConf);
        }
    }
}
