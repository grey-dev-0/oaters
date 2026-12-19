<?php

namespace Modules\Ruby\App\Models;

use Illuminate\Database\Eloquent\Model;

class Credential extends Model
{
    /**
     * The extension table's primary key IS the document's id (PK-is-FK, the
     * r_applicants precedent) - never auto-incrementing.
     *
     * {@inheritdoc}
     */
    public $incrementing = false;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_credentials';

    /**
     * {@inheritdoc}
     */
    protected $guarded = ['id'];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'starts_at' => 'date:Y-m-d',
        'ends_at' => 'date:Y-m-d',
    ];

    /**
     * @var string[] Computed attributes derived from the validity window -
     *               statuses are never stored (data-model.md).
     */
    protected $appends = ['status', 'expiring'];

    public function document()
    {
        return $this->belongsTo(Document::class, 'id');
    }

    public function type()
    {
        return $this->belongsTo(CredentialType::class, 'credential_type_id');
    }

    /**
     * The derived status (FR-004): upcoming before it starts, current while
     * it covers today - forever, when it never expires - expired after its
     * end.
     */
    public function getStatusAttribute(): string
    {
        $today = now()->toDateString();

        if ($this->starts_at->toDateString() > $today) {
            return 'upcoming';
        }

        return $this->ends_at === null || $this->ends_at->toDateString() >= $today ? 'current' : 'expired';
    }

    /**
     * The expiring-soon signal (FR-004): a current credential whose end date
     * falls within the next thirty days. Never true for a never-expiring
     * credential.
     */
    public function getExpiringAttribute(): bool
    {
        return $this->status === 'current'
            && $this->ends_at !== null
            && $this->ends_at->toDateString() <= now()->addDays(30)->toDateString();
    }
}
