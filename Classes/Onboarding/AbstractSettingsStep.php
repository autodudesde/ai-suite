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

abstract class AbstractSettingsStep implements OnboardingStepInterface
{
    public function __construct(
        protected readonly ExtensionSettingsWriter $settingsWriter,
    ) {}

    public function getAnswers(): array
    {
        $configuration = $this->settingsWriter->read($this->getExtensionKey());
        $answers = [];
        foreach ($this->getQuestions() as $question) {
            if (in_array($question->type, [OnboardingQuestion::TYPE_CHECKLIST, OnboardingQuestion::TYPE_MULTICHOICE], true)) {
                continue;
            }
            $answers[$question->name] = OnboardingQuestion::TYPE_SECRET === $question->type ? '' : (string) ($configuration[$question->name] ?? '');
        }

        return $answers;
    }

    public function getNotes(): array
    {
        return [];
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function getLinks(): array
    {
        return [];
    }

    public function apply(array $submitted): void
    {
        $this->writeSettings($this->settingsFromAnswers($submitted));
    }

    abstract protected function getExtensionKey(): string;

    /**
     * @param array<string, mixed> $submitted
     *
     * @return array<string, string>
     *
     * @throws OnboardingValidationException
     */
    protected function settingsFromAnswers(array $submitted): array
    {
        $changes = [];
        foreach ($this->getQuestions() as $question) {
            $value = $submitted[$question->name] ?? null;

            switch ($question->type) {
                case OnboardingQuestion::TYPE_CHECKLIST:
                case OnboardingQuestion::TYPE_MULTICHOICE:
                    break;

                case OnboardingQuestion::TYPE_TOGGLE:
                    $changes[$question->name] = '1' === (string) (is_scalar($value) ? $value : '') ? '1' : '0';

                    break;

                case OnboardingQuestion::TYPE_CHOICE:
                case OnboardingQuestion::TYPE_SELECT:
                    if (!$question->hasOption($value)) {
                        throw new OnboardingValidationException('module:aiSuite.module.onboarding.error.invalidOption');
                    }
                    $changes[$question->name] = (string) $value;

                    break;

                case OnboardingQuestion::TYPE_SECRET:
                    if (is_string($value) && '' !== trim($value)) {
                        $changes[$question->name] = trim($value);
                    }

                    break;

                default:
                    $changes[$question->name] = is_string($value) ? trim($value) : '';
            }
        }

        return $changes;
    }

    /**
     * @param array<string, string> $changes
     */
    protected function writeSettings(array $changes): void
    {
        $this->settingsWriter->write($this->getExtensionKey(), $changes);
    }

    protected function setting(string $name, string $default = ''): string
    {
        $value = $this->settingsWriter->read($this->getExtensionKey())[$name] ?? $default;

        return is_scalar($value) ? (string) $value : $default;
    }
}
