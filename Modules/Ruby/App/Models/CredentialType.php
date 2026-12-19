<?php

namespace Modules\Ruby\App\Models;

use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;

class CredentialType extends Model
{
    use Translatable;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_credential_types';

    /**
     * {@inheritdoc}
     */
    protected $guarded = ['id'];

    /**
     * @var string[] Attributes translated in the related localization table.
     */
    public $translatedAttributes = ['name'];

    /**
     * The fixed system types carry a machine key (visa, civil-id,
     * driving-license, educational-certificate); tenant-defined types from
     * the future management page carry none.
     */
    public function getSystemAttribute(): bool
    {
        return $this->key !== null;
    }

    public function credentials()
    {
        return $this->hasMany(Credential::class);
    }
}
