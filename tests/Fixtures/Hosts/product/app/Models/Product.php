<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $primaryKey = 'product_key';

    protected $keyType = 'string';

    protected $fillable = ['name', 'slug', 'description', 'price', 'is_active', 'category_id'];

    protected $casts = ['price' => 'decimal:2', 'is_active' => 'boolean'];
}
