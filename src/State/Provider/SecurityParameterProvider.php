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

namespace ApiPlatform\State\Provider;

use ApiPlatform\Metadata\Exception\AccessDeniedException as MetadataAccessDeniedException;
use ApiPlatform\Metadata\GraphQl\Operation as GraphQlOperation;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameters;
use ApiPlatform\Metadata\ResourceAccessCheckerInterface;
use ApiPlatform\State\ParameterNotFound;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\State\Util\ParameterParserTrait;
use ApiPlatform\Symfony\Security\AccessDecisionAwareResourceAccessCheckerInterface;
use ApiPlatform\Symfony\Security\Exception\AccessDeniedException;
use ApiPlatform\Symfony\Security\ObjectVariableCheckerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Loops over parameters to check parameter security.
 * Throws an exception if security is not granted.
 *
 * @implements ProviderInterface<object>
 */
final class SecurityParameterProvider implements ProviderInterface
{
    use ParameterParserTrait;

    /**
     * @param ProviderInterface<object> $decorated
     */
    public function __construct(private readonly ProviderInterface $decorated, private readonly ?ResourceAccessCheckerInterface $resourceAccessChecker = null, private readonly ?string $event = null)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ('pre_read' === $this->event) {
            $this->checkSecurity($operation, $uriVariables, $context, null);

            return $this->decorated->provide($operation, $uriVariables, $context);
        }

        $body = $this->decorated->provide($operation, $uriVariables, $context);
        $this->checkSecurity($operation, $uriVariables, $context, $body);

        return $body;
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    private function checkSecurity(Operation $operation, array $uriVariables, array $context, object|array|null $body): void
    {
        $request = $context['request'] ?? null;

        $operation = $request?->attributes->get('_api_operation') ?? $operation;

        $parameters = $operation->getParameters() ?? new Parameters();

        if ($operation instanceof HttpOperation) {
            foreach ($operation->getUriVariables() ?? [] as $key => $uriVariable) {
                $link = $uriVariable->withKey($key);
                if ($link->getValue() instanceof ParameterNotFound) {
                    $link = $link->withValue($uriVariables[$key] ?? new ParameterNotFound());
                }

                $parameters = $parameters->with($key, $link);
            }
        }

        foreach ($parameters as $parameter) {
            $extraProperties = $parameter->getExtraProperties();
            if (null === $security = $parameter->getSecurity()) {
                continue;
            }

            // The value of the other parameters is not validated yet, the expression may rely on their constraints
            if ('pre_read' === $this->event && !$parameter instanceof Link) {
                continue;
            }

            $targetResource = null;

            $value = $parameter->getValue();
            if ($parameter instanceof Link) {
                $targetResource = $parameter->getFromClass() ?? $parameter->getToClass() ?? null;
            }

            if ($value instanceof ParameterNotFound) {
                continue;
            }

            $targetResource ??= $extraProperties['resource_class'] ?? $context['resource_class'] ?? null;

            if (!$targetResource) {
                continue;
            }

            $securityObjectName = null;
            if ($parameter instanceof Link) {
                $securityObjectName = $parameter->getSecurityObjectName() ?? $parameter->getToProperty() ?? $parameter->getFromProperty() ?? null;
            }

            $securityContext = [
                'object' => $body,
                'operation' => $operation,
                'previous_object' => $request?->attributes->get('previous_data'),
                'request' => $request,
                $parameter->getKey() => $value,
            ];

            if ($securityObjectName) {
                $securityContext[$securityObjectName] = $request?->attributes->get($securityObjectName);
            }

            // Skip pre_read when object is used (or usage is not predictable), it is not available yet
            if (
                'pre_read' === $this->event
                && (
                    !$this->resourceAccessChecker instanceof ObjectVariableCheckerInterface
                    || $this->resourceAccessChecker->usesObjectVariable($security, $securityContext)
                )
            ) {
                continue;
            }

            $decision = null;
            if ($this->resourceAccessChecker instanceof AccessDecisionAwareResourceAccessCheckerInterface) {
                $decision = $this->resourceAccessChecker->decide($targetResource, $security, $securityContext);
                $granted = $decision->isGranted;
            } else {
                $granted = $this->resourceAccessChecker->isGranted($targetResource, $security, $securityContext);
            }

            if (!$granted) {
                $exception = match (true) {
                    class_exists(MetadataAccessDeniedException::class, true) => MetadataAccessDeniedException::class,
                    $operation instanceof GraphQlOperation => AccessDeniedHttpException::class,
                    class_exists(AccessDeniedException::class, true) => AccessDeniedException::class,
                    default => AccessDeniedHttpException::class,
                };

                $securityMessage = $parameter->getSecurityMessage();
                if (MetadataAccessDeniedException::class === $exception) {
                    $message = $securityMessage ?? ($operation instanceof GraphQlOperation ? null : $decision?->getMessage()) ?? 'Access Denied.';

                    throw new $exception($message, detail: $securityMessage);
                }

                throw new $exception($securityMessage ?? 'Access Denied.');
            }
        }
    }
}
