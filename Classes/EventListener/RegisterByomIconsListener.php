<?php

declare(strict_types=1);

namespace AutoDudes\AiSuite\EventListener;

use AutoDudes\AiSuite\Service\ByomIconService;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Core\Event\BootCompletedEvent;

#[AsEventListener(
    identifier: 'tx-ai-suite/register-byom-icons',
    event: BootCompletedEvent::class,
)]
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
