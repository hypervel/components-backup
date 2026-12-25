<?php

namespace UseEloquentBuilderInheritance;

use Hypervel\Database\Eloquent\Attributes\UseEloquentBuilder;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Notifications\DatabaseNotification;
use function PHPStan\Testing\assertType;

function test(): void
{
    assertType('UseEloquentBuilderInheritance\BaseBuilder<UseEloquentBuilderInheritance\Post>', Post::query());
    assertType('UseEloquentBuilderInheritance\BaseBuilder<UseEloquentBuilderInheritance\Notification>', (new Notification)->newQuery());
    assertType('UseEloquentBuilderInheritance\BaseBuilder<UseEloquentBuilderInheritance\Post>', Post::where('id', 1));
    assertType('UseEloquentBuilderInheritance\BaseBuilder<UseEloquentBuilderInheritance\Comment>', Comment::query());
    assertType('UseEloquentBuilderInheritance\VideoBuilder<UseEloquentBuilderInheritance\Video>', Video::query());
    assertType('Hypervel\Database\Eloquent\Builder<UseEloquentBuilderInheritance\Image>', Image::query());
    assertType('UseEloquentBuilderInheritance\BaseBuilder<UseEloquentBuilderInheritance\Tag>', Tag::query());
    assertType('UseEloquentBuilderInheritance\BaseBuilder<UseEloquentBuilderInheritance\TraitParentChild>', TraitParentChild::query());
    assertType('UseEloquentBuilderInheritance\VideoBuilder<UseEloquentBuilderInheritance\TraitChild>', TraitChild::query());
    assertType('UseEloquentBuilderInheritance\BaseBuilder<UseEloquentBuilderInheritance\NestedTraitModel>', NestedTraitModel::query());
    assertType('Hypervel\Database\Eloquent\Builder<UseEloquentBuilderInheritance\InvalidBuilderChild>', InvalidBuilderChild::query());
    assertType('UseEloquentBuilderInheritance\NarrowBuilder<UseEloquentBuilderInheritance\NarrowedOverride>', NarrowedOverride::query());
    assertType('UseEloquentBuilderInheritance\BaseBuilder<UseEloquentBuilderInheritance\UnrelatedOverride>', UnrelatedOverride::query());
    assertType('UseEloquentBuilderInheritance\BaseBuilder<UseEloquentBuilderInheritance\OverrideBelowAttribute>', OverrideBelowAttribute::query());
}

#[UseEloquentBuilder(BaseBuilder::class)]
class Notification extends DatabaseNotification
{
}

#[UseEloquentBuilder(BaseBuilder::class)]
abstract class BaseModel extends Model
{

}

class Post extends BaseModel
{

}

class Comment extends Post
{

}

#[UseEloquentBuilder(VideoBuilder::class)]
class Video extends BaseModel
{

}

class Image extends BaseModel
{
    /** @return Builder<static> */
    public function newEloquentBuilder($query): Builder
    {
        return new Builder($query);
    }
}

#[UseEloquentBuilder(BaseBuilder::class)]
trait HasBaseBuilder
{

}

#[UseEloquentBuilder(VideoBuilder::class)]
trait HasVideoBuilder
{

}

trait UsesHasBaseBuilder
{
    use HasBaseBuilder;
}

class Tag extends Model
{
    use HasBaseBuilder;
}

abstract class TraitParent extends Model
{
    use HasBaseBuilder;
}

class TraitParentChild extends TraitParent
{

}

class TraitChild extends BaseModel
{
    use HasVideoBuilder;
}

/** Hypervel reads the attribute of a trait however the class reaches it, so HasBaseBuilder applies here too. */
class NestedTraitModel extends Model
{
    use UsesHasBaseBuilder;
}

/** The model rejects a class that is not an Eloquent builder when it boots, and is typed with the base builder. */
#[UseEloquentBuilder(Model::class)]
abstract class InvalidBuilderParent extends Model
{

}

class InvalidBuilderChild extends InvalidBuilderParent
{

}

/**
 * Hypervel: an override that reads the attribute, as Nested Set's HasNode does, builds the class it names.
 */
trait BuildsFromAttribute
{
    /** @return BaseBuilder<static> */
    public function newEloquentBuilder($query): BaseBuilder
    {
        $builderClass = $this->resolveCustomBuilderClass() ?: BaseBuilder::class;

        return new $builderClass($query);
    }
}

#[UseEloquentBuilder(NarrowBuilder::class)]
class NarrowedOverride extends Model
{
    use BuildsFromAttribute;
}

/** The attribute names a builder the override does not declare, so the declaration is kept. */
#[UseEloquentBuilder(VideoBuilder::class)]
class UnrelatedOverride extends Model
{
    use BuildsFromAttribute;
}

#[UseEloquentBuilder(NarrowBuilder::class)]
abstract class NarrowParent extends Model
{

}

/** An override below the attribute replaced it, as Image's does. */
class OverrideBelowAttribute extends NarrowParent
{
    use BuildsFromAttribute;
}

/**
 * @template TModel of Model
 *
 * @extends BaseBuilder<TModel>
 */
class NarrowBuilder extends BaseBuilder
{

}

/**
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class BaseBuilder extends Builder
{

}

/**
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class VideoBuilder extends Builder
{

}
