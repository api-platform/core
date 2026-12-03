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

namespace ApiPlatform\State\Util;

use ApiPlatform\Metadata\Error;
use ApiPlatform\Metadata\Exception\HttpExceptionInterface;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Operation\Factory\OperationMetadataFactoryInterface;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\ResponseHeaderParameter;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\Metadata\Util\CloneTrait;
use ApiPlatform\Metadata\Util\ViewOperationHelper;
use ApiPlatform\State\Exception\ProviderNotFoundException;
use ApiPlatform\State\ParameterNotFound;
use ApiPlatform\State\ParameterProviderInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface as SymfonyHttpExceptionInterface;

/**
 * Shares the logic to create API Platform's headers.
 *
 * @internal
 */
trait HttpResponseHeadersTrait
{
    use CloneTrait;
    private ?IriConverterInterface $iriConverter;
    private ?OperationMetadataFactoryInterface $operationMetadataFactory;
    private ?ResourceClassResolverInterface $resourceClassResolver;
    private ?ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory;
    private ?ContainerInterface $parameterProviderLocator = null;

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, string|string[]>
     */
    private function getHeaders(Request $request, HttpOperation $operation, array $context): array
    {
        $status = $this->getStatus($request, $operation, $context);
        $method = $request->getMethod();
        $output = $operation->getOutput();
        $outputExplicitlyDisabled = \is_array($output) && \array_key_exists('class', $output) && null === $output['class'];
        // RFC 7230 §3.3.2 / §3.3.3: 204, 205 and 304 responses MUST NOT include a payload body,
        // and a sender MUST NOT generate a Content-Type field for a message without a body.
        $isBodylessStatus = \in_array($status, [Response::HTTP_NO_CONTENT, Response::HTTP_RESET_CONTENT, Response::HTTP_NOT_MODIFIED], true);
        $hasBody = !$outputExplicitlyDisabled && !$isBodylessStatus;

        $headers = [
            'Vary' => 'Accept',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'deny',
        ];

        if ($hasBody) {
            $headers['Content-Type'] = $this->formatContentType($request->getMimeType($request->getRequestFormat()));
        }

        $exception = $request->attributes->get('exception');
        if (($exception instanceof HttpExceptionInterface || $exception instanceof SymfonyHttpExceptionInterface) && $exceptionHeaders = $exception->getHeaders()) {
            $headers = array_merge($headers, $exceptionHeaders);
        }

        if ($operationHeaders = $operation->getHeaders()) {
            $headers = array_merge($headers, $operationHeaders);
        }

        if ($sunset = $operation->getSunset()) {
            $headers['Sunset'] = (new \DateTimeImmutable($sunset))->setTimezone(new \DateTimeZone('UTC'))->format('D, d M Y H:i:s').' GMT';
        }

        if ($acceptPatch = $operation->getAcceptPatch()) {
            $headers['Accept-Patch'] = $acceptPatch;
        }

        $originalData = $context['original_data'] ?? null;
        $resourceClass = $operation->getClass();
        $resourceIri = $this->getResourceIri($request, $operation, $context);

        if (null !== $resourceIri && $resourceClass && $originalData instanceof $resourceClass) {
            $isAlternateResourceMetadata = $operation->getExtraProperties()['is_alternate_resource_metadata'] ?? false;
            $canonicalUriTemplate = $operation->getExtraProperties()['canonical_uri_template'] ?? null;

            if (
                !isset($headers['Location'])
                && 300 <= $status && $status < 400
                && ($isAlternateResourceMetadata || $canonicalUriTemplate)
            ) {
                $canonicalOperation = $operation;
                if ($this->operationMetadataFactory && null !== $canonicalUriTemplate) {
                    $canonicalOperation = $this->operationMetadataFactory->create($canonicalUriTemplate, $context);
                }

                if ($this->iriConverter) {
                    $headers['Location'] = $this->iriConverter->getIriFromResource($originalData, UrlGeneratorInterface::ABS_PATH, $canonicalOperation);
                }
            }
        }

        $requestParts = parse_url($request->getRequestUri());
        if ($resourceIri && 'GET' !== $method && !isset($headers['Content-Location'])) {
            $location = \sprintf('%s.%s', $resourceIri, $request->getRequestFormat());
            if (isset($requestParts['query'])) {
                $location .= '?'.$requestParts['query'];
            }

            $headers['Content-Location'] = $location;
            if ((Response::HTTP_CREATED === $status || (300 <= $status && $status < 400)) && 'POST' === $method && !isset($headers['Location'])) {
                $headers['Location'] = $resourceIri;
            }
        }

        if (
            !$operation instanceof Error
            && $operation->getUriTemplate()
            && $this->resourceClassResolver?->isResourceClass($operation->getClass())
        ) {
            $this->addLinkedDataPlatformHeaders($headers, $operation);
        }

        foreach ($operation->getResponseHeaders() ?? [] as $name => $responseHeader) {
            $value = $this->resolveResponseHeader($responseHeader->withKey($responseHeader->getKey() ?? $name), $operation, $request);
            if ($value instanceof ParameterNotFound) {
                continue;
            }

            $headers[$name] = $value;
        }

        return $headers;
    }

