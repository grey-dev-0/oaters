<?php

namespace Modules\Ruby\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Common\App\Models\Contact;

class Leave extends Model
{
    use HasFactory;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_leaves';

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
     * Computed attributes appended to every serialization.
     *
     * {@inheritdoc}
     */
    protected $appends = ['current'];

    /**
     * {@inheritdoc}
     */
    protected static function newFactory()
    {
        return \Modules\Ruby\Database\Factories\LeavesFactory::new();
    }

    /**
     * Today's date (d/m/Y) when this leave covers today - the member-profile
     * timeline's on-leave marker (FR-016, SC-007); null otherwise.
     */
    public function getCurrentAttribute(): ?string
    {
        if ($this->starts_at === null || $this->ends_at === null) {
            return null;
        }

        $today = now()->toDateString();

        return $this->starts_at->toDateString() <= $today && $this->ends_at->toDateString() >= $today
            ? now()->format('d/m/Y')
            : null;
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
