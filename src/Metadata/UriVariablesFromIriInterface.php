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

namespace ApiPlatform\Metadata;

use ApiPlatform\Metadata\Exception\InvalidArgumentException;

/**
 * Extracts the URI variables of an item from its IRI, without loading the item.
 */
interface UriVariablesFromIriInterface
{
    /**
     * Retrieves the URI variables (identifiers) of the item an IRI references, without loading the item.
     *
     * The returned array is keyed by URI variable name (for example `['id' => 1]`, or `['companyId' => 1]` for a
     * subresource), values converted to the identifier's type. A composite identifier is split into its parts, keyed by
     * identifier name (`/dummies/first=1;second=2` gives `['first' => 1, 'second' => 2]`), so the result can not be used
     * as the `uri_variables` context of {@see IriConverterInterface::getIriFromResource()}.
     *
     * The item is neither loaded nor checked: it may not exist and no operation security runs. Use it for IRIs you
     * trust (built by your code); treat the result of a client-provided IRI as user input and pass `resource_class` in
     * the context so an IRI of another resource throws.
     *
     * @param array<string, mixed> $context
     *
     * @phpstan-param array<string, mixed> $context
     *
     * @psalm-param array{resource_class?: string|class-string, uri_variables?: array<string, string>, ...<string, mixed>} $context
     *
     * @throws InvalidArgumentException when no route matches the IRI, the IRI references a collection, or it does not reference the expected resource
     *
     * @return array<string, mixed>
     */
    public function getUriVariablesFromIri(string $iri, array $context = [], ?Operation $operation = null): array;
}
