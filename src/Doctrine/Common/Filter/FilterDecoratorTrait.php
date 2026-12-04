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

namespace ApiPlatform\Doctrine\Common\Filter;

/**
 * Passes the manager registry and the logger of a filter to the filters it decorates.
 *
 * @internal
 */
trait FilterDecoratorTrait
{
    /**
     * Gives the decorated filter the manager registry and the logger of this filter.
     */
    private function passDependenciesTo(object $filter): void
    {
        if ($filter instanceof ManagerRegistryAwareInterface) {
            $filter->setManagerRegistry($this->getManagerRegistry());
        }

        if ($filter instanceof LoggerAwareInterface) {
            $filter->setLogger($this->getLogger());
        }
    }

    /**
     * Gives the decorated filter the manager registry and the logger of this filter, when it has none.
     */
    private function passMissingDependenciesTo(object $filter): void
    {
        if ($filter instanceof ManagerRegistryAwareInterface && !$filter->hasManagerRegistry() && $this->hasManagerRegistry()) {
            $filter->setManagerRegistry($this->getManagerRegistry());
        }

        if ($filter instanceof LoggerAwareInterface && !$filter->hasLogger() && $this->hasLogger()) {
            $filter->setLogger($this->getLogger());
        }
    }
}
