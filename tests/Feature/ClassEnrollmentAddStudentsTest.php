<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassEnrollment;
use App\Models\ClassRoom;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ClassEnrollmentAddStudentsTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        return User::where('role', 'admin')->first() ?? User::create([
            'username' => 'admin_test_' . rand(1000, 9999),
            'password' => 'secret123',
            'role' => 'admin',
            'must_change_password' => false,
        ]);
    }

    private function createStudentWithStatus(string $status, string $fullName): User
    {
        $nis = '88' . rand(100000, 999999);
        $user = User::create([
            'username' => $nis,
            'password' => 'secret123',
            'role' => 'siswa',
            'must_change_password' => false,
        ]);

        StudentProfile::create([
            'user_id' => $user->id,
            'full_name' => $fullName,
            'nis' => $nis,
            'gender' => 'laki-laki',
            'birth_date' => '2011-05-10',
            'status' => $status,
        ]);

        return $user;
    }

    private function ensureActiveYearAndClass(): array
    {
        $activeYear = AcademicYear::where('is_active', true)->first()
            ?? AcademicYear::create(['year_name' => '2099/2100', 'is_active' => true]);

        $classRoom = ClassRoom::first()
            ?? ClassRoom::create(['name' => '7Z', 'grade_level' => 7]);

        return [$activeYear, $classRoom];
    }

    public function test_add_students_page_excludes_alumni_and_exited_students(): void
    {
        $admin = $this->createAdmin();
        [, $classRoom] = $this->ensureActiveYearAndClass();

        $activeStudent = $this->createStudentWithStatus('aktif', 'Siswa Aktif Uji');
        $alumniStudent = $this->createStudentWithStatus('lulus', 'Siswa Alumni Uji');
        $exitedStudent = $this->createStudentWithStatus('keluar', 'Siswa Keluar Uji');

        $response = $this->actingAs($admin)->get(route('class-enrollments.add-students', $classRoom->id));

        $response->assertStatus(200);
        $response->assertSee($activeStudent->studentProfile->full_name);
        $response->assertDontSee($alumniStudent->studentProfile->full_name);
        $response->assertDontSee($exitedStudent->studentProfile->full_name);
    }

    public function test_store_students_rejects_alumni_and_exited_students(): void
    {
        $admin = $this->createAdmin();
        [$activeYear, $classRoom] = $this->ensureActiveYearAndClass();

        $alumniStudent = $this->createStudentWithStatus('lulus', 'Siswa Alumni Tolak');
        $exitedStudent = $this->createStudentWithStatus('keluar', 'Siswa Keluar Tolak');

        $response = $this->actingAs($admin)->post(route('class-enrollments.store-students', $classRoom->id), [
            'student_ids' => [$alumniStudent->id, $exitedStudent->id],
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('class_enrollments', [
            'student_id' => $alumniStudent->id,
            'academic_year_id' => $activeYear->id,
        ]);
        $this->assertDatabaseMissing('class_enrollments', [
            'student_id' => $exitedStudent->id,
            'academic_year_id' => $activeYear->id,
        ]);
    }

    public function test_store_students_accepts_active_students(): void
    {
        $admin = $this->createAdmin();
        [$activeYear, $classRoom] = $this->ensureActiveYearAndClass();

        $activeStudent = $this->createStudentWithStatus('aktif', 'Siswa Aktif Masuk Kelas');

        $response = $this->actingAs($admin)->post(route('class-enrollments.store-students', $classRoom->id), [
            'student_ids' => [$activeStudent->id],
        ]);

        $response->assertRedirect(route('class-enrollments.show', $classRoom->id));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('class_enrollments', [
            'student_id' => $activeStudent->id,
            'class_room_id' => $classRoom->id,
            'academic_year_id' => $activeYear->id,
            'status' => 'aktif',
        ]);
    }

    public function test_store_promotion_rejects_alumni_students(): void
    {
        $admin = $this->createAdmin();
        [$activeYear, $classRoom] = $this->ensureActiveYearAndClass();

        $alumniStudent = $this->createStudentWithStatus('lulus', 'Siswa Alumni Promosi Tolak');

        $response = $this->actingAs($admin)->post(route('class-enrollments.store-promotion', $classRoom->id), [
            'student_ids' => [$alumniStudent->id],
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('class_enrollments', [
            'student_id' => $alumniStudent->id,
            'academic_year_id' => $activeYear->id,
        ]);
    }
}
