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

namespace AutoDudes\AiSuite\Tca;

use AutoDudes\AiSuite\Service\ByomBookingService;
use AutoDudes\AiSuite\Service\LocalizationService;

class ByomBookingItemsProcFunc
{
    public function __construct(
        protected readonly ByomBookingService $byomBookingService,
        protected readonly LocalizationService $localizationService,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public function getBookingItems(array &$config): void
    {
        $items = is_array($config['items'] ?? null) ? $config['items'] : [];
        $known = [];
        foreach ($this->byomBookingService->bookings() as $booking) {
            $uid = (int) ($booking['booking'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $known[] = $uid;
            $capabilities = implode(', ', array_filter(is_array($booking['capabilities'] ?? null) ? $booking['capabilities'] : [], 'is_string'));
            $items[] = ['label' => trim((string) ($booking['title'] ?? '')).' ('.$capabilities.')', 'value' => $uid];
        }
        $current = (int) (is_array($config['row']['booking'] ?? null) ? ($config['row']['booking'][0] ?? 0) : ($config['row']['booking'] ?? 0));
        if ($current > 0 && !in_array($current, $known, true)) {
            $items[] = ['label' => $this->localizationService->translate('tca:aiSuite.byom.booking.ended', [$current]), 'value' => $current];
        }
        $config['items'] = $items;
    }
}
