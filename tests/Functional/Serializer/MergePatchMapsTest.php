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

namespace ApiPlatform\Tests\Functional\Serializer;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\MergePatchMapFormats;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\Settings;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class MergePatchMapsTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    public static function getResources(): array
    {
        return [Settings::class, MergePatchMapFormats::class];
    }

    public function testMergePatchMergesMapWhenOptedIn(): void
    {
        $response = self::createClient()->request('PATCH', '/merge_patch_settings/1', [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['settings' => ['b' => null, 'c' => ['d' => 1]]],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['a' => 1, 'c' => ['e' => 2, 'd' => 1]], $response->toArray()['settings']);
    }

    public function testMergePatchValidatesMergedMap(): void
    {
        self::createClient()->request('PATCH', '/merge_patch_settings/1', [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['settings' => ['x' => 1]],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains(['violations' => [['propertyPath' => 'settings']]]);
    }

    public function testMergePatchReplacesMapWithoutOptIn(): void
    {
        $client = self::createClient();
        $deprecations = [];
        set_error_handler(static function (int $type, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $response = $client->request('PATCH', '/merge_patch_settings/1/replace', [
                'headers' => ['Content-Type' => 'application/merge-patch+json'],
                'json' => ['settings' => ['b' => null, 'c' => ['d' => 1]]],
            ]);
        } finally {
            restore_error_handler();
        }

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['b' => null, 'c' => ['d' => 1]], $response->toArray()['settings']);
        $this->assertContains(\sprintf('Since api-platform/core 5.2: Not setting the "api_merge_patch_maps" denormalization context option is deprecated when a merge-patch request updates the string-keyed map "%s::$settings". Set it to "true" to merge the map, it will be the default in 6.0, or to "false" to keep replacing it, in the operation\'s denormalizationContext or the serializer default context.', Settings::class), $deprecations);
    }

    public function testMapIsReplacedWhenContentTypeIsNotMergePatch(): void
    {
        $response = self::createClient()->request('PATCH', '/merge_patch_map_formats/1/merge', [
            'headers' => ['Content-Type' => 'application/vnd.api+json', 'Accept' => 'application/json'],
            'json' => ['data' => ['type' => 'MergePatchMapFormats', 'attributes' => ['settings' => ['b' => ['d' => 3]]]]],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['b' => ['d' => 3]], $response->toArray()['settings']);
    }
}
