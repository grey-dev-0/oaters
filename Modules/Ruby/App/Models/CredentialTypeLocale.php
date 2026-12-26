<?php

namespace Modules\Ruby\App\Models;

use Illuminate\Database\Eloquent\Model;

class CredentialTypeLocale extends Model
{
    /**
     * {@inheritdoc}
     */
    public $timestamps = false;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_credential_type_locales';

    /**
     * {@inheritdoc}
     */
    protected $guarded = [];
}
