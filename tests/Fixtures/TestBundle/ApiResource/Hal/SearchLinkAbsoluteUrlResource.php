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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\Hal;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\UrlGeneratorInterface;

#[ApiResource(
    shortName: 'HalSearchLinkAbsoluteUrl',
    operations: [
        new GetCollection(
            uriTemplate: '/hal_search_link_absolute_url',
            urlGenerationStrategy: UrlGeneratorInterface::ABS_URL,
            parameters: ['name' => new QueryParameter(property: 'name')],
            provider: [self::class, 'provideCollection'],
        ),
    ],
)]
class SearchLinkAbsoluteUrlResource
{
    #[ApiProperty(identifier: true)]
    public int $id = 1;

    public string $name = '';

    /**
     * @return self[]
     */
    public static function provideCollection(): array
    {
        return [];
    }
}
