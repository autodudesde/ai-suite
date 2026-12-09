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

namespace AutoDudes\AiSuite\Onboarding;

use AutoDudes\AiSuite\Service\SettingsConfirmationService;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Configuration\ConfigurationManager;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ExtensionSettingsWriter
{
    public function __construct(
        protected readonly ExtensionConfiguration $extensionConfiguration,
        protected readonly SettingsConfirmationService $settingsConfirmation,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function read(string $extensionKey): array
    {
        try {
            $configuration = $this->extensionConfiguration->get($extensionKey);
        } catch (\Throwable) {
            return [];
        }

        return is_array($configuration) ? $configuration : [];
    }

    /**
     * @param array<string, string> $changes
     */
    public function write(string $extensionKey, array $changes): void
    {
        $effective = $this->read($extensionKey);
        $changes = array_filter(
            $changes,
            static fn (string $value, int|string $name): bool => !is_scalar($effective[$name] ?? null) || $value !== (string) $effective[$name],
            ARRAY_FILTER_USE_BOTH,
        );
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if ('ai_suite' === $extensionKey) {
            $this->settingsConfirmation->requireFor($request instanceof ServerRequestInterface ? $request : null, array_map('strval', array_keys($changes)));
        }
        $stored = $this->readStored($extensionKey);
        $merged = array_replace($stored, $changes);
        if ($merged === $stored) {
            return;
        }
        $this->extensionConfiguration->set($extensionKey, $merged);
    }

    /**
     * @return array<string, mixed>
     */
    public function readStored(string $extensionKey): array
    {
        try {
            $stored = GeneralUtility::makeInstance(ConfigurationManager::class)->getLocalConfigurationValueByPath('EXTENSIONS/'.$extensionKey);
        } catch (\Throwable) {
            return [];
        }

        return is_array($stored) ? $stored : [];
    }
}
