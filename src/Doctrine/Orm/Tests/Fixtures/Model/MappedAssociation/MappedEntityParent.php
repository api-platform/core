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

namespace ApiPlatform\Doctrine\Orm\Tests\Fixtures\Model\MappedAssociation;

use Symfony\Component\ObjectMapper\Attribute\Map;

class MappedEntityParent
{
    #[Map(target: 'inheritedRename')]
    private ?object $inheritedOriginal = null;

    public function getInheritedOriginal(): ?object
    {
        return $this->inheritedOriginal;
    }
}
