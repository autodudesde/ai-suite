<?php

declare(strict_types=1);

namespace AutoDudes\AiSuite\EventListener;

use AutoDudes\AiSuite\Service\ByomIconService;
use TYPO3\CMS\Core\Core\Event\BootCompletedEvent;

final class RegisterByomIconsListener
{
    public function __construct(
        private readonly ByomIconService $byomIconService,
    ) {}

    public function __invoke(BootCompletedEvent $event): void
    {
        $this->byomIconService->register();
    }
}
