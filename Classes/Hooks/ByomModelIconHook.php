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
use AutoDudes\AiSuite\Service\ByomIconService;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ByomModelIconHook
{
    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        if (isset($dataHandler->datamap[ByomModelRepository::TABLE])) {
            $this->flush();
        }
    }

    public function processCmdmap_afterFinish(DataHandler $dataHandler): void
    {
        if (isset($dataHandler->cmdmap[ByomModelRepository::TABLE])) {
            $this->flush();
        }
    }

    private function flush(): void
    {
        GeneralUtility::makeInstance(CacheManager::class)->getCache(ByomIconService::CACHE)->remove(ByomIconService::CACHE_ENTRY);
    }
}
