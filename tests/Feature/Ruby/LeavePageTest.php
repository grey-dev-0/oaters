<?php

namespace Tests\Feature\Ruby;

use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Models\Department;
use Modules\Ruby\App\Models\DepartmentLocale;
use Modules\Ruby\App\Models\Leave;
use Modules\Ruby\App\Models\Subordinate;
use Modules\Sapphire\App\Models\Role;
use Modules\Sapphire\App\Models\User;

class LeavePageTest extends StaffTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The bare harness actor (contactless hr-manager) gets the manage
        // permission so the classic list assertions below exercise the
        // organization-wide tier (FR-017); the dedicated tier tests switch
        // to scoped viewers.
        $this->hrRole()->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate('manage-leaves')
        );
    }

    private function makeMember(string $name): Contact
    {
        $contact = Contact::factory()->create(['name' => $name]);
        $contact->applicant()->create([
            'country_id' => $this->makeCountry()->id,
            'degree_id' => $this->makeDegree()->id,
            'recruited_at' => '2026-01-05 00:00:00',
        ]);

        return $contact;
    }

    private function makeLeave(Contact $member, array $overrides = []): Leave
    {
        return Leave::create($overrides + [
            'contact_id' => $member->id,
            'type' => 'annual',
            'status' => 1,
            'starts_at' => '2026-03-01',
            'ends_at' => '2026-03-05',
        ]);
    }

    /**
     * Builds a minimal DataTables server-side payload for the leaves table.
     */
    private function leavesPayload(array $overrides = []): array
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
                $column('contact.name'),
                $column('type'),
                $column('status', true, false),
                $column('r_leaves.starts_at', true, false),
                $column('r_leaves.ends_at', true, false),
                $column('actions', false, false),
            ],
            'order' => [['column' => 3, 'dir' => 'desc']],
        ];
    }

    private function leavesRows(array $payloadOverrides = []): array
    {
        return $this->postAjax('r/leaves', $this->leavesPayload($payloadOverrides))->assertOk()->json('data');
    }

    private function filterColumn(string $column, string $value): array
    {
        return $this->filterColumnOn($this->leavesPayload(), $column, $value);
    }

    private function filterColumnOn(array $payload, string $column, string $value): array
    {
        $index = array_search($column, array_column($payload['columns'], 'name'));
        $payload['columns'][$index]['search']['value'] = $value;

        return $payload;
    }

    /**
     * Signs in a contact-linked module user (employee tier by default).
     */
    private function actingAsMember(string $name, string $roleName = 'employee'): Contact
    {
        $role = Role::findOrCreate($roleName);
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('ruby'));

        $user = User::create(['username' => strtolower(str_replace(' ', '-', $name)), 'password' => 'secret-password', 'active' => true]);
        $user->assignRole($role);

        $contact = Contact::create(['name' => $name, 'job' => 'Staff']);
        Contact::whereKey($contact->id)->update(['user_id' => $user->id]);
        $this->actingAs($user);

        return $contact;
    }

    private function makeDepartment(string $name): Department
    {
        $department = Department::create();
        DepartmentLocale::create(['department_id' => $department->id, 'locale' => 'en', 'name' => $name]);

        return $department;
    }

    public function test_the_page_renders_for_the_default_contactless_actor(): void
    {
        // The default harness actor has no linked contact - the navbar's
        // username fallback (defense-in-depth, FR-020) keeps the page alive.
        $response = $this->get('r/leaves')->assertOk();

        $this->assertStringContainsString('tester', $response->getContent(), 'the navbar falls back to the username');
    }

    public function test_rows_render_newest_start_first(): void
    {
        $later = $this->makeLeave($this->makeMember('Later Member'), ['starts_at' => '2026-04-01', 'ends_at' => '2026-04-05']);
        $earlier = $this->makeLeave($this->makeMember('Earlier Member'), ['starts_at' => '2026-03-01', 'ends_at' => '2026-03-05']);

        $rows = $this->leavesRows();

        $this->assertSame($later->id, $rows[0]['id']);
        $this->assertSame($earlier->id, $rows[1]['id']);
        $this->assertSame('Later Member', $rows[0]['contact']['name']);
        $this->assertSame('annual', $rows[0]['type']);
        $this->assertSame(1, $rows[0]['status']);
    }

    public function test_type_filter_narrows_exactly(): void
    {
        $sick = $this->makeLeave($this->makeMember('Sick Member'), ['type' => 'sick']);
        $this->makeLeave($this->makeMember('Annual Member'), ['type' => 'annual']);

        $rows = $this->leavesRows($this->filterColumn('type', 'sick'));

        $this->assertCount(1, $rows);
        $this->assertSame($sick->id, $rows[0]['id']);
    }

    public function test_status_filter_narrows_exactly(): void
    {
        $pending = $this->makeLeave($this->makeMember('Pending Member'), ['status' => null]);
        $approved = $this->makeLeave($this->makeMember('Approved Member'), ['status' => 1]);
        $rejected = $this->makeLeave($this->makeMember('Rejected Member'), ['status' => 0]);

        $this->assertSame($pending->id, $this->leavesRows($this->filterColumn('status', 'pending'))[0]['id']);
        $this->assertSame($approved->id, $this->leavesRows($this->filterColumn('status', 'approved'))[0]['id']);
        $this->assertSame($rejected->id, $this->leavesRows($this->filterColumn('status', 'rejected'))[0]['id']);

        $this->assertCount(1, $this->leavesRows($this->filterColumn('status', 'pending')));
    }

    public function test_member_name_filter_matches_all_members_including_deactivated(): void
    {
        $member = $this->makeMember('Deactivatable Member');
        $this->makeLeave($member);
        $this->makeLeave($this->makeMember('Other Member'));

        // Deactivated members' records stay reachable through the name filter (FR-003).
        $member->delete();

        $rows = $this->leavesRows($this->filterColumn('contact.name', 'Deactivatable'));

        $this->assertCount(1, $rows);
        $this->assertSame('Deactivatable Member', $rows[0]['contact']['name']);
    }

    public function test_combined_filters_narrow_together(): void
    {
        $member = $this->makeMember('Combined Member');
        $this->makeLeave($member, ['type' => 'sick', 'starts_at' => '2026-03-10', 'ends_at' => '2026-03-12']);
        $this->makeLeave($member, ['type' => 'annual', 'starts_at' => '2026-02-10', 'ends_at' => '2026-02-12']);
        $this->makeLeave($this->makeMember('Different Member'), ['type' => 'sick', 'starts_at' => '2026-03-11', 'ends_at' => '2026-03-13']);

        $payload = $this->filterColumn('type', 'sick');
        $payload = $this->filterColumnOn($payload, 'contact.name', 'Combined Member');
        $payload = $this->filterColumnOn($payload, 'r_leaves.starts_at', '2026-03-01 to 2026-03-31');

        $rows = $this->leavesRows($payload);

        $this->assertCount(1, $rows);
        $this->assertSame('sick', $rows[0]['type']);
        $this->assertSame('Combined Member', $rows[0]['contact']['name']);
    }

    public function test_date_range_filter_narrows_exactly(): void
    {
        $inRange = $this->makeLeave($this->makeMember('Ranged Member'), ['starts_at' => '2026-03-15', 'ends_at' => '2026-03-20']);
        $this->makeLeave($this->makeMember('Out Of Range Member'), ['starts_at' => '2026-01-15', 'ends_at' => '2026-01-20']);

        $rows = $this->leavesRows($this->filterColumn('r_leaves.starts_at', '2026-03-01 to 2026-03-31'));

        $this->assertCount(1, $rows);
        $this->assertSame($inRange->id, $rows[0]['id']);
    }

    public function test_an_employee_sees_only_their_own_records(): void
    {
        $viewer = $this->actingAsMember('Plain Employee');
        $this->makeLeave($viewer, ['starts_at' => '2026-05-01', 'ends_at' => '2026-05-05']);
        $this->makeLeave($this->makeMember('Someone Else'));
        $this->makeLeave($this->makeMember('Another Stranger'));

        $rows = $this->leavesRows();

        $this->assertCount(1, $rows);
        $this->assertSame('Plain Employee', $rows[0]['contact']['name']);
    }

    public function test_a_department_manager_sees_their_departments_members(): void
    {
        $viewer = $this->actingAsMember('Department Manager');
        $department = $this->makeDepartment('Managed Works');
        Subordinate::create(['manager_id' => $viewer->id, 'contact_id' => null, 'department_id' => $department->id]);

        $member = $this->makeMember('Department Member');
        Subordinate::create(['manager_id' => null, 'contact_id' => $member->id, 'department_id' => $department->id]);

        $this->makeLeave($viewer, ['starts_at' => '2026-05-01', 'ends_at' => '2026-05-05']);
        $this->makeLeave($member, ['starts_at' => '2026-05-10', 'ends_at' => '2026-05-15']);
        $this->makeLeave($this->makeMember('Outsider Member'), ['starts_at' => '2026-05-20', 'ends_at' => '2026-05-25']);

        $rows = $this->leavesRows();

        $this->assertCount(2, $rows);
        $this->assertSame(
            ['Department Manager', 'Department Member'],
            collect($rows)->pluck('contact.name')->sort()->values()->all()
        );
    }

    public function test_the_manage_permission_holder_sees_the_organization(): void
    {
        // The default contactless actor holds manage-leaves via setUp.
        $this->makeLeave($this->makeMember('Anyone Member'));
        $this->makeLeave($this->makeMember('Everyone Member'));

        $this->assertCount(2, $this->leavesRows());
    }

    public function test_the_member_name_filter_never_surfaces_out_of_scope_records(): void
    {
        $this->actingAsMember('Scoped Employee');
        $this->makeLeave($this->makeMember('Hidden Member'));

        $rows = $this->leavesRows($this->filterColumn('contact.name', 'Hidden'));

        $this->assertSame([], $rows, 'out-of-scope records stay unreachable through the filter');
    }

    public function test_a_zero_scope_viewer_sees_an_empty_feed(): void
    {
        // A contactless module user without the manage permission sees the
        // empty state - the page must not dead-end (spec edge case).
        $role = Role::findOrCreate('employee');
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('ruby'));
        $user = User::create(['username' => 'contactless-viewer', 'password' => 'secret-password', 'active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);

        $this->makeLeave($this->makeMember('Unreachable Member'));

        $this->assertSame([], $this->leavesRows());
    }

    public function test_the_page_is_viewable_and_writes_refused_without_the_manage_permission(): void
    {
        $viewer = $this->actingAsMember('Team Lead Viewer', 'team-lead');

        $this->get('r/leaves')->assertOk();
        $this->postAjax('r/leaves', $this->leavesPayload())->assertOk();

        $this->postAjax('r/leaves/create', ['contact_id' => $viewer->id, 'type' => 'sick', 'starts_at' => '2026-06-01', 'ends_at' => '2026-06-02'])->assertForbidden();
        $this->postAjax('r/leaves/update', ['id' => 1])->assertForbidden();
        $this->postAjax('r/leaves/approve', ['id' => 1])->assertForbidden();
        $this->postAjax('r/leaves/reject', ['id' => 1])->assertForbidden();
        $this->postAjax('r/leaves/delete', ['id' => 1])->assertForbidden();
    }
}
