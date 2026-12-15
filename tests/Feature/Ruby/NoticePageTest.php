<?php

namespace Tests\Feature\Ruby;

use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Models\Notice;
use Modules\Ruby\App\Models\PayrollPayment;
use Modules\Sapphire\App\Models\Role;
use Modules\Sapphire\App\Models\User;

class NoticePageTest extends StaffTestCase
{
    private Contact $manager;

    protected function setUp(): void
    {
        parent::setUp();

        // The scoped trail needs the organization-wide tier for these classic
        // list assertions (FR-018): the default contactless actor holds only ruby.
        $this->hrRole()->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate('manage-notices')
        );

        $this->manager = $this->makeMember('Trail Manager');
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

    private function makeNotice(Contact $recipient, string $type = 'notice', array $overrides = []): Notice
    {
        return Notice::create($overrides + [
            'author_id' => $this->manager->id,
            'contact_id' => $recipient->id,
            'type' => $type,
            'content' => "Record concerning {$recipient->name}",
        ]);
    }

    /**
     * Builds a minimal DataTables server-side payload for the notices table.
     */
    private function noticesPayload(array $overrides = []): array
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
                $column('recipient.name'),
                $column('author.name', true, false),
                $column('type'),
                $column('content', false, false),
                $column('payrollPayment.paid_at', false, false),
                $column('r_notices.created_at', true, false),
                $column('actions', false, false),
            ],
            'order' => [['column' => 5, 'dir' => 'desc']],
        ];
    }

    private function noticesRows(array $payloadOverrides = []): array
    {
        return $this->postAjax('r/notices', $this->noticesPayload($payloadOverrides))->assertOk()->json('data');
    }

    private function filterColumn(string $column, string $value): array
    {
        $payload = $this->noticesPayload();
        $index = array_search($column, array_column($payload['columns'], 'name'));
        $payload['columns'][$index]['search']['value'] = $value;

        return $payload;
    }

    public function test_rows_render_the_trail_newest_first(): void
    {
        $newer = $this->makeNotice($this->makeMember('Newer Member'), 'warning', ['created_at' => '2026-11-10 09:00:00']);
        $older = $this->makeNotice($this->makeMember('Older Member'), 'notice', ['created_at' => '2026-11-01 09:00:00']);

        $rows = $this->noticesRows();

        $this->assertSame($newer->id, $rows[0]['id']);
        $this->assertSame($older->id, $rows[1]['id']);
        $this->assertSame('Newer Member', $rows[0]['recipient']['name']);
        $this->assertSame('Trail Manager', $rows[0]['author']['name']);
        $this->assertSame('warning', $rows[0]['type']);
        $this->assertStringContainsString('Newer Member', $rows[0]['content']);
    }

    public function test_type_filter_narrows_exactly(): void
    {
        $warning = $this->makeNotice($this->makeMember('Warned Member'), 'warning');
        $this->makeNotice($this->makeMember('Noticed Member'), 'notice');

        $rows = $this->noticesRows($this->filterColumn('type', 'warning'));

        $this->assertCount(1, $rows);
        $this->assertSame($warning->id, $rows[0]['id']);
    }

    public function test_recipient_name_filter_matches_all_members_including_deactivated(): void
    {
        $member = $this->makeMember('Deactivatable Member');
        $this->makeNotice($member);
        $this->makeNotice($this->makeMember('Other Member'));

        // Deactivated members' records stay reachable through the name filter (FR-010).
        $member->delete();

        $rows = $this->noticesRows($this->filterColumn('recipient.name', 'Deactivatable'));

        $this->assertCount(1, $rows);
        $this->assertSame('Deactivatable Member', $rows[0]['recipient']['name']);
    }

    public function test_author_name_filter_narrows_exactly(): void
    {
        $issued = $this->makeNotice($this->makeMember('Some Member'));
        $other = $this->makeMember('Other Author');
        $this->makeNotice($this->makeMember('Another Member'), 'notice', ['author_id' => $other->id]);

        $rows = $this->noticesRows($this->filterColumn('author.name', 'Trail Manager'));

        $this->assertCount(1, $rows);
        $this->assertSame($issued->id, $rows[0]['id']);
    }

    public function test_combined_filters_narrow_together(): void
    {
        $member = $this->makeMember('Combined Member');
        $this->makeNotice($member, 'warning', ['created_at' => '2026-11-10 09:00:00']);
        $this->makeNotice($member, 'notice', ['created_at' => '2026-10-01 09:00:00']);
        $this->makeNotice($this->makeMember('Different Member'), 'warning', ['created_at' => '2026-11-09 09:00:00']);

        $payload = $this->filterColumn('type', 'warning');
        $payload = $this->filterColumnOn($payload, 'recipient.name', 'Combined Member');
        $payload = $this->filterColumnOn($payload, 'r_notices.created_at', '2026-11-01 to 2026-11-30');

        $rows = $this->noticesRows($payload);

        $this->assertCount(1, $rows);
        $this->assertSame('warning', $rows[0]['type']);
        $this->assertSame('Combined Member', $rows[0]['recipient']['name']);
    }

    private function filterColumnOn(array $payload, string $column, string $value): array
    {
        $index = array_search($column, array_column($payload['columns'], 'name'));
        $payload['columns'][$index]['search']['value'] = $value;

        return $payload;
    }

    public function test_date_range_filter_narrows_exactly(): void
    {
        $inRange = $this->makeNotice($this->makeMember('Ranged Member'), 'notice', ['created_at' => '2026-11-15 09:00:00']);
        $this->makeNotice($this->makeMember('Out Of Range Member'), 'notice', ['created_at' => '2026-09-15 09:00:00']);

        $rows = $this->noticesRows($this->filterColumn('r_notices.created_at', '2026-11-01 to 2026-11-30'));

        $this->assertCount(1, $rows);
        $this->assertSame($inRange->id, $rows[0]['id']);
    }

    public function test_payroll_payment_link_renders_read_only(): void
    {
        $payment = new PayrollPayment;
        $payment->forceFill(['paid_at' => '2026-05-01 10:00:00'])->save();
        $this->makeNotice($this->makeMember('Settled Member'), 'termination', ['payroll_payment_id' => $payment->id]);

        $rows = $this->noticesRows();

        $this->assertSame('2026-05-01 10:00:00', $rows[0]['payroll_payment']['paid_at'], 'the linked payment renders on the row');
    }

    public function test_the_navbar_marks_the_notices_link_active(): void
    {
        // The module layout's navbar renders the signed-in member's profile name.
        $profile = Contact::create(['name' => 'Active State Profile', 'job' => 'HR']);
        auth()->user()->contact()->save($profile);

        // Inline blade directives leave doubled spaces; normalize before matching.
        $normalized = fn (string $content) => preg_replace('/\s+/', ' ', $content);

        $response = $this->get('r/notices')->assertOk();

        $this->assertStringContainsString(
            'active in-dropdown url="'.url('r/notices').'"',
            $normalized($response->getContent()),
            'the notices nav-item must carry the active marker on the notices page'
        );

        $other = $this->get('r/attendance')->assertOk();

        $this->assertStringNotContainsString(
            'active in-dropdown url="'.url('r/notices').'"',
            $normalized($other->getContent()),
            'the notices nav-item must not be active elsewhere'
        );
        $this->assertStringContainsString(
            'active in-dropdown url="'.url('r/attendance').'"',
            $normalized($other->getContent()),
            'the attendance nav-item keeps its active marker'
        );
    }

    public function test_the_page_is_viewable_without_the_manage_permission(): void
    {
        $viewer = $this->actingAsTeamLead();

        // The module layout's navbar renders the signed-in member's profile name.
        $profile = Contact::create(['name' => 'Team Lead Profile', 'job' => 'Team Lead']);
        $viewer->contact()->save($profile);

        $this->get('r/notices')->assertOk();
        $this->postAjax('r/notices', $this->noticesPayload())->assertOk();

        $this->postAjax('r/notices/create', ['contact_id' => 1, 'type' => 'notice', 'content' => 'x'])->assertForbidden();
    }

    /**
     * Signs in a user who can access Ruby but holds no manage-notices grant.
     */
    private function actingAsTeamLead(): User
    {
        $permission = \Spatie\Permission\Models\Permission::findOrCreate('ruby');
        $role = Role::findOrCreate('team-lead');
        $role->givePermissionTo($permission);

        $user = User::create(['username' => 'team-lead-viewer', 'password' => 'secret-password', 'active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    public function test_contactless_user_without_permission_cannot_issue(): void
    {
        // Sanity guard for the permission model: a module user whose role was
        // never granted manage-notices is refused at the route gate.
        $role = Role::findOrCreate('team-lead');
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('ruby'));

        $contactless = User::create(['username' => 'contactless-issuer', 'password' => 'secret-password', 'active' => true]);
        $contactless->assignRole($role);
        $this->actingAs($contactless);

        $this->postAjax('r/notices/create', ['contact_id' => $this->manager->id, 'type' => 'notice', 'content' => 'x'])->assertForbidden();
    }
}
