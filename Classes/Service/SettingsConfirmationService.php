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

namespace AutoDudes\AiSuite\Service;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Security\SudoMode\Access\AccessFactory;
use TYPO3\CMS\Backend\Security\SudoMode\Access\AccessLifetime;
use TYPO3\CMS\Backend\Security\SudoMode\Access\AccessStorage;
use TYPO3\CMS\Backend\Security\SudoMode\Access\RouteAccessSubject;
use TYPO3\CMS\Backend\Security\SudoMode\Event\SudoModeRequiredEvent;
use TYPO3\CMS\Backend\Security\SudoMode\Exception\VerificationRequiredException;
use TYPO3\CMS\Core\Core\Environment;

class SettingsConfirmationService
{
    public const SUDO_MODE_GROUP = 'aiSuiteSettings';

    public function __construct(
        protected readonly SettingsService $settingsService,
        protected readonly AccessFactory $accessFactory,
        protected readonly AccessStorage $accessStorage,
        protected readonly EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @param iterable<string> $changedKeys
     *
     * @throws VerificationRequiredException
     */
    public function requireFor(?ServerRequestInterface $request, iterable $changedKeys): void
    {
        if (null === $request || Environment::getContext()->isDevelopment() || !$this->touchesCriticalSettings($changedKeys)) {
            return;
        }
        $subject = self::subject($request);
        if ([] !== $this->accessStorage->findGrantsBySubject($subject)) {
            return;
        }
        $claim = $this->accessStorage->findClaimBySubject($subject)
            ?? $this->accessFactory->buildClaimForSubjectRequest($request, self::class, $subject);
        $event = $this->eventDispatcher->dispatch(new SudoModeRequiredEvent($claim));
        if ($event instanceof SudoModeRequiredEvent && $event->isVerificationRequired()) {
            throw (new VerificationRequiredException('Sudo Mode Confirmation Required', 1796038402))->withClaim($claim);
        }
    }

    public static function subject(ServerRequestInterface $request): RouteAccessSubject
    {
        $route = $request->getAttribute('route');

        return new RouteAccessSubject($route instanceof Route ? rtrim($route->getPath(), '/') : '', AccessLifetime::medium, self::SUDO_MODE_GROUP);
    }

    /**
     * @param iterable<string> $changedKeys
     */
    private function touchesCriticalSettings(iterable $changedKeys): bool
    {
        foreach ($changedKeys as $key) {
            if ($this->settingsService->isAdminOnlyField($key)) {
                return true;
            }
        }

        return false;
    }
}
