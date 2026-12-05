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

namespace ApiPlatform\Tests\Functional;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\AccountRegistration;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\RegisteredAccount;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class ProcessorReturnsOtherResourceTest extends ApiTestCase
{
    use SetupClassResourcesTrait;
    protected static ?bool $alwaysBootKernel = false;

    public static function getResources(): array
    {
        return [AccountRegistration::class, RegisteredAccount::class];
    }

    public function testLocationIsTheIriOfTheReturnedResource(): void
    {
        self::createClient()->request('POST', '/account_registrations', [
            'json' => ['email' => 'jane@example.com'],
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertResponseHeaderSame('location', '/registered_accounts/1');
        self::assertResponseHeaderSame('content-location', '/registered_accounts/1.jsonld');
        self::assertJsonContains(['@id' => '/registered_accounts/1']);
    }
}
