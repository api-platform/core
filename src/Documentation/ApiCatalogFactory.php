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

namespace ApiPlatform\Documentation;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Exception\OperationNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use Symfony\Component\WebLink\Link;

/**
 * Builds the links of the API catalog document.
 *
 * The catalog is anchored on the API entrypoint and advertises the exposed collections ("item"),
 * the machine-readable descriptions of the API ("service-desc") and its human-readable
 * documentation ("service-doc").
 *
 * Collection operations hidden from the Hydra documentation ("hideHydraOperation") are not listed.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9727.html
 * @see https://www.rfc-editor.org/rfc/rfc8631.html
 *
 * @author Florent Morselli <florent.morselli@spomky-labs.com>
 */
final class ApiCatalogFactory
{
    public const ROUTE_NAME = 'api_catalog';

    /**
     * The profile identifying an "application/linkset+json" document as an API catalog.
     */
    public const PROFILE = 'https://www.rfc-editor.org/info/rfc9727';

    /**
     * Documentation formats, mapped to the link relation type they are described by.
     *
     * The OpenAPI and Hydra documentations both describe the API for machines, the link type tells them apart.
     */
    private const DOCUMENTATION_RELATIONS = [
        'jsonopenapi' => 'service-desc',
        'yamlopenapi' => 'service-desc',
        'jsonld' => 'service-desc',
        'html' => 'service-doc',
    ];

    /**
     * @param array<string, string[]> $docsFormats
     */
    public function __construct(
        private readonly ResourceNameCollectionFactoryInterface $resourceNameCollectionFactory,
        private readonly ResourceMetadataCollectionFactoryInterface $resourceMetadataFactory,
        private readonly IriConverterInterface $iriConverter,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly array $docsFormats = [],
        private readonly bool $docsEnabled = true,
    ) {
    }

    public function getUrl(): string
    {
        return $this->urlGenerator->generate(self::ROUTE_NAME, [], UrlGeneratorInterface::ABS_URL);
    }

    /**
     * @return \Traversable<Link>
     */
    public function create(): \Traversable
    {
        $entrypoint = $this->urlGenerator->generate('api_entrypoint', [], UrlGeneratorInterface::ABS_URL);

        yield (new Link('item', $entrypoint))->withAttribute('anchor', $this->getUrl());

        foreach ($this->getCollectionIris() as $iri) {
            yield (new Link('item', $iri))->withAttribute('anchor', $entrypoint);
        }

        if (!$this->docsEnabled) {
            return;
        }

        foreach (self::DOCUMENTATION_RELATIONS as $format => $rel) {
            if (!$mimeTypes = $this->docsFormats[$format] ?? null) {
                continue;
            }

            // The human-readable documentation is content negotiated, the other ones are explicit
            $parameters = 'html' === $format ? [] : ['_format' => $format];

            yield (new Link($rel, $this->urlGenerator->generate('api_doc', $parameters, UrlGeneratorInterface::ABS_URL)))
                ->withAttribute('anchor', $entrypoint)
                ->withAttribute('type', $mimeTypes[array_key_first($mimeTypes)]);
        }
    }

    /**
     * Every collection of a resource is listed, but a collection exposed by several operations is listed once.
     *
     * @return iterable<string>
     */
    private function getCollectionIris(): iterable
    {
        $seen = [];

        foreach ($this->resourceNameCollectionFactory->create() as $resourceClass) {
            foreach ($this->resourceMetadataFactory->create($resourceClass) as $resource) {
                foreach ($resource->getOperations() ?? [] as $operation) {
                    if (true === $operation->getHideHydraOperation() || !$operation instanceof CollectionOperationInterface) {
                        continue;
                    }

                    try {
                        $iri = $this->iriConverter->getIriFromResource($resourceClass, UrlGeneratorInterface::ABS_URL, $operation);
                    } catch (InvalidArgumentException|OperationNotFoundException) {
                        // Collections whose IRI cannot be generated, such as the ones with URI variables, are skipped
                        continue;
                    }

                    if (isset($seen[$iri])) {
                        continue;
                    }

                    $seen[$iri] = true;

                    yield $iri;
                }
            }
        }
    }
}
