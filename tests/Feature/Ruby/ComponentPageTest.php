<?php

namespace Tests\Feature\Ruby;

use Illuminate\Support\Facades\DB;
use Modules\Ruby\App\Models\PayrollComponent;
use Modules\Ruby\App\Models\SalaryComponent;
use Modules\Sapphire\App\Models\Role;
use Modules\Sapphire\App\Models\User;

class ComponentPageTest extends StaffTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The bare harness actor (contactless hr-manager) gets the payroll
        // view and manage rights so the classic list assertions exercise
        // the happy path; the gating tests switch to scoped actors.
        $this->hrRole()->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate('view-payroll'),
            \Spatie\Permission\Models\Permission::findOrCreate('manage-payroll-components')
        );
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
     * Builds a minimal DataTables server-side payload for the components table.
     */
    private function componentsPayload(array $overrides = []): array
    {
        $column = fn (string $name, bool $orderable = true, bool $searchable = true) => [
            'name' => $name,
            'data' => $name,
            'orderable' => $orderable,
            'searchable' => $searchable,
            'search' => ['value' => ''],
        ];

        return $overrides + [
            'draw' => 1,
            'start' => 0,
            'length' => 100,
            'columns' => [
                $column('ordered_locale.title'),
                $column('type'),
                $column('salary_components_count', true, false),
                $column('actions', false, false),
            ],
            // The blade's default: type ascending, then the active-locale title.
            'order' => [['column' => 1, 'dir' => 'asc'], ['column' => 0, 'dir' => 'asc']],
        ];
    }

    private function componentsRows(array $payloadOverrides = []): array
    {
        return $this->postAjax('r/components', $this->componentsPayload($payloadOverrides))->assertOk()->json('data');
    }

    private function filterColumn(string $column, string $value): array
    {
        $index = array_search($column, array_column($this->componentsPayload()['columns'], 'name'));
        $payload = $this->componentsPayload();
        $payload['columns'][$index]['search']['value'] = $value;

        return $payload;
    }

    /**
     * Signs in a module user with only the given permission (the view-tier
     * gating tests).
     */
    private function actingWith(string ...$permissions): void
    {
        $role = Role::findOrCreate('employee');
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('ruby'), ...array_map(
            fn ($permission) => \Spatie\Permission\Models\Permission::findOrCreate($permission), $permissions
        ));

        $user = User::create(['username' => 'viewer', 'password' => 'secret-password', 'active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);
    }

    /**
     * Attaches a salary composition to a component (the usage fixture): a
     * member's salary row (the PK-is-FK extension of the contact) plus the
     * pivot row.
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

    public function test_the_page_renders_for_the_view_tier(): void
    {
        $response = $this->get('r/components')->assertOk();

        $this->assertStringContainsString('Components', $response->getContent(), 'the re-activated navbar entry renders');
    }

    public function test_rows_render_localized_titles_type_and_usage_ordered_type_then_title(): void
    {
        $this->makeComponent(['type' => 'allowance', 'en' => ['title' => 'Transport Allowance'], 'ar' => ['title' => 'بدل نقل']]);
        $basic = $this->makeComponent(['type' => 'basic', 'en' => ['title' => 'Base Salary'], 'ar' => ['title' => 'راتب أساسي']]);
        $incentive = $this->makeComponent(['type' => 'incentive', 'en' => ['title' => 'Performance Bonus'], 'ar' => ['title' => 'حافز أداء']]);
        $this->makeComposition($basic);

        $rows = $this->componentsRows();

        // Ordered by type, then the active-locale title (FR-002).
        $this->assertSame(
            ['Base Salary', 'Transport Allowance', 'Performance Bonus'],
            array_map(fn ($row) => $row['translations'][0]['title'], $rows)
        );
        $this->assertSame(['basic', 'allowance', 'incentive'], array_column($rows, 'type'));
        $this->assertSame(1, $rows[0]['salary_components_count'], 'the usage count reflects compositions');
        $this->assertSame(0, $rows[1]['salary_components_count']);
    }

    public function test_rows_render_the_arabic_titles_under_an_arabic_session(): void
    {
        session(['locale' => 'ar']);
        $this->makeComponent();

        $rows = $this->componentsRows();

        $this->assertSame('بدل سكن', $rows[0]['translations'][0]['title']);
        $this->assertSame('ar', $rows[0]['translations'][0]['locale']);
    }

    public function test_type_filter_narrows_exactly(): void
    {
        $this->makeComponent(['type' => 'basic', 'en' => ['title' => 'Base Salary'], 'ar' => ['title' => 'راتب أساسي']]);
        $allowance = $this->makeComponent(['type' => 'allowance']);
        $this->makeComponent(['type' => 'incentive', 'en' => ['title' => 'Bonus'], 'ar' => ['title' => 'حافز']]);

        $rows = $this->componentsRows($this->filterColumn('type', 'allowance'));

        $this->assertSame([$allowance->id], array_column($rows, 'id'));
    }

    public function test_the_page_is_refused_without_the_view_right(): void
    {
        $this->actingWith();

        $this->get('r/components')->assertForbidden();
        $this->postAjax('r/components', $this->componentsPayload())->assertForbidden();
    }

    public function test_manage_posts_are_refused_without_the_permission(): void
    {
        $this->actingWith('view-payroll');

        $payload = ['type' => 'basic', 'en' => ['title' => 'Base Salary'], 'ar' => ['title' => 'راتب أساسي']];

        $this->postAjax('r/components/create', $payload)->assertForbidden();
        $this->postAjax('r/components/update', $payload)->assertForbidden();
        $this->postAjax('r/components/delete', ['id' => 1])->assertForbidden();
        $this->assertDatabaseCount('r_payroll_components', 0);
    }

    public function test_the_empty_state_renders_on_a_clean_vocabulary(): void
    {
        $rows = $this->componentsRows();

        $this->assertSame([], $rows);
    }
}
