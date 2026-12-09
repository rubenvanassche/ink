<?php

namespace App\Models;

use App\Tesserae\Enums\FrameAnswer;
use Database\Factories\TesseraeDeviceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class TesseraeDevice extends Model
{
    /** @use HasFactory<TesseraeDeviceFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'button_pressed_at' => 'immutable_datetime',
            'frame_answer' => FrameAnswer::class,
            'frame_answered_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
        ];
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $token))->first();
    }

    /*
     * Only the hash is stored. A new token replaces the old one, so a device that lost its
     * token pairs again on its next discover.
     */
    public function issueToken(): string
    {
        $token = Str::random(40);

        $this->token_hash = hash('sha256', $token);

        $this->save();

        return $token;
    }
}
