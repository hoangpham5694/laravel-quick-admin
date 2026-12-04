<?php

namespace HoangPhamDev\LaravelQuickAdmin\Tests\Feature;

use HoangPhamDev\LaravelQuickAdmin\Generation\CrudSource;
use HoangPhamDev\LaravelQuickAdmin\Generation\SchemaInspector;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use HoangPhamDev\LaravelQuickAdmin\Tests\Fixtures\Generation\SchemaFixture;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase;

final class SchemaInspectorTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.connections.fixture', ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);
    }

    public function test_normalizes_schema_and_model_without_reading_attributes(): void
    {
        $connection = DB::connection('fixture');
        SchemaFixture::createSchema($connection->getSchemaBuilder());
        $connection->statement('create unique index fixture_partial on products (title) where enabled = 1');
        $connection->statement('create index fixture_expression on products (lower(title))');
        $inspector = app(SchemaInspector::class);
        $schema = $inspector->inspect(new CrudSource(InspectedProduct::class, 'products', 'fixture', false), new InspectedProduct());

        self::assertSame(['product_key'], $schema->primaryKey);
        self::assertSame('uuid', $schema->columns['product_key']->kind);
        self::assertSame('string', $schema->model['keyType']);
        self::assertFalse($schema->model['incrementing']);
        self::assertSame(['title'], $schema->model['fillable']);
        self::assertSame(['attachment'], $schema->model['guarded']);
        self::assertSame('deleted_on', $schema->model['deletedAt']);
        self::assertSame('array', $schema->model['casts']['settings']);
        self::assertSame('json', $schema->columns['settings']->kind);
        self::assertTrue($schema->columns['settings']->nullable);
        self::assertSame(['kind' => 'literal', 'value' => "Owner's item"], $schema->columns['title']->default);
        self::assertSame(['kind' => 'literal', 'value' => true], $schema->columns['enabled']->default);
        self::assertSame(['kind' => 'expression', 'value' => 'CURRENT_TIMESTAMP'], $schema->columns['created_at']->default);
        self::assertNull($schema->columns['price']->precision);
        self::assertSame(['Ready', 'Waiting, retry', "Owner queue"], $schema->columns['state']->enumValues);
        self::assertSame('warehouses', $schema->foreignKeys[0]['foreign_table']);
        self::assertSame('set null', $schema->foreignKeys[0]['on_delete']);
        $indexes = array_column($schema->indexes, null, 'name');
        self::assertTrue($indexes['fixture_sku_unique']['unique']);
        self::assertTrue($indexes['fixture_partial']['partial']);
        self::assertTrue($indexes['fixture_expression']['expression']);
        self::assertStringContainsString('unsupported', implode(' ', $schema->warnings));

        $factory = app(\HoangPhamDev\LaravelQuickAdmin\Generation\ResourceDefinitionFactory::class);
        $definition = $factory->make($schema, '/admin/products', 'lqa.products.index', 'products', 'Products');
        self::assertSame([
            'table' => 'warehouses', 'column' => 'warehouse_key', 'requiresAuthorization' => true,
        ], $definition->fields['warehouse_key']->relation);
        self::assertFalse($definition->fields['warehouse_key']->editable);
        self::assertFalse($definition->fields['deleted_on']->visible);
        self::assertTrue($definition->fields['title']->editable);


        $warehouse = $inspector->inspect(new CrudSource(InspectedWarehouse::class, 'warehouses', 'fixture', false), new InspectedWarehouse());
        self::assertSame('ulid', $warehouse->columns['warehouse_key']->kind);
        $composite = $inspector->inspect(new CrudSource('App\Models\Assignment', 'assignments', 'fixture', true));
        self::assertSame(['position', 'region'], $composite->primaryKey);
        self::assertStringContainsString('Composite primary key', implode(' ', $composite->warnings));
    }
}

enum FixtureState: string
{
    case Ready = 'Ready';
    case Waiting = 'Waiting, retry';
    case Owner = "Owner queue";
}

final class InspectedProduct extends Model
{
    use HasUuids, SoftDeletes;

    public const DELETED_AT = 'deleted_on';

    protected $table = 'products';
    protected $primaryKey = 'product_key';
    protected $fillable = ['title'];
    protected $guarded = ['attachment'];
    protected $casts = ['settings' => 'array', 'state' => FixtureState::class];

    public function getTitleAttribute(): never
    {
        throw new \LogicException('Metadata inspection must not call accessors.');
    }
}

final class InspectedWarehouse extends Model
{
    use HasUlids;

    protected $table = 'warehouses';
    protected $primaryKey = 'warehouse_key';
}
