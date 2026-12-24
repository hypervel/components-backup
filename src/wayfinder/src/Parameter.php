<?php

declare(strict_types=1);

namespace Hypervel\Wayfinder;

use BackedEnum;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;

use function array_values;
use function implode;
use function is_a;
use function json_encode;

class Parameter
{
    public string $placeholder;

    public string $types;

    /**
     * Create a new Parameter instance.
     *
     * @param null|ReflectionParameter $action the action parameter with the route parameter's name
     */
    public function __construct(
        public string $name,
        public bool $optional,
        public bool $routeOptional,
        public string|int|float|bool|null $default,
        public ?ReflectionParameter $action = null,
    ) {
        $this->placeholder = $optional ? "{{$name}?}" : "{{$name}}";

        $this->types = implode(' | ', $this->resolveTypes());
    }

    /**
     * Resolve the TypeScript types for this parameter from the action parameter of the same name.
     *
     * Unlike upstream, there is no route model binding, so the type is the one the action declares.
     *
     * @return string[]
     */
    protected function resolveTypes(): array
    {
        $type = $this->action?->getType();

        $declared = match (true) {
            $type instanceof ReflectionNamedType => [$type],
            $type instanceof ReflectionUnionType => $type->getTypes(),
            default => [],
        };

        $types = [];

        foreach ($declared as $member) {
            $name = $member instanceof ReflectionNamedType ? $member->getName() : null;

            // An enum parameter takes one of its case values.
            if ($name !== null && is_a($name, BackedEnum::class, true)) {
                foreach ($name::cases() as $case) {
                    $literal = json_encode($case->value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    $types[$literal] = $literal;
                }

                continue;
            }

            $scalar = match ($name) {
                'int', 'float' => 'number',
                'string' => 'string',
                'bool', 'true', 'false' => 'boolean',
                'null' => null,
                default => false,
            };

            // Anything else, such as mixed, can receive any route value.
            if ($scalar === false) {
                return ['string', 'number', 'boolean'];
            }

            if ($scalar !== null) {
                $types[$scalar] = $scalar;
            }
        }

        return $types === [] ? ['string', 'number', 'boolean'] : array_values($types);
    }

    /**
     * Return the parameter name as a TypeScript-safe identifier.
     */
    public function safeName(): string
    {
        return TypeScript::safeMethod($this->name, 'Param');
    }
}
