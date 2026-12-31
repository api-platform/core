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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\PreviousDataNested\PreviousDataNestedAccount;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class PreviousDataNestedObjectTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [PreviousDataNestedAccount::class];
    }

    public function testPatchKeepsNestedObjectInPreviousData(): void
    {
        self::createClient()->request('PATCH', '/previous_data_nested/1', [
            'json' => ['name' => 'new', 'settings' => ['method' => 'sms']],
            'headers' => ['content-type' => 'application/merge-patch+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            'name' => 'new',
            'settings' => ['method' => 'sms'],
            'previousName' => 'old',
            'previousMethod' => 'app',
        ]);
    }
}
