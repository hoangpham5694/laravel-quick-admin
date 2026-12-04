<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});
\Illuminate\Support\Facades\Route::inertia('/workspace', 'Home')->name('workspace');
