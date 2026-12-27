<?php

namespace Modules\Ruby\App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentComponent extends Model
{
    /**
     * The per-payment component rows (payment + payroll component + amount)
     * - a composite-key table read here through the component's count
     * relation and the delete guard.
     *
     * {@inheritdoc}
     */
    public $timestamps = false;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_payment_components';

    /**
     * {@inheritdoc}
     */
    protected $guarded = [];
}
