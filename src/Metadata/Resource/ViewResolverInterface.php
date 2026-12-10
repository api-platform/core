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

/**
 * Tells which operations are views of another resource.
 */
interface ViewResolverInterface
{
    /**
     * The item template the serializer uses for the IRI of what the operation returns.
     */
    public function getItemUriTemplate(Operation $operation): ?string;

    /**
     * The item operation the view resolves to, null when the operation is not a view.
     */
    public function getViewOf(Operation $operation): ?HttpOperation;

    /**
     * The operation the item template of a view resolves to.
     */
    public function getItemOperation(string $itemUriTemplate): ?HttpOperation;

    /**
     * @return list<HttpOperation>
     */
    public function getViews(string $shortName): array;
}
