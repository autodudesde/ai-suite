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
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Imaging\IconProvider\BitmapIconProvider;
use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;
use TYPO3\CMS\Core\Imaging\IconRegistry;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\Security\SvgSanitizer;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ByomIconService implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const DEFAULT_IDENTIFIER = 'tx-aisuite-model-byom';

    public const CACHE_ENTRY = 'aisuite_byom_icons';

    public const CACHE = 'assets';

    public const ALLOWED_EXTENSIONS = 'svg,png,webp';

    private const TARGET_DIRECTORY = 'typo3temp/assets/ai_suite/byom/';

    public function __construct(
        protected readonly ByomModelRepository $byomModelRepository,
        protected readonly ResourceFactory $resourceFactory,
        protected readonly IconRegistry $iconRegistry,
        protected readonly CacheManager $cacheManager,
    ) {}

    public static function identifierFor(int $modelUid): string
    {
        return self::DEFAULT_IDENTIFIER.'-'.$modelUid;
    }

    public static function iconIdentifier(string $modelIdentifier, IconRegistry $iconRegistry): string
    {
        $parsed = ByomIdentifierUtility::parse($modelIdentifier);
        if (null === $parsed) {
            return self::DEFAULT_IDENTIFIER;
        }
        $identifier = self::identifierFor($parsed[1]);

        return $iconRegistry->isRegistered($identifier) ? $identifier : self::DEFAULT_IDENTIFIER;
    }

    public function register(): void
    {
        foreach ($this->icons() as $modelUid => $source) {
            $provider = 'svg' === pathinfo($source, PATHINFO_EXTENSION) ? SvgIconProvider::class : BitmapIconProvider::class;
            $this->iconRegistry->registerIcon(self::identifierFor($modelUid), $provider, ['source' => $source]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function icons(): array
    {
        $cache = $this->cache();
        $cached = $cache->get(self::CACHE_ENTRY);
        if (is_array($cached) && $this->published($cached)) {
            return $cached;
        }

        try {
            $icons = $this->publish();
        } catch (\Throwable $exception) {
            $this->logger?->warning('The icons of own models could not be published', ['exception' => $exception->getMessage()]);

            return [];
        }
        $cache->set(self::CACHE_ENTRY, $icons);

        return $icons;
    }

    /**
     * @return array<int, string>
     */
    private function publish(): array
    {
        $allowed = explode(',', self::ALLOWED_EXTENSIONS);
        $icons = [];
        foreach ($this->byomModelRepository->findIconFileUids() as $modelUid => $fileUid) {
            $file = $this->resourceFactory->getFileObject($fileUid);
            $extension = strtolower($file->getExtension());
            if (!in_array($extension, $allowed, true) || $file->isMissing()) {
                continue;
            }
            $contents = $file->getContents();
            if ('svg' === $extension) {
                $contents = GeneralUtility::makeInstance(SvgSanitizer::class)->sanitizeContent($contents);
            }
            $source = self::TARGET_DIRECTORY.$modelUid.'-'.sha1($contents).'.'.$extension;
            $error = GeneralUtility::writeFileToTypo3tempDir(Environment::getPublicPath().'/'.$source, $contents);
            if (null !== $error) {
                $this->logger?->warning('The icon of an own model could not be written', ['uid' => $modelUid, 'error' => $error]);

                continue;
            }
            $icons[$modelUid] = $source;
        }
        $this->removeStale($icons);

        return $icons;
    }

    /**
     * @param array<array-key, mixed> $icons
     */
    private function published(array $icons): bool
    {
        foreach ($icons as $source) {
            if (!is_string($source) || !is_file(Environment::getPublicPath().'/'.$source)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, string> $icons
     */
    private function removeStale(array $icons): void
    {
        $directory = Environment::getPublicPath().'/'.self::TARGET_DIRECTORY;
        $kept = array_map(static fn (string $source): string => basename($source), $icons);
        foreach (glob($directory.'*') ?: [] as $path) {
            if (is_file($path) && !in_array(basename($path), $kept, true)) {
                unlink($path);
            }
        }
    }

    private function cache(): FrontendInterface
    {
        return $this->cacheManager->getCache(self::CACHE);
    }
}
