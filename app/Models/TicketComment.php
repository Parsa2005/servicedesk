<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketComment extends Model
{
    use HasFactory;
    protected $table = 'ticket_comments';

    protected $guarded = [
        'id',
    ];


    protected $casts = [
        'is_internal' => 'boolean',
    ];

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_internal', false);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(attachment::class, 'ticket_comment_id');
    }
}
