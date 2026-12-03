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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use ApiPlatform\JsonLd\ContextBuilder;
use ApiPlatform\JsonLd\Serializer\ErrorNormalizer;
use ApiPlatform\JsonLd\Serializer\ItemDenormalizer;
use ApiPlatform\JsonLd\Serializer\ItemNormalizer;
use ApiPlatform\JsonLd\Serializer\ObjectNormalizer;
use ApiPlatform\JsonLd\Serializer\PotentialActionNormalizer;
use ApiPlatform\Serializer\JsonEncoder;
use ApiPlatform\Symfony\Validator\Serializer\ValidationExceptionNormalizer;

return static function (ContainerConfigurator $container) {
    $services = $container->services();

    $services->set('api_platform.jsonld.context_builder', ContextBuilder::class)
        ->args([
            service('api_platform.metadata.resource.name_collection_factory'),
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('api_platform.metadata.property.name_collection_factory'),
            service('api_platform.metadata.property.metadata_factory'),
            service('api_platform.router'),
            service('api_platform.symfony.iri_converter.skolem'),
            service('api_platform.name_converter'),
            '%api_platform.serializer.default_context%',
            service('api_platform.serializer.subtype_resolver')->ignoreOnInvalid(),
            service('api_platform.metadata.resource.view_resolver_factory'),
        ]);

    $services->set('api_platform.jsonld.normalizer.item', ItemNormalizer::class)
        ->args([
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('api_platform.metadata.property.name_collection_factory'),
            service('api_platform.metadata.property.metadata_factory'),
            service('api_platform.iri_converter'),
            service('api_platform.resource_class_resolver'),
            service('api_platform.jsonld.context_builder'),
            service('api_platform.property_accessor'),
            service('api_platform.name_converter')->ignoreOnInvalid(),
            service('serializer.mapping.class_metadata_factory')->ignoreOnInvalid(),
            '%api_platform.serializer.default_context%',
            service('api_platform.security.resource_access_checker')->ignoreOnInvalid(),
            service('api_platform.http_cache.tag_collector')->ignoreOnInvalid(),
            service('api_platform.metadata.operation.metadata_factory')->ignoreOnInvalid(),
            service('api_platform.serializer.operation_resource_resolver'),
        ])
        ->arg('$subtypeResolver', service('api_platform.serializer.subtype_resolver')->ignoreOnInvalid())
        ->arg('$viewResolverFactory', service('api_platform.metadata.resource.view_resolver_factory'))
        ->tag('serializer.normalizer', ['priority' => -890])
        ->tag('kernel.reset', ['method' => '?reset']);

    $services->set('api_platform.jsonld.normalizer.item.potential_action', PotentialActionNormalizer::class)
        ->decorate('api_platform.jsonld.normalizer.item', null, 0)
        ->args([
            service('api_platform.jsonld.normalizer.item.potential_action.inner'),
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('api_platform.metadata.property.name_collection_factory'),
            service('api_platform.metadata.property.metadata_factory'),
            service('api_platform.api.identifiers_extractor'),
            service('api_platform.router'),
            service('serializer.mapping.class_discriminator_resolver')->ignoreOnInvalid(),
            service('api_platform.name_converter')->ignoreOnInvalid(),
            service('api_platform.security.resource_access_checker')->ignoreOnInvalid(),
        ]);

    $services->set('api_platform.jsonld.denormalizer.item', ItemDenormalizer::class)
        ->args([
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('api_platform.metadata.property.name_collection_factory'),
            service('api_platform.metadata.property.metadata_factory'),
            service('api_platform.iri_converter'),
            service('api_platform.resource_class_resolver'),
            service('api_platform.property_accessor'),
            service('api_platform.name_converter')->ignoreOnInvalid(),
            service('serializer.mapping.class_metadata_factory')->ignoreOnInvalid(),
            '%api_platform.serializer.default_context%',
            service('api_platform.security.resource_access_checker')->ignoreOnInvalid(),
            service('api_platform.http_cache.tag_collector')->ignoreOnInvalid(),
            service('api_platform.serializer.operation_resource_resolver'),
        ])
        ->arg('$subtypeResolver', service('api_platform.serializer.subtype_resolver')->ignoreOnInvalid())
        ->tag('serializer.normalizer', ['priority' => -889])
        ->tag('kernel.reset', ['method' => '?reset']);

    $services->set('api_platform.jsonld.normalizer.error', ErrorNormalizer::class)
        ->args([
            service('api_platform.jsonld.normalizer.item'),
            '%api_platform.serializer.default_context%',
        ])
        ->tag('serializer.normalizer', ['priority' => -880]);

    $services->set('api_platform.jsonld.normalizer.object', ObjectNormalizer::class)
        ->args([
            service('api_platform.normalizer.object'),
            service('api_platform.iri_converter'),
            service('api_platform.jsonld.context_builder'),
        ])
        ->tag('serializer.normalizer', ['priority' => -995]);

    $services->set('api_platform.jsonld.normalizer.validation_exception', ValidationExceptionNormalizer::class)
        ->args([
            service('api_platform.jsonld.normalizer.error'),
            service('api_platform.name_converter')->ignoreOnInvalid(),
        ])
        ->tag('serializer.normalizer', ['priority' => -800]);

    $services->set('api_platform.jsonld.encoder', JsonEncoder::class)
        ->args([
            'jsonld',
            service('serializer.json.encoder')->nullOnInvalid(),
        ])
        ->tag('serializer.encoder');
};
