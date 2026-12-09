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

final class OnboardingQuestion
{
    public const TYPE_CHOICE = 'choice';
    public const TYPE_TOGGLE = 'toggle';
    public const TYPE_MULTICHOICE = 'multichoice';
    public const TYPE_SELECT = 'select';
    public const TYPE_TEXT = 'text';
    public const TYPE_SECRET = 'secret';
    public const TYPE_CHECKLIST = 'checklist';

    /**
     * @param list<OnboardingOption> $options
     * @param array<string, string>  $visibleWhen
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $label,
        public readonly string $description = '',
        public readonly array $options = [],
        public readonly bool $advanced = false,
        public readonly string $placeholder = '',
        public readonly string $section = '',
        public readonly array $visibleWhen = [],
        public readonly bool $half = false,
    ) {}

    public function hasOption(mixed $value): bool
    {
        foreach ($this->options as $option) {
            if ($option->value === $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function optionValues(): array
    {
        return array_map(static fn (OnboardingOption $option): string => $option->value, $this->options);
    }
}
