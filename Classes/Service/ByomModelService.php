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

use AutoDudes\AiSuite\Domain\Repository\ByomModelRepository;
use AutoDudes\AiSuite\Utility\ByomIdentifierUtility;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ByomModelService implements SingletonInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @var list<string>
     */
    public const SUPPORTED_TARGET_ENDPOINTS = ['createMetadata', 'translate', 'createContentElement', 'createImage', 'editContent', 'pageTree'];

    /**
     * @var null|array<int, array<string, mixed>>
     */
    private ?array $records = null;

    /**
     * @var array<int, int>
     */
    private array $siteRootByPid = [];

    public function __construct(
        protected readonly ByomModelRepository $byomModelRepository,
        protected readonly ByomKeyCipher $keyCipher = new ByomKeyCipher(),
        protected ?SiteService $siteService = null,
    ) {}

    /**
     * @param array<array-key, mixed> $bookings
     *
     * @return list<array<string, mixed>>
     */
    public function libraryEntries(array $bookings, string $libraryType, string $targetEndpoint = '', ?int $pageId = 0): array
    {
        if ('' !== $targetEndpoint && !in_array($targetEndpoint, self::SUPPORTED_TARGET_ENDPOINTS, true)) {
            return [];
        }
        $bookingsById = $this->bookingsById($bookings);
        $entries = [];
        foreach ($this->records($pageId) as $uid => $record) {
            $booking = $bookingsById[(int) ($record['booking'] ?? 0)] ?? null;
            if (null === $booking) {
                continue;
            }
            $isImageRecord = ByomIdentifierUtility::PURPOSE_IMAGE === ($record['purpose'] ?? '');
            if ('image' === $libraryType && $isImageRecord && $this->bookingSupports($booking, ByomIdentifierUtility::CAPABILITY_IMAGE)) {
                $entries[] = $this->entry(ByomIdentifierUtility::IMAGE, $uid, $record, $booking, 'image');
            }
            if ('text' !== $libraryType || $isImageRecord) {
                continue;
            }
            if ($this->bookingSupports($booking, ByomIdentifierUtility::CAPABILITY_TEXT)) {
                $entries[] = $this->entry(ByomIdentifierUtility::TEXT, $uid, $record, $booking, 'text');
            }
            if (in_array($targetEndpoint, ['', 'createMetadata'], true) && $this->bookingSupports($booking, ByomIdentifierUtility::CAPABILITY_VISION)) {
                $entries[] = $this->entry(ByomIdentifierUtility::VISION, $uid, $record, $booking, 'text', true);
            }
        }

        return $entries;
    }

    /**
     * @param array<array-key, mixed> $bookings
     *
     * @return array<string, array{label: string, gdprCompliant: bool}>
     */
    public function chatModels(array $bookings): array
    {
        $bookingsById = $this->bookingsById($bookings);
        $models = [];
        foreach ($this->records(0) as $uid => $record) {
            $booking = $bookingsById[(int) ($record['booking'] ?? 0)] ?? null;
            if (null === $booking
                || ByomIdentifierUtility::PURPOSE_IMAGE === ($record['purpose'] ?? '')
                || !$this->bookingSupports($booking, ByomIdentifierUtility::CAPABILITY_CHAT)
            ) {
                continue;
            }
            $models[ByomIdentifierUtility::identifier(ByomIdentifierUtility::TEXT, $uid)] = [
                'label' => (string) ($record['title'] ?? ''),
                'gdprCompliant' => !empty($booking['gdprCompliant']),
            ];
        }

        return $models;
    }

    /**
     * @param array<array-key, mixed> $models
     *
     * @return array<array-key, mixed>
     */
    public function toServerModels(array $models): array
    {
        foreach ($models as $slot => $model) {
            $parsed = is_string($model) ? ByomIdentifierUtility::parse($model) : null;
            if (null !== $parsed) {
                $models[$slot] = $parsed[0];
            }
        }

        return $models;
    }

    /**
     * @param array<array-key, mixed> $models
     *
     * @return array<string, array{booking: int, apiKey: string, model: string, apiVersion: string}>
     */
    public function credentials(array $models, int $pageId = 0): array
    {
        $credentials = [];
        foreach ($models as $model) {
            $parsed = is_string($model) ? ByomIdentifierUtility::parse($model) : null;
            if (null === $parsed) {
                continue;
            }
            $record = $this->records($pageId)[$parsed[1]] ?? null;
            if (null === $record) {
                continue;
            }
            $apiKey = $this->keyCipher->decrypt((string) ($record['api_key'] ?? ''));
            if (null === $apiKey) {
                $this->logger?->warning('The API key of an own model cannot be read; enter it again in the record', ['uid' => $parsed[1]]);

                continue;
            }
            $credentials[$parsed[0]] = [
                'booking' => (int) ($record['booking'] ?? 0),
                'apiKey' => $apiKey,
                'model' => trim((string) ($record['api_model'] ?? '')),
                'apiVersion' => trim((string) ($record['api_version'] ?? '')),
            ];
        }

        return $credentials;
    }

    /**
     * @param array<array-key, mixed> $bookings
     */
    public function isGdprCompliant(string $identifier, array $bookings): bool
    {
        $parsed = ByomIdentifierUtility::parse($identifier);
        $record = null === $parsed ? null : ($this->records(0)[$parsed[1]] ?? null);
        if (null === $record) {
            return false;
        }
        $booking = $this->bookingsById($bookings)[(int) ($record['booking'] ?? 0)] ?? null;

        return true === ($booking['gdprCompliant'] ?? null);
    }

    public function scopePageOf(string $table, int $uid): int
    {
        if ($uid <= 0 || '' === $table) {
            return 0;
        }
        if ('pages' === $table) {
            return $uid;
        }

        return (int) (BackendUtility::getRecord($table, $uid, 'pid')['pid'] ?? 0);
    }

    /**
     * @param array<array-key, mixed> $models
     *
     * @return list<string>
     */
    public function outOfScope(array $models, int $pageId = 0): array
    {
        $inScope = $this->records($pageId);
        $refused = [];
        foreach ($models as $model) {
            $parsed = is_string($model) ? ByomIdentifierUtility::parse($model) : null;
            if (null !== $parsed && !isset($inScope[$parsed[1]])) {
                $refused[] = $model;
            }
        }

        return $refused;
    }

    /**
     * @param array<array-key, mixed> $models
     *
     * @return array<array-key, mixed>
     */
    public function withoutByom(array $models): array
    {
        return array_filter($models, static fn (mixed $model): bool => !is_string($model) || !ByomIdentifierUtility::isByom($model));
    }

    /**
     * @param array<array-key, mixed> $bookings
     *
     * @return array<int, array<string, mixed>>
     */
    public function bookingsById(array $bookings): array
    {
        $byId = [];
        foreach ($bookings as $booking) {
            if (is_array($booking) && (int) ($booking['booking'] ?? 0) > 0) {
                $byId[(int) $booking['booking']] = $booking;
            }
        }

        return $byId;
    }

    /**
     * @param array<string, mixed> $booking
     */
    private function bookingSupports(array $booking, string $capability): bool
    {
        return in_array($capability, is_array($booking['capabilities'] ?? null) ? $booking['capabilities'] : [], true);
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $booking
     *
     * @return array<string, mixed>
     */
    private function entry(string $serverIdentifier, int $uid, array $record, array $booking, string $type, bool $vision = false): array
    {
        return [
            'name' => (string) ($record['title'] ?? '').($vision ? ' (Vision)' : ''),
            'type' => $type,
            'model_identifier' => ByomIdentifierUtility::identifier($serverIdentifier, $uid),
            'only_paid' => 0,
            'info' => (string) ($booking['title'] ?? ''),
            'byom' => true,
            'vision' => $vision,
            'gdprCompliant' => !empty($booking['gdprCompliant']),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function records(?int $pageId): array
    {
        if (null === $this->records) {
            $this->records = [];
            foreach ($this->byomModelRepository->findActive() as $record) {
                $this->records[(int) $record['uid']] = $record;
            }
        }
        if (null === $pageId) {
            return $this->records;
        }

        return array_filter($this->records, function (array $record) use ($pageId): bool {
            $pid = (int) ($record['pid'] ?? 0);
            if ($pid <= 0) {
                return true;
            }
            $siteRoot = $pageId > 0 ? $this->siteRoot($pageId) : 0;

            return $siteRoot > 0 && $this->siteRoot($pid) === $siteRoot;
        });
    }

    private function siteRoot(int $pageId): int
    {
        if (!array_key_exists($pageId, $this->siteRootByPid)) {
            $this->siteService ??= GeneralUtility::makeInstance(SiteService::class);
            $this->siteRootByPid[$pageId] = $this->siteService->getSiteRootPageId($pageId);
        }

        return $this->siteRootByPid[$pageId];
    }
}
