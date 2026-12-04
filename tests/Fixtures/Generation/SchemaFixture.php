<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Fixtures\Generation;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

final class SchemaFixture
{
    public static function createSchema(Builder $schema): void
    {
        $schema->create('warehouses', static function (Blueprint $table): void {
            $table->ulid('warehouse_key')->primary();
        });
        $schema->create('products', static function (Blueprint $table): void {
            $table->uuid('product_key')->primary();
            $table->ulid('warehouse_key')->nullable();
            $table->string('sku', 24)->unique('fixture_sku_unique');
            $table->string('title')->default("Owner's item");
            $table->decimal('price', 12, 4)->default('19.9900');
            $table->boolean('enabled')->default(true);
            $table->enum('state', ['Ready', 'Waiting, retry', "Owner queue"])->default('Ready');
            $table->json('settings')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes('deleted_on');
            $table->binary('attachment')->nullable();
            $table->foreign('warehouse_key')->references('warehouse_key')->on('warehouses')->cascadeOnUpdate()->nullOnDelete();
        });
        $schema->create('assignments', static function (Blueprint $table): void {
            $table->integer('region');
            $table->integer('position');
            $table->primary(['position', 'region']);
        });
    }
}
