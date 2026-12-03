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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\Hal;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;

#[ApiResource(
    shortName: 'HalCustomOutput',
    operations: [
        new GetCollection(
            uriTemplate: '/hal_custom_outputs',
            output: HalCustomOutputDto::class,
            provider: [self::class, 'provideCollection'],
        ),
        new Get(
            uriTemplate: '/hal_custom_outputs/{id}',
            uriVariables: ['id'],
            output: HalCustomOutputDto::class,
            provider: [self::class, 'provide'],
        ),
    ],
)]
class CustomOutputResource
{
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    public string $name = 'origin';

    public static function provide(Operation $operation, array $uriVariables = [], array $context = []): HalCustomOutputDto
    {
        return new HalCustomOutputDto();
    }

    public static function provideCollection(): array
    {
        $a = new HalCustomOutputDto();
        $b = new HalCustomOutputDto();
        $b->bar = 2;

        return [$a, $b];
    }
}

final class HalCustomOutputDto
{
    public string $foo = 'test';

    public int $bar = 1;
}
