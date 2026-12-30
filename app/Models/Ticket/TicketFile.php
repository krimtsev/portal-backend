<?php

namespace App\Models\Ticket;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TicketFile extends Model
{
    protected $table = 'tickets_files';

    protected $fillable = [
        'title',
        'name',
        'origin',
        'path',
        'type',
        'ext',
        'ticket_message_id',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(TicketMessage::class, 'ticket_message_id');
    }
}
