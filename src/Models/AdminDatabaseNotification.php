<?php

namespace HoangPhamDev\LaravelQuickAdmin\Models;

use Illuminate\Notifications\DatabaseNotification;

class AdminDatabaseNotification extends DatabaseNotification
{
    protected $table = 'lqa_notifications';
}
