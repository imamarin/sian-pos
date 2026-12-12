<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasFactory, LogsActivity;

    protected string $activityModule = 'user';
    protected string $activityEntityName = 'peran (role)';

    protected $fillable = [
        'name',
        'slug',
        'description',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    public function hasPermission(string|array $permissionSlugs): bool
    {
        if ($this->slug === 'super-admin') {
            return true;
        }

        $slugs = is_array($permissionSlugs) ? $permissionSlugs : [$permissionSlugs];

        return $this->permissions->whereIn('slug', $slugs)->isNotEmpty();
    }
}
