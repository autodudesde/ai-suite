<?php

declare(strict_types=1);

use AutoDudes\AiSuite\Controller\Decorator\ContentElement\NewContentElementController;
use AutoDudes\AiSuite\Controller\Decorator\Page\LocalizationController;
use AutoDudes\AiSuite\FormEngine\FieldControl\AiSeoAbstract;
use AutoDudes\AiSuite\FormEngine\FieldControl\AiSeoMetaDescription;
use AutoDudes\AiSuite\FormEngine\FieldControl\AiSeoOpenGraphDescription;
use AutoDudes\AiSuite\FormEngine\FieldControl\AiSeoOpenGraphTitle;
use AutoDudes\AiSuite\FormEngine\FieldControl\AiSeoPageTitle;
use AutoDudes\AiSuite\FormEngine\FieldControl\AiSeoTwitterDescription;
use AutoDudes\AiSuite\FormEngine\FieldControl\AiSeoTwitterTitle;
use AutoDudes\AiSuite\FormEngine\FieldControl\FileList\AiSysFileAlternative;
use AutoDudes\AiSuite\FormEngine\FieldControl\FileList\AiSysFileDescription;
use AutoDudes\AiSuite\FormEngine\FieldControl\FileList\AiSysFileTitle;
use AutoDudes\AiSuite\FormEngine\FieldControl\News\AiNewsAlternativeTitle;
use AutoDudes\AiSuite\FormEngine\FieldControl\News\AiNewsMetaDescription;
use AutoDudes\AiSuite\FormEngine\FieldControl\SysFileReference\AiSysFileReferenceAlternative;
use AutoDudes\AiSuite\FormEngine\FieldControl\SysFileReference\AiSysFileReferenceTitle;
use AutoDudes\AiSuite\FormEngine\FieldInformation\AiProvenanceInformation;
use AutoDudes\AiSuite\FormEngine\FieldInformation\WorkflowCommandOptionsInformation;
use AutoDudes\AiSuite\Hooks\AutoTranslationHook;
use AutoDudes\AiSuite\Hooks\ByomModelIconHook;
use AutoDudes\AiSuite\Hooks\ByomModelKeyHook;
use AutoDudes\AiSuite\Hooks\CommandMapPostProcessingHook;
use AutoDudes\AiSuite\Hooks\GlobalInstructionHook;
use AutoDudes\AiSuite\Hooks\ProvenanceHook;
use AutoDudes\AiSuite\Hooks\TranslationHook;
use TYPO3\CMS\Backend\RecordList\DatabaseRecordList;
use AutoDudes\AiSuite\Scheduler\WorkflowCommandAdditionalFieldProvider;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Task\ExecuteSchedulableCommandTask;

defined('TYPO3') || exit('Access denied.');

$GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][TYPO3\CMS\Backend\Controller\ContentElement\NewContentElementController::class] = [
    'className' => NewContentElementController::class,
];

