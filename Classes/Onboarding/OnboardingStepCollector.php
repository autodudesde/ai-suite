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

use AutoDudes\AiSuite\Events\CollectOnboardingStepsEvent;
use AutoDudes\AiSuite\Onboarding\Step\ApiKeyStep;
use AutoDudes\AiSuite\Onboarding\Step\AutomationStep;
use AutoDudes\AiSuite\Onboarding\Step\ByomStep;
use AutoDudes\AiSuite\Onboarding\Step\EditorGroupStep;
use AutoDudes\AiSuite\Onboarding\Step\PrivacyStep;
use AutoDudes\AiSuite\Onboarding\Step\ProviderKeysStep;
use Psr\EventDispatcher\EventDispatcherInterface;

class OnboardingStepCollector
{
    public function __construct(
        protected readonly ApiKeyStep $apiKeyStep,
        protected readonly ProviderKeysStep $providerKeysStep,
        protected readonly PrivacyStep $privacyStep,
        protected readonly AutomationStep $automationStep,
        protected readonly ByomStep $byomStep,
        protected readonly EditorGroupStep $editorGroupStep,
        protected readonly EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @return list<OnboardingStepInterface>
     */
    public function steps(): array
    {
        $event = new CollectOnboardingStepsEvent();
        foreach ([$this->apiKeyStep, $this->providerKeysStep, $this->privacyStep, $this->automationStep, $this->byomStep, $this->editorGroupStep] as $step) {
            $event->addStep($step);
        }
        $this->eventDispatcher->dispatch($event);
        $steps = array_values(array_filter($event->getSteps(), static fn (OnboardingStepInterface $step): bool => $step->isAvailable()));
        usort($steps, static fn (OnboardingStepInterface $a, OnboardingStepInterface $b): int => $a->getSorting() <=> $b->getSorting());

        return $steps;
    }
}
