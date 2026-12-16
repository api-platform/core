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

use Symfony\Component\Serializer\Attribute\DiscriminatorMap;

#[DiscriminatorMap(typeProperty: 'type', mapping: ['dog' => DogOutput::class, 'cat' => CatOutput::class])]
abstract class AbstractAnimalOutput
{
    public function __construct(public string $name)
    {
    }
}
