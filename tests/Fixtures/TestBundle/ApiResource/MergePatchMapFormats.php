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
use ApiPlatform\Metadata\Patch;

#[Get(uriTemplate: '/merge_patch_map_formats/{id}', provider: [self::class, 'provide'])]
#[Patch(
    uriTemplate: '/merge_patch_map_formats/{id}',
    inputFormats: self::INPUT_FORMATS,
    provider: [self::class, 'provide'],
    processor: [self::class, 'process'],
)]
#[Patch(
    uriTemplate: '/merge_patch_map_formats/{id}/merge',
    inputFormats: self::INPUT_FORMATS,
    denormalizationContext: ['api_merge_patch_maps' => true],
    provider: [self::class, 'provide'],
    processor: [self::class, 'process'],
)]
#[Patch(
    uriTemplate: '/merge_patch_map_formats/{id}/replace',
    inputFormats: self::INPUT_FORMATS,
    denormalizationContext: ['api_merge_patch_maps' => false],
    provider: [self::class, 'provide'],
    processor: [self::class, 'process'],
)]
class MergePatchMapFormats
{
    private const INPUT_FORMATS = [
        'json' => ['application/merge-patch+json', 'application/json'],
        'jsonapi' => ['application/vnd.api+json'],
    ];

    public int $id;

    /**
     * @var array<string, mixed>
     */
    public array $settings = [];

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        $resource = new self();
        $resource->id = (int) $uriVariables['id'];
        $resource->settings = ['a' => 1, 'b' => ['c' => 2]];

        return $resource;
    }

    public static function process(mixed $data): mixed
    {
        return $data;
    }
}
