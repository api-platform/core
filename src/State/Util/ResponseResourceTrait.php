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

namespace ApiPlatform\State\Util;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\Util\ClassInfoTrait;
use ApiPlatform\Metadata\Util\ViewOperationHelper;
use Symfony\Component\HttpFoundation\Request;

/**
 * Resolves the resource a response describes, shared by the status and the headers of a response.
 *
 * @internal
 */
trait ResponseResourceTrait
{
    use ClassInfoTrait;
    private ?ResourceClassResolverInterface $resourceClassResolver;

    /**
     * @param array<string, mixed> $context
     *
     * @return array{object, array<string, mixed>}|null the object to give to the IRI converter and the IRI converter context
     */
    private function getResponseResource(Request $request, HttpOperation $operation, array $context): ?array
    {
        $originalData = $context['original_data'] ?? null;
        $resourceClass = $operation->getClass();
        $output = $operation->getOutput();
        if (!\is_object($originalData) || !$resourceClass || (\is_array($output) && \array_key_exists('class', $output) && null === $output['class'])) {
            return null;
        }

        if ($originalData instanceof $resourceClass) {
            return [$originalData, []];
        }

        if (ViewOperationHelper::isView($operation)) {
            return [$originalData, ['item_uri_template' => ViewOperationHelper::getItemUriTemplate($operation)]];
        }

        if (\is_object($persistedData = $request->attributes->get('persisted_data'))) {
            return [$persistedData, ['force_resource_class' => $resourceClass]];
        }

        // The output class is collected as a blank node resource, it has no IRI of its own
        $originalDataClass = $this->getObjectClass($originalData);
        if ($originalDataClass !== ($output['class'] ?? null) && $this->resourceClassResolver?->isResourceClass($originalDataClass)) {
            return [$originalData, []];
        }

        return null;
    }
}
