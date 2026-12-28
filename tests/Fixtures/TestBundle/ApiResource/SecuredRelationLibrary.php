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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;

#[Get(uriTemplate: '/secured_relation_libraries/{id}', provider: [self::class, 'provide'])]
class SecuredRelationLibrary
{
    public const OPEN = 1;
    public const CLOSED = 2;

    public function __construct(public int $id)
    {
    }

    public static function provide(Operation $operation, array $uriVariables = [], array $context = []): ?self
    {
        $id = (int) $uriVariables['id'];

        return \in_array($id, [self::OPEN, self::CLOSED], true) ? new self($id) : null;
    }
}
