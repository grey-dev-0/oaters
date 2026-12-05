<?php

namespace Modules\Ruby\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Common\App\Models\Contact;

class Notice extends Model
{
    use HasFactory;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_notices';

    /**
     * {@inheritdoc}
     */
    protected $guarded = [];

    protected static function newFactory()
    {
        return \Modules\Ruby\Database\Factories\NoticeFactory::new();
    }

    /**
     * The HR member who issued the record (provenance: never edited).
     */
    public function author()
    {
        return $this->belongsTo(Contact::class, 'author_id');
    }

    /**
     * The member the record concerns.
     */
    public function recipient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /**
     * The optional payroll payment the record is anchored to (read-only display).
     */
    public function payrollPayment()
    {
        return $this->belongsTo(PayrollPayment::class);
    }
}
