<?php

namespace ModelFactories;

use App\Account;
use App\Post;
use App\Shapes\Circle;
use App\Shapes\Cube;
use App\Shapes\Ellipse;
use App\Shapes\Hexagon;
use App\Shapes\Oval;
use App\Shapes\Polygon;
use App\Shapes\Rhombus;
use App\Shapes\Shape;
use App\Shapes\Square;
use App\Shapes\Wedge;
use App\User;
use Database\Factories\UserFactory;

use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Factories\HasFactory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\HasMany;
use function PHPStan\Testing\assertType;

/**
 * @param class-string<User> $userClass
 */
function test(?int $foo, bool $many, UserFactory $plainFactory, string $userClass, Tag|Gizmo $tagOrGizmo, User|Account $userOrAccount): void {
    assertType('Database\Factories\UserFactory', User::factory());
    assertType('Database\Factories\UserFactory', User::factory()->new());
    assertType('Hypervel\Database\Eloquent\Collection<int, App\User>', User::factory()->createMany([]));
    // REMOVED: the createOne(), createOneQuietly(), makeOne() and times() cases, and the count argument of
    // factory() - Hypervel has none of them.

    assertType('App\User', User::factory()->create());
    // REMOVED: the "Quietly" cases - Hypervel has no "Quietly" methods. Wrap the write in Model::withoutEvents().
    assertType('App\User', User::factory()->make());

    assertType('App\User', User::factory()->configure()->create());
    assertType('App\User', User::factory()->configure()->make());

    // Hypervel: a count does not change what a method returns. The single methods return a model and the
    // "many" methods return a collection.
    assertType('Hypervel\Database\Eloquent\Collection<int, App\User>', User::factory()->count(2)->createMany());
    assertType('Hypervel\Database\Eloquent\Collection<int, App\User>', User::factory()->count(2)->makeMany());
    assertType('Hypervel\Database\Eloquent\Collection<int, App\User>', User::factory()->count($foo)->createMany());
    assertType('Hypervel\Database\Eloquent\Collection<int, App\User>', User::factory()->forEachSequence(['name' => 'a'], ['name' => 'b'])->createMany());
    assertType('list<array<mixed>>', User::factory()->count(2)->rawMany());
    assertType('array<int|string, mixed>', User::factory()->raw());
    assertType('App\User', User::factory()->state(['foo'])->create());
    assertType('App\User', UserFactory::new()->create());

    // REMOVED: the dynamic hasPosts() and forParent() cases - Hypervel has no dynamic factory methods.
    assertType('Database\Factories\UserFactory', User::factory()->has(Post::factory()->count(3)));
    assertType('Database\Factories\UserFactory', User::factory()->for(User::factory(), 'parent'));

    assertType('Database\Factories\UserFactory', User::factory()->unverified());
    User::factory(function () {
        assertType(UserFactory::class, $this);
        return [];
    });
    assertType('Database\Factories\UserFactory', User::factory()->afterMaking(fn (User $user) => $user));
    assertType('Database\Factories\UserFactory', User::factory()->afterCreating(fn (User $user) => $user));
    assertType('Database\Factories\Domain\Foo\UserFactory', \App\Domain\Foo\User::factory());

    assertType('Database\Factories\Post\PostFactory', Post::factory());
    assertType('Database\Factories\Post\PostFactory', Post::factory()->new());
    assertType('App\Post', Post::factory()->create());
    assertType('Hypervel\Database\Eloquent\Collection<int, App\Post>', Post::factory()->createMany([]));
    assertType('Database\Factories\Post\PostFactory', Post::factory()->afterMaking(fn (Post $post) => $post));
    assertType('Database\Factories\Post\PostFactory', Post::factory()->afterCreating(fn (Post $post) => $post));

    assertType('Database\Factories\UserFactory', User::factory()->trashed());

    assertType('ModelFactories\TagFactory', Tag::factory());
    assertType('ModelFactories\Tag', Tag::factory()->create());
    assertType('Hypervel\Database\Eloquent\Collection<int, ModelFactories\Tag>', Tag::factory()->count(3)->createMany());
    assertType('ModelFactories\TagFactory', SpecialTag::factory());
    assertType('ModelFactories\VideoFactory', Video::factory());
    assertType('ModelFactories\Video', Video::factory()->create());
    assertType('ModelFactories\ImageFactory', Image::factory());

    assertType('Database\Factories\Shapes\ShapeFactory', Shape::factory());
    assertType('Database\Factories\Shapes\CircleFactory', Circle::factory());
    assertType('App\Shapes\Circle', Circle::factory()->create());
    assertType('Database\Factories\Shapes\ShapeFactory', Square::factory());
    // Hypervel: a generic factory keeps its template arguments.
    assertType('Database\Factories\Shapes\PolygonFactory<App\Shapes\Polygon>', Polygon::factory());
    assertType('Database\Factories\Shapes\HexagonFactory', Hexagon::factory());
    assertType('Database\Factories\Shapes\EllipseFactory', Ellipse::factory());
    assertType('Database\Factories\Shapes\OvalFactory', Oval::factory());
    assertType('Database\Factories\Shapes\TriangleFactory', Wedge::factory());
    assertType('Database\Factories\Shapes\ShapeFactory', Rhombus::factory());
    assertType('Database\Factories\Shapes\RectangleFactory', Cube::factory());

    $factory = User::factory();
    if ($many) {
        $factory = $plainFactory;
    }
    assertType('App\User', $factory->create());

    // Hypervel: a class-string receiver names its model.
    assertType('Database\Factories\UserFactory', $userClass::factory());

    assertType('ModelFactories\GadgetFactory', Gadget::factory());
    assertType('ModelFactories\Gadget', Gadget::factory()->create());
    assertType('ModelFactories\WidgetFactory', Widget::factory());
    assertType('Hypervel\Database\Eloquent\Factories\Factory', $tagOrGizmo::factory());
    // Hypervel: every model has factory(), so a receiver union keeps each model's factory. One that names none
    // keeps the declared return.
    assertType('Database\Factories\UserFactory|Hypervel\Database\Eloquent\Factories\Factory<App\Account>', $userOrAccount::factory());

    assertType('mixed', Gadget::factory()->payload());

    // Hypervel: a factory that declares its own templates keeps its generic type, so merged factories keep
    // each model, and a selected one keeps its class and default model.
    assertType('ModelFactories\GenericFactory<ModelFactories\Sprocket>', Sprocket::factory());
    assertType('ModelFactories\Sprocket', Sprocket::factory()->make());
    $genericFactory = Sprocket::factory();
    if ($many) {
        $genericFactory = Cog::factory();
    }
    assertType('ModelFactories\Cog|ModelFactories\Sprocket', $genericFactory->make());
    assertType('ModelFactories\Lever', Lever::factory()->polished()->make());
    assertType('ModelFactories\Lever', LeverFactory::new()->make());

    // Hypervel: factory() is a Model method that reads UseFactory from the called model alone.
    assertType('ModelFactories\PulleyFactory', Pulley::factory());
    assertType('ModelFactories\Pulley', Pulley::factory()->make());
    assertType('Hypervel\Database\Eloquent\Factories\Factory<ModelFactories\BigPulley>', BigPulley::factory());
}

