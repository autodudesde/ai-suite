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

interface OnboardingStepInterface
{
    public function getIdentifier(): string;

    public function getLabel(): string;

    public function getTitle(): string;

    public function getDescription(): string;

    public function getSorting(): int;

    public function isRequired(): bool;

    public function isComplete(): bool;

    public function isAvailable(): bool;

    /**
     * @return list<OnboardingQuestion>
     */
    public function getQuestions(): array;

    /**
     * @return array<string, list<string>|string>
     */
    public function getAnswers(): array;

    /**
     * @return list<OnboardingNote>
     */
    public function getNotes(): array;

    /**
     * @return list<OnboardingLink>
     */
    public function getLinks(): array;

    /**
     * @return list<OnboardingNote>
     */
    public function getSummary(): array;

    /**
     * @param array<string, mixed> $submitted
     *
     * @throws OnboardingValidationException
     */
    public function apply(array $submitted): void;
}
