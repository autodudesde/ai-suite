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

use TYPO3\CMS\Core\Registry;

class OnboardingProgress
{
    public const DONE = 'done';
    public const OPEN = 'open';
    public const OPTIONAL = 'optional';

    private const NAMESPACE = 'ai_suite_onboarding';
    private const KEY = 'confirmedSteps';

    public function __construct(
        protected readonly Registry $registry,
    ) {}

    public function confirm(string $identifier): void
    {
        $confirmed = $this->confirmed();
        if (!in_array($identifier, $confirmed, true)) {
            $confirmed[] = $identifier;
            $this->registry->set(self::NAMESPACE, self::KEY, $confirmed);
        }
    }

    public function canMark(OnboardingStepInterface $step): bool
    {
        return !$step->isRequired() && self::DONE !== $this->status($step);
    }

    public function status(OnboardingStepInterface $step): string
    {
        if ($step->isComplete() || (!$step->isRequired() && in_array($step->getIdentifier(), $this->confirmed(), true))) {
            return self::DONE;
        }

        return $step->isRequired() ? self::OPEN : self::OPTIONAL;
    }

    /**
     * @return list<string>
     */
    private function confirmed(): array
    {
        $confirmed = $this->registry->get(self::NAMESPACE, self::KEY, []);

        return is_array($confirmed) ? array_values(array_filter($confirmed, 'is_string')) : [];
    }
}
