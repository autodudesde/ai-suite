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

namespace AutoDudes\AiSuite\Utility;

final class ByomIdentifierUtility
{
    public const TEXT = 'Byom';
    public const VISION = 'ByomVision';
    public const IMAGE = 'ByomImage';
    public const PERMISSION = 'Byom';

    public const CAPABILITY_TEXT = 'text';
    public const CAPABILITY_VISION = 'vision';
    public const CAPABILITY_CHAT = 'chat';
    public const CAPABILITY_IMAGE = 'image';

    public const PURPOSE_TEXT = 'text';
    public const PURPOSE_IMAGE = 'image';

    private const PATTERN = '/^(ByomVision|ByomImage|Byom)([1-9][0-9]*)$/';

    public static function identifier(string $serverIdentifier, int $uid): string
    {
        return $serverIdentifier.$uid;
    }

    /**
     * @return null|array{0: string, 1: int}
     */
    public static function parse(string $identifier): ?array
    {
        if (1 !== preg_match(self::PATTERN, $identifier, $matches)) {
            return null;
        }

        return [$matches[1], (int) $matches[2]];
    }

    public static function isByom(string $identifier): bool
    {
        return null !== self::parse($identifier);
    }

    public static function permissionIdentifier(string $identifier): string
    {
        return self::isByom($identifier) ? self::PERMISSION : $identifier;
    }

    public static function isVision(string $identifier): bool
    {
        return self::VISION === (self::parse($identifier)[0] ?? '');
    }
}
