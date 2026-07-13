<?php

namespace App\Models;

use App\Contracts\OwnableInterface;
use Database\Factories\AlbumFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'title', 'is_deleted', 'delete_reason'])]
class Album extends Model implements OwnableInterface
{
    /** @use HasFactory<AlbumFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_deleted' => 'boolean',
        ];
    }

    public function getOwnerId(): int
    {
        return (int) $this->user_id;
    }

    /**
     * @return HasMany<Photo, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
