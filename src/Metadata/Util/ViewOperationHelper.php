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

        $outputClass = $operation->getOutput()['class'] ?? null;
        if (null === $outputClass || $outputClass === $operation->getClass()) {
            return null;
        }

        return (method_exists($operation, 'getItemUriTemplate') ? $operation->getItemUriTemplate() : null) ?? $operation->getCanonicalUriTemplate();
    }

    public static function isView(Operation $operation): bool
    {
        return null !== self::getItemUriTemplate($operation);
    }
}
