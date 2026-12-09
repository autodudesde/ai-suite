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
use AutoDudes\AiSuite\Onboarding\OnboardingNote;
use AutoDudes\AiSuite\Onboarding\OnboardingOption;
use AutoDudes\AiSuite\Onboarding\OnboardingQuestion;

class AutomationStep extends AbstractSettingsStep
{
    private const LL = 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_module.xlf:aiSuite.module.onboarding.automation.';

    public function getIdentifier(): string
    {
        return 'automation';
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
        return 30;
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
            new OnboardingQuestion('provenanceTracking', OnboardingQuestion::TYPE_TOGGLE, self::LL.'question.provenance', self::LL.'question.provenance.description', section: self::LL.'section.transparency'),
            new OnboardingQuestion('enableAutoTranslateOnSave', OnboardingQuestion::TYPE_TOGGLE, self::LL.'question.translate', self::LL.'question.translate.description', section: self::LL.'section.translation'),
            new OnboardingQuestion('autoTranslateMode', OnboardingQuestion::TYPE_CHOICE, self::LL.'question.mode', '', section: self::LL.'section.translation', visibleWhen: ['enableAutoTranslateOnSave' => '1'], options: [
                new OnboardingOption('pageModule', self::LL.'option.pageModule', self::LL.'option.pageModule.description', true, 'actions-document-open'),
                new OnboardingOption('direct', self::LL.'option.direct', self::LL.'option.direct.description', icon: 'actions-document-save'),
                new OnboardingOption('cli', self::LL.'option.cli', self::LL.'option.cli.description', icon: 'actions-clock'),
            ]),
            new OnboardingQuestion('autoTranslateNewElementsOnly', OnboardingQuestion::TYPE_TOGGLE, self::LL.'question.newElementsOnly', self::LL.'question.newElementsOnly.description', section: self::LL.'section.translation', visibleWhen: ['enableAutoTranslateOnSave' => '1']),
            new OnboardingQuestion('metadataAutogenerateAlternative', OnboardingQuestion::TYPE_TOGGLE, self::LL.'question.alternative', self::LL.'question.alternative.description', section: self::LL.'section.upload'),
            new OnboardingQuestion('metadataAutogenerateTitle', OnboardingQuestion::TYPE_TOGGLE, self::LL.'question.imageTitle', self::LL.'question.alternative.description', section: self::LL.'section.upload'),
        ];
    }

    public function getSummary(): array
    {
        $translate = '1' === $this->setting('enableAutoTranslateOnSave');
        $newElementsOnly = $translate && '1' === $this->setting('autoTranslateNewElementsOnly');

        return [
            new OnboardingNote(self::LL.('1' === $this->setting('provenanceTracking', '1') ? 'summary.provenanceOn' : 'summary.provenanceOff')),
            new OnboardingNote(self::LL.($translate ? 'summary.translateOn' : 'summary.translateOff'), arguments: [$this->translatedModeKey()]),
            ...($newElementsOnly ? [new OnboardingNote(self::LL.'summary.newElementsOnly')] : []),
            new OnboardingNote(self::LL.('1' === $this->setting('metadataAutogenerateAlternative') || '1' === $this->setting('metadataAutogenerateTitle') ? 'summary.uploadOn' : 'summary.uploadOff')),
        ];
    }

    protected function getExtensionKey(): string
    {
        return 'ai_suite';
    }

    private function translatedModeKey(): string
    {
        $mode = $this->setting('autoTranslateMode', 'pageModule');

        return self::LL.'option.'.(in_array($mode, ['pageModule', 'direct', 'cli'], true) ? $mode : 'pageModule');
    }
}
