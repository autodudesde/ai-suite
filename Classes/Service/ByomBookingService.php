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

namespace AutoDudes\AiSuite\Service;

use AutoDudes\AiSuite\Enumeration\GenerationLibraryEnumeration;
use AutoDudes\AiSuite\Factory\SettingsFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

class ByomBookingService
{
    private const CACHE_PREFIX = 'aisuite_byom_bookings_';
    private const LIFETIME_SECONDS = 300;

    public function __construct(
        protected readonly SendRequestService $sendRequestService,
        protected readonly SettingsFactory $settingsFactory,
        #[Autowire(service: 'cache.hash')]
        protected readonly FrontendInterface $cache,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function bookings(): array
    {
        $cacheKey = $this->cacheKey();
        if (null === $cacheKey) {
            return [];
        }
        $cached = $this->cache->get($cacheKey);
        if (is_array($cached)) {
            return array_values(array_filter($cached, 'is_array'));
        }
        $answer = $this->sendRequestService->sendLibrariesRequest(GenerationLibraryEnumeration::METADATA, 'createMetadata', ['text']);
        if ('Error' === $answer->getType()) {
            return [];
        }
        $bookings = $answer->getResponseData()['byomBookings'] ?? [];
        $bookings = array_values(array_filter(is_array($bookings) ? $bookings : [], 'is_array'));
        $this->cache->set($cacheKey, $bookings, [], self::LIFETIME_SECONDS);

        return $bookings;
    }

    private function cacheKey(): ?string
    {
        try {
            $extConf = $this->settingsFactory->mergeExtConfAndUserGroupSettings();
        } catch (\Throwable) {
            return null;
        }
        $apiKey = trim((string) ($extConf['aiSuiteApiKey'] ?? ''));
        if ('' === $apiKey) {
            return null;
        }

        return self::CACHE_PREFIX.hash('sha256', $apiKey.'|'.trim((string) ($extConf['aiSuiteServer'] ?? '')));
    }
}
