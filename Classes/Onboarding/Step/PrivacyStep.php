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
use AutoDudes\AiSuite\Onboarding\OnboardingNote;
use AutoDudes\AiSuite\Onboarding\OnboardingOption;
use AutoDudes\AiSuite\Onboarding\OnboardingQuestion;
use AutoDudes\AiSuite\Onboarding\OnboardingValidationException;
use AutoDudes\AiSuite\Service\ByomBookingService;
use AutoDudes\AiSuite\Service\ByomModelService;
use AutoDudes\AiSuite\Utility\ByomIdentifierUtility;

class PrivacyStep extends AbstractSettingsStep
{
    public const EU_MODELS = ['autoTranslateModel' => 'MittwaldMinistral14B', 'easyLanguageLibrary' => 'AiSuiteTextUltimate'];

    private const LL = 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_module.xlf:aiSuite.module.onboarding.privacy.';

    public function __construct(
        ExtensionSettingsWriter $settingsWriter,
        protected readonly ByomModelService $byomModelService,
        protected readonly ByomBookingService $byomBookingService,
    ) {
        parent::__construct($settingsWriter);
    }

    public function getIdentifier(): string
    {
        return 'privacy';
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
        return 20;
    }

    public function isRequired(): bool
    {
        return false;
    }

    public function isComplete(): bool
    {
        return false;
    }

    public function getQuestions(): array
    {
        return [
            new OnboardingQuestion('region', OnboardingQuestion::TYPE_CHOICE, self::LL.'question.region', '', [
                new OnboardingOption('eu', self::LL.'option.eu', self::LL.'option.eu.description', icon: 'actions-lock'),
                new OnboardingOption('all', self::LL.'option.all', self::LL.'option.all.description', icon: 'actions-globe'),
            ]),
        ];
    }

    public function getAnswers(): array
    {
        return ['region' => $this->isEuOnly() ? 'eu' : 'all'];
    }

    public function getNotes(): array
    {
        return [new OnboardingNote(self::LL.'note.byom')];
    }

    public function getSummary(): array
    {
        return [new OnboardingNote(self::LL.($this->isEuOnly() ? 'summary.eu' : 'summary.all'))];
    }

    public function apply(array $submitted): void
    {
        $region = $submitted['region'] ?? null;
        if (!$this->getQuestions()[0]->hasOption($region)) {
            throw new OnboardingValidationException('module:aiSuite.module.onboarding.error.invalidOption');
        }
        if ('all' === $region) {
            $this->writeSettings(['forceGdpa' => '0']);

            return;
        }
        $changes = ['forceGdpa' => '1'];
        foreach (self::EU_MODELS as $setting => $model) {
            if (!$this->staysInEuMode($this->setting($setting))) {
                $changes[$setting] = $model;
            }
        }
        $this->writeSettings($changes);
    }

    protected function getExtensionKey(): string
    {
        return 'ai_suite';
    }

    private function staysInEuMode(string $model): bool
    {
        if (in_array($model, self::EU_MODELS, true)) {
            return true;
        }

        return ByomIdentifierUtility::isByom($model) && $this->byomModelService->isGdprCompliant($model, $this->byomBookingService->bookings());
    }

    private function isEuOnly(): bool
    {
        return '1' === $this->setting('forceGdpa');
    }
}
