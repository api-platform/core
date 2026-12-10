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

namespace ApiPlatform\Metadata\Resource;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Util\UriTemplateHelper;

/**
 * An operation whose output class is not its class and whose item template resolves to an operation is a view of
 * the resource of that operation. Item templates are matched like the OperationMetadataFactory does.
 *
 * @internal
 */
final class ViewResolver implements ViewResolverInterface
{
    /**
     * @var array<string, HttpOperation> the operation each view resolves to, by class and name of the view
     */
    private array $itemOperations = [];

    /**
     * @var array<string, HttpOperation> the operation each view item template resolves to
     */
    private array $itemOperationsByTemplate = [];

    /**
     * @var array<string, list<HttpOperation>> the views, by short name of the operation they resolve to
     */
    private array $views = [];

    /**
     * @param iterable<HttpOperation> $operations every operation of every resource
     */
    public function __construct(iterable $operations = [])
    {
        $candidates = [];
        $byTemplate = [];
        $byStrippedTemplate = [];
        foreach ($operations as $operation) {
            if (null !== $itemUriTemplate = $this->getViewItemUriTemplate($operation)) {
                $candidates[] = [$operation, $itemUriTemplate];
            }

            if (null !== $uriTemplate = $operation->getUriTemplate()) {
                $byTemplate[$uriTemplate] ??= $operation;
                $byStrippedTemplate[UriTemplateHelper::withoutFormatSuffix($uriTemplate)] ??= $operation;
            }

            if (null !== $name = $operation->getName()) {
                $byTemplate[$name] ??= $operation;
            }
        }

        foreach ($candidates as [$view, $itemUriTemplate]) {
            if (null === $itemOperation = $byTemplate[$itemUriTemplate] ?? $byStrippedTemplate[UriTemplateHelper::withoutFormatSuffix($itemUriTemplate)] ?? null) {
                continue;
            }

            $this->itemOperations[$this->getKey($view)] = $itemOperation;
            $this->itemOperationsByTemplate[$itemUriTemplate] = $itemOperation;
            $this->views[$itemOperation->getShortName() ?? ''][] = $view;
        }
    }

    public function getItemUriTemplate(Operation $operation): ?string
    {
        if (method_exists($operation, 'getItemUriTemplate')) {
            return $operation->getItemUriTemplate();
        }

        return $operation instanceof HttpOperation && $this->hasOutputClass($operation) ? $operation->getCanonicalUriTemplate() : null;
    }

    public function getViewOf(Operation $operation): ?HttpOperation
    {
        return $this->itemOperations[$this->getKey($operation)] ?? null;
    }

    public function getItemOperation(string $itemUriTemplate): ?HttpOperation
    {
        return $this->itemOperationsByTemplate[$itemUriTemplate] ?? null;
    }

    public function getViews(string $shortName): array
    {
        return $this->views[$shortName] ?? [];
    }

    private function getViewItemUriTemplate(Operation $operation): ?string
    {
        return $this->hasOutputClass($operation) ? $this->getItemUriTemplate($operation) : null;
    }

    private function hasOutputClass(Operation $operation): bool
    {
        $outputClass = $operation->getOutput()['class'] ?? null;

        return null !== $outputClass && $outputClass !== $operation->getClass();
    }

    private function getKey(Operation $operation): string
    {
        return $operation->getClass().'::'.$operation->getName();
    }
}
