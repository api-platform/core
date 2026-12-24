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

namespace ApiPlatform\Doctrine\Orm\Tests\Fixtures\Entity;

use ApiPlatform\Metadata\ApiProperty;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

class UriTemplateEmbeddedRelation
{
    #[ApiProperty(uriTemplate: '/property-collection-relations')]
    #[Groups('read')]
    public Collection $relation;

    #[ApiProperty(uriTemplate: '/property-collection-relations')]
    #[SerializedName('items')]
    #[Groups('read')]
    public Collection $renamedRelation;

    public function __construct()
    {
        $this->relation = new ArrayCollection();
        $this->renamedRelation = new ArrayCollection();
    }

    #[ApiProperty(readableLink: true)]
    #[SerializedName('relation')]
    #[Groups('embed')]
    public function getEmbeddedRelation(): array
    {
        return $this->relation->getValues();
    }

    #[ApiProperty(readableLink: true)]
    #[Groups('embed')]
    public function getItems(): array
    {
        return $this->renamedRelation->getValues();
    }
}