class Comment extends Model
{
    use HasFactory;

    /** @return CommentFactory */
    protected static function newFactory(): Factory
    {
        return CommentFactory::new();
    }

    private function test(): void
    {
        assertType('ModelFactories\CommentFactory', static::factory());
    }
}

/** @extends Factory<Comment> */
class CommentFactory extends Factory
{
    public function definition(): array
    {
        return [];
    }
}

class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): TagFactory
    {
        return TagFactory::new();
    }

    /** @return BelongsTo<Video, $this> */
    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }
}

class SpecialTag extends Tag
{
}

/** @extends Factory<Tag> */
class TagFactory extends Factory
{
    protected ?string $model = Tag::class;

    public function definition(): array
    {
        return [];
    }
}

#[UseFactory(VideoFactory::class)]
class Video extends Model
{
    /** @use HasFactory<VideoFactory> */
    use HasFactory;

    /** @return HasMany<Tag, $this> */
    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }
}

/** @extends Factory<Video> */
class VideoFactory extends Factory
{
    protected ?string $model = Video::class;

    public function definition(): array
    {
        return [];
    }
}

class Image extends Model
{
    /** @use HasFactory<ImageFactory> */
    use HasFactory;

    protected static function newFactory(): ImageFactory|null
    {
        return null;
    }
}

/** @extends Factory<Image> */
class ImageFactory extends Factory
{
    protected ?string $model = Image::class;

    public function definition(): array
    {
        return [];
    }
}

// Hypervel: no @use generic, so the attribute decides.
#[UseFactory(GadgetFactory::class)]
class Gadget extends Model
{
    use HasFactory;
}

/** @extends Factory<Gadget> */
class GadgetFactory extends Factory
{
    protected ?string $model = Gadget::class;

    public function definition(): array
    {
        return [];
    }

    public function payload(): mixed
    {
        return [];
    }
}

// Hypervel: a newFactory() override takes precedence over the attribute.
#[UseFactory(GadgetFactory::class)]
class Widget extends Model
{
    use HasFactory;

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): WidgetFactory
    {
        return WidgetFactory::new();
    }
}

/** @extends Factory<Widget> */
class WidgetFactory extends Factory
{
    protected ?string $model = Widget::class;

    public function definition(): array
    {
        return [];
    }
}

// Hypervel: no factory is known, so factory() keeps its declaration.
class Gizmo extends Model
{
    use HasFactory;
}

/**
 * @template TModel of Model
 *
 * @extends Factory<TModel>
 */
class GenericFactory extends Factory
{
    public function definition(): array
    {
        return [];
    }
}

class Sprocket extends Model
{
    use HasFactory;

    /** @return GenericFactory<static> */
    protected static function newFactory(): GenericFactory
    {
        return GenericFactory::new()->useModel(static::class);
    }
}

class Cog extends Model
{
    use HasFactory;

    /** @return GenericFactory<static> */
    protected static function newFactory(): GenericFactory
    {
        return GenericFactory::new()->useModel(static::class);
    }
}

#[UseFactory(LeverFactory::class)]
class Lever extends Model
{
    use HasFactory;
}

#[UseFactory(PulleyFactory::class)]
class Pulley extends Model
{
}

class BigPulley extends Pulley
{
}

/** @extends Factory<Pulley> */
class PulleyFactory extends Factory
{
    public function definition(): array
    {
        return [];
    }
}

/**
 * @template TModel of Model = Lever
 *
 * @extends Factory<TModel>
 */
class LeverFactory extends Factory
{
    public function definition(): array
    {
        return [];
    }

    public function polished(): static
    {
        return $this;
    }
}
