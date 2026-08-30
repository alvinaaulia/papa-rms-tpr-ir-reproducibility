<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\PasswordResetNotification;
use App\Support\RoleNormalizer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted()
    {
        parent::booted();
        static::creating(function ($model) {
            $model->id = (string) \Illuminate\Support\Str::uuid();
            $model->role = RoleNormalizer::toStorageValue((string) ($model->role ?? ''));
        });
        static::updating(function ($model) {
            if ($model->isDirty('role')) {
                $model->role = RoleNormalizer::toStorageValue((string) ($model->role ?? ''));
            }
        });
    }
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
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

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];



    public function profiles(): HasOne
    {
        return $this->hasOne(Profile::class, 'id_user', 'id');
    }

    public function dailyActivities(): HasMany
    {
        return $this->hasMany(DailyActivity::class, 'id_user', 'id');
    }

    const ROLE_DIREKTUR = 'direktur';
    const ROLE_DIRECTUR = self::ROLE_DIREKTUR; // Backward compatibility
    const ROLE_HRD = 'hrd';
    const ROLE_PSDM = self::ROLE_HRD; // Backward compatibility
    const ROLE_PM = 'pm';
    const ROLE_PROJECT_MANAGER = 'project manager';
    const ROLE_KARYAWAN = 'karyawan';

    public static $roles = [
        self::ROLE_DIREKTUR => 'Direktur',
        self::ROLE_HRD => 'HRD',
        self::ROLE_PROJECT_MANAGER => 'Project Manager',
        self::ROLE_KARYAWAN => 'Karyawan',
    ];

    public function isDirektur()
    {
        return $this->hasRole(self::ROLE_DIREKTUR, 'director');
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(Leave::class, 'id_user', 'id');
    }

    public function projectTeams(): HasMany
    {
        return $this->hasMany(ProjectTeam::class, 'id_user', 'id');
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class, 'id_user', 'id');
    }

    public function hasRole(string ...$roles): bool
    {
        return RoleNormalizer::matches((string) ($this->role ?? ''), $roles);
    }

    public function getNormalizedRoleAttribute(): string
    {
        return RoleNormalizer::normalize((string) ($this->role ?? ''));
    }

    // Helper untuk display role
    public function getRoleDisplayAttribute()
    {
        return self::$roles[$this->role] ?? $this->role;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PasswordResetNotification((string) $token));
    }
}
