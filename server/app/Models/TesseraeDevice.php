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
            'approved_at' => 'immutable_datetime',
            'token_used_at' => 'immutable_datetime',
            'repair_requested_at' => 'immutable_datetime',
            'button_pressed_at' => 'immutable_datetime',
            'frame_answer' => FrameAnswer::class,
            'frame_answered_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', self::hashToken($token))->first();
    }

    /*
     * Only the hash is stored, so the token can be handed out once. Until the device uses it,
     * every discover gives a new one: a lost answer then costs nothing.
     */
    public function issueToken(): string
    {
        $token = Str::random(40);

        $this->update(['token_hash' => self::hashToken($token)]);

        return $token;
    }

    /*
     * The old token keeps working until the device collects a new one, so a stranger who
     * copies the MAC address cannot lock the real device out.
     */
    public function approve(): void
    {
        $this->update([
            'approved_at' => now()->utc(),
            'token_used_at' => null,
            'repair_requested_at' => null,
        ]);
    }

    public function isWaitingForApproval(): bool
    {
        if ($this->approved_at === null) {
            return true;
        }

        return $this->repair_requested_at !== null;
    }

    public function canCollectToken(): bool
    {
        if ($this->approved_at === null) {
            return false;
        }

        return $this->token_used_at === null;
    }
}
