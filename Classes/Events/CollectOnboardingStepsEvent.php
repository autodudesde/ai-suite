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

namespace AutoDudes\AiSuite\Events;

use AutoDudes\AiSuite\Onboarding\OnboardingStepInterface;

final class CollectOnboardingStepsEvent
{
    /**
     * @var array<string, OnboardingStepInterface>
     */
    private array $steps = [];

    public function addStep(OnboardingStepInterface $step): void
    {
        $this->steps[$step->getIdentifier()] = $step;
    }

    /**
     * @return array<string, OnboardingStepInterface>
     */
    public function getSteps(): array
    {
        return $this->steps;
    }
}
