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

namespace Workbench\App\PolymorphicOutput;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;

#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/polymorphic_animals/{id}',
            output: AbstractAnimalOutput::class,
            provider: [self::class, 'provide'],
        ),
    ]
)]
class Animal
{
    public function __construct(public ?int $id = null)
    {
    }

    public static function provide(): DogOutput
    {
        return new DogOutput('Rex');
    }
}
