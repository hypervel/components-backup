<?php

declare(strict_types=1);

namespace ModelFactories;

use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Factories\HasFactory;
use Hypervel\Database\Eloquent\Model;

/** @extends Factory<Model> */
class ReceiptFactory extends Factory
{
    public function definition(): array
    {
        return [];
    }
}

#[UseFactory(ReceiptFactory::class)]
class Receipt extends Model
{
    public static function draft(): static
    {
        return static::factory()->make();
    }
}

class Refund extends Receipt
{
}

class Invoice extends Model
{
    public static function draft(): static
    {
        return static::factory()->make();
    }
}

final class Payment extends Model
{
    public static function draft(): static
    {
        return static::factory()->make();
    }
}

class Order extends Model
{
    /** @use HasFactory<ReceiptFactory> */
    use HasFactory;
}

function factories(): void
{
    Receipt::factory();
    Refund::factory();
    Invoice::factory();
    Payment::factory();
    Order::factory();
    Model::factory();
}
