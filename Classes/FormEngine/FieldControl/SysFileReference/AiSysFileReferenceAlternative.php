<?php

declare(strict_types=1);

namespace AutoDudes\AiSuite\FormEngine\FieldControl\SysFileReference;

use AutoDudes\AiSuite\Service\BackendUserService;
use AutoDudes\AiSuite\Service\ImageMimeTypeService;
use AutoDudes\AiSuite\Service\LocalizationService;
use AutoDudes\AiSuite\Service\SiteService;
use AutoDudes\AiSuite\Service\WorkflowViewService;
use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class AiSysFileReferenceAlternative extends AbstractNode
{
    /**
     * @return array<string, mixed>
     */
    public function render(): array
    {
        if (!GeneralUtility::makeInstance(BackendUserService::class)->checkPermissions('tx_aisuite_features:enable_metadata_generation')) {
            return [];
        }

        try {
            $siteService = GeneralUtility::makeInstance(SiteService::class);
            if (!isset($this->data['parentPageRow']['uid'])) {
                return [];
            }
            $sysFileId = (int) ($this->data['databaseRow']['uid_local'][0]['uid'] ?? 0);
            if ($sysFileId <= 0) {
                return [];
            }
            $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObject($sysFileId);
            if (!GeneralUtility::makeInstance(ImageMimeTypeService::class)->isSupported($file->getMimeType())) {
                return [];
            }
            $pageUid = (int) $this->data['parentPageRow']['uid'];
            if (isset($this->data['parentPageRow']['l10n_parent'][0]) && (int) $this->data['parentPageRow']['l10n_parent'][0] > 0) {
                $pageUid = (int) $this->data['parentPageRow']['l10n_parent'][0];
            }
            $folderCombinedIdentifier = GeneralUtility::makeInstance(WorkflowViewService::class)->getFolderCombinedIdentifier($sysFileId);
            $langIsoCode = $siteService->getIsoCodeByLanguageId((int) $this->data['databaseRow']['sys_language_uid'], $pageUid);
        } catch (\Throwable $e) {
            return [];
        }

        return [
            'iconIdentifier' => 'actions-document-synchronize',
            'title' => GeneralUtility::makeInstance(LocalizationService::class)->translate('LLL:EXT:ai_suite/Resources/Private/Language/locallang.xlf:aiSuite.generation.alternativeSuggestions'),
            'linkAttributes' => [
                'id' => 'alternative_generation',
                'data-sys-file-id' => $sysFileId,
                'class' => 'ai-suite-suggestions-generation-btn',
                'data-id' => $this->data['databaseRow']['uid'],
                'data-lang-iso-code' => $langIsoCode,
                'data-table' => $this->data['tableName'],
                'data-field-name' => 'alternative',
                'data-field-label' => 'Alternative',
                'data-target-folder' => $folderCombinedIdentifier,
            ],
            'javaScriptModules' => [
                JavaScriptModuleInstruction::create('@autodudes/ai-suite/metadata/generate-suggestions.js'),
            ],
        ];
    }
}
