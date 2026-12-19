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

namespace ApiPlatform\Symfony\Tests\Validator\Constraints;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\DynamicResource;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Property\PropertyNameCollection;
use ApiPlatform\Symfony\Validator\Constraints\ResourceConstraint;
use ApiPlatform\Symfony\Validator\Constraints\ResourceConstraintValidator;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

final class ResourceConstraintValidatorTest extends ConstraintValidatorTestCase
{
    private PropertyNameCollectionFactoryInterface&Stub $propertyNameCollectionFactory;
    private PropertyMetadataFactoryInterface&Stub $propertyMetadataFactory;

    protected function setUp(): void
    {
        $this->propertyNameCollectionFactory = $this->createStub(PropertyNameCollectionFactoryInterface::class);
        $this->propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);

        parent::setUp();
    }

    protected function createValidator(): ResourceConstraintValidator
    {
        return new ResourceConstraintValidator($this->propertyNameCollectionFactory, $this->propertyMetadataFactory, PropertyAccess::createPropertyAccessor());
    }

    public function testValidatesDeclaredProperties(): void
    {
        $this->propertyNameCollectionFactory->method('create')->willReturn(new PropertyNameCollection(['question', 'answer', 'note']));
        $this->propertyMetadataFactory->method('create')->willReturnMap([
            ['DynamicFaq', 'question', [], (new ApiProperty())->withRequired(true)],
            ['DynamicFaq', 'answer', [], (new ApiProperty())->withConstraints([new Length(max: 5)])],
            ['DynamicFaq', 'note', [], new ApiProperty()],
        ]);

        $this->expectValidateValueAt(0, 'question', null, [new NotNull()], 'MyGroup');
        $this->expectValidateValueAt(1, 'answer', 'too long', [new Length(max: 5)], 'MyGroup');

        $this->validator->validate(new DynamicResource('DynamicFaq', ['question' => null, 'answer' => 'too long', 'note' => 'x']), new ResourceConstraint());
    }

    public function testIgnoresResourcesThatAreClasses(): void
    {
        $this->propertyNameCollectionFactory->method('create')->willThrowException(new \LogicException());

        $this->validator->validate(new DynamicResource(\stdClass::class), new ResourceConstraint());

        $this->assertNoViolation();
    }
}
