<?php

namespace HoangPhamDev\LaravelQuickAdmin\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Admin extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $table = 'lqa_admins';

    protected $casts = [
        'password' => 'hashed',
        'email_verified_at' => 'datetime',
        'is_super_user' => 'boolean',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'is_super_user'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** @return MorphMany<AdminDatabaseNotification, $this> */
    public function notifications(): MorphMany
    {
        return $this->morphMany(AdminDatabaseNotification::class, 'notifiable')->latest();
    }
}
