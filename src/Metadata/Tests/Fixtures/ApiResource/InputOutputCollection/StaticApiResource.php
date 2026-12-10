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

namespace ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\Right\SharedName;

final class StaticApiResource
{
    public static function apiResource(): array
    {
        return [new ApiResource(output: SharedName::class)];
    }
}
