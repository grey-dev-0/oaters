<?php

namespace Modules\Ruby\App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollComponentLocale extends Model
{
    /**
     * {@inheritdoc}
     */
    public $timestamps = false;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_payroll_component_locales';

    /**
     * {@inheritdoc}
     */
    protected $guarded = [];
}
