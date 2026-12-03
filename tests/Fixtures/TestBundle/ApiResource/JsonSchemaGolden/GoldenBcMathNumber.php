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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonSchemaGolden;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use BcMath\Number;

if (class_exists(Number::class)) {
    #[ApiResource(
        shortName: 'GoldenBcMathNumber',
        operations: [
            new Get(uriTemplate: '/golden_bcmath_numbers/{id}', name: 'golden_bcmath_number_get'),
        ],
    )]
    final class GoldenBcMathNumber
    {
        public ?int $id = null;

        public ?Number $amount = null;
    }
}