    /**
     * The IRI of the resource the operation acted on, null when the response does not describe one.
     *
     * @param array<string, mixed> $context
     */
    private function getResourceIri(Request $request, HttpOperation $operation, array $context): ?string
    {
        $originalData = $context['original_data'] ?? null;
        $resourceClass = $operation->getClass();
        $output = $operation->getOutput();
        if (!$this->iriConverter || !\is_object($originalData) || !$resourceClass || (\is_array($output) && \array_key_exists('class', $output) && null === $output['class'])) {
            return null;
        }

        try {
            if ($originalData instanceof $resourceClass) {
                return $this->iriConverter->getIriFromResource($originalData);
            }

            if (null !== $itemUriTemplate = ViewOperationHelper::getItemUriTemplate($operation)) {
                return $this->iriConverter->getIriFromResource($originalData, UrlGeneratorInterface::ABS_PATH, null, ['item_uri_template' => $itemUriTemplate]);
            }

            if (\is_object($persisted = $request->attributes->get('persisted_data'))) {
                return $this->iriConverter->getIriFromResource($persisted, UrlGeneratorInterface::ABS_PATH, null, ['force_resource_class' => $resourceClass]);
            }
        } catch (InvalidArgumentException|ItemNotFoundException|RuntimeException) {
        }

        return null;
    }

    /**
     * Appends `; charset=utf-8` only for media types whose IANA registration defines a charset parameter.
     *
     * JSON-based media types (RFC 8259, RFC 6839 `+json` suffix) do not define charset and MUST always be UTF-8;
     * sending the parameter can break strict clients.
     */
    private function formatContentType(?string $mimeType): string
    {
        if (null === $mimeType || '' === $mimeType) {
            return '';
        }

        if (str_starts_with($mimeType, 'text/')) {
            return $mimeType.'; charset=utf-8';
        }

        if ('application/xml' === $mimeType) {
            return $mimeType.'; charset=utf-8';
        }

        return $mimeType;
    }

    /**
     * @return string|array<int, string>|ParameterNotFound
     */
    private function resolveResponseHeader(ResponseHeaderParameter $parameter, HttpOperation $operation, Request $request): string|array|ParameterNotFound
    {
        $provider = $parameter->getProvider();

        if (\is_string($provider)) {
            if (!$this->parameterProviderLocator?->has($provider)) {
                throw new ProviderNotFoundException(\sprintf('Provider "%s" not found on operation "%s"', $provider, $operation->getName()));
            }

            $provider = $this->parameterProviderLocator->get($provider);
        }

        $result = null;
        if ($provider instanceof ParameterProviderInterface) {
            $result = $provider->provide($parameter, [], ['operation' => $operation, 'request' => $request]);
        } elseif (\is_callable($provider)) {
            $result = $provider($parameter, [], ['operation' => $operation, 'request' => $request]);
        } elseif (null !== $provider) {
            throw new RuntimeException(\sprintf('Response header "%s" provider is not callable nor a registered "%s" service.', $parameter->getKey() ?? '', ParameterProviderInterface::class));
        }

        return ($result instanceof Parameter ? $result : $parameter)->getValue();
    }

    private function addLinkedDataPlatformHeaders(array &$headers, HttpOperation $operation): void
    {
        if (!$this->resourceMetadataCollectionFactory) {
            return;
        }

        $acceptPost = null;
        $allowedMethods = [];
        $resourceCollection = $this->resourceMetadataCollectionFactory->create($operation->getClass());
        foreach ($resourceCollection as $resource) {
            foreach ($resource->getOperations() as $op) {
                if ($op->getUriTemplate() === $operation->getUriTemplate()) {
                    $allowedMethods[] = $method = $op->getMethod();
                    if ('POST' === $method && \is_array($outputFormats = $op->getOutputFormats())) {
                        $acceptPost = implode(', ', array_merge(...array_values($outputFormats)));
                    }
                }
            }
        }

        if ($acceptPost) {
            $headers['Accept-Post'] = $acceptPost;
        }

        $head = \in_array('GET', $allowedMethods, true) ? ['HEAD'] : [];
        $headers['Allow'] = implode(', ', array_merge(['OPTIONS'], $head, $allowedMethods));
    }
}
