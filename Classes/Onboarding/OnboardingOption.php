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

final class OnboardingOption
{
    public function __construct(
        public readonly string $value,
        public readonly string $label,
        public readonly string $description = '',
        public readonly bool $recommended = false,
        public readonly string $icon = '',
        public readonly bool $disabled = false,
    ) {}
}
