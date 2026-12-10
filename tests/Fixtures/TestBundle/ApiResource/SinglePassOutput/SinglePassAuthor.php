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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\SinglePassOutput;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;

#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/single_pass_authors/{id}',
            provider: [self::class, 'provide'],
        ),
    ],
)]
final class SinglePassAuthor
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
    ) {
    }

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        return new self((int) $uriVariables['id'], 'Frank Herbert');
    }
}
