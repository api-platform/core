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

namespace ApiPlatform\Tests\Fixtures\TestBundle\State\EagerLoadingStateOptions;

use ApiPlatform\Doctrine\Orm\State\CollectionProvider;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerEditionReportOutput;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerEdition;

final class EagerEditionReportProvider implements ProviderInterface
{
    public function __construct(private readonly CollectionProvider $collectionProvider)
    {
    }

    /**
     * @return list<EagerEditionReportOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $reports = [];
        /** @var EagerEdition $edition */
        foreach ($this->collectionProvider->provide($operation, $uriVariables, $context) as $edition) {
            $reports[] = new EagerEditionReportOutput($edition->label);
        }

        return $reports;
    }
}
