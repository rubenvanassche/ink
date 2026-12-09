<?php

namespace App\Models;

use App\Alerts\Enums\AlertCondition;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/*
 * One time a condition of App\Alerts held, from the check that first saw it until the check
 * that saw it clear. While it is open (`cleared_at` is null) the condition does not notify
 * again; a send that failed (`notified_at` still null) is tried again at the next check.
 */
class Alert extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'condition' => AlertCondition::class,
            'raised_at' => 'immutable_datetime',
            'notified_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'cleared_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<Alert> $query */
    #[Scope]
    protected function open(Builder $query, AlertCondition $condition): void
    {
        $query->where('condition', $condition)->whereNull('cleared_at');
    }
}
