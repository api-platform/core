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

namespace ApiPlatform\Doctrine\Common;

use ApiPlatform\Doctrine\Common\Filter\LoggerAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\ManagerRegistryAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\NameConverterAwareInterface;
use ApiPlatform\Doctrine\Common\Filter\PropertyAwareFilterInterface;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\State\Util\RequestParser;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

trait ParameterExtensionTrait
{
    use ParameterValueExtractorTrait;

    protected ContainerInterface $filterLocator;
    protected ?ManagerRegistry $managerRegistry = null;
    protected ?LoggerInterface $logger = null;
    protected ?NameConverterInterface $nameConverter = null;

    /**
     * @param object    $filter    the filter instance to configure
     * @param Parameter $parameter the operation parameter associated with the filter
     */
    private function configureFilter(object $filter, Parameter $parameter): void
    {
        if ($this->managerRegistry && $filter instanceof ManagerRegistryAwareInterface && !$filter->hasManagerRegistry()) {
            $filter->setManagerRegistry($this->managerRegistry);
        }

        if ($this->logger && $filter instanceof LoggerAwareInterface && !$filter->hasLogger()) {
            $filter->setLogger($this->logger);
        }

        if ($this->nameConverter && $filter instanceof NameConverterAwareInterface && !$filter->hasNameConverter()) {
            $filter->setNameConverter($this->nameConverter);
        }

        if ($filter instanceof PropertyAwareFilterInterface) {
            $properties = $filter->getProperties() ?? [];

            $propertyKey = $parameter->getProperty() ?? $parameter->getKey();
            foreach ($parameter->getProperties() ?? [$propertyKey] as $property) {
                if (!isset($properties[$property])) {
                    $properties[$property] = $parameter->getFilterContext();
                }
            }

            $filter->setProperties($properties);
        }
    }

    private function getParameterPositions(array $context): ?array
    {
        $positions = [];
        $position = 0;
        foreach ($context['args'] ?? [] as $name => $argument) {
            if (!\is_array($argument)) {
                continue;
            }

            foreach (array_is_list($argument) ? $argument : [$argument] as $item) {
                if (!\is_array($item)) {
                    continue;
                }

                foreach (array_keys($item) as $property) {
                    $positions[\sprintf('%s[%s]', $name, $property)] ??= $position++;
                }
            }
        }

        if ($positions) {
            return $positions;
        }

        $request = $context['request'] ?? null;
        $queryString = $request instanceof Request ? RequestParser::getQueryString($request) : null;
        if (null === $queryString) {
            return null;
        }

        foreach (explode('&', $queryString) as $i => $pair) {
            $positions[urldecode(explode('=', $pair, 2)[0])] ??= $i;
        }

        return $positions;
    }
}
