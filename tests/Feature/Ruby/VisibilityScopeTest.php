<?php

namespace Tests\Feature\Ruby;

use Illuminate\Support\Facades\Hash;
use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Models\Leave;
use Modules\Ruby\App\Models\Notice;
use Modules\Ruby\App\Models\Subordinate;
use Modules\Sapphire\App\Models\Role;
use Modules\Sapphire\App\Models\User;

class VisibilityScopeTest extends AttendanceTestCase
{
    /**
     * Signs in a contact-linked module user at the requested tier: an
     * employee (own records), a department manager (own plus managed
     * departments' members), or a manage-permission holder (organization).
     */
    private function actingAsTier(string $name, ?string $managePermission = null, array $manages = []): Contact
    {
        $role = Role::findOrCreate('employee');
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('ruby'));
        if ($managePermission) {
            $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($managePermission));
        }

        $user = User::create(['username' => strtolower(str_replace(' ', '-', $name)), 'password' => Hash::make('secret-password'), 'active' => true]);
        $user->assignRole($role);

        $contact = Contact::create(['name' => $name, 'job' => 'Staff']);
        Contact::whereKey($contact->id)->update(['user_id' => $user->id]);
        $this->actingAs($user);

        foreach ($manages as $departmentId) {
            Subordinate::create(['manager_id' => $contact->id, 'contact_id' => null, 'department_id' => $departmentId]);
        }

        return $contact;
    }

    private function departmentMember(Contact $manager, string $name, int $departmentId): Contact
    {
        $member = Contact::factory()->create(['name' => $name]);
        Subordinate::create(['manager_id' => null, 'contact_id' => $member->id, 'department_id' => $departmentId]);

        return $member;
    }

    private function makeNotice(Contact $author, Contact $recipient, string $content = 'Record'): Notice
    {
        return Notice::create([
            'author_id' => $author->id,
            'contact_id' => $recipient->id,
            'type' => 'notice',
            'content' => $content,
        ]);
    }

    private function makeLeave(Contact $member): Leave
    {
        return Leave::create([
            'contact_id' => $member->id,
            'type' => 'annual',
            'status' => 1,
            'starts_at' => '2026-03-01',
            'ends_at' => '2026-03-05',
        ]);
    }

    /**
     * Builds a minimal DataTables payload for the notices table.
     */
    private function noticesPayload(array $overrides = []): array
    {
        $column = fn (string $name) => ['name' => $name, 'data' => $name, 'orderable' => true, 'searchable' => true, 'search' => ['value' => '']];

        return $overrides + [
            'draw' => 1,
            'start' => 0,
            'length' => 100,
            'columns' => [
                $column('recipient.name'),
                $column('author.name'),
                $column('type'),
                $column('content'),
                $column('r_notices.created_at'),
                $column('actions'),
            ],
            'order' => [['column' => 4, 'dir' => 'desc']],
        ];
    }

    private function noticesRows(array $payloadOverrides = []): array
    {
        return $this->postAjax('r/notices', $this->noticesPayload($payloadOverrides))->assertOk()->json('data');
    }

    /**
     * Builds a minimal DataTables payload for the leaves table.
     */
    private function leavesPayload(array $overrides = []): array
    {
        $column = fn (string $name) => ['name' => $name, 'data' => $name, 'orderable' => true, 'searchable' => true, 'search' => ['value' => '']];

        return $overrides + [
            'draw' => 1,
            'start' => 0,
            'length' => 100,
            'columns' => [
                $column('contact.name'),
                $column('type'),
                $column('status'),
                $column('r_leaves.starts_at'),
                $column('r_leaves.ends_at'),
                $column('actions'),
            ],
            'order' => [['column' => 3, 'dir' => 'desc']],
        ];
    }

    private function leavesRows(array $payloadOverrides = []): array
    {
        return $this->postAjax('r/leaves', $this->leavesPayload($payloadOverrides))->assertOk()->json('data');
    }

    public function test_an_employee_sees_only_their_own_notices(): void
    {
        $viewer = $this->actingAsTier('Notice Employee');
        $other = Contact::factory()->create(['name' => 'Unrelated Member']);

        $issued = $this->makeNotice($viewer, $other, 'Issued by the viewer');
        $concerning = $this->makeNotice($other, $viewer, 'Concerning the viewer');
        $this->makeNotice($other, Contact::factory()->create(['name' => 'Third Member']), 'Unrelated to the viewer');

        $rows = $this->noticesRows();

        $this->assertSame([$issued->id, $concerning->id], collect($rows)->pluck('id')->sort()->values()->all(), 'own records are the ones issued or concerning the viewer');
    }

    public function test_an_employee_sees_only_their_own_punches(): void
    {
        $viewer = $this->actingAsTier('Punch Employee');

        $own = $this->makePunch('in', null, null, ['contact_id' => $viewer->id]);
        $this->makePunch('in', null);
        $this->makePunch('out', null);

        $rows = $this->attendanceRows();

        $this->assertSame([$own->id], collect($rows)->pluck('id')->all());
    }

    public function test_an_employee_sees_only_their_own_leaves(): void
    {
        $viewer = $this->actingAsTier('Leave Employee');

        $own = $this->makeLeave($viewer);
        $this->makeLeave(Contact::factory()->create(['name' => 'Other Member']));

        $rows = $this->leavesRows();

        $this->assertSame([$own->id], collect($rows)->pluck('id')->all());
    }

    public function test_a_department_manager_sees_their_departments_members_notices(): void
    {
        $department = $this->makeDepartment('Notices Dept');
        $viewer = $this->actingAsTier('Notices Manager', null, [$department->id]);
        $member = $this->departmentMember($viewer, 'Notices Dept Member', $department->id);
        $outsider = Contact::factory()->create(['name' => 'Notices Outsider']);

        $membersNotice = $this->makeNotice($outsider, $member, 'Concerning a department member');
        $own = $this->makeNotice($viewer, $outsider, 'Issued by the viewer');
        $this->makeNotice($outsider, Contact::factory()->create(['name' => 'Stranger']), 'Concerning a stranger');

        $rows = $this->noticesRows();

        $this->assertSame([$membersNotice->id, $own->id], collect($rows)->pluck('id')->sort()->values()->all());
    }

    public function test_a_department_manager_sees_their_departments_members_punches(): void
    {
        $department = $this->makeDepartment('Punches Dept');
        $viewer = $this->actingAsTier('Punches Manager', null, [$department->id]);
        $member = $this->departmentMember($viewer, 'Punches Dept Member', $department->id);

        $own = $this->makePunch('in', null, null, ['contact_id' => $viewer->id]);
        $members = $this->makePunch('in', null, null, ['contact_id' => $member->id]);
        $this->makePunch('in', null);

        $rows = $this->attendanceRows();

        $this->assertSame([$own->id, $members->id], collect($rows)->pluck('id')->sort()->values()->all());
    }

    public function test_manage_permission_holders_see_the_organization_wide_feeds(): void
    {
        $noticesHolder = $this->actingAsTier('Notices Admin', 'manage-notices');
        $this->makeNotice($noticesHolder, Contact::factory()->create(), 'One');
        $this->makeNotice(Contact::factory()->create(), Contact::factory()->create(), 'Two');

        $this->assertCount(2, $this->noticesRows());

        $attendanceHolder = $this->actingAsTier('Attendance Admin', 'manage-attendance-settings');
        $this->makePunch('in', null);
        $this->makePunch('out', null);

        $this->assertCount(2, $this->attendanceRows());

        $leavesHolder = $this->actingAsTier('Leaves Admin', 'manage-leaves');
        $this->makeLeave(Contact::factory()->create());
        $this->makeLeave(Contact::factory()->create());

        $this->assertCount(2, $this->leavesRows());
    }

    public function test_the_member_name_filter_never_surfaces_out_of_scope_records(): void
    {
        $viewer = $this->actingAsTier('Filter Employee');
        $hidden = Contact::factory()->create(['name' => 'Hidden Notice Member']);
        $this->makeNotice($hidden, Contact::factory()->create(['name' => 'Hidden Recipient']), 'Out of scope');

        $payload = $this->noticesPayload();
        $index = array_search('recipient.name', array_column($payload['columns'], 'name'));
        $payload['columns'][$index]['search']['value'] = 'Hidden Recipient';
        $this->assertSame([], $this->noticesRows($payload), 'out-of-scope notices stay unreachable through the filter');

        $this->makeLeave(Contact::factory()->create(['name' => 'Hidden Leave Member']));
        $payload = $this->leavesPayload();
        $index = array_search('contact.name', array_column($payload['columns'], 'name'));
        $payload['columns'][$index]['search']['value'] = 'Hidden Leave';
        $this->assertSame([], $this->leavesRows($payload), 'out-of-scope leaves stay unreachable through the filter');
    }

    public function test_the_attendance_export_mirrors_the_scoped_feed(): void
    {
        $viewer = $this->actingAsTier('Export Employee');
        $this->makePunch('in', null); // someone else's punch - out of scope

        $content = $this->post('r/attendance/export', $this->dataTablesPayload() + ['format' => 'csv'], [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json',
        ])->assertOk()->streamedContent();

        $lines = explode("\n", trim($content));
        $this->assertCount(1, $lines, 'a zero-scope viewer exports headers only');
        $this->assertStringContainsString('Punctuality', $lines[0]);
        $this->assertStringNotContainsString('minutes', $content);
    }
}
