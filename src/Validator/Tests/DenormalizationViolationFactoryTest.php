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

namespace ApiPlatform\Validator\Tests;

use ApiPlatform\Metadata\Post;
use ApiPlatform\State\Exception\UnprocessableValueException;
use ApiPlatform\Validator\DenormalizationViolationFactory;
use ApiPlatform\Validator\Exception\ValidationException;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\DateTime;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Type;
use Symfony\Component\Validator\Mapping\Factory\LazyLoadingMetadataFactory;
use Symfony\Component\Validator\Mapping\Loader\AttributeLoader;

final class DenormalizationViolationFactoryTest extends TestCase
{
    private DenormalizationViolationFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new DenormalizationViolationFactory(
            new LazyLoadingMetadataFactory(new AttributeLoader()),
        );
    }

    public function testNullCurrentTypeWithNotBlankThrowsValidationException(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', null, ['string'], 'name');

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violation = $e->getConstraintViolationList()[0];
            $this->assertSame((string) NotBlank::IS_BLANK_ERROR, $violation->getCode());
            $this->assertSame('name', $violation->getPropertyPath());
        }
    }

    public function testNullCurrentTypeWithNotNullThrowsValidationException(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', null, ['string'], 'description');

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame((string) NotNull::IS_NULL_ERROR, $e->getConstraintViolationList()[0]->getCode());
        }
    }

    public function testWrongTypeWithTypeConstraintThrowsValidationException(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', 'abc', ['float'], 'score');

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame((string) Type::INVALID_TYPE_ERROR, $e->getConstraintViolationList()[0]->getCode());
        }
    }

    public function testViolationParametersResolveTheMessageTemplate(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Use a string.', 123, ['string', 'null'], 'choice', true);

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violation = $e->getConstraintViolationList()[0];
            $this->assertSame(['hint' => 'Use a string.', '{{ type }}' => 'string|null'], $violation->getParameters());
            $this->assertSame($violation->getMessage(), strtr($violation->getMessageTemplate(), $violation->getParameters()));
        }
    }

    public function testWrongTypeWithOtherConstraintThrowsGenericTypeViolation(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', 123, ['string'], 'choice');

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame((string) Type::INVALID_TYPE_ERROR, $e->getConstraintViolationList()[0]->getCode());
        }
    }

    public function testInvalidValueOfAnExpectedTypeIsNotReportedAsAWrongType(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Parsing datetime string failed.', '2026-31-12', ['string'], 'date');

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violation = $e->getConstraintViolationList()[0];
            $this->assertSame('This value is not valid.', $violation->getMessage());
            $this->assertSame(UnprocessableValueException::INVALID_VALUE_ERROR, $violation->getCode());
        }
    }

    #[RequiresPhp('>= 8.3.0')]
    public function testMalformedDateIsReportedAsAnInvalidDatetime(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Failed to parse time string.', '2026-31-12', ['string'], 'date', previous: new \DateMalformedStringException());

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violation = $e->getConstraintViolationList()[0];
            $this->assertSame('This value is not a valid datetime.', $violation->getMessage());
            $this->assertSame(DateTime::INVALID_FORMAT_ERROR, $violation->getCode());
        }
    }

    public function testWrongTypeReportsTheExpectedTypes(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', 5, ['string'], 'date');

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violation = $e->getConstraintViolationList()[0];
            $this->assertSame('This value should be of type string.', $violation->getMessage());
            $this->assertSame((string) Type::INVALID_TYPE_ERROR, $violation->getCode());
        }
    }

    public function testWrongTypeForBackedEnumReportsTheBackingType(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', true, [DenormBackedEnumFixture::class, 'null'], 'enum');

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violation = $e->getConstraintViolationList()[0];
            $this->assertSame('This value should be of type string|null.', $violation->getMessage());
            $this->assertSame((string) Type::INVALID_TYPE_ERROR, $violation->getCode());
        }
    }

    public function testDeclaredTypeConstraintMessageIsKeptForAnInvalidValueOfAnExpectedType(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Failed to parse time string.', '2026-31-12', ['string'], 'typedDate');

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violation = $e->getConstraintViolationList()[0];
            $this->assertSame('Use an ISO 8601 date.', $violation->getMessage());
            $this->assertSame((string) Type::INVALID_TYPE_ERROR, $violation->getCode());
        }
    }

    public function testEmptyExpectedTypesDoesNotLeaveTypePlaceholderUnresolved(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType(
            'The data must be one of the following values: "a", "b".',
            'invalid',
            [],
            'choice',
            true,
        );

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violation = $e->getConstraintViolationList()[0];
            $this->assertSame(
                'The data must be one of the following values: "a", "b".',
                (string) $violation->getMessage(),
            );
            $this->assertSame($violation->getMessage(), $violation->getMessageTemplate());
            $this->assertSame(UnprocessableValueException::INVALID_VALUE_ERROR, $violation->getCode());
        }
    }

    public function testWrongTypeWithoutConstraintReturnsVoid(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', 'abc', ['float'], 'rawFloat');

        // Returns without throwing → caller rethrows for 400.
        $this->factory->handle($exception, $this->operation());
        $this->expectNotToPerformAssertions();
    }

    public function testBackedEnumWithoutConstraintThrowsValidationException(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType(
            'The data must be one of the following values: "a", "b".',
            'invalid',
            [DenormBackedEnumFixture::class, 'null'],
            'enum',
            true,
        );

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violation = $e->getConstraintViolationList()[0];
            $this->assertSame('enum', $violation->getPropertyPath());
            $this->assertSame(UnprocessableValueException::INVALID_VALUE_ERROR, $violation->getCode());
            $this->assertSame('This value is not valid.', (string) $violation->getMessage());
        }
    }

    public function testBackedEnumWrappedInPreviousExceptionThrowsValidationException(): void
    {
        $previous = NotNormalizableValueException::createForUnexpectedDataType('msg', 'invalid', [DenormBackedEnumFixture::class], 'enum', true);
        $exception = new NotNormalizableValueException('The data must be one of the following values: "a", "b".', 0, $previous, 'string', null, 'enum', true);

        try {
            $this->factory->handle($exception, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame(UnprocessableValueException::INVALID_VALUE_ERROR, $e->getConstraintViolationList()[0]->getCode());
        }
    }

    public function testUnknownClassReturnsVoid(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', null, ['string'], 'name');

        $this->factory->handle($exception, $this->operation('NotAClass'));
        $this->expectNotToPerformAssertions();
    }

    public function testUnknownPropertyReturnsVoid(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', null, ['string'], 'missingProperty');

        $this->factory->handle($exception, $this->operation());
        $this->expectNotToPerformAssertions();
    }

    public function testNestedPathReturnsVoid(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', null, ['string'], 'address.street');

        $this->factory->handle($exception, $this->operation());
        $this->expectNotToPerformAssertions();
    }

    public function testGroupFilteringExcludesConstraintsOutsideActiveGroups(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', null, ['string'], 'adminOnly');

        // Default group → constraint scoped to "admin" excluded → returns void.
        $this->factory->handle($exception, $this->operation());

        // Active "admin" group → matches.
        try {
            $this->factory->handle($exception, $this->operation(DenormHandlerFixture::class, ['admin']));
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame((string) NotBlank::IS_BLANK_ERROR, $e->getConstraintViolationList()[0]->getCode());
        }
    }

    public function testGroupSequenceValidationGroupsAreFlattened(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', null, ['string'], 'adminOnly');

        $operation = (new Post(class: DenormHandlerFixture::class))
            ->withValidationContext(['groups' => new Assert\GroupSequence(['Default', ['admin']])]);

        try {
            $this->factory->handle($exception, $operation);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame((string) NotBlank::IS_BLANK_ERROR, $e->getConstraintViolationList()[0]->getCode());
        }
    }

    public function testStringValidationGroupIsASingleGroup(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Type error.', null, ['string'], 'adminOnly');

        $operation = (new Post(class: DenormHandlerFixture::class))
            ->withValidationContext(['groups' => 'admin']);

        try {
            $this->factory->handle($exception, $operation);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame((string) NotBlank::IS_BLANK_ERROR, $e->getConstraintViolationList()[0]->getCode());
        }
    }

    public function testValidationGroupsGeneratorFallsBackToDefaultGroupWithoutBeingCalled(): void
    {
        $generators = $this->createMock(ContainerInterface::class);
        $generators->method('has')->willReturnCallback(static fn (string $id): bool => 'app.group_generator' === $id);
        $generators->expects($this->never())->method('get');

        $factory = new DenormalizationViolationFactory(
            new LazyLoadingMetadataFactory(new AttributeLoader()),
            null,
            $generators,
        );

        $operation = (new Post(class: DenormHandlerFixture::class))
            ->withValidationContext(['groups' => 'app.group_generator']);

        try {
            $factory->handle(NotNormalizableValueException::createForUnexpectedDataType('Type error.', null, ['string'], 'name'), $operation);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame((string) NotBlank::IS_BLANK_ERROR, $e->getConstraintViolationList()[0]->getCode());
        }
    }

    public function testHandlePartialAggregatesAllErrors(): void
    {
        $errors = [
            NotNormalizableValueException::createForUnexpectedDataType('msg', null, ['string'], 'name'),
            NotNormalizableValueException::createForUnexpectedDataType('msg', 'abc', ['float'], 'rawFloat'),
        ];
        $partial = new PartialDenormalizationException(null, $errors);

        try {
            $this->factory->handle($partial, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertCount(2, $e->getConstraintViolationList());
            $codes = [];
            foreach ($e->getConstraintViolationList() as $violation) {
                $codes[$violation->getPropertyPath()] = $violation->getCode();
            }
            $this->assertSame((string) NotBlank::IS_BLANK_ERROR, $codes['name']);
            // Unconstrained → generic Type fallback @ INVALID_TYPE_ERROR
            $this->assertSame((string) Type::INVALID_TYPE_ERROR, $codes['rawFloat']);
        }
    }

    public function testHandlePartialDenormalizationExceptionWithoutDeprecation(): void
    {
        $exception = NotNormalizableValueException::createForUnexpectedDataType('Internal error detail', 42, ['string'], 'name', false);
        $partial = new PartialDenormalizationException(null, [$exception]);

        $deprecations = [];
        set_error_handler(static function (int $type, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $this->factory->handle($partial, $this->operation());
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $violations = $e->getConstraintViolationList();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
        $this->assertCount(1, $violations);
        $this->assertSame('name', $violations[0]->getPropertyPath());
    }

    /**
     * @param array<string>|null $groups
     */
    private function operation(string $class = DenormHandlerFixture::class, ?array $groups = null): Post
    {
        $operation = new Post(class: $class);
        if (null !== $groups) {
            $operation = $operation->withValidationContext(['groups' => $groups]);
        }

        return $operation;
    }
}

class DenormHandlerFixture
{
    #[NotBlank]
    public string $name = '';

    #[NotNull]
    public string $description = '';

    #[Type('numeric')]
    public float $score = 0.0;

    #[Assert\Choice(choices: ['a', 'b'])]
    public string $choice = 'a';

    #[Assert\LessThan('2100-01-01')]
    public ?\DateTimeImmutable $date = null;

    #[Type(\DateTimeImmutable::class, message: 'Use an ISO 8601 date.')]
    public ?\DateTimeImmutable $typedDate = null;

    public float $rawFloat = 0.0;

    #[NotBlank(groups: ['admin'])]
    public string $adminOnly = '';

    public ?DenormBackedEnumFixture $enum = null;
}

enum DenormBackedEnumFixture: string
{
    case A = 'a';
    case B = 'b';
}
