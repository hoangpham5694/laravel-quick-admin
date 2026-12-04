<?php

namespace App\Models {
    use Illuminate\Database\Eloquent\Model;

    final class GeneratorWidget extends Model
    {
        protected $table = 'widgets';
    }

    final class MissingGeneratorTable extends Model
    {
        protected $table = 'missing_generator_table';
    }

    abstract class AbstractGeneratorModel extends Model
    {
    }
}

namespace App\Models\Catalog {
    use Illuminate\Database\Eloquent\Model;

    final class Product extends Model
    {
        protected $connection = 'catalog';

        protected $table = 'products';
    }
}
