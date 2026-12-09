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
use AutoDudes\AiSuite\Onboarding\ExtensionSettingsWriter;
use AutoDudes\AiSuite\Onboarding\OnboardingConnection;
use AutoDudes\AiSuite\Onboarding\OnboardingNote;
use AutoDudes\AiSuite\Onboarding\OnboardingQuestion;
use AutoDudes\AiSuite\Onboarding\OnboardingValidationException;
use AutoDudes\AiSuite\Service\SendRequestService;

class ApiKeyStep extends AbstractSettingsStep
{
    private const LL = 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_module.xlf:aiSuite.module.onboarding.apiKey.';

    public function __construct(
        ExtensionSettingsWriter $settingsWriter,
        protected readonly OnboardingConnection $connection,
    ) {
        parent::__construct($settingsWriter);
    }

    public function getIdentifier(): string
    {
        return 'apiKey';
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
        return 10;
    }

    public function isRequired(): bool
    {
        return true;
    }

    public function isComplete(): bool
    {
        return $this->hasKey() && SendRequestService::isHttpsUrl($this->setting('aiSuiteServer'));
    }

    public function getQuestions(): array
    {
        return [
            new OnboardingQuestion('aiSuiteApiKey', OnboardingQuestion::TYPE_SECRET, self::LL.'question.key', self::LL.($this->hasKey() ? 'question.key.stored' : 'question.key.description'), placeholder: OnboardingConnection::mask($this->setting('aiSuiteApiKey'))),
            new OnboardingQuestion('aiSuiteServer', OnboardingQuestion::TYPE_TEXT, self::LL.'question.server', self::LL.'question.server.description', advanced: true),
        ];
    }

    public function getNotes(): array
    {
        if (!$this->isComplete()) {
            return [];
        }
        $state = $this->connection->state();

        if (!$state['ok']) {
            return [new OnboardingNote(self::LL.'status.failed', OnboardingNote::DANGER, [$state['message']])];
        }

        return [new OnboardingNote(self::LL.'status.ok', OnboardingNote::SUCCESS, question: 'aiSuiteApiKey')];
    }

    public function getSummary(): array
    {
        if (!$this->isComplete()) {
            return [new OnboardingNote(self::LL.'summary.missing', OnboardingNote::WARNING)];
        }

        return [new OnboardingNote(self::LL.'summary.connected', OnboardingNote::SUCCESS, [$this->setting('aiSuiteServer')])];
    }

    public function apply(array $submitted): void
    {
        $server = trim((string) ($submitted['aiSuiteServer'] ?? ''));
        if ('' !== $server && !str_ends_with($server, '/')) {
            $submitted['aiSuiteServer'] = $server.'/';
        }
        $changes = $this->settingsFromAnswers($submitted);
        if (!SendRequestService::isHttpsUrl($changes['aiSuiteServer'] ?? '')) {
            throw new OnboardingValidationException('aiSuite.error.serverNotHttpsNotSaved');
        }
        if ('' === trim($changes['aiSuiteApiKey'] ?? '') && !$this->hasKey()) {
            throw new OnboardingValidationException(self::LL.'error.keyMissing');
        }
        $this->writeSettings($changes);
    }

    protected function getExtensionKey(): string
    {
        return 'ai_suite';
    }

    private function hasKey(): bool
    {
        return '' !== trim($this->setting('aiSuiteApiKey'));
    }
}
