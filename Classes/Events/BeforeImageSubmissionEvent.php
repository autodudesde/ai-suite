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

use TYPO3\CMS\Core\Resource\FileInterface;

final class BeforeImageSubmissionEvent
{
    public function __construct(
        private readonly FileInterface $file,
        private string $content,
        private string $mimeType,
    ) {}

    public function getFile(): FileInterface
    {
        return $this->file;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function setImage(string $content, string $mimeType): void
    {
        $this->content = $content;
        $this->mimeType = $mimeType;
    }
}
