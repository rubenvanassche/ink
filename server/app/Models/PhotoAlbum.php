<?php

namespace App\Models;

use App\Photos\AlbumLink;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/*
 * One shared album of `photos.albums`, known by a hash of its link (AlbumLink::key()), and its
 * last sync. The link itself is never stored.
 */
class PhotoAlbum extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Photo, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /** @return Collection<int, self> the albums of config.yaml in its order, also those that never synced */
    public static function configured(): Collection
    {
        $stored = self::query()->withCount('photos')->get()->keyBy('key');

        return new Collection(array_map(
            fn (string $link) => $stored->get(AlbumLink::key($link)) ?? new self(['key' => AlbumLink::key($link)]),
            AlbumLink::configured(),
        ));
    }

    public function isFailing(): bool
    {
        if ($this->failed_at === null) {
            return false;
        }

        return $this->synced_at === null || $this->failed_at->greaterThan($this->synced_at);
    }
}
