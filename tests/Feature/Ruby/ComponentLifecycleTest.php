<?php

namespace Tests\Feature\Ruby;

use Illuminate\Support\Facades\DB;
use Modules\Ruby\App\Models\PaymentComponent;
use Modules\Ruby\App\Models\PayrollComponent;
use Modules\Ruby\App\Models\SalaryComponent;

class ComponentLifecycleTest extends StaffTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The write flows run as the payroll-domain manage tier (FR-009).
        $this->hrRole()->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate('view-payroll'),
            \Spatie\Permission\Models\Permission::findOrCreate('manage-payroll-components')
        );
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'type' => 'basic',
            'en' => ['title' => 'Base Salary'],
            'ar' => ['title' => 'راتب أساسي'],
        ];
    }

    private function makeComponent(array $overrides = []): PayrollComponent
    {
        return PayrollComponent::create($overrides + [
            'type' => 'allowance',
            'en' => ['title' => 'Housing Allowance'],
            'ar' => ['title' => 'بدل سكن'],
        ]);
    }

    /**
     * Attaches a salary composition (member salary row + pivot) to a component.
     */
    private function makeComposition(PayrollComponent $component): void
    {
        $contact = \Modules\Common\App\Models\Contact::factory()->create(['name' => 'Salaried Member']);
        DB::table('r_salaries')->insert(['id' => $contact->id, 'type' => 'monthly']);

        SalaryComponent::create([
            'salary_id' => $contact->id,
            'payroll_component_id' => $component->id,
            'amount' => 500,
        ]);
    }

    /**
     * Attaches a payment component row to a component.
     */
    private function makePaymentReference(PayrollComponent $component): void
    {
        $paymentId = DB::table('r_payroll_payments')->insertGetId(['units' => 1]);

        PaymentComponent::create([
            'payroll_payment_id' => $paymentId,
            'payroll_component_id' => $component->id,
            'amount' => 100,
        ]);
    }

    public function test_recording_stores_the_type_and_both_titles(): void
    {
        $response = $this->postAjax('r/components/create', $this->payload());

        $response->assertOk()->assertJson(['success' => true, 'message' => trans('ruby::components.created')]);

        $component = PayrollComponent::sole();
        $this->assertSame('basic', $component->type);
        $this->assertSame('Base Salary', $component->translate('en')->title);
        $this->assertSame('راتب أساسي', $component->translate('ar')->title);
        $this->assertSame(2, $component->translations()->count(), 'exactly one row per supported language');
    }

    public function test_missing_required_fields_are_refused(): void
    {
        $this->postAjax('r/components/create', $this->payload(['type' => null]))
            ->assertStatus(422)->assertJsonValidationErrors(['type']);
        $this->postAjax('r/components/create', $this->payload(['en' => ['title' => '']]))
            ->assertStatus(422)->assertJsonValidationErrors(['en.title']);
        $this->postAjax('r/components/create', $this->payload(['ar' => ['title' => '']]))
            ->assertStatus(422)->assertJsonValidationErrors(['ar.title']);

        $this->assertDatabaseCount('r_payroll_components', 0);
    }

    public function test_validation_errors_localize_to_arabic(): void
    {
        // The locale middleware reads the session's locale (spec 003).
        session(['locale' => 'ar']);
        $response = $this->postAjax('r/components/create', $this->payload(['type' => null]));

        $response->assertStatus(422);
        $this->assertSame(trans('ruby::components.validation_type'), $response->json('errors.type.0'));
    }

    public function test_exact_duplicates_are_refused_on_create_and_edit(): void
    {
        $this->makeComponent(); // Housing Allowance / بدل سكن (allowance)

        // Same type + same English title.
        $this->postAjax('r/components/create', $this->payload([
            'type' => 'allowance', 'en' => ['title' => 'Housing Allowance'], 'ar' => ['title' => 'بدل مواصلات'],
        ]))->assertStatus(422)->assertJsonValidationErrors(['type']);
        // Same type + same Arabic title.
        $this->postAjax('r/components/create', $this->payload([
            'type' => 'allowance', 'en' => ['title' => 'Other Allowance'], 'ar' => ['title' => 'بدل سكن'],
        ]))->assertStatus(422)->assertJsonValidationErrors(['type']);
        // The same title under a different type is accepted (spec edge case).
        $this->postAjax('r/components/create', $this->payload([
            'type' => 'incentive', 'en' => ['title' => 'Housing Allowance'], 'ar' => ['title' => 'بدل سكن'],
        ]))->assertOk();

        // Editing a record onto a sibling's title collides; editing itself does not.
        $component = PayrollComponent::where('type', 'incentive')->first();
        $this->postAjax('r/components/update', $this->payload([
            'id' => $component->id, 'type' => 'allowance', 'en' => ['title' => 'Housing Allowance'], 'ar' => ['title' => 'حافز'],
        ]))->assertStatus(422)->assertJsonValidationErrors(['type']);
        $this->postAjax('r/components/update', $this->payload([
            'id' => $component->id, 'type' => 'incentive', 'en' => ['title' => 'Housing Allowance'], 'ar' => ['title' => 'حافز أداء'],
        ]))->assertOk();
    }

    public function test_editing_changes_type_and_titles(): void
    {
        $component = $this->makeComponent();

        $this->postAjax('r/components/update', $this->payload([
            'id' => $component->id, 'type' => 'incentive', 'en' => ['title' => 'Performance Bonus'], 'ar' => ['title' => 'حافز أداء'],
        ]))->assertOk()->assertJson(['success' => true, 'message' => trans('ruby::components.updated')]);

        $component->refresh();
        $this->assertSame('incentive', $component->type);
        $this->assertSame('Performance Bonus', $component->translate('en')->title);
        $this->assertSame('حافز أداء', $component->translate('ar')->title);
    }

    public function test_the_fetch_endpoint_returns_both_language_titles(): void
    {
        $component = $this->makeComponent();

        $response = $this->get("r/components/{$component->id}")->assertOk();

        $this->assertSame($component->id, $response->json('id'));
        $this->assertSame('allowance', $response->json('type'));
        $this->assertSame('Housing Allowance', $response->json('title_en'));
        $this->assertSame('بدل سكن', $response->json('title_ar'));
    }

    public function test_an_unreferenced_component_is_deleted(): void
    {
        $component = $this->makeComponent();

        $this->postAjax('r/components/delete', ['id' => $component->id])
            ->assertOk()->assertJson(['success' => true, 'message' => trans('ruby::components.deleted')]);

        $this->assertDatabaseCount('r_payroll_components', 0);
        $this->assertDatabaseCount('r_payroll_component_locales', 0);
    }

    public function test_a_composition_referenced_component_refuses_deletion(): void
    {
        $component = $this->makeComponent();
        $this->makeComposition($component);

        $this->postAjax('r/components/delete', ['id' => $component->id])
            ->assertStatus(422)->assertJsonValidationErrors(['id']);

        $this->assertDatabaseHas('r_salary_components', ['payroll_component_id' => $component->id]);
        $this->assertSame(1, PayrollComponent::count(), 'the definition stays');
    }

    public function test_a_payment_referenced_component_refuses_deletion(): void
    {
        $component = $this->makeComponent();
        $this->makePaymentReference($component);

        $this->postAjax('r/components/delete', ['id' => $component->id])
            ->assertStatus(422)->assertJsonValidationErrors(['id']);

        $this->assertDatabaseHas('r_payment_components', ['payroll_component_id' => $component->id]);
    }

    public function test_the_guard_is_live_once_the_last_reference_disappears(): void
    {
        $component = $this->makeComponent();
        $this->makeComposition($component);

        $this->postAjax('r/components/delete', ['id' => $component->id])->assertStatus(422);

        SalaryComponent::query()->delete();
        $this->postAjax('r/components/delete', ['id' => $component->id])->assertOk();

        $this->assertDatabaseCount('r_payroll_components', 0);
    }

    public function test_a_missing_component_fails_cleanly(): void
    {
        $this->postAjax('r/components/delete', ['id' => 999])
            ->assertStatus(422)->assertJsonValidationErrors(['id']);
    }
}
