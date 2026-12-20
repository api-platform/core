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

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\DenormalizationViolationFactoryInterface;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\State\SerializerContextBuilderInterface;
use ApiPlatform\State\StopwatchAwareInterface;
use ApiPlatform\State\StopwatchAwareTrait;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\SerializerInterface;

final class DeserializeProvider implements ProviderInterface, StopwatchAwareInterface
{
    use StopwatchAwareTrait;

    public function __construct(
        private readonly ?ProviderInterface $decorated,
        private readonly SerializerInterface $serializer,
        private readonly SerializerContextBuilderInterface $serializerContextBuilder,
        private readonly ?DenormalizationViolationFactoryInterface $violationFactory = null,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        // We need request content
        if (!$operation instanceof HttpOperation || !($request = $context['request'] ?? null)) {
            return $this->decorated?->provide($operation, $uriVariables, $context);
        }

        $data = $this->decorated ? $this->decorated->provide($operation, $uriVariables, $context) : $request->attributes->get('data');

        if (!$operation->canDeserialize() || $context['request']->attributes->has('deserialized')) {
            return $data;
        }

        $this->stopwatch?->start('api_platform.provider.deserialize');

        // An MCP tool call carries its input as the tool arguments, not as the HTTP request content.
        $isMcpTool = \array_key_exists('mcp_data', $context) && $this->serializer instanceof DenormalizerInterface;

        $contentType = $request->headers->get('CONTENT_TYPE');
        if (!$isMcpTool && (null === $contentType || '' === $contentType)) {
            throw new UnsupportedMediaTypeHttpException('The "Content-Type" header must exist.');
        }

        $serializerContext = $this->serializerContextBuilder->createFromRequest($request, false, [
            'resource_class' => $operation->getClass(),
            'operation' => $operation,
        ]);

        $serializerContext['uri_variables'] = $uriVariables;

        $format = $isMcpTool ? array_key_first($operation->getInputFormats() ?? ['json' => ['application/json']]) : $request->attributes->get('input_format');
        if (!$format) {
            throw new UnsupportedMediaTypeHttpException('Format not supported.');
        }

        if (null !== $data && ($serializerContext[SerializerContextBuilderInterface::ASSIGN_OBJECT_TO_POPULATE] ?? false)) {
            $serializerContext[AbstractNormalizer::OBJECT_TO_POPULATE] = $data;
        }

        unset($serializerContext[SerializerContextBuilderInterface::ASSIGN_OBJECT_TO_POPULATE]);

        try {
            $type = $serializerContext['deserializer_type'] ?? $operation->getClass();
            $data = $isMcpTool
                ? $this->serializer->denormalize($context['mcp_data'], $type, $format, $serializerContext)
                : $this->serializer->deserialize((string) $request->getContent(), $type, $format, $serializerContext);
        } catch (PartialDenormalizationException|NotNormalizableValueException $e) {
            $this->violationFactory?->handle($e, $operation);

            throw $e;
        }

        $this->stopwatch?->stop('api_platform.provider.deserialize');

        $request->attributes->set('data', $data);

        return $data;
    }
}
