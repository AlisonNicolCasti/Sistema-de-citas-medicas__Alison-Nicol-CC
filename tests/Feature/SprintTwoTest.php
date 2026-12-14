<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class SprintTwoTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_and_last_active_admin(): void
    {
        $admin = User::create(['name' => 'Admin de prueba', 'email' => 'admin@example.test',
            'password' => 'demo-password-for-tests', 'role' => 'administrador']);
        $this->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => $admin->email, 'password' => 'incorrecta'])->assertUnauthorized();
        $this->postJson('/api/login', ['email' => $admin->email, 'password' => 'demo-password-for-tests'])
            ->assertOk()->assertJsonPath('user.role', 'administrador');
        $this->patchJson('/api/users/'.$admin->id, ['role' => 'recepcionista'])->assertConflict();
        $this->deleteJson('/api/users/'.$admin->id)->assertConflict();
        $this->postJson('/api/logout')->assertNoContent();
    }

    public function test_booking_conflicts_history_and_scoped_access(): void
    {
        $this->freezeTime(function ($now): void {
            $tomorrow = $now->copy()->addDay()->toDateString();
            $staff = $this->user('recepcionista');
            $clinician = $this->user('profesional');
            $client = $this->user('paciente');
            $other = $this->user('paciente');
            $patient = $this->patient($client, '10001');
            $this->patient($other, '10002');
            $professional = Professional::create(['user_id' => $clinician->id, 'registration' => 'DEMO-1']);
            $specialty = Specialty::create(['name' => 'Consulta de prueba', 'duration_minutes' => 45]);
            $professional->specialties()->attach($specialty);
            $schedule = Schedule::create([
                'professional_id' => $professional->id, 'starts_at' => "$tomorrow 08:00", 'ends_at' => "$tomorrow 12:00",
            ]);

            $request = ['specialty_id' => $specialty->id, 'professional_id' => $professional->id, 'starts_at' => "$tomorrow 09:00"];
            $confirmed = $this->actingAs($client)->postJson('/api/appointments', $request)
                ->assertCreated()->assertJsonPath('status', Appointment::CONFIRMED)->json('id');
            $this->actingAs($other)->getJson("/api/appointments/$confirmed")->assertNotFound();
            $this->postJson('/api/appointments', $request)->assertConflict();

            $pending = $this->postJson('/api/appointments', ['specialty_id' => $specialty->id])
                ->assertCreated()->assertJsonPath('status', Appointment::PENDING)->json('id');
            $this->patchJson("/api/appointments/$pending/assign", $request)->assertForbidden();
            $this->actingAs($staff)->patchJson("/api/appointments/$pending/assign", $request)->assertConflict();

            $this->actingAs($clinician)->deleteJson("/api/professionals/{$professional->id}/schedules/{$schedule->id}")
                ->assertConflict();
            $this->actingAs($client)->patchJson("/api/appointments/$confirmed/reschedule",
                ['professional_id' => $professional->id, 'starts_at' => "$tomorrow 10:00"])
                ->assertOk()->assertJsonPath('status', Appointment::CONFIRMED);
            $this->getJson("/api/appointments/$confirmed/history")->assertOk()->assertJsonCount(2, 'data');
            $this->patchJson("/api/appointments/$confirmed/cancel")->assertOk()->assertJsonPath('status', Appointment::CANCELED);
            $this->patchJson("/api/appointments/$confirmed/reschedule", $request)->assertConflict();

            $this->actingAs($staff)->patchJson("/api/appointments/$pending/assign", $request)
                ->assertOk()->assertJsonPath('status', Appointment::CONFIRMED);
            $this->assertDatabaseHas('appointments', ['id' => $confirmed, 'patient_id' => $patient->id, 'status' => Appointment::CANCELED]);
        });
    }

    public function test_reception_profile_links_once_without_duplication(): void
    {
        $staff = $this->user('recepcionista');
        $data = ['name' => 'Paciente de prueba', 'email' => 'registered@example.test',
            'document_type' => 'CC', 'document_number' => '90001'];
        $id = $this->actingAs($staff)->postJson('/api/patients', $data)->assertCreated()->json('id');
        $code = $this->postJson("/api/patients/$id/identity-code")->assertCreated()->json('identity_code');
        $this->postJson('/api/logout')->assertNoContent();
        $payload = $data + ['password' => 'testing-password-only', 'password_confirmation' => 'testing-password-only'];
        $this->postJson('/api/register', $payload)->assertUnprocessable();
        $this->postJson('/api/register', $payload + ['identity_code' => $code])->assertCreated();
        $this->postJson('/api/register', $payload + ['identity_code' => $code])->assertUnprocessable();
        $this->assertDatabaseCount('patients', 1);
        $this->assertDatabaseHas('audit_events', ['event' => 'cuenta_vinculada', 'subject_id' => $id]);
    }

    private function user(string $role): User
    {
        return User::create(['name' => 'Usuario de prueba', 'email' => uniqid('test-').'@example.test',
            'password' => 'demo-password-for-tests', 'role' => $role]);
    }

    private function patient(User $user, string $document): Patient
    {
        return Patient::create(['user_id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'document_type' => 'CC', 'document_number' => $document]);
    }
}
