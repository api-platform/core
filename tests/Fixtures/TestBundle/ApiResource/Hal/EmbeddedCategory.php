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
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;

#[Get(
    shortName: 'HalEmbeddedCategory',
    uriTemplate: '/hal_embedded_categories/{id}',
    provider: [self::class, 'provide'],
)]
class EmbeddedCategory
{
    #[ApiProperty(readableLink: true)]
    public ?self $parent = null;

    private int $reads = 0;

    public function __construct(private readonly int $id)
    {
        if ($id > 1) {
            $this->parent = new self($id - 1);
        }
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getReads(): int
    {
        return ++$this->reads;
    }

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        return new self((int) $uriVariables['id']);
    }
}
