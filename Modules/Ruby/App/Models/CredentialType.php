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

    public function credentials()
    {
        return $this->hasMany(Credential::class);
    }
}
