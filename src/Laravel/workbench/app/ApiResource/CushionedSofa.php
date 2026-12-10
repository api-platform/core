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

namespace Workbench\App\ApiResource;

use ApiPlatform\Metadata\Get;

#[Get(uriTemplate: '/cushioned_sofas/{id}', provider: [self::class, 'provide'])]
class CushionedSofa
{
    public int $id = 1;

    public ?SofaCushion $cushion = null;

    public static function provide(): self
    {
        $sofa = new self();
        $sofa->cushion = new SofaCushion();

        return $sofa;
    }
}
