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
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\ResponseInterface;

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
        [$response, $deprecations] = $this->patchAndCollectDeprecations('/merge_patch_settings/1/replace', [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['settings' => ['b' => null, 'c' => ['d' => 1]]],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['b' => null, 'c' => ['d' => 1]], $response->toArray()['settings']);
        $this->assertSame([self::getDeprecationMessage(Settings::class)], $deprecations);
    }

    #[DataProvider('provideOtherContentTypes')]
    public function testMapIsReplacedWhenContentTypeIsNotMergePatch(string $contentType, array $body): void
    {
        $response = self::createClient()->request('PATCH', '/merge_patch_map_formats/1/merge', [
            'headers' => ['Content-Type' => $contentType, 'Accept' => 'application/json'],
            'json' => $body,
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['b' => ['d' => 3]], $response->toArray()['settings']);
    }

    public static function provideOtherContentTypes(): iterable
    {
        yield 'JSON:API' => ['application/vnd.api+json', ['data' => ['type' => 'MergePatchMapFormats', 'attributes' => ['settings' => ['b' => ['d' => 3]]]]]];
        yield 'JSON sharing the format of merge-patch' => ['application/json', ['settings' => ['b' => ['d' => 3]]]];
    }

    public function testMergePatchMergesMapWhenContentTypeHasParameters(): void
    {
        $response = self::createClient()->request('PATCH', '/merge_patch_map_formats/1/merge', [
            'headers' => ['Content-Type' => 'Application/Merge-Patch+JSON; charset=utf-8', 'Accept' => 'application/json'],
            'json' => ['settings' => ['b' => ['d' => 3]]],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['a' => 1, 'b' => ['c' => 2, 'd' => 3]], $response->toArray()['settings']);
    }

    #[DataProvider('provideDifferingMaps')]
    public function testUnsetOptionIsDeprecatedWhenMergingWouldDiffer(array $settings): void
    {
        [$response, $deprecations] = $this->patchAndCollectDeprecations('/merge_patch_map_formats/1', [
            'headers' => ['Content-Type' => 'application/merge-patch+json', 'Accept' => 'application/json'],
            'json' => ['settings' => $settings],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($settings, $response->toArray()['settings']);
        $this->assertSame([self::getDeprecationMessage(MergePatchMapFormats::class)], $deprecations);
    }

    public static function provideDifferingMaps(): iterable
    {
        yield 'missing key' => [['b' => ['c' => 2]]];
        yield 'missing nested key' => [['a' => 1, 'b' => ['d' => 3]]];
        yield 'null value' => [['a' => null, 'b' => ['c' => 2]]];
    }

    #[DataProvider('provideRequestsWithoutDeprecation')]
    public function testUnsetOptionIsNotDeprecated(string $uri, string $contentType, array $body): void
    {
        [, $deprecations] = $this->patchAndCollectDeprecations($uri, [
            'headers' => ['Content-Type' => $contentType, 'Accept' => 'application/json'],
            'json' => $body,
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame([], $deprecations);
    }

    public static function provideRequestsWithoutDeprecation(): iterable
    {
        $body = ['settings' => ['b' => ['d' => 3]]];

        yield 'explicit true' => ['/merge_patch_map_formats/1/merge', 'application/merge-patch+json', $body];
        yield 'explicit false' => ['/merge_patch_map_formats/1/replace', 'application/merge-patch+json', $body];
        yield 'same result' => ['/merge_patch_map_formats/1', 'application/merge-patch+json', ['settings' => ['b' => ['c' => 4], 'a' => 1]]];
        yield 'not a merge-patch' => ['/merge_patch_map_formats/1', 'application/json', $body];
        yield 'JSON:API' => ['/merge_patch_map_formats/1', 'application/vnd.api+json', ['data' => ['type' => 'MergePatchMapFormats', 'attributes' => $body]]];
    }

    /**
     * @return array{ResponseInterface, list<string>}
     */
    private function patchAndCollectDeprecations(string $uri, array $options): array
    {
        $client = self::createClient();
        $deprecations = [];
        $previous = set_error_handler(static function (int $type, string $message, string $file, int $line) use (&$deprecations, &$previous) {
            if (str_contains($message, 'api_merge_patch_maps')) {
                $deprecations[] = $message;

                return true;
            }

            return $previous ? $previous($type, $message, $file, $line) : false;
        });

        try {
            return [$client->request('PATCH', $uri, $options), $deprecations];
        } finally {
            restore_error_handler();
        }
    }

    private static function getDeprecationMessage(string $class): string
    {
        return \sprintf('Since api-platform/core 5.2: Not setting the "api_merge_patch_maps" denormalization context option is deprecated when a merge-patch request updates the string-keyed map "%s::$settings". Set it to "true" to merge the map, it will be the default in 6.0, or to "false" to keep replacing it.', $class);
    }
}
