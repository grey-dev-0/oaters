<?php

namespace Modules\Ruby\App\Models;

use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;

class PayrollComponent extends Model
{
    use Translatable;

    /**
     * {@inheritdoc}
     */
    protected $table = 'r_payroll_components';

    /**
     * {@inheritdoc}
     */
    protected $guarded = ['id'];

    /**
     * Reference data carries no provenance timestamps - the schema ships
     * none for definitions (the degrees precedent).
     *
     * {@inheritdoc}
     */
    public $timestamps = false;

    /**
     * @var string[] Attributes translated in the related localization table.
     */
    public $translatedAttributes = ['title'];

    /**
     * The salary compositions using this definition (the future Salaries
     * page's pivot) - read here as the list's usage count and one half of
     * the delete guard (FR-002/FR-007).
     */
    public function salaryComponents()
    {
        return $this->hasMany(SalaryComponent::class, 'payroll_component_id');
    }

    /**
     * The payment component rows using this definition (the future Payments
     * feature's pivot) - the delete guard's second half (FR-007).
     */
    public function paymentComponents()
    {
        return $this->hasMany(PaymentComponent::class, 'payroll_component_id');
    }
}
