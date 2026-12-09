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

final class OnboardingNote
{
    public const INFO = 'info';
    public const SUCCESS = 'success';
    public const WARNING = 'warning';
    public const DANGER = 'danger';

    /**
     * @param list<int|string> $arguments
     */
    public function __construct(
        public readonly string $text,
        public readonly string $severity = self::INFO,
        public readonly array $arguments = [],
        public readonly string $question = '',
    ) {}

    public function blocks(): bool
    {
        return self::DANGER === $this->severity;
    }
}
