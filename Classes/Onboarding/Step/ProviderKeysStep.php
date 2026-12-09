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

namespace AutoDudes\AiSuite\Onboarding\Step;

use AutoDudes\AiSuite\Onboarding\AbstractSettingsStep;
use AutoDudes\AiSuite\Onboarding\ExtensionSettingsWriter;
use AutoDudes\AiSuite\Onboarding\OnboardingConnection;
use AutoDudes\AiSuite\Onboarding\OnboardingNote;
use AutoDudes\AiSuite\Onboarding\OnboardingQuestion;

class ProviderKeysStep extends AbstractSettingsStep
{
    public const KEYS = [
        'openAiApiKey', 'anthropicApiKey', 'deeplApiKey', 'googleTranslateApiKey',
        'mittwaldAiModelHubApiKey', 'aiModelHubApiKey', 'midjourneyApiKey', 'staanApiKey',
    ];

    private const LL = 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_module.xlf:aiSuite.module.onboarding.providerKeys.';

    public function __construct(
        ExtensionSettingsWriter $settingsWriter,
        protected readonly OnboardingConnection $connection,
    ) {
        parent::__construct($settingsWriter);
    }

    public function getIdentifier(): string
    {
        return 'providerKeys';
    }

    public function getLabel(): string
    {
        return self::LL.'label';
    }

    public function getTitle(): string
    {
        return self::LL.'title';
    }

    public function getDescription(): string
    {
        return self::LL.'description';
    }

    public function getSorting(): int
    {
        return 15;
    }

    public function isRequired(): bool
    {
        return false;
    }

    public function isAvailable(): bool
    {
        return 'subscription' === $this->connection->pricingModel();
    }

    public function isComplete(): bool
    {
        return $this->storedCount() > 0;
    }

    public function getQuestions(): array
    {
        $questions = [];
        foreach (self::KEYS as $key) {
            $stored = OnboardingConnection::mask($this->setting($key));
            $questions[] = new OnboardingQuestion($key, OnboardingQuestion::TYPE_SECRET, self::LL.'question.'.$key, self::LL.'question.'.$key.'.description', placeholder: $stored);
        }
        $questions[] = new OnboardingQuestion('midjourneyId', OnboardingQuestion::TYPE_TEXT, self::LL.'question.midjourneyId', advanced: true);
        $questions[] = new OnboardingQuestion('deeplApiMode', OnboardingQuestion::TYPE_TOGGLE, self::LL.'question.deeplApiMode', self::LL.'question.deeplApiMode.description', advanced: true);

        return $questions;
    }

    public function getNotes(): array
    {
        return [new OnboardingNote(self::LL.'note.keep')];
    }

    public function getSummary(): array
    {
        return [new OnboardingNote(self::LL.'summary', $this->isComplete() ? OnboardingNote::SUCCESS : OnboardingNote::WARNING, [$this->storedCount(), \count(self::KEYS)])];
    }

    protected function getExtensionKey(): string
    {
        return 'ai_suite';
    }

    private function storedCount(): int
    {
        return \count(array_filter(self::KEYS, fn (string $key): bool => '' !== trim($this->setting($key))));
    }
}
