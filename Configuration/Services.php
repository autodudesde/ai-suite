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

use AutoDudes\AiSuite\Controller\Ajax\CliOverviewAjaxController;
use AutoDudes\AiSuite\Controller\Ajax\CreditsAjaxController;
use AutoDudes\AiSuite\Controller\Ajax\PageInfoAjaxController;
use AutoDudes\AiSuite\Controller\CliOverviewController;
use AutoDudes\AiSuite\Controller\Decorator\RecordList\DatabaseRecordList;
use AutoDudes\AiSuite\Domain\Repository\PagesRepository;
use AutoDudes\AiSuite\Hooks\AutoTranslationHook;
use AutoDudes\AiSuite\Hooks\ProvenanceHook;
use AutoDudes\AiSuite\Hooks\TranslationHook;
use AutoDudes\AiSuite\Localization\AiSuiteLocalizationHandlerRegistry;
use AutoDudes\AiSuite\Preview\ProvenancePreviewRenderer;
use AutoDudes\AiSuite\Providers\PagesContextMenuProvider;
use AutoDudes\AiSuite\Service\ImageMimeTypeService;
use AutoDudes\AiSuite\Service\MetadataService;
use AutoDudes\AiSuite\Service\MultiLanguageTranslationService;
use AutoDudes\AiSuite\Service\ProvenanceCaptureService;
use AutoDudes\AiSuite\Service\ProvenanceService;
use AutoDudes\AiSuite\Service\SendRequestService;
use AutoDudes\AiSuite\Service\TranslationService;
use AutoDudes\AiSuite\Tca\ByomBookingItemsProcFunc;
use AutoDudes\AiSuite\Tca\PromptTemplateTypeItemsProcFunc;
use AutoDudes\AiSuite\Tca\ScopeItemsProcFunc;
use AutoDudes\AiSuite\Widgets\Provider\AuditScoreDistributionDataProvider;
use B13\Container\Service\RecordLocalizeSummaryModifier;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ReferenceConfigurator;
use TYPO3\CMS\Backend\Localization\LocalizationHandlerRegistry;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface;
use TYPO3\CMS\Dashboard\Widgets\DoughnutChartWidget;

return function (ContainerConfigurator $configurator, ContainerBuilder $containerBuilder) {
    $services = $configurator->services();

    $services->defaults()
        ->private()
        ->autowire()
        ->autoconfigure()
    ;

    $services->load('AutoDudes\AiSuite\\', __DIR__.'/../Classes/')->exclude([
        __DIR__.'/../Classes/Domain/Model',
        __DIR__.'/../Classes/Localization/Handler',
    ]);

    $services->set(PagesContextMenuProvider::class)
        ->public()
        ->tag('backend.contextmenu.itemprovider', [
            'identifier' => 'aiSuitePagesContextMenuProvider',
        ])
    ;

    $services->set(DatabaseRecordList::class);

    $services->set(PromptTemplateTypeItemsProcFunc::class)
        ->public()
    ;

    $services->set(ScopeItemsProcFunc::class)
        ->public()
    ;

    $services->set(ByomBookingItemsProcFunc::class)
        ->public()
    ;

    $containerBuilder->addCompilerPass(new class implements CompilerPassInterface {
        public function process(ContainerBuilder $container): void
        {
            try {
                $extConfig = GeneralUtility::makeInstance(ExtensionConfiguration::class)
                    ->get('ai_suite')
                ;
                $disableTranslationFunctionality = (bool) ($extConfig['disableTranslationFunctionality'] ?? false);
            } catch (Throwable $e) {
                $disableTranslationFunctionality = false;
            }

            if (false === $disableTranslationFunctionality) {
                if ($container->hasDefinition(DatabaseRecordList::class)) {
                    $container->getDefinition(DatabaseRecordList::class)
                        ->setDecoratedService(TYPO3\CMS\Backend\RecordList\DatabaseRecordList::class)
                    ;
                }
                if ($container->hasDefinition(AiSuiteLocalizationHandlerRegistry::class)) {
                    $container->getDefinition(AiSuiteLocalizationHandlerRegistry::class)
                        ->setDecoratedService(LocalizationHandlerRegistry::class)
                    ;
                }
            } else {
                if ($container->hasDefinition(DatabaseRecordList::class)) {
                    $container->removeDefinition(DatabaseRecordList::class);
                }
                if ($container->hasDefinition(AiSuiteLocalizationHandlerRegistry::class)) {
                    $container->removeDefinition(AiSuiteLocalizationHandlerRegistry::class);
                }
            }
        }
    });

    $services->set(TranslationHook::class)
        ->public()
    ;
    $services->set(AutoTranslationHook::class)
        ->public()
    ;
    $services->set(ProvenanceHook::class)
        ->public()
    ;
    $services->set(ProvenanceService::class)
        ->public()
    ;
    $services->set(ProvenanceCaptureService::class)
        ->public()
    ;
    $services->set(ProvenancePreviewRenderer::class)
        ->public()
    ;

    $services->set(MetadataService::class)
        ->public()
    ;
    $services->set(ImageMimeTypeService::class)
        ->public()
    ;
    $services->set(TranslationService::class)
        ->public()
    ;
    $services->set(MultiLanguageTranslationService::class)
        ->public()
    ;
    $services->set(SendRequestService::class)
        ->public()
    ;
    $services->set(PagesRepository::class)
        ->public()
    ;
    $services->set(CliOverviewController::class)
        ->public()
    ;
    $services->set(CliOverviewAjaxController::class)
        ->public()
    ;
    $services->set(CreditsAjaxController::class)
        ->public()
    ;
    $services->set(PageInfoAjaxController::class)
        ->public()
    ;

    if (interface_exists(ChartDataProviderInterface::class)) {
        $services->set(AuditScoreDistributionDataProvider::class);
        $services->set('dashboard.widget.aiSuiteAuditScores')
            ->class(DoughnutChartWidget::class)
            ->arg('$dataProvider', new ReferenceConfigurator(AuditScoreDistributionDataProvider::class))
            ->tag('dashboard.widget', [
                'identifier' => 'aiSuiteAuditScores',
                'groupNames' => 'aiSuite',
                'title' => 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_module.xlf:widgets.auditScores.title',
                'description' => 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_module.xlf:widgets.auditScores.description',
                'iconIdentifier' => 'content-widget-chart-pie',
                'height' => 'medium',
            ])
        ;
    }

    if (class_exists(RecordLocalizeSummaryModifier::class)) {
        $services->set(RecordLocalizeSummaryModifier::class)
            ->public()
        ;
    }
};
