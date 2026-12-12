<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, LogsActivity;

    protected string $activityModule = 'user';
    protected string $activityEntityName = 'pengguna';

    protected $fillable = [
        'branch_id',
        'role_id',
        'name',
        'username',
        'email',
        'phone',
        'password',
        'avatar',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => 'boolean',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function cashShifts()
    {
        return $this->hasMany(CashShift::class);
    }

    public function currentOpenShift()
    {
        return $this->hasOne(CashShift::class)->where('status', 'open')->latest('opened_at');
    }

    public function hasRole(string|array $roles): bool
    {
        if (!$this->role) {
            return false;
        }

        if (is_array($roles)) {
            return in_array($this->role->slug, $roles);
        }

        return $this->role->slug === $roles;
    }

    public function hasPermission(string|array $permissionSlugs): bool
    {
        if (!$this->role) {
            return false;
        }

        return $this->role->hasPermission($permissionSlugs);
    }

    public function hasAnyPermission(array $permissionSlugs): bool
    {
        return $this->hasPermission($permissionSlugs);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super-admin');
    }
}
