<?php

namespace App\Models;

use Database\Factories\SupportRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'assigned_to', 'contact_email', 'category', 'description', 'status', 'internal_notes'])]
class SupportRequest extends Model
{
    /** @use HasFactory<SupportRequestFactory> */
    use HasFactory;

    public const CATEGORIES = [
        'login' => 'Problema di accesso',
        'site' => 'Problema con il sito',
        'other' => 'Altro',
    ];

    public const STATUSES = [
        'new' => 'Nuova',
        'in_progress' => 'In gestione',
        'resolved' => 'Risolta',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
