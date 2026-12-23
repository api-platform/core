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
use ApiPlatform\Metadata\Post;
use Symfony\Component\Validator\Constraints as Assert;

#[Post(uriTemplate: '/secured_relation_books', collectDenormalizationErrors: true, processor: [self::class, 'process'])]
class SecuredRelationBook
{
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    #[Assert\NotNull]
    #[ApiProperty(
        securityPostDenormalize: 'object.library.id == 1',
        extraProperties: ['throw_on_access_denied' => true],
    )]
    public SecuredRelationLibrary $library;

    public static function process(self $data): self
    {
        $data->id = 1;

        return $data;
    }
}
