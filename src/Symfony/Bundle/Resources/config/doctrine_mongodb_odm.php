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

use ApiPlatform\Doctrine\Common\Metadata\Property\DoctrineDiscriminatorSerializerPropertyMetadataFactory;
use ApiPlatform\Doctrine\Common\State\PersistProcessor;
use ApiPlatform\Doctrine\Common\State\RemoveProcessor;
use ApiPlatform\Doctrine\Odm\Extension\FilterExtension;
use ApiPlatform\Doctrine\Odm\Extension\OrderExtension;
use ApiPlatform\Doctrine\Odm\Extension\PaginationExtension;
use ApiPlatform\Doctrine\Odm\Extension\ParameterExtension;
use ApiPlatform\Doctrine\Odm\Filter\BooleanFilter;
use ApiPlatform\Doctrine\Odm\Filter\DateFilter;
use ApiPlatform\Doctrine\Odm\Filter\EndSearchFilter;
use ApiPlatform\Doctrine\Odm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Odm\Filter\ExistsFilter;
use ApiPlatform\Doctrine\Odm\Filter\IriFilter;
use ApiPlatform\Doctrine\Odm\Filter\NumericFilter;
use ApiPlatform\Doctrine\Odm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Odm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Odm\Filter\RangeFilter;
use ApiPlatform\Doctrine\Odm\Filter\SearchFilter;
use ApiPlatform\Doctrine\Odm\Filter\SortFilter;
use ApiPlatform\Doctrine\Odm\Filter\StartSearchFilter;
use ApiPlatform\Doctrine\Odm\Filter\WordStartSearchFilter;
use ApiPlatform\Doctrine\Odm\Metadata\Property\DoctrineMongoDbOdmPropertyMetadataFactory;
use ApiPlatform\Doctrine\Odm\Metadata\Resource\DoctrineMongoDbOdmParameterResourceMetadataCollectionFactory;
use ApiPlatform\Doctrine\Odm\Metadata\Resource\DoctrineMongoDbOdmResourceCollectionMetadataFactory;
use ApiPlatform\Doctrine\Odm\PropertyInfo\DoctrineExtractor;
use ApiPlatform\Doctrine\Odm\Serializer\DoctrineOdmOperationResourceClassResolver;
use ApiPlatform\Doctrine\Odm\State\CollectionProvider;
use ApiPlatform\Doctrine\Odm\State\ItemProvider;
use ApiPlatform\Doctrine\Odm\State\LinksHandler;
use Doctrine\Persistence\Mapping\ClassMetadataFactory;

