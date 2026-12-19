<?php

namespace Modules\Ruby\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    use HasFactory;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_documents';

    /**
     * {@inheritdoc}
     */
    protected $guarded = [];

    /**
     * {@inheritdoc}
     */
    protected static function newFactory()
    {
        return \Modules\Ruby\Database\Factories\DocumentsFactory::new();
    }

    public function applicant()
    {
        return $this->belongsTo(Applicant::class);
    }

    /**
     * The credential extension of this document (1:1, the r_applicants
     * pattern): present only when the document is a credential - a plain
     * document carries none.
     */
    public function credential()
    {
        return $this->hasOne(Credential::class, 'id');
    }

    public function getDownloadUrlAttribute()
    {
        return route('ruby::documents.download', $this->filename);
    }
}
