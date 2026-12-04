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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\DottedKeyInput;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;

#[ApiResource(
    operations: [
        new Get(uriTemplate: '/dotted_key_signups/{id}', provider: [self::class, 'provide']),
        new Post(uriTemplate: '/dotted_key_signups', input: DottedKeySignupInput::class, processor: [self::class, 'process']),
    ],
)]
class DottedKeySignup
{
    #[ApiProperty(identifier: true)]
    public int $id = 1;

    public string $name = '';

    public bool $admin = false;

    public static function provide(): self
    {
        return new self();
    }

    public static function process(DottedKeySignupInput $data, Operation $operation): self
    {
        $signup = new self();
        $signup->name = $data->customer->name;
        $signup->admin = $data->customer->admin;

        return $signup;
    }
}
