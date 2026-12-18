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

namespace ApiPlatform\Doctrine\Orm\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\State\Util\StateOptionsTrait;

/**
 * @internal
 */
final class BatchFetchProvider implements ProviderInterface
{
    use StateOptionsTrait;

    public function __construct(private readonly ProviderInterface $decorated, private readonly BatchRelationLoader $batchRelationLoader)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $result = $this->decorated->provide($operation, $uriVariables, $context);

        $entityClass = $this->getStateOptionsClass($operation, $operation->getClass(), Options::class);
        $this->batchRelationLoader->load($result, $operation, $entityClass);

        return $result;
    }
}
