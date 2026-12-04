<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\Generation\CrudSource;
use HoangPhamDev\LaravelQuickAdmin\Generation\GenerationPreview;
use HoangPhamDev\LaravelQuickAdmin\Generation\ResourceDefinitionFactory;
use HoangPhamDev\LaravelQuickAdmin\Generation\SchemaInspector;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase;

final class ResourceDefinitionTest extends TestCase
{
    public function test_resource_definition_and_serialized_values_match_golden_contract(): void
    {
        config(['database.connections.mapping' => ['driver' => 'sqlite', 'database' => ':memory:', 'use_native_json' => true]]);
        DB::connection('mapping')->getSchemaBuilder()->create('products', static function (Blueprint $table): void {
            $table->bigIncrements('product_key');
            $table->decimal('price');
            $table->boolean('enabled');
            $table->string('nickname')->nullable()->unique();
            $table->dateTime('available_at');
            $table->date('available_on');
            $table->time('cutoff');
            $table->json('settings');
            $table->string('password_hash');
            $table->string('tenant_id');
            $table->timestamps();
        });
        $source = new CrudSource('App\Models\Product', 'products', 'mapping', true);
        $schema = app(SchemaInspector::class)->inspect($source);
        $preview = new GenerationPreview('Products', '/admin/products', 'lqa.products.index', [], false, $source, $schema);
        $definition = $preview->resource(app(ResourceDefinitionFactory::class));

        self::assertSame('product_key', $definition->primaryKey);
        self::assertSame('lqa.products', $definition->routeName);
        self::assertSame('products', $definition->pagePath);
        self::assertSame(['gate' => 'lqa.products.delete', 'policy' => 'delete', 'subject' => 'record'], $definition->abilities['destroy']);
        self::assertSame(['string', 'string', 'boolean', 'string | null', 'string'], array_map(
            static fn (string $name): string => $definition->fields[$name]->typescript,
            ['product_key', 'price', 'enabled', 'nickname', 'available_at'],
        ));
        self::assertTrue($definition->fields['nickname']->validation['unique']);
        self::assertFalse($definition->fields['nickname']->validation['requiredOnCreate']);
        self::assertSame('readonly', $definition->fields['product_key']->input);
        foreach (['password_hash', 'tenant_id', 'created_at', 'updated_at'] as $name) {
            $field = $definition->fields[$name];
            self::assertSame([false, false, false, false], [$field->visible, $field->editable, $field->searchable, $field->sortable]);
        }

        $payload = $definition->serialize([
            'product_key' => '9223372036854775807', 'price' => '900719925474.1200', 'enabled' => '0',
            'nickname' => null, 'available_at' => '2026-12-04 13:00:00',
            'available_on' => '2026-12-04', 'cutoff' => '13:00:00', 'settings' => '{"large":9223372036854775808}',
            'password_hash' => 'private', 'tenant_id' => 'private', 'created_at' => 'private',
        ], 'Asia/Ho_Chi_Minh');
        self::assertSame([
            'product_key' => '9223372036854775807', 'price' => '900719925474.1200', 'enabled' => false,
            'nickname' => null, 'available_at' => '2026-12-04T06:00:00.000000Z',
            'available_on' => '2026-12-04', 'cutoff' => '13:00:00',
            'settings' => ['large' => '9223372036854775808'],
        ], json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));
    }
}
