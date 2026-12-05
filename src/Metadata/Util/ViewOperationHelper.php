<?php

/*
 * This file is part of the API Platform project.
 *
 * (c) Kévin Dunglas <dunglas@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ApiPlatform\Metadata\Util;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;

/**
 * @internal
 */
final class ViewOperationHelper
{
    private function __construct()
    {
    }

    public static function getItemUriTemplate(Operation $operation): ?string
    {
        if (!$operation instanceof HttpOperation) {
            return null;
        }

        // GetCollection and Post already fall back to the canonical template
        if (method_exists($operation, 'getItemUriTemplate')) {
            return $operation->getItemUriTemplate();
        }

        return self::hasOutputClass($operation) ? $operation->getCanonicalUriTemplate() : null;
    }

    public static function isView(Operation $operation): bool
    {
        return self::hasOutputClass($operation) && null !== self::getItemUriTemplate($operation);
    }

    private static function hasOutputClass(Operation $operation): bool
    {
        $outputClass = $operation->getOutput()['class'] ?? null;

        return null !== $outputClass && $outputClass !== $operation->getClass();
    }
}
