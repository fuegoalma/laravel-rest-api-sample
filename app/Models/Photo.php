<?php

namespace App\Models;

use App\Contracts\OwnableInterface;
use App\Services\PhotoUrlBuilder;
use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['album_id', 'title', 'file_name', 'source'])]
class Photo extends Model implements OwnableInterface
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory;

    public const string SOURCE_SEED = 'seed';
    public const string SOURCE_PHOTO = 'photo';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * A photo belongs to whoever owns its album; the album FK is NOT NULL
     * with ON DELETE CASCADE, so the relation is always present.
     */
    public function getOwnerId(): int
    {
        return (int) $this->album->user_id;
    }

    public function getUrl(): ?string
    {
        return PhotoUrlBuilder::build((string) $this->file_name, (string) $this->source, (int) $this->album_id);
    }

    /**
     * @return BelongsTo<Album, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }
}
