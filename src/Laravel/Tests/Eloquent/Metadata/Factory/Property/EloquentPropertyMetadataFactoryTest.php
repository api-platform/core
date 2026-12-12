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

namespace ApiPlatform\Laravel\Tests\Eloquent\Metadata\Factory\Property;

use ApiPlatform\Laravel\Eloquent\Metadata\Factory\Property\EloquentPropertyMetadataFactory;
use ApiPlatform\Laravel\Eloquent\Metadata\ModelMetadata;
use ApiPlatform\Laravel\workbench\app\Enums\BookStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use Symfony\Component\TypeInfo\Type\BackedEnumType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\EnumType;

enum CastEnumIntStatus: int
{
    case ACTIVE = 1;
    case INACTIVE = 0;
}

enum CastEnumUnitStatus
{
    case ACTIVE;
    case INACTIVE;
}

class CastEnumStringStatusModel extends Model
{
    protected $table = 'books';

    protected function casts(): array
    {
        return [
            'status' => BookStatus::class,
        ];
    }
}

class CastEnumIntStatusModel extends Model
{
    protected $table = 'books';

    protected function casts(): array
    {
        return [
            'status' => CastEnumIntStatus::class,
        ];
    }
}

class CastEnumUnitStatusModel extends Model
{
    protected $table = 'books';

    protected function casts(): array
    {
        return [
            'status' => CastEnumUnitStatus::class,
        ];
    }
}

/**
 * A to-many relation of the application's own: a package's or a team's subclass of a built-in one.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends HasMany<TRelatedModel, TDeclaringModel>
 */
class ExtendedHasMany extends HasMany
{
}

class PostWithExtendedHasManyModel extends Model
{
    protected $table = 'posts';

    /**
     * @return ExtendedHasMany<\Workbench\App\Models\Comment, $this>
     */
    public function comments(): ExtendedHasMany
    {
        $related = new \Workbench\App\Models\Comment();

        return new ExtendedHasMany($related->newQuery(), $this, $related->qualifyColumn('post_id'), 'id');
    }
}

/**
 * @see https://github.com/api-platform/core/issues/8138
 */
final class EloquentPropertyMetadataFactoryTest extends TestCase
{
    use RefreshDatabase;
    use WithWorkbench;

    public function testStringBackedEnumCastIsMappedToEnumType(): void
    {
        $factory = new EloquentPropertyMetadataFactory(new ModelMetadata());
        $metadata = $factory->create(CastEnumStringStatusModel::class, 'status');

        $type = $metadata->getNativeType();
        $this->assertInstanceOf(BackedEnumType::class, $type);
        $this->assertSame(BookStatus::class, $type->getClassName());
    }

    public function testIntBackedEnumCastIsMappedToEnumType(): void
    {
        $factory = new EloquentPropertyMetadataFactory(new ModelMetadata());
        $metadata = $factory->create(CastEnumIntStatusModel::class, 'status');

        $type = $metadata->getNativeType();
        $this->assertInstanceOf(BackedEnumType::class, $type);
        $this->assertSame(CastEnumIntStatus::class, $type->getClassName());
    }

    public function testUnitEnumCastIsMappedToEnumType(): void
    {
        $factory = new EloquentPropertyMetadataFactory(new ModelMetadata());
        $metadata = $factory->create(CastEnumUnitStatusModel::class, 'status');

        $type = $metadata->getNativeType();
        $this->assertInstanceOf(EnumType::class, $type);
        $this->assertSame(CastEnumUnitStatus::class, $type->getClassName());
    }

    public function testSubclassOfAToManyRelationIsMappedToACollection(): void
    {
        $factory = new EloquentPropertyMetadataFactory(new ModelMetadata());
        $metadata = $factory->create(PostWithExtendedHasManyModel::class, 'comments');

        $this->assertInstanceOf(CollectionType::class, $metadata->getNativeType(), 'A subclass of HasMany is typed as a single object.');
    }
}
