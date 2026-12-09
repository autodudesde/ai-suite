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

namespace AutoDudes\AiSuite\Hooks;

use AutoDudes\AiSuite\Domain\Repository\ByomModelRepository;
use AutoDudes\AiSuite\Service\ByomKeyCipher;
use AutoDudes\AiSuite\Service\LocalizationService;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ByomModelKeyHook
{
    private const FIELD = 'api_key';

    /**
     * @param array<string, mixed> $incomingFieldArray
     */
    public function processDatamap_preProcessFieldArray(array &$incomingFieldArray, string $table, int|string $id, DataHandler $dataHandler): void
    {
        if (ByomModelRepository::TABLE !== $table || !\is_string($incomingFieldArray[self::FIELD] ?? null)) {
            return;
        }
        $value = trim($incomingFieldArray[self::FIELD]);
        if ('' === $value || ByomKeyCipher::isEncrypted($value)) {
            return;
        }

        try {
            $incomingFieldArray[self::FIELD] = GeneralUtility::makeInstance(ByomKeyCipher::class)->encrypt($value);
        } catch (\RuntimeException) {
            unset($incomingFieldArray[self::FIELD]);
            $this->reportNotStored();
        }
    }

    private function reportNotStored(): void
    {
        $localizationService = GeneralUtility::makeInstance(LocalizationService::class);
        GeneralUtility::makeInstance(FlashMessageService::class)->getMessageQueueByIdentifier()->enqueue(new FlashMessage(
            $localizationService->translate('tca:aiSuite.byom.apiKey.notStored.message'),
            $localizationService->translate('tca:aiSuite.byom.apiKey.notStored.title'),
            ContextualFeedbackSeverity::ERROR,
            true,
        ));
    }
}
