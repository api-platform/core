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

namespace ApiPlatform\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\State\Util\StateOptionsTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

/**
 * Maps the API resource (DTO) to the entity before persistence.
 *
 * @implements ProcessorInterface<mixed,mixed>
 */
final class ObjectMapperInputProcessor implements ProcessorInterface
{
    use StateOptionsTrait;

    /**
     * @param ProcessorInterface<mixed,mixed>|null $decorated
     */
    public function __construct(
        private readonly ?ObjectMapperInterface $objectMapper,
        private readonly ?ProcessorInterface $decorated = null,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $class = $operation->getInput()['class'] ?? $operation->getClass();

        if (
            $data instanceof Response
            || !$this->objectMapper
            || !($operation->canWrite() ?? true)
            || null === $data
            || null === $class
            || !is_a($data, $class, true)
            || !$operation->canMap()
        ) {
            return $this->decorated ? $this->decorated->process($data, $operation, $uriVariables, $context) : $data;
        }

        $request = $context['request'] ?? null;
        $targetClass = $this->getStateOptionsClass($operation, $operation->getClass());
        $mappedData = $request?->attributes->get('mapped_data');

        // The resource is the persisted object, there is nothing to map
        if (null !== $targetClass && $data instanceof $targetClass && (null === $mappedData || $mappedData instanceof $targetClass)) {
            return $this->decorated ? $this->decorated->process($data, $operation, $uriVariables, $context) : $data;
        }

        $previousData = $context['previous_data'] ?? $request?->attributes->get('previous_data');
        $needsPreviousData = \is_object($previousData) && null !== $targetClass && !$previousData instanceof $targetClass;
        $managedPreviousData = $needsPreviousData && $mappedData instanceof $targetClass ? clone $mappedData : null;

        $mapped = $this->objectMapper->map($data, $mappedData ?? $targetClass);
        $request?->attributes->set('mapped_data', $mapped);

        if ($needsPreviousData) {
            $previousData = $managedPreviousData ?? $this->objectMapper->map($previousData, $targetClass);
            $context['mapped_previous_data'] = $previousData;
            $request?->attributes->set('mapped_previous_data', $previousData);
        }

        return $this->decorated ? $this->decorated->process($mapped, $operation, $uriVariables, $context) : $mapped;
    }
}
