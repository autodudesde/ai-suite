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

final class ModifySupportedImageMimeTypesEvent
{
    /**
     * @param list<string> $mimeTypes
     */
    public function __construct(
        private array $mimeTypes,
    ) {}

    /**
     * @return list<string>
     */
    public function getMimeTypes(): array
    {
        return $this->mimeTypes;
    }

    public function addMimeType(string $mimeType): void
    {
        if (!in_array($mimeType, $this->mimeTypes, true)) {
            $this->mimeTypes[] = $mimeType;
        }
    }

    public function removeMimeType(string $mimeType): void
    {
        $this->mimeTypes = array_values(array_filter(
            $this->mimeTypes,
            static fn (string $candidate): bool => $candidate !== $mimeType,
        ));
    }
}
