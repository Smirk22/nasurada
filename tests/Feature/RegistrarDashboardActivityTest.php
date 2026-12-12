<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrarDashboardActivityTest extends TestCase
{
    use RefreshDatabase;

    private function registrar(): User
    {
        return User::create([
            'username' => 'registrar-activity',
            'email' => 'registrar-activity@example.com',
            'password' => bcrypt('password'),
            'role' => 'Registrar',
        ]);
    }

    public function test_recent_student_activity_includes_records_added_by_elevated_roles(): void
    {
        ActivityLog::create([
            'user_name' => 'superadmin',
            'role' => 'SuperAdmin',
            'action' => 'Added Student Record',
            'details' => 'Added student Ashley Cruz (MAR12314141)',
        ]);
        ActivityLog::create([
            'user_name' => 'admin',
            'role' => 'Admin',
            'action' => 'Updated Student Record',
            'details' => 'Updated record for Mark Cruz (MAR87654323)',
        ]);
        ActivityLog::create([
            'user_name' => 'andrew',
            'role' => 'Registrar',
            'action' => 'Unenrolled / Deleted Student',
            'details' => 'Removed student Greg Torres (MAR22345678)',
        ]);
        // Non-student administrative actions must stay out of this panel.
        ActivityLog::create([
            'user_name' => 'superadmin',
            'role' => 'SuperAdmin',
            'action' => 'Created User Account',
            'details' => "Added user 'guard-two' with role 'Security'",
        ]);

        $response = $this->actingAs($this->registrar())->get(route('rdashboard'));

        $response->assertOk()->assertSee('Added Student Record');

        $actions = $response->viewData('recentActivities')->pluck('action')->all();

        $this->assertEqualsCanonicalizing([
            'Added Student Record',
            'Updated Student Record',
            'Unenrolled / Deleted Student',
        ], $actions);

        $this->assertNotContains('Created User Account', $actions);
    }

    public function test_recent_student_activity_is_paginated_five_per_page(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            ActivityLog::create([
                'user_name' => 'registrar-activity',
                'role' => 'Registrar',
                'action' => 'Added Student Record',
                'details' => "Added student Student {$i}",
            ]);
        }

        $response = $this->actingAs($this->registrar())->get(route('rdashboard'));

        $response->assertOk()->assertSee('activity_page=2', false);

        $paginator = $response->viewData('recentActivities');

        $this->assertSame(7, $paginator->total());
        $this->assertSame(5, $paginator->perPage());
        $this->assertCount(5, $paginator->items());
    }

    public function test_recent_student_activity_includes_end_of_semester_entries(): void
    {
        ActivityLog::create([
            'user_name' => 'superadmin',
            'role' => 'SuperAdmin',
            'action' => 'End of Semester Triggered',
            'details' => 'Unenrolled all students for the semester rollover.',
        ]);

        $activities = $this->actingAs($this->registrar())
            ->get(route('rdashboard'))
            ->viewData('recentActivities');

        $this->assertSame(['End of Semester Triggered'], $activities->pluck('action')->all());
    }
}
