<?php

namespace App\Models;

use App\Contracts\OwnableInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Hash;

#[Fillable(['first_name', 'last_name', 'email', 'password_hash'])]
#[Hidden(['password_hash', 'auth_key', 'access_token'])]
class User extends Authenticatable implements OwnableInterface
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** a user "owns" their own account — this is what allows editing one's own profile */
    public function getOwnerId(): int
    {
        return (int) $this->id;
    }

    /**
     * Access tokens are stateless JWTs verified by {@see \App\Services\JwtService}
     * (see JwtAuthenticate middleware); nothing here is checked against the DB,
     * but Authenticatable still needs a password column for Auth::attempt()-style
     * flows and the `password` cast.
     */
    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function validatePassword(string $password): bool
    {
        return Hash::check($password, $this->password_hash);
    }

    public static function getEncryptedPassword(string $password): string
    {
        return Hash::make($password);
    }

    /**
     * Soft-deleted albums are pending review and hidden everywhere,
     * so the relation exposes only the live ones.
     *
     * @return HasMany<Album, $this>
     */
    public function albums(): HasMany
    {
        return $this->hasMany(Album::class)->where('is_deleted', false);
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role');
    }
}
