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

final class OnboardingLink
{
    /**
     * @param list<int|string> $arguments
     */
    public function __construct(
        public readonly string $label,
        public readonly string $url,
        public readonly string $description = '',
        public readonly string $icon = '',
        public readonly array $arguments = [],
        public readonly bool $external = false,
    ) {}
}