if (ExtensionManagementUtility::isLoaded('container')) {
    if (class_exists(B13\Container\Hooks\Datahandler\CommandMapPostProcessingHook::class)) {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][B13\Container\Hooks\Datahandler\CommandMapPostProcessingHook::class] = [
            'className' => CommandMapPostProcessingHook::class,
        ];
    }
}

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410677] = [
    'nodeName' => 'aiSeoMetaDescription',
    'priority' => 30,
    'class' => AiSeoMetaDescription::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410679] = [
    'nodeName' => 'aiSeoPageTitle',
    'priority' => 30,
    'class' => AiSeoPageTitle::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410680] = [
    'nodeName' => 'aiSeoOpenGraphTitle',
    'priority' => 30,
    'class' => AiSeoOpenGraphTitle::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410681] = [
    'nodeName' => 'aiSeoTwitterTitle',
    'priority' => 30,
    'class' => AiSeoTwitterTitle::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410682] = [
    'nodeName' => 'aiSeoOpenGraphDescription',
    'priority' => 30,
    'class' => AiSeoOpenGraphDescription::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410683] = [
    'nodeName' => 'aiSeoTwitterDescription',
    'priority' => 30,
    'class' => AiSeoTwitterDescription::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410686] = [
    'nodeName' => 'aiSeoAbstract',
    'priority' => 30,
    'class' => AiSeoAbstract::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410687] = [
    'nodeName' => 'aiSysFileAlternative',
    'priority' => 30,
    'class' => AiSysFileAlternative::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410688] = [
    'nodeName' => 'aiSysFileTitle',
    'priority' => 30,
    'class' => AiSysFileTitle::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410689] = [
    'nodeName' => 'aiSysFileReferenceAlternative',
    'priority' => 30,
    'class' => AiSysFileReferenceAlternative::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410690] = [
    'nodeName' => 'aiSysFileReferenceTitle',
    'priority' => 30,
    'class' => AiSysFileReferenceTitle::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410691] = [
    'nodeName' => 'aiSysFileDescription',
    'priority' => 30,
    'class' => AiSysFileDescription::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1756800001] = [
    'nodeName' => 'aiProvenanceInformation',
    'priority' => 30,
    'class' => AiProvenanceInformation::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1761134402] = [
    'nodeName' => 'aiSuiteWorkflowCommandOptions',
    'priority' => 30,
    'class' => WorkflowCommandOptionsInformation::class,
];

// TYPO3 v12/v13 only; v14 renders scheduler tasks through FormEngine (Configuration/TCA/Overrides/tx_scheduler_task.php)
if (($GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['scheduler']['tasks'][ExecuteSchedulableCommandTask::class]['additionalFields'] ?? null) === WorkflowCommandAdditionalFieldProvider::DECORATED_PROVIDER) {
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['scheduler']['tasks'][ExecuteSchedulableCommandTask::class]['additionalFields'] = WorkflowCommandAdditionalFieldProvider::class;
}

if (ExtensionManagementUtility::isLoaded('news')) {
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410684] = [
        'nodeName' => 'aiNewsMetaDescription',
        'priority' => 30,
        'class' => AiNewsMetaDescription::class,
    ];

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1676410685] = [
        'nodeName' => 'aiNewsAlternativeTitle',
        'priority' => 30,
        'class' => AiNewsAlternativeTitle::class,
    ];
}

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['ai_suite']
    = GlobalInstructionHook::class;

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['ai_suite_provenance']
    = ProvenanceHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['ai_suite_byom_key']
    = ByomModelKeyHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['ai_suite_byom_icon']
    = ByomModelIconHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['ai_suite_provenance']
    = ProvenanceHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['ai_suite_byom_icon']
    = ByomModelIconHook::class;

try {
    $extensionConfiguration = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('ai_suite');
    $translationFunctionalityEnabled = !array_key_exists('disableTranslationFunctionality', $extensionConfiguration)
        || false === (bool) $extensionConfiguration['disableTranslationFunctionality'];
    if ($translationFunctionalityEnabled) {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][TYPO3\CMS\Backend\Controller\Page\LocalizationController::class] = [
            'className' => LocalizationController::class,
        ];
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][DatabaseRecordList::class] = [
            'className' => AutoDudes\AiSuite\Controller\Decorator\RecordList\DatabaseRecordList::class,
        ];
        $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['ai_suite']
            = TranslationHook::class;

        $autoTranslateOnSaveEnabled = array_key_exists('enableAutoTranslateOnSave', $extensionConfiguration)
            && true === (bool) $extensionConfiguration['enableAutoTranslateOnSave'];
        if ($autoTranslateOnSaveEnabled) {
            $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['ai_suite_auto_translation']
                = AutoTranslationHook::class;
            $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['ai_suite_auto_translation']
                = AutoTranslationHook::class;
        }
        ExtensionManagementUtility::addPageTSConfig(
            'templates.typo3/cms-backend.1720458914000 = autodudes/ai-suite:Resources/Private/'
        );
    }
} catch (Throwable $e) {
    GeneralUtility::makeInstance(LogManager::class)
        ->getLogger(__FILE__)
        ->warning('AI Suite translation hooks were not registered', ['error' => $e->getMessage()])
    ;
}
