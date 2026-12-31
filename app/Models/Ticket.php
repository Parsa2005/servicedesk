<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Ticket extends Model
{
    use HasFactory;

    protected $guarded = [
        'id',
    ];

    protected $casts = [
        'sla_due_at'           => 'datetime',
        'sla_started_at'       => 'datetime',
        'last_sla_reminder_at' => 'datetime',
        'first_responded_at'   => 'datetime',
        'resolved_at'          => 'datetime',
        'closed_at'            => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($ticket) {
            if (empty($ticket->tracking_code)) {
                $ticket->tracking_code = 'TICK-' . strtoupper(Str::random(8));
            }
        });

        static::saving(function ($ticket) {
            if (! $ticket->isDirty('status')) {
                return;
            }

            $now = now();

            if ($ticket->status === 'resolved') {
                if (empty($ticket->resolved_at)) {
                    $ticket->resolved_at = $now;
                }
            } elseif ($ticket->status === 'closed') {
                if (empty($ticket->closed_at)) {
                    $ticket->closed_at = $now;
                }
                if (empty($ticket->resolved_at)) {
                    $ticket->resolved_at = $now;
                }
            } elseif ($ticket->exists && in_array($ticket->status, ['open', 'pending'], true)) {
                $ticket->resolved_at = null;
                $ticket->closed_at = null;
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function targetCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'target_company_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assigned(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    public function publicComments(): HasMany
    {
        return $this->hasMany(TicketComment::class)->public();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function getStatusLabelAttribute()
    {
        return match ($this->status) {
            'open'        => 'باز',
            'pending'     => 'در انتظار بررسی',
            'in_progress' => 'در حال بررسی',
            'resolved'    => 'حل شده',
            'closed'      => 'بسته شده',
            default       => 'نامشخص',
        };
    }

    public function getStatusBadgeAttribute()
    {
        return match ($this->status) {
            'open'        => 'bg-secondary',
            'pending'     => 'bg-warning text-dark',
            'in_progress' => 'bg-info text-dark',
            'resolved'    => 'bg-success',
            'closed'      => 'bg-dark',
            default       => 'bg-secondary',
        };
    }

    public function getPriorityLabelAttribute(): string
    {
        return match ($this->priority) {
            'low'      => 'کم',
            'normal'   => 'عادی',
            'high'     => 'بالا',
            'critical' => 'بحرانی / فوری',
            default    => 'عادی',
        };
    }

    public function getPriorityBadgeClassAttribute(): string
    {
        return match ($this->priority) {
            'low'      => 'bg-secondary',
            'normal'   => 'bg-primary',
            'high'     => 'bg-warning text-dark',
            'critical' => 'bg-danger',
            default    => 'bg-secondary',
        };
    }

    public function canBeEditedBy(User $user): bool
    {
        if ($this->user_id !== $user->id) {
            return false;
        }

        $hasResponseFromOthers = $this->comments()
            ->where('user_id', '!=', $user->id)
            ->exists();

        return ! $hasResponseFromOthers;
    }
}