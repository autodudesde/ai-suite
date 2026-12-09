<?php

declare(strict_types=1);

namespace AutoDudes\AiSuite\ViewHelpers;

use AutoDudes\AiSuite\Service\ByomIconService;
use TYPO3\CMS\Core\Imaging\IconRegistry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

final class ByomIconViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('model', 'string', 'Identifier of the own model', true);
    }

    public function render(): string
    {
        return ByomIconService::iconIdentifier((string) $this->arguments['model'], GeneralUtility::makeInstance(IconRegistry::class));
    }
}
