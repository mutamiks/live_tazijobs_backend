<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Models\JobSeekerProfile;
use App\Models\JobSeekerSubscription;
use App\Models\SubscriptionPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobSearchFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_seekers_can_view_an_approved_job(): void
    {
        $employer = User::factory()->create(['role' => 'employer', 'status' => 'approved']);
        $jobSeeker = User::factory()->create(['role' => 'job_seeker']);
        $job = Job::query()->create([
            'employer_id' => $employer->id,
            'title' => 'Laravel Developer',
            'description' => 'Build APIs.',
            'location' => 'Kampala',
            'district' => 'Kampala',
            'job_type' => 'full_time',
            'status' => 'approved',
        ]);

        Sanctum::actingAs($jobSeeker);

        $this->getJson('/api/jobs/'.$job->id)
            ->assertOk()
            ->assertJsonPath('data.id', $job->id)
            ->assertJsonPath('data.title', 'Laravel Developer');
    }

    public function test_job_seekers_can_filter_approved_jobs(): void
    {
        $employer = User::factory()->create(['role' => 'employer']);
        $jobSeeker = User::factory()->create(['role' => 'job_seeker']);
        $package = SubscriptionPackage::query()->create([
            'name' => 'Starter',
            'price' => 10000,
            'job_chance_limit' => 2,
            'priority_level' => 1,
        ]);

        JobSeekerSubscription::query()->create([
            'user_id' => $jobSeeker->id,
            'subscription_package_id' => $package->id,
            'amount_paid' => $package->price,
            'job_chance_limit' => $package->job_chance_limit,
            'priority_level' => $package->priority_level,
            'status' => 'active',
            'started_at' => now(),
        ]);

        Job::query()->create([
            'employer_id' => $employer->id,
            'title' => 'Laravel Developer',
            'description' => 'Build APIs.',
            'location' => 'Kampala',
            'district' => 'Kampala',
            'job_type' => 'remote',
            'salary_min' => 1200,
            'salary_max' => 2500,
            'deadline' => now()->addDays(10)->toDateString(),
            'status' => 'approved',
        ]);

        Job::query()->create([
            'employer_id' => $employer->id,
            'title' => 'Office Assistant',
            'description' => 'Front desk work.',
            'location' => 'Entebbe',
            'district' => 'Entebbe',
            'job_type' => 'full_time',
            'salary_min' => 300,
            'salary_max' => 600,
            'deadline' => now()->addDays(2)->toDateString(),
            'status' => 'approved',
        ]);

        Sanctum::actingAs($jobSeeker);

        $this->getJson('/api/jobs?search=Laravel&district=Kampala&job_type=remote&salary_min=1000&salary_max=2600&deadline_from='.now()->addDay()->toDateString())
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.title', 'Laravel Developer');
    }

    public function test_job_feed_prioritizes_jobs_matching_the_approved_job_seekers_skill_classification(): void
    {
        $employer = User::factory()->create(['role' => 'employer', 'status' => 'approved']);
        $skilledSeeker = User::factory()->create(['role' => 'job_seeker']);
        $unskilledSeeker = User::factory()->create(['role' => 'job_seeker']);

        JobSeekerProfile::query()->create([
            'user_id' => $skilledSeeker->id,
            'full_name' => 'Skilled Seeker',
            'education_level' => 'university',
            'status' => 'approved',
        ]);
        JobSeekerProfile::query()->create([
            'user_id' => $unskilledSeeker->id,
            'full_name' => 'Unskilled Seeker',
            'education_level' => 'primary',
            'status' => 'approved',
        ]);

        $unskilledJob = Job::query()->create([
            'employer_id' => $employer->id,
            'title' => 'Unskilled role',
            'description' => 'General work.',
            'job_type' => 'full_time',
            'skill_classification' => 'unskilled',
            'status' => 'approved',
        ]);
        $skilledJob = Job::query()->create([
            'employer_id' => $employer->id,
            'title' => 'Skilled role',
            'description' => 'Specialized work.',
            'job_type' => 'full_time',
            'skill_classification' => 'skilled',
            'status' => 'approved',
        ]);

        Sanctum::actingAs($skilledSeeker);
        $this->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $skilledJob->id)
            ->assertJsonPath('data.data.0.skill_classification', 'skilled');
        $this->getJson('/api/jobs/matching')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $skilledJob->id);

        Sanctum::actingAs($unskilledSeeker);
        $this->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $unskilledJob->id);
        $this->getJson('/api/jobs/matching')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $unskilledJob->id);
    }

    public function test_job_seekers_do_not_see_jobs_from_suspended_employers(): void
    {
        $activeEmployer = User::factory()->create(['role' => 'employer', 'status' => 'approved']);
        $suspendedEmployer = User::factory()->create(['role' => 'employer', 'status' => 'suspended']);
        $jobSeeker = User::factory()->create(['role' => 'job_seeker']);
        $package = SubscriptionPackage::query()->create([
            'name' => 'Starter',
            'price' => 10000,
            'job_chance_limit' => 2,
            'priority_level' => 1,
        ]);

        JobSeekerSubscription::query()->create([
            'user_id' => $jobSeeker->id,
            'subscription_package_id' => $package->id,
            'amount_paid' => $package->price,
            'job_chance_limit' => $package->job_chance_limit,
            'priority_level' => $package->priority_level,
            'status' => 'active',
            'started_at' => now(),
        ]);

        Job::query()->create([
            'employer_id' => $activeEmployer->id,
            'title' => 'Visible Driver',
            'description' => 'Drive deliveries.',
            'job_type' => 'full_time',
            'status' => 'approved',
        ]);

        Job::query()->create([
            'employer_id' => $suspendedEmployer->id,
            'title' => 'Hidden Driver',
            'description' => 'Suspended employer role.',
            'job_type' => 'full_time',
            'status' => 'approved',
        ]);

        Sanctum::actingAs($jobSeeker);

        $this->getJson('/api/jobs?search=Driver')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.title', 'Visible Driver');
    }
}
