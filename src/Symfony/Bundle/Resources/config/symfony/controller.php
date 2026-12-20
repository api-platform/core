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

use ApiPlatform\Symfony\Action\DocumentationAction;
use ApiPlatform\Symfony\Action\EntrypointAction;
use ApiPlatform\Symfony\Controller\MainController;
use ApiPlatform\Symfony\EventListener\ControllerApiOperationPipelineListener;

return static function (ContainerConfigurator $container) {
    $services = $container->services();

    $services->set('api_platform.symfony.main_controller', MainController::class)
        ->public()
        ->args([
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('api_platform.state_provider.main'),
            service('api_platform.state_processor.main'),
            service('api_platform.uri_variables.converter')->ignoreOnInvalid(),
            service('logger')->ignoreOnInvalid(),
        ]);

    $services->set('api_platform.listener.controller_api_operation.pipeline', ControllerApiOperationPipelineListener::class)
        ->args([
            service('api_platform.state_provider.main'),
            service('api_platform.state_processor.main'),
            service('api_platform.metadata.resource.metadata_collection_factory'),
            service('api_platform.uri_variables.converter')->ignoreOnInvalid(),
        ])
        ->tag('kernel.event_listener', ['event' => 'kernel.controller', 'method' => 'onKernelController'])
        ->tag('kernel.event_listener', ['event' => 'kernel.view', 'method' => 'onKernelView']);

    $services->set('api_platform.action.entrypoint', EntrypointAction::class)
        ->public()
        ->args([
            service('api_platform.metadata.resource.name_collection_factory'),
            service('api_platform.state_provider.main'),
            service('api_platform.state_processor.main'),
            '%api_platform.entrypoint_formats%',
            service('api_platform.documentation.api_catalog_factory')->nullOnInvalid(),
        ]);

    $services->set('api_platform.action.documentation', DocumentationAction::class)
        ->public()
        ->args([
            service('api_platform.metadata.resource.name_collection_factory'),
            '%api_platform.title%',
            '%api_platform.description%',
            '%api_platform.version%',
            service('api_platform.openapi.factory')->nullOnInvalid(),
            service('api_platform.state_provider.main'),
            service('api_platform.state_processor.main'),
            service('api_platform.negotiator')->nullOnInvalid(),
            '%api_platform.docs_formats%',
            '%api_platform.enable_swagger_ui%',
            '%api_platform.enable_docs%',
            '%api_platform.enable_re_doc%',
            '%api_platform.enable_scalar%',
        ]);
};
