<?php

namespace Tests\Unit;

use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use PHPUnit\Framework\TestCase;

class ModelHelpersTest extends TestCase
{
    private function user(int $id, string $role = 'seeker'): User
    {
        return (new User)->forceFill(['id' => $id, 'role' => $role]);
    }

    public function test_user_role_helpers(): void
    {
        $this->assertTrue($this->user(1, 'employer')->isEmployer());
        $this->assertFalse($this->user(1, 'employer')->isSeeker());
        $this->assertTrue($this->user(1, 'seeker')->isSeeker());
        $this->assertFalse($this->user(1, 'seeker')->isEmployer());
        $this->assertFalse((new User)->isEmployer());
        $this->assertFalse((new User)->isSeeker());
    }

    public function test_conversation_has_participant(): void
    {
        $conversation = (new Conversation)->forceFill(['employer_id' => 1, 'seeker_id' => '2']);

        $this->assertTrue($conversation->hasParticipant($this->user(1, 'employer')));
        $this->assertTrue($conversation->hasParticipant($this->user(2)));
        $this->assertFalse($conversation->hasParticipant($this->user(3)));
        $this->assertFalse($conversation->hasParticipant(new User));
    }

    public function test_job_listing_is_owned_by_the_employer_of_its_company(): void
    {
        $job = (new JobListing)->forceFill(['company_id' => 10]);
        $owner = $this->user(1, 'employer')->setRelation('company', (new Company)->forceFill(['id' => 10]));
        $other = $this->user(2, 'employer')->setRelation('company', (new Company)->forceFill(['id' => 11]));
        $noCompany = $this->user(3, 'employer')->setRelation('company', null);

        $this->assertTrue($job->isOwnedBy($owner));
        $this->assertFalse($job->isOwnedBy($other));
        $this->assertFalse($job->isOwnedBy($noCompany));
        $this->assertFalse($job->isOwnedBy(null));
    }
}
