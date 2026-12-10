<?php

namespace Tests\Feature\Ruby;

use Illuminate\Support\Facades\Hash;
use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Models\Leave;
use Modules\Sapphire\App\Models\Role;
use Modules\Sapphire\App\Models\User;

class LeaveLifecycleTest extends StaffTestCase
{
    private Contact $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsManager();
    }

    /**
     * Signs in a contact-linked user holding the manage-leaves permission.
     */
    private function actingAsManager(string $username = 'leave-manager'): Contact
    {
        $permission = \Spatie\Permission\Models\Permission::findOrCreate('manage-leaves');
        $this->hrRole()->givePermissionTo($permission);

        $user = User::create(['username' => $username, 'password' => Hash::make('secret-password'), 'active' => true]);
        $user->assignRole($this->hrRole());

        $this->manager = Contact::create(['name' => 'Leave Manager', 'job' => 'HR Manager']);
        Contact::whereKey($this->manager->id)->update(['user_id' => $user->id]);
        $this->actingAs($user);

        return $this->manager;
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

    private function requestPayload(array $overrides = []): array
    {
        return $overrides + [
            'type' => 'sick',
            'starts_at' => '2026-06-01',
            'ends_at' => '2026-06-03',
        ];
    }

    private function recordPayload(Contact $member, array $overrides = []): array
    {
        return $overrides + [
            'contact_id' => $member->id,
            'type' => 'annual',
            'starts_at' => '2026-07-01',
            'ends_at' => '2026-07-05',
        ];
    }

    private function makeLeave(array $overrides = []): Leave
    {
        return Leave::create($overrides + [
            'contact_id' => $this->manager->id,
            'type' => 'annual',
            'status' => null,
            'starts_at' => '2026-06-01',
            'ends_at' => '2026-06-03',
        ]);
    }

    public function test_a_request_stores_pending_with_the_signed_in_member(): void
    {
        $this->postAjax('r/leaves/request', $this->requestPayload())
            ->assertOk()
            ->assertJsonPath('message', trans('ruby::leaves.requested'));

        $leave = Leave::firstOrFail();
        $this->assertSame($this->manager->id, $leave->contact_id, 'the member is auto-recorded, never an input');
        $this->assertNull($leave->status, 'a request lands as pending');
        $this->assertSame('sick', $leave->type);
        $this->assertSame('2026-06-01', $leave->starts_at->toDateString());
    }

    public function test_a_contactless_user_is_refused_with_a_clear_error(): void
    {
        // Boundary defense for a structurally impossible state (FR-020).
        $contactless = User::create(['username' => 'contactless-requester', 'password' => 'secret-password', 'active' => true]);
        $contactless->assignRole($this->hrRole());
        $this->actingAs($contactless);

        $this->postAjax('r/leaves/request', $this->requestPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('contact_id');

        $this->assertSame(0, Leave::count());
    }

    public function test_an_inverted_range_is_refused(): void
    {
        $this->postAjax('r/leaves/request', $this->requestPayload(['starts_at' => '2026-06-05', 'ends_at' => '2026-06-01']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('ends_at');

        $this->assertSame(0, Leave::count());
    }

    public function test_an_overlap_with_own_pending_or_approved_leaves_is_refused(): void
    {
        $this->makeLeave(['status' => null, 'starts_at' => '2026-06-01', 'ends_at' => '2026-06-03']);
        $this->postAjax('r/leaves/request', $this->requestPayload(['starts_at' => '2026-06-03', 'ends_at' => '2026-06-06']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('starts_at');

        $this->makeLeave(['status' => 1, 'starts_at' => '2026-08-01', 'ends_at' => '2026-08-03']);
        $this->postAjax('r/leaves/request', $this->requestPayload(['starts_at' => '2026-08-01', 'ends_at' => '2026-08-01']))
            ->assertStatus(422);

        $this->assertSame(2, Leave::count(), 'refused requests store nothing');
    }

    public function test_a_rejected_leave_never_blocks_a_new_request(): void
    {
        $this->makeLeave(['status' => 0, 'starts_at' => '2026-06-01', 'ends_at' => '2026-06-03']);

        $this->postAjax('r/leaves/request', $this->requestPayload())->assertOk();

        $this->assertSame(2, Leave::count());
    }

    public function test_same_day_and_retroactive_requests_are_accepted(): void
    {
        $this->postAjax('r/leaves/request', $this->requestPayload(['starts_at' => '2025-01-01', 'ends_at' => '2025-01-01']))->assertOk();
        $this->postAjax('r/leaves/request', $this->requestPayload(['type' => 'casual', 'starts_at' => '2026-06-10', 'ends_at' => '2026-06-10']))->assertOk();

        $this->assertSame(2, Leave::count());
    }

    public function test_withdrawing_removes_an_own_pending_request_in_one_post(): void
    {
        $leave = $this->makeLeave(['status' => null]);

        $this->postAjax('r/leaves/withdraw', ['id' => $leave->id])
            ->assertOk()
            ->assertJsonPath('message', trans('ruby::leaves.withdrawn'));

        $this->assertSame(0, Leave::count());
    }

    public function test_withdrawing_a_decided_or_foreign_record_fails_cleanly(): void
    {
        $decided = $this->makeLeave(['status' => 1]);
        $this->postAjax('r/leaves/withdraw', ['id' => $decided->id])->assertStatus(422);
        $this->assertNotNull($decided->fresh(), 'a decided record is never self-removable');

        $foreign = Leave::create(['contact_id' => $this->makeMember('Someone Else')->id, 'type' => 'sick', 'status' => null, 'starts_at' => '2026-06-01', 'ends_at' => '2026-06-03']);
        $this->postAjax('r/leaves/withdraw', ['id' => $foreign->id])->assertStatus(422);
        $this->assertNotNull($foreign->fresh(), 'another member\'s request is never withdrawable');
    }

    public function test_recording_stores_the_leave_directly_as_approved(): void
    {
        $member = $this->makeMember('Recorded Member');

        $this->postAjax('r/leaves/create', $this->recordPayload($member))
            ->assertOk()
            ->assertJsonPath('message', trans('ruby::leaves.created'));

        $leave = Leave::firstOrFail();
        $this->assertSame($member->id, $leave->contact_id);
        $this->assertSame(1, $leave->status, 'HR is the granting authority');
    }

    public function test_editing_changes_member_type_dates_only(): void
    {
        $other = $this->makeMember('Edit Target');
        $leave = $this->makeLeave(['status' => 1, 'created_at' => '2026-11-01 09:00:00', 'starts_at' => '2026-06-01', 'ends_at' => '2026-06-03']);

        $this->postAjax('r/leaves/update', ['id' => $leave->id] + $this->recordPayload($other, ['type' => 'sick', 'starts_at' => '2026-09-01', 'ends_at' => '2026-09-02']))
            ->assertOk()
            ->assertJsonPath('message', trans('ruby::leaves.updated'));

        $leave = $leave->fresh();
        $this->assertSame($other->id, $leave->contact_id);
        $this->assertSame('sick', $leave->type);
        $this->assertSame('2026-09-01', $leave->starts_at->toDateString());
        $this->assertSame(1, $leave->status, 'the status is preserved on edit');
        $this->assertSame('2026-11-01 09:00:00', $leave->created_at->format('Y-m-d H:i:s'), 'the creation date is preserved on edit');
    }

    public function test_editing_onto_an_overlapping_range_is_refused(): void
    {
        $member = $this->makeMember('Overlapped Member');
        $first = Leave::create(['contact_id' => $member->id, 'type' => 'annual', 'status' => 1, 'starts_at' => '2026-07-01', 'ends_at' => '2026-07-05', 'created_at' => '2026-11-01 09:00:00']);
        $second = Leave::create(['contact_id' => $this->manager->id, 'type' => 'annual', 'status' => 1, 'starts_at' => '2026-08-01', 'ends_at' => '2026-08-05']);

        // Moving the second record onto the member's existing leave overlaps.
        $this->postAjax('r/leaves/update', ['id' => $second->id] + $this->recordPayload($member, ['starts_at' => '2026-07-03', 'ends_at' => '2026-07-07']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('starts_at');

        $this->assertSame($this->manager->id, $second->fresh()->contact_id, 'the refused edit stores nothing');
    }

    public function test_approving_and_rejecting_flip_status_immediately_and_are_revisable(): void
    {
        $pending = $this->makeLeave(['status' => null]);

        $this->postAjax('r/leaves/approve', ['id' => $pending->id])->assertOk()->assertJsonPath('message', trans('ruby::leaves.approved'));
        $this->assertSame(1, $pending->fresh()->status);

        $this->postAjax('r/leaves/reject', ['id' => $pending->id])->assertOk()->assertJsonPath('message', trans('ruby::leaves.rejected'));
        $this->assertSame(0, $pending->fresh()->status);

        $this->postAjax('r/leaves/approve', ['id' => $pending->id])->assertOk();
        $this->assertSame(1, $pending->fresh()->status, 'a decision stays revisable until deletion');
    }

    public function test_deciding_a_record_already_in_the_target_status_fails_cleanly(): void
    {
        $approved = $this->makeLeave(['status' => 1]);

        $this->postAjax('r/leaves/approve', ['id' => $approved->id])->assertStatus(422);
        $this->assertSame(1, $approved->fresh()->status, 'the guarded update leaves the record intact');
    }

    public function test_a_confirmed_delete_removes_the_record(): void
    {
        $leave = $this->makeLeave(['status' => 1]);

        $this->postAjax('r/leaves/delete', ['id' => $leave->id])
            ->assertOk()
            ->assertJsonPath('message', trans('ruby::leaves.deleted'));

        $this->assertSame(0, Leave::count());
    }

    public function test_manage_posts_are_refused_without_the_permission(): void
    {
        $role = Role::findOrCreate('team-lead');
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('ruby'));
        $user = User::create(['username' => 'ungranted-manager', 'password' => 'secret-password', 'active' => true]);
        $user->assignRole($role);
        $viewer = Contact::create(['name' => 'Ungranted Manager', 'job' => 'Team Lead']);
        Contact::whereKey($viewer->id)->update(['user_id' => $user->id]);
        $this->actingAs($user);

        $this->postAjax('r/leaves/create', $this->recordPayload($viewer))->assertForbidden();
        $this->postAjax('r/leaves/update', ['id' => 1] + $this->recordPayload($viewer))->assertForbidden();
        $this->postAjax('r/leaves/approve', ['id' => 1])->assertForbidden();
        $this->postAjax('r/leaves/reject', ['id' => 1])->assertForbidden();
        $this->postAjax('r/leaves/delete', ['id' => 1])->assertForbidden();

        // Self-service stays open to every module user.
        $this->postAjax('r/leaves/request', $this->requestPayload())->assertOk();
        $this->postAjax('r/leaves/withdraw', ['id' => Leave::firstOrFail()->id])->assertOk();
    }

    public function test_records_of_deactivated_members_remain_manageable(): void
    {
        $member = $this->makeMember('Deactivated Member');
        $leave = Leave::create(['contact_id' => $member->id, 'type' => 'sick', 'status' => null, 'starts_at' => '2026-06-01', 'ends_at' => '2026-06-03']);
        $member->delete();

        // An unchanged (deactivated) member stays a valid edit target (spec edge case).
        $this->postAjax('r/leaves/update', ['id' => $leave->id] + $this->recordPayload($member, ['type' => 'sick', 'starts_at' => '2026-06-01', 'ends_at' => '2026-06-04']))->assertOk();
        $this->postAjax('r/leaves/approve', ['id' => $leave->id])->assertOk();
        $this->postAjax('r/leaves/delete', ['id' => $leave->id])->assertOk();

        $this->assertSame(0, Leave::count());
    }

    public function test_a_member_with_any_status_leave_refuses_permanent_removal(): void
    {
        $member = $this->makeMember('Retained Member');
        $this->makeLeave(['contact_id' => $member->id, 'status' => null]);

        $this->postAjax('r/contacts/delete', ['id' => $member->id])->assertOk();

        $retained = Contact::withTrashed()->find($member->id);
        $this->assertNotNull($retained->deleted_at, 'deactivated, not removed');
        $this->assertFalse($retained->user->active, 'the account is suspended');
        $this->assertSame(1, Leave::count(), 'the leave anchors the member\'s history');
    }

    public function test_the_profile_timeline_marks_the_current_leave(): void
    {
        $member = $this->makeMember('Timeline Member');
        // The profile eager load selects contact_id/type/starts_at/ends_at only.
        Leave::create(['contact_id' => $member->id, 'type' => 'sick', 'status' => 1, 'starts_at' => now()->subDay()->toDateString(), 'ends_at' => now()->addDay()->toDateString()]);
        Leave::create(['contact_id' => $member->id, 'type' => 'annual', 'status' => 1, 'starts_at' => now()->addDays(10)->toDateString(), 'ends_at' => now()->addDays(15)->toDateString()]);
        Leave::create(['contact_id' => $member->id, 'type' => 'casual', 'status' => null, 'starts_at' => now()->toDateString(), 'ends_at' => now()->toDateString()]);

        $payload = $this->getJson("r/contacts/{$member->id}")->assertOk()->json('leaves');

        $this->assertCount(2, $payload, 'the timeline carries approved leaves only - the pending one is excluded');
        $byType = collect($payload)->keyBy('type');
        $this->assertSame(now()->format('d/m/Y'), $byType['sick']['current'], 'a leave covering today carries the on-leave marker');
        $this->assertNull($byType['annual']['current'], 'a future leave carries no marker');
    }

    public function test_validation_errors_localize_to_arabic(): void
    {
        session(['locale' => 'ar']);

        $response = $this->postAjax('r/leaves/request', $this->requestPayload(['starts_at' => '2026-06-05', 'ends_at' => '2026-06-01']));

        $response->assertStatus(422);
        $this->assertSame(trans('ruby::leaves.validation_ends_after'), $response->json('errors.ends_at.0'));
    }
}
