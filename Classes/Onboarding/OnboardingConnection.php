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

use AutoDudes\AiSuite\Domain\Model\Dto\ServerAnswer\ClientAnswer;
use AutoDudes\AiSuite\Service\SendRequestService;

class OnboardingConnection
{
    /**
     * @var null|array{ok: bool, data: array<string, mixed>, message: string}
     */
    private ?array $state = null;

    public function __construct(
        protected readonly SendRequestService $sendRequestService,
    ) {}

    /**
     * @return array{ok: bool, data: array<string, mixed>, message: string}
     */
    public function state(): array
    {
        return $this->state ?? $this->remember($this->sendRequestService->sendDataRequest('getRequestsState'));
    }

    /**
     * @return array{ok: bool, data: array<string, mixed>, message: string}
     */
    public function remember(ClientAnswer $answer): array
    {
        $data = $answer->getResponseData();

        return $this->state = [
            'ok' => 'RequestsState' === $answer->getType(),
            'data' => is_array($data) ? $data : [],
            'message' => strip_tags($answer->getMessage()),
        ];
    }

    public function pricingModel(): string
    {
        $state = $this->state();

        return $state['ok'] ? (string) ($state['data']['pricing_model'] ?? '') : '';
    }

    public static function mask(string $secret): string
    {
        $secret = trim($secret);
        if ('' === $secret) {
            return '';
        }

        return strlen($secret) > 12 ? substr($secret, 0, 4).str_repeat('*', 6).substr($secret, -4) : str_repeat('*', 8);
    }
}
