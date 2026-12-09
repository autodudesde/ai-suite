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

use AutoDudes\AiSuite\Domain\Repository\ByomModelRepository;
use AutoDudes\AiSuite\Onboarding\OnboardingGdprModels;
use AutoDudes\AiSuite\Onboarding\OnboardingLink;
use AutoDudes\AiSuite\Onboarding\OnboardingNote;
use AutoDudes\AiSuite\Onboarding\OnboardingStepInterface;
use AutoDudes\AiSuite\Service\ByomBookingService;
use TYPO3\CMS\Backend\Routing\UriBuilder;

class ByomStep implements OnboardingStepInterface
{
    public const BOOKING_URL = 'https://www.autodudes.de/shop/preise';

    private const LL = 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_module.xlf:aiSuite.module.onboarding.byom.';
    private const RETURN_ROUTE = 'web_aisuite.onboarding';

    /**
     * @var null|list<array<string, mixed>>
     */
    private ?array $records = null;

    public function __construct(
        protected readonly ByomBookingService $bookingService,
        protected readonly ByomModelRepository $modelRepository,
        protected readonly UriBuilder $uriBuilder,
        protected readonly OnboardingGdprModels $gdprModels,
    ) {}

    public function getIdentifier(): string
    {
        return 'byom';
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
        return 35;
    }

    public function isRequired(): bool
    {
        return false;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function isComplete(): bool
    {
        return [] !== $this->records();
    }

    public function getQuestions(): array
    {
        return [];
    }

    public function getAnswers(): array
    {
        return [];
    }

    public function getNotes(): array
    {
        $euOnly = $this->gdprModels->isEuOnly();
        $bookings = $this->bookingService->bookings();
        $notes = [];
        if ([] === $bookings) {
            $notes[] = new OnboardingNote(self::LL.($euOnly ? 'note.noGdprBooking' : 'note.noBooking'));
        }
        foreach ($bookings as $booking) {
            $compliant = !empty($booking['gdprCompliant']);
            $notes[] = new OnboardingNote(
                self::LL.($compliant ? 'note.booking' : 'note.bookingNotGdpr'),
                $compliant ? OnboardingNote::INFO : OnboardingNote::WARNING,
                [(string) ($booking['title'] ?? ''), $this->modelCount((int) ($booking['booking'] ?? 0))],
            );
        }
        if ($euOnly) {
            $notes[] = new OnboardingNote(self::LL.'note.euFilter');
        }

        return $notes;
    }

    public function getLinks(): array
    {
        if ([] === $this->bookingService->bookings()) {
            return [new OnboardingLink(self::LL.'link.book', self::BOOKING_URL, self::LL.'link.book.description', 'actions-plug', external: true)];
        }
        $links = [new OnboardingLink(self::LL.'link.create', $this->recordUrl(0), self::LL.'link.create.description', 'actions-plus')];
        foreach ($this->records() as $record) {
            $links[] = new OnboardingLink(self::LL.'link.edit', $this->recordUrl((int) $record['uid']), self::LL.'link.edit.description', 'actions-open', [(string) ($record['title'] ?? '')]);
        }

        return $links;
    }

    public function getSummary(): array
    {
        $count = \count($this->records());
        if (0 === $count) {
            return [new OnboardingNote(self::LL.([] === $this->bookingService->bookings() ? 'summary.notBooked' : 'summary.none'))];
        }

        return [new OnboardingNote(self::LL.'summary.models', OnboardingNote::SUCCESS, [$count])];
    }

    public function apply(array $submitted): void {}

    /**
     * @return list<array<string, mixed>>
     */
    private function records(): array
    {
        return $this->records ??= $this->modelRepository->findActive();
    }

    private function modelCount(int $booking): int
    {
        return \count(array_filter($this->records(), static fn (array $record): bool => (int) ($record['booking'] ?? 0) === $booking));
    }

    private function recordUrl(int $uid): string
    {
        return (string) $this->uriBuilder->buildUriFromRoute('record_edit', [
            'edit' => [ByomModelRepository::TABLE => [0 === $uid ? 0 : $uid => 0 === $uid ? 'new' : 'edit']],
            'returnUrl' => (string) $this->uriBuilder->buildUriFromRoute(self::RETURN_ROUTE, ['step' => $this->getIdentifier()]),
        ]);
    }
}
