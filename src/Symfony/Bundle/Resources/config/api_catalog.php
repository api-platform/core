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

use ApiPlatform\Documentation\Action\ApiCatalogAction;
use ApiPlatform\Documentation\ApiCatalogFactory;

return static function (ContainerConfigurator $container) {
    $services = $container->services();

    $services->set('api_platform.documentation.api_catalog_factory', ApiCatalogFactory::class)
        ->args([
            service('api_platform.metadata.resource.name_collection_factory'),
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('api_platform.iri_converter'),
            service('api_platform.router'),
            '%api_platform.docs_formats%',
            '%api_platform.enable_docs%',
        ]);

    $services->set('api_platform.action.api_catalog', ApiCatalogAction::class)
        ->public()
        ->args([service('api_platform.documentation.api_catalog_factory')]);
};
