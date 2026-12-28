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

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;

#[ApiResource(
    operations: [
        new Post(uriTemplate: '/constructor_only_guarded_accounts', processor: [self::class, 'process']),
    ]
)]
class ConstructorOnlyGuardedAccount
{
    public int $id = 1;

    public string $name = '';

    public function __construct(
        #[ApiProperty(securityPostDenormalize: "is_granted('ROLE_ADMIN')")]
        private string $role = 'user',
    ) {
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public static function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): self
    {
        return $data;
    }
}
