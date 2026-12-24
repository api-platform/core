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

use ApiPlatform\State\Provider\SecurityParameterProvider;

return static function (ContainerConfigurator $container) {
    $services = $container->services();

    // Between parameter (-10) and the access checkers (0)
    $services->set('api_platform.state_provider.security_parameter.pre_read', SecurityParameterProvider::class)
        ->decorate('api_platform.state_provider.read', null, -5)
        ->args([
            service('api_platform.state_provider.security_parameter.pre_read.inner'),
            service('api_platform.security.resource_access_checker'),
            'pre_read',
        ]);
};
