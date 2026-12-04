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

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\DottedKeyInput\DottedKeySignup;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class DottedKeyInputTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [DottedKeySignup::class];
    }

    public function testDottedKeyDoesNotWriteIgnoredNestedProperty(): void
    {
        self::createClient()->request('POST', '/dotted_key_signups', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'json' => ['customer' => ['name' => 'mallory'], 'qty' => 1, 'customer.admin' => true],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['name' => 'mallory', 'admin' => false]);
    }
}
