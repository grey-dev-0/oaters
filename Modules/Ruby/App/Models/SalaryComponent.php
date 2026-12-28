<?php

namespace Modules\Ruby\App\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryComponent extends Model
{
    /**
     * The composition pivot (salary + payroll component + amount) - a
     * composite-key table read here through the component's count relation
     * and the delete guard.
     *
     * {@inheritdoc}
     */
    public $timestamps = false;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_salary_components';

    /**
     * {@inheritdoc}
     */
    protected $guarded = [];
}
