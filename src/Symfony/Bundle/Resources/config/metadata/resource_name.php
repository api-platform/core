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

use ApiPlatform\Metadata\Resource\Factory\AttributesResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\CachedResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ClassNameResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ConcernsResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ExtractorResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\InputOutputResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\PhpFileResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Symfony\Metadata\Resource\Factory\ControllerApiOperationResourceNameCollectionFactory;

return function (ContainerConfigurator $container) {
    $services = $container->services();

    $services->set('api_platform.cache.metadata.resource')
        ->parent('cache.system')
        ->tag('cache.pool');

    $services->set('api_platform.metadata.resource.name_collection_factory.cached', CachedResourceNameCollectionFactory::class)
        ->decorate('api_platform.metadata.resource.name_collection_factory', null, -10)
        ->args([
            service('api_platform.cache.metadata.resource'),
            service('api_platform.metadata.resource.name_collection_factory.cached.inner'),
        ]);

    $services->set('api_platform.metadata.resource.name_collection_factory.input_output', InputOutputResourceNameCollectionFactory::class)
        ->decorate('api_platform.metadata.resource.name_collection_factory', null, -5)
        ->args([
            service('api_platform.metadata.resource.name_collection_factory.input_output.inner'),
            [
                service('api_platform.metadata.resource_extractor.xml'),
                service('api_platform.metadata.resource_extractor.php_file'),
                service('api_platform.metadata.resource_extractor.yaml')->ignoreOnInvalid(),
            ],
            service('serializer.mapping.class_discriminator_resolver')->ignoreOnInvalid(),
            service('logger')->ignoreOnInvalid(),
        ]);

    $services->alias('api_platform.metadata.resource.name_collection_factory', 'api_platform.metadata.resource.name_collection_factory.xml');

    $services->set('api_platform.metadata.resource.name_collection_factory.xml', ExtractorResourceNameCollectionFactory::class)
        ->args([service('api_platform.metadata.resource_extractor.xml')]);

    $services->set('api_platform.metadata.resource.name_collection_factory.php_file', PhpFileResourceNameCollectionFactory::class)
        ->decorate('api_platform.metadata.resource.name_collection_factory', null, 900)
        ->args([
            service('api_platform.metadata.resource_extractor.php_file'),
            service('api_platform.metadata.resource.name_collection_factory.php_file.inner'),
        ]);

    $services->set('api_platform.metadata.resource.name_collection_factory.concerns', ConcernsResourceNameCollectionFactory::class)
        ->decorate('api_platform.metadata.resource.name_collection_factory', null, 800)
        ->args([
            '%api_platform.resource_class_directories%',
            service('api_platform.metadata.resource.name_collection_factory.concerns.inner'),
        ]);

    $services->alias(ResourceNameCollectionFactoryInterface::class, 'api_platform.metadata.resource.name_collection_factory');

    $services->set('api_platform.metadata.resource.name_collection_factory.attributes', AttributesResourceNameCollectionFactory::class)
        ->decorate('api_platform.metadata.resource.name_collection_factory', null, 0)
        ->args([
            '%api_platform.resource_class_directories%',
            service('api_platform.metadata.resource.name_collection_factory.attributes.inner'),
        ]);

    $services->set('api_platform.metadata.resource.name_collection_factory.class_name', ClassNameResourceNameCollectionFactory::class)
        ->decorate('api_platform.metadata.resource.name_collection_factory', null, 0)
        ->args([
            '%api_platform.class_name_resources%',
            service('api_platform.metadata.resource.name_collection_factory.class_name.inner'),
        ]);

    $services->set('api_platform.metadata.resource.name_collection_factory.controller_api_operation', ControllerApiOperationResourceNameCollectionFactory::class)
        ->decorate('api_platform.metadata.resource.name_collection_factory', null, 0)
        ->args([
            service('api_platform.metadata.resource.name_collection_factory.controller_api_operation.inner'),
            '%api_platform.controller_operation_resources%',
        ]);
};
