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

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;

#[Post(processor: [self::class, 'process'])]
class AccountRegistration
{
    public ?string $email = null;

    public static function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): RegisteredAccount
    {
        return new RegisteredAccount(1, $data->email);
    }
}
