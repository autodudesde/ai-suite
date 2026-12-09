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

use AutoDudes\AiSuite\Service\SendRequestService;

class OnboardingGdprModels
{
    private const LIBRARY_KEYS = ['textGenerationLibraries', 'imageGenerationLibraries', 'translateGenerationLibraries'];

    /**
     * @var null|list<string>
     */
    private ?array $allowed = null;

    public function __construct(
        protected readonly SendRequestService $sendRequestService,
        protected readonly ExtensionSettingsWriter $settingsWriter,
    ) {}

    public function isEuOnly(): bool
    {
        return '1' === (string) ($this->settingsWriter->read('ai_suite')['forceGdpa'] ?? '');
    }

    /**
     * @return null|list<string>
     */
    public function allowedModels(): ?array
    {
        if (!$this->isEuOnly()) {
            return null;
        }
        if (null === $this->allowed) {
            $answer = $this->sendRequestService->sendLibrariesRequest('text,image,translate', '', ['text', 'image', 'translate']);
            if ('Error' === $answer->getType()) {
                return null;
            }
            $data = $answer->getResponseData();
            $allowed = [];
            foreach (self::LIBRARY_KEYS as $key) {
                foreach (is_array($data[$key] ?? null) ? $data[$key] : [] as $library) {
                    if (is_array($library) && '' !== (string) ($library['model_identifier'] ?? '')) {
                        $allowed[] = (string) $library['model_identifier'];
                    }
                }
            }
            $this->allowed = array_values(array_unique($allowed));
        }

        return $this->allowed;
    }
}