return function (ContainerConfigurator $container) {
    $services = $container->services();

    $services->set('api_platform.doctrine_mongodb.odm.default_document_manager.property_info_extractor', DoctrineExtractor::class)
        ->args([service('doctrine_mongodb.odm.default_document_manager')])
        ->tag('property_info.list_extractor', ['priority' => -1001])
        ->tag('property_info.type_extractor', ['priority' => -999])
        ->tag('property_info.access_extractor', ['priority' => -999]);

    $services->set('api_platform.doctrine.metadata_factory', ClassMetadataFactory::class)->factory([service('doctrine_mongodb.odm.default_document_manager'), 'getMetadataFactory']);

    $services->set('api_platform.serializer.operation_resource_resolver', DoctrineOdmOperationResourceClassResolver::class);

    $services->set('api_platform.doctrine_mongodb.odm.state.remove_processor', RemoveProcessor::class)
        ->args([service('doctrine_mongodb')])
        ->tag('api_platform.state_processor', ['priority' => -100, 'key' => 'api_platform.doctrine_mongodb.odm.state.remove_processor'])
        ->tag('api_platform.state_processor', ['priority' => -100, 'key' => 'ApiPlatform\Doctrine\Common\State\RemoveProcessor']);

    $services->alias(RemoveProcessor::class, 'api_platform.doctrine_mongodb.odm.state.remove_processor');

    $services->set('api_platform.doctrine_mongodb.odm.state.persist_processor', PersistProcessor::class)
        ->args([service('doctrine_mongodb')])
        ->tag('api_platform.state_processor', ['priority' => -100, 'key' => 'api_platform.doctrine_mongodb.odm.state.persist_processor'])
        ->tag('api_platform.state_processor', ['priority' => -100, 'key' => 'ApiPlatform\Doctrine\Common\State\PersistProcessor']);

    $services->alias(PersistProcessor::class, 'api_platform.doctrine_mongodb.odm.state.persist_processor');

    $services->set('api_platform.doctrine_mongodb.odm.search_filter', SearchFilter::class)
        ->abstract()
        ->arg(0, service('doctrine_mongodb'))
        ->arg(1, service('api_platform.iri_converter'))
        ->arg(2, service('api_platform.identifiers_extractor')->ignoreOnInvalid())
        ->arg(3, service('api_platform.property_accessor'))
        ->arg(4, service('logger')->ignoreOnInvalid())
        ->arg('$nameConverter', service('api_platform.name_converter')->ignoreOnInvalid());

    $services->alias(SearchFilter::class, 'api_platform.doctrine_mongodb.odm.search_filter');

    $services->set('api_platform.doctrine_mongodb.odm.search_filter.instance')
        ->parent('api_platform.doctrine_mongodb.odm.search_filter')
        ->args([[]]);

    $services->set('api_platform.doctrine_mongodb.odm.boolean_filter', BooleanFilter::class)
        ->abstract()
        ->arg(0, service('doctrine_mongodb'))
        ->arg(1, service('logger')->ignoreOnInvalid())
        ->arg('$nameConverter', service('api_platform.name_converter')->ignoreOnInvalid());

    $services->alias(BooleanFilter::class, 'api_platform.doctrine_mongodb.odm.boolean_filter');

    $services->set('api_platform.doctrine_mongodb.odm.boolean_filter.instance')
        ->parent('api_platform.doctrine_mongodb.odm.boolean_filter')
        ->args([[]]);

    $services->set('api_platform.doctrine_mongodb.odm.date_filter', DateFilter::class)
        ->abstract()
        ->arg(0, service('doctrine_mongodb'))
        ->arg(1, service('logger')->ignoreOnInvalid())
        ->arg('$nameConverter', service('api_platform.name_converter')->ignoreOnInvalid());

    $services->alias(DateFilter::class, 'api_platform.doctrine_mongodb.odm.date_filter');

    $services->set('api_platform.doctrine_mongodb.odm.date_filter.instance')
        ->parent('api_platform.doctrine_mongodb.odm.date_filter')
        ->args([[]]);

    $services->set('api_platform.doctrine_mongodb.odm.exists_filter', ExistsFilter::class)
        ->abstract()
        ->arg(0, service('doctrine_mongodb'))
        ->arg(1, service('logger')->ignoreOnInvalid())
        ->arg('$existsParameterName', '%api_platform.collection.exists_parameter_name%')
        ->arg('$nameConverter', service('api_platform.name_converter')->ignoreOnInvalid());

    $services->alias(ExistsFilter::class, 'api_platform.doctrine_mongodb.odm.exists_filter');

    $services->set('api_platform.doctrine_mongodb.odm.exists_filter.instance')
        ->parent('api_platform.doctrine_mongodb.odm.exists_filter')
        ->args([[]]);

    $services->set('api_platform.doctrine_mongodb.odm.numeric_filter', NumericFilter::class)
        ->abstract()
        ->arg(0, service('doctrine_mongodb'))
        ->arg(1, service('logger')->ignoreOnInvalid())
        ->arg('$nameConverter', service('api_platform.name_converter')->ignoreOnInvalid());

    $services->alias(NumericFilter::class, 'api_platform.doctrine_mongodb.odm.numeric_filter');

    $services->set('api_platform.doctrine_mongodb.odm.numeric_filter.instance')
        ->parent('api_platform.doctrine_mongodb.odm.numeric_filter')
        ->args([[]]);

    $services->set('api_platform.doctrine_mongodb.odm.order_filter', OrderFilter::class)
        ->abstract()
        ->arg(0, service('doctrine_mongodb'))
        ->arg(1, '%api_platform.collection.order_parameter_name%')
        ->arg(2, service('logger')->ignoreOnInvalid())
        ->arg('$nameConverter', service('api_platform.name_converter')->ignoreOnInvalid());

    $services->alias(OrderFilter::class, 'api_platform.doctrine_mongodb.odm.order_filter');

    $services->set('api_platform.doctrine_mongodb.odm.order_filter.instance')
        ->parent('api_platform.doctrine_mongodb.odm.order_filter')
        ->args([[]]);

    $services->set('api_platform.doctrine_mongodb.odm.range_filter', RangeFilter::class)
        ->abstract()
        ->arg(0, service('doctrine_mongodb'))
        ->arg(1, service('logger')->ignoreOnInvalid())
        ->arg('$nameConverter', service('api_platform.name_converter')->ignoreOnInvalid());

    $services->alias(RangeFilter::class, 'api_platform.doctrine_mongodb.odm.range_filter');

    $services->set('api_platform.doctrine_mongodb.odm.range_filter.instance')
        ->parent('api_platform.doctrine_mongodb.odm.range_filter')
        ->args([[]]);

    // Parameters reference these filters with their class names
    $services->set('api_platform.doctrine_mongodb.odm.end_search_filter', EndSearchFilter::class)
        ->tag('api_platform.filter', ['id' => EndSearchFilter::class]);
    $services->alias(EndSearchFilter::class, 'api_platform.doctrine_mongodb.odm.end_search_filter');

    $services->set('api_platform.doctrine_mongodb.odm.exact_filter', ExactFilter::class)
        ->tag('api_platform.filter', ['id' => ExactFilter::class]);
    $services->alias(ExactFilter::class, 'api_platform.doctrine_mongodb.odm.exact_filter');

    $services->set('api_platform.doctrine_mongodb.odm.iri_filter', IriFilter::class)
        ->tag('api_platform.filter', ['id' => IriFilter::class]);
    $services->alias(IriFilter::class, 'api_platform.doctrine_mongodb.odm.iri_filter');

    $services->set('api_platform.doctrine_mongodb.odm.partial_search_filter', PartialSearchFilter::class)
        ->tag('api_platform.filter', ['id' => PartialSearchFilter::class]);
    $services->alias(PartialSearchFilter::class, 'api_platform.doctrine_mongodb.odm.partial_search_filter');

    $services->set('api_platform.doctrine_mongodb.odm.sort_filter', SortFilter::class)
        ->tag('api_platform.filter', ['id' => SortFilter::class]);
    $services->alias(SortFilter::class, 'api_platform.doctrine_mongodb.odm.sort_filter');

    $services->set('api_platform.doctrine_mongodb.odm.start_search_filter', StartSearchFilter::class)
        ->tag('api_platform.filter', ['id' => StartSearchFilter::class]);
    $services->alias(StartSearchFilter::class, 'api_platform.doctrine_mongodb.odm.start_search_filter');

    $services->set('api_platform.doctrine_mongodb.odm.word_start_search_filter', WordStartSearchFilter::class)
        ->tag('api_platform.filter', ['id' => WordStartSearchFilter::class]);
    $services->alias(WordStartSearchFilter::class, 'api_platform.doctrine_mongodb.odm.word_start_search_filter');

    $services->set('api_platform.doctrine_mongodb.odm.aggregation_extension.filter', FilterExtension::class)
        ->args([service('api_platform.filter_locator')])
        ->tag('api_platform.doctrine_mongodb.odm.aggregation_extension.collection', ['priority' => 32]);

    $services->alias(FilterExtension::class, 'api_platform.doctrine_mongodb.odm.aggregation_extension.filter');

    $services->set('api_platform.doctrine_mongodb.odm.aggregation_extension.pagination', PaginationExtension::class)
        ->args([
            service('doctrine_mongodb'),
            service('api_platform.pagination'),
        ])
        ->tag('api_platform.doctrine_mongodb.odm.aggregation_extension.collection');

    $services->alias(PaginationExtension::class, 'api_platform.doctrine_mongodb.odm.aggregation_extension.pagination');

    $services->set('api_platform.doctrine_mongodb.odm.aggregation_extension.order', OrderExtension::class)
        ->args([
            '%api_platform.collection.order%',
            service('doctrine_mongodb'),
        ])
        ->tag('api_platform.doctrine_mongodb.odm.aggregation_extension.collection', ['priority' => 16]);

    $services->alias(OrderExtension::class, 'api_platform.doctrine_mongodb.odm.aggregation_extension.order');

    $services->set('api_platform.doctrine_mongodb.odm.extension.parameter_extension', ParameterExtension::class)
        ->args([
            service('api_platform.filter_locator'),
            service('doctrine_mongodb')->nullOnInvalid(),
            service('logger')->nullOnInvalid(),
            service('api_platform.name_converter')->nullOnInvalid(),
        ])
        ->tag('api_platform.doctrine_mongodb.odm.aggregation_extension.collection', ['priority' => 32])
        ->tag('api_platform.doctrine_mongodb.odm.aggregation_extension.item');

    $services->alias(ParameterExtension::class, 'api_platform.doctrine_mongodb.odm.extension.parameter_extension');

    $services->set('api_platform.doctrine_mongodb.odm.metadata.property.metadata_factory', DoctrineMongoDbOdmPropertyMetadataFactory::class)
        ->decorate('api_platform.metadata.property.metadata_factory', null, 40)
        ->args([
            service('doctrine_mongodb'),
            service('api_platform.doctrine_mongodb.odm.metadata.property.metadata_factory.inner'),
        ]);

    $services->set('api_platform.doctrine_mongodb.odm.metadata.property.metadata_factory.discriminator_serializer', DoctrineDiscriminatorSerializerPropertyMetadataFactory::class)
        ->decorate('api_platform.metadata.property.metadata_factory', null, 31)
        ->args([
            service('doctrine_mongodb'),
            service('api_platform.doctrine_mongodb.odm.metadata.property.metadata_factory.discriminator_serializer.inner'),
            service('serializer.mapping.class_metadata_factory')->nullOnInvalid(),
            service('api_platform.resource_class_resolver'),
        ]);

    $services->set('api_platform.doctrine_mongodb.odm.state.collection_provider', CollectionProvider::class)
        ->args([
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('doctrine_mongodb'),
            tagged_iterator('api_platform.doctrine_mongodb.odm.aggregation_extension.collection'),
            tagged_locator('api_platform.doctrine.odm.links_handler', 'key'),
        ])
        ->tag('api_platform.state_provider', ['priority' => -100, 'key' => 'ApiPlatform\Doctrine\Odm\State\CollectionProvider'])
        ->tag('api_platform.state_provider', ['priority' => -100, 'key' => 'api_platform.doctrine_mongodb.odm.state.collection_provider']);

    $services->alias(CollectionProvider::class, 'api_platform.doctrine_mongodb.odm.state.collection_provider');

    $services->set('api_platform.doctrine_mongodb.odm.state.item_provider', ItemProvider::class)
        ->args([
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('doctrine_mongodb'),
            tagged_iterator('api_platform.doctrine_mongodb.odm.aggregation_extension.item'),
            tagged_locator('api_platform.doctrine.odm.links_handler', 'key'),
        ])
        ->tag('api_platform.state_provider', ['priority' => -100, 'key' => 'ApiPlatform\Doctrine\Odm\State\ItemProvider'])
        ->tag('api_platform.state_provider', ['priority' => -100, 'key' => 'api_platform.doctrine_mongodb.odm.state.item_provider']);

    $services->alias(ItemProvider::class, 'api_platform.doctrine_mongodb.odm.state.item_provider');

    $services->alias('api_platform.state.item_provider', 'ApiPlatform\Doctrine\Odm\State\ItemProvider');

    $services->set('api_platform.doctrine.odm.metadata.resource.metadata_collection_factory', DoctrineMongoDbOdmResourceCollectionMetadataFactory::class)
        ->decorate('api_platform.metadata.resource.metadata_collection_factory', null, -5)
        ->args([
            service('doctrine_mongodb'),
            service('api_platform.doctrine.odm.metadata.resource.metadata_collection_factory.inner'),
        ]);

    $services->set('api_platform.doctrine.odm.metadata.resource.parameter_metadata_collection_factory', DoctrineMongoDbOdmParameterResourceMetadataCollectionFactory::class)
        ->decorate('api_platform.metadata.resource.metadata_collection_factory', null, 999)
        ->args([
            service('doctrine_mongodb'),
            service('api_platform.doctrine.odm.metadata.resource.parameter_metadata_collection_factory.inner'),
        ]);

    $services->set('api_platform.doctrine.odm.links_handler', LinksHandler::class)
        ->args([
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('doctrine_mongodb'),
        ])
        ->tag('api_platform.doctrine.odm.links_handler', ['key' => 'api_platform.doctrine.odm.links_handler']);
};
