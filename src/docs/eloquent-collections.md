# Eloquent: Collections

- [Introduction](#introduction)
- [Available Methods](#available-methods)
- [Custom Collections](#custom-collections)

<a name="introduction"></a>
## Introduction

All Eloquent methods that return more than one model result will return instances of the `Hypervel\Database\Eloquent\Collection` class, including results retrieved via the `get` method or accessed via a relationship. The Eloquent collection object extends Hypervel's [base collection](/docs/{{version}}/collections), so it naturally inherits dozens of methods used to fluently work with the underlying array of Eloquent models. Be sure to review the Hypervel collection documentation to learn all about these helpful methods!

All collections also serve as iterators, allowing you to loop over them as if they were simple PHP arrays:

```php
use App\Models\User;

$users = User::where('active', 1)->get();

foreach ($users as $user) {
    echo $user->name;
}
```

However, as previously mentioned, collections are much more powerful than arrays and expose a variety of map / reduce operations that may be chained using an intuitive interface. For example, we may remove all inactive models and then gather the first name for each remaining user:

```php
$names = User::all()->reject(function (User $user) {
    return $user->active === false;
})->map(function (User $user) {
    return $user->name;
});
```

When you pass an attribute name to a method like `pluck`, `whereNull`, or `sum`, the collection treats a [missing attribute](/docs/{{version}}/eloquent#missing-attributes) as `null`. For example, if a user's `points` column wasn't selected, `pluck('points')` includes a `null` entry, `whereNull('points')` matches that user, and `sum('points')` adds nothing for them.

To require the attribute, read it directly in a closure.

```php
$points = $users->sum(fn (User $user) => $user->points);
```

<a name="eloquent-collection-conversion"></a>
#### Eloquent Collection Conversion

While most Eloquent collection methods return a new instance of an Eloquent collection, the `collapse`, `countBy`, `flatten`, `flip`, `keys`, `pad`, `partition`, `pluck`, and `zip` methods return a [base collection](/docs/{{version}}/collections) instance. Likewise, `map` and `mapWithKeys` return a base collection if any result is not an Eloquent model.

The `duplicates` and `duplicatesStrict` methods also return a base collection when given an attribute name or callback, containing the duplicate attribute or callback values. Without an argument, they return an Eloquent collection of duplicate models.

<a name="available-methods"></a>
## Available Methods

All Eloquent collections extend the base [Hypervel collection](/docs/{{version}}/collections#available-methods) object; therefore, they inherit all of the powerful methods provided by the base collection class.

In addition, the `Hypervel\Database\Eloquent\Collection` class provides a superset of methods to aid with managing your model collections. Most methods return `Hypervel\Database\Eloquent\Collection` instances; however, some methods, like `pluck`, return a `Hypervel\Support\Collection` instance.

The base collection's `only` and `except` methods select items by their collection keys, so they are not available on an Eloquent collection. To keep the models with the given primary keys, use the `findMany` method. To remove them, use the `reject` method. If you need to select items by collection key, call the `toBase` method first:

```php
$users = $users->findMany([1, 2, 3]);

$users = $users->reject(fn (User $user) => in_array($user->id, [1, 2, 3], true));

$firstTwo = $users->toBase()->only([0, 1]);
```

The `merge` method is not available on an Eloquent collection either. To add models to a collection, use the `concat` method. To keep one model for each primary key, call `unique` afterward:

```php
$users = $admins->concat($editors);

$users = $admins->concat($editors)->unique();
```

The `diff` and `intersect` methods compare models by primary key alone, even across tables or connections. So do `unique`, `duplicates`, and `duplicatesStrict` when called without arguments. Each model must have a primary key and a value for it. A null key value throws an `InvalidArgumentException`.

<style>
    .collection-method-list > p {
        columns: 14.4em 1; -moz-columns: 14.4em 1; -webkit-columns: 14.4em 1;
    }

    .collection-method-list a {
        display: block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .collection-method code {
        font-size: 14px;
    }

    .collection-method:not(.first-collection-method) {
        margin-top: 50px;
    }
</style>

<div class="collection-method-list" markdown="1">

[append](#method-append)
[contains](#method-contains)
[diff](#method-diff)
[find](#method-find)
[findMany](#method-find-many)
[findManyOrFail](#method-find-many-or-fail)
[findOrFail](#method-find-or-fail)
[fresh](#method-fresh)
[intersect](#method-intersect)
[load](#method-load)
[loadMissing](#method-loadMissing)
[modelKeys](#method-modelKeys)
[partition](#method-partition)
[setAppends](#method-setAppends)
[toQuery](#method-toquery)
[unique](#method-unique)
[withoutAppends](#method-withoutAppends)

</div>

<a name="method-append"></a>
#### `append($attributes)` {.collection-method .first-collection-method}

The `append` method may be used to indicate that an attribute should be [appended](/docs/{{version}}/eloquent-serialization#appending-values-to-json) for every model in the collection. This method accepts an array of attributes or a single attribute:

```php
$users->append('team');

$users->append(['team', 'is_admin']);
```

<a name="method-contains"></a>
#### `contains($model)` {.collection-method}

The `contains` method may be used to determine if a given model instance is contained by the collection. This method accepts a model instance or a closure:

```php
$users->contains($user);

$users->contains(fn (User $user) => $user->is_admin);
```

To check for a model by its primary key, use the `find` method:

```php
if ($users->find(1) !== null) {
    // ...
}
```

<a name="method-diff"></a>
#### `diff($items)` {.collection-method}

The `diff` method returns all of the models that are not present in the given collection:

```php
use App\Models\User;

$users = $users->diff(User::whereIn('id', [1, 2, 3])->get());
```

<a name="method-find"></a>
#### `find($key)` {.collection-method}

The `find` method returns the model that has a primary key matching the given key. If `$key` is a model instance, `find` will attempt to return a model matching the primary key:

```php
$users = User::all();

$user = $users->find(1);
```

<a name="method-find-many"></a>
#### `findMany($keys)` {.collection-method}

The `findMany` method returns all of the models that have a primary key in the given list. The matching models keep their collection keys:

```php
$users = $users->findMany([1, 2, 3]);
```

<a name="method-find-many-or-fail"></a>
#### `findManyOrFail($keys)` {.collection-method}

The `findManyOrFail` method returns all of the models that have a primary key in the given list or throws a `Hypervel\Database\Eloquent\ModelNotFoundException` exception naming the keys that cannot be found in the collection:

```php
$users = $users->findManyOrFail([1, 2, 3]);
```

<a name="method-find-or-fail"></a>
#### `findOrFail($key)` {.collection-method}

The `findOrFail` method returns the model that has a primary key matching the given key or throws a `Hypervel\Database\Eloquent\ModelNotFoundException` exception if no matching model can be found in the collection:

```php
$users = User::all();

$user = $users->findOrFail(1);
```

<a name="method-fresh"></a>
#### `fresh($with = [])` {.collection-method}

The `fresh` method retrieves a fresh instance of each model in the collection from the database. In addition, any specified relationships will be eager loaded:

```php
$users = $users->fresh();

$users = $users->fresh('comments');
```

Every persisted model in the collection must have its primary key loaded, as described in the [refreshing models](/docs/{{version}}/eloquent#refreshing-models) documentation. Otherwise, Hypervel will throw a `Hypervel\Database\Eloquent\MissingAttributeException` exception.

<a name="method-intersect"></a>
#### `intersect($items)` {.collection-method}

The `intersect` method returns all of the models that are also present in the given collection:

```php
use App\Models\User;

$users = $users->intersect(User::whereIn('id', [1, 2, 3])->get());
```

<a name="method-load"></a>
#### `load($relations)` {.collection-method}

The `load` method eager loads the given relationships for all models in the collection:

```php
$users->load(['comments', 'posts']);

$users->load('comments.author');

$users->load(['comments', 'posts' => fn ($query) => $query->where('active', 1)]);
```

<a name="method-loadMissing"></a>
#### `loadMissing($relations)` {.collection-method}

The `loadMissing` method eager loads the given relationships for all models in the collection if the relationships are not already loaded:

```php
$users->loadMissing(['comments', 'posts']);

$users->loadMissing('comments.author');

$users->loadMissing(['comments', 'posts' => fn ($query) => $query->where('active', 1)]);
```

<a name="method-modelKeys"></a>
#### `modelKeys()` {.collection-method}

The `modelKeys` method returns the primary keys for all models in the collection:

```php
$users->modelKeys();

// [1, 2, 3, 4, 5]
```

<a name="method-partition"></a>
#### `partition` {.collection-method}

The `partition` method returns an instance of `Hypervel\Support\Collection` containing `Hypervel\Database\Eloquent\Collection` collection instances:

```php
$partition = $users->partition(fn ($user) => $user->age > 18);

dump($partition::class);    // Hypervel\Support\Collection
dump($partition[0]::class); // Hypervel\Database\Eloquent\Collection
dump($partition[1]::class); // Hypervel\Database\Eloquent\Collection
```

<a name="method-setAppends"></a>
#### `setAppends($attributes)` {.collection-method}

The `setAppends` method temporarily overrides all of the [appended attributes](/docs/{{version}}/eloquent-serialization#appending-values-to-json) on each model in the collection:

```php
$users = $users->setAppends(['is_admin']);
```

<a name="method-toquery"></a>
#### `toQuery()` {.collection-method}

The `toQuery` method returns an Eloquent query builder instance containing a `whereIn` constraint on the collection model's primary keys:

```php
use App\Models\User;

$users = User::where('status', 'VIP')->get();

$users->toQuery()->update([
    'status' => 'Administrator',
]);
```

The collection may not be empty and must contain models of the same type.

Every model in the collection must have its primary key loaded because the returned query is constrained by those keys. Otherwise, Hypervel will throw a `Hypervel\Database\Eloquent\MissingAttributeException` exception.

<a name="method-unique"></a>
#### `unique($key = null, $strict = false)` {.collection-method}

The `unique` method keeps the last model for each primary key, in the order the keys first appeared. The `duplicates` and `duplicatesStrict` methods return every occurrence after the first, preserving the original collection keys.

```php
$unique = $users->unique();
$duplicates = $users->duplicates();
```

<a name="method-withoutAppends"></a>
#### `withoutAppends()` {.collection-method}

The `withoutAppends` method temporarily removes all of the [appended attributes](/docs/{{version}}/eloquent-serialization#appending-values-to-json) on each model in the collection:

```php
$users = $users->withoutAppends();
```

<a name="custom-collections"></a>
## Custom Collections

If you would like to use a custom `Collection` object when interacting with a given model, you may add the `CollectedBy` attribute to your model:

```php
<?php

namespace App\Models;

use App\Support\UserCollection;
use Hypervel\Database\Eloquent\Attributes\CollectedBy;
use Hypervel\Database\Eloquent\Model;

#[CollectedBy(UserCollection::class)]
class User extends Model
{
    // ...
}
```

Alternatively, you may define a `newCollection` method on your model:

```php
<?php

namespace App\Models;

use App\Support\UserCollection;
use Hypervel\Database\Eloquent\Model;

class User extends Model
{
    /**
     * Create a new Eloquent Collection instance.
     *
     * @param  array<array-key, \Hypervel\Database\Eloquent\Model>  $models
     */
    public function newCollection(array $models = []): UserCollection
    {
        return new UserCollection($models);
    }
}
```

Once you have defined a `newCollection` method or added the `CollectedBy` attribute to your model, you will receive an instance of your custom collection anytime Eloquent would normally return a `Hypervel\Database\Eloquent\Collection` instance.

If you would like to use a custom collection for every model in your application, you should define the `newCollection` method on a base model class that is extended by all of your application's models.
