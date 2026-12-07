<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Extracurricular;
use App\Models\ExtracurricularGrade;
use App\Models\ExtracurricularRegistration;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CoachGradePredicateTest extends TestCase
{
    use DatabaseTransactions;

    public function test_predicate_from_score_follows_defined_ranges(): void
    {
        $this->assertSame('A', ExtracurricularGrade::predicateFromScore(100));
        $this->assertSame('A', ExtracurricularGrade::predicateFromScore(90));
        $this->assertSame('A', ExtracurricularGrade::predicateFromScore(85));

        $this->assertSame('B', ExtracurricularGrade::predicateFromScore(84));
        $this->assertSame('B', ExtracurricularGrade::predicateFromScore(75));

        $this->assertSame('C', ExtracurricularGrade::predicateFromScore(74));
        $this->assertSame('C', ExtracurricularGrade::predicateFromScore(60));

        $this->assertSame('D', ExtracurricularGrade::predicateFromScore(59));
        $this->assertSame('D', ExtracurricularGrade::predicateFromScore(0));

        $this->assertNull(ExtracurricularGrade::predicateFromScore(null));
        $this->assertNull(ExtracurricularGrade::predicateFromScore(101));
        $this->assertNull(ExtracurricularGrade::predicateFromScore(-1));
    }

    public function test_coach_update_grade_automatically_sets_predicate_from_score(): void
    {
        $coach = User::create([
            'username' => 'coach_test_' . rand(1000, 9999),
            'password' => 'secret123',
            'role' => 'coach',
            'must_change_password' => false,
        ]);

        $studentNis = '66' . rand(100000, 999999);
        $student = User::create([
            'username' => $studentNis,
            'password' => 'secret123',
            'role' => 'siswa',
            'must_change_password' => false,
        ]);

        StudentProfile::create([
            'user_id' => $student->id,
            'full_name' => 'Siswa Uji Nilai',
            'nis' => $studentNis,
            'gender' => 'laki-laki',
            'birth_date' => '2011-01-01',
            'status' => 'aktif',
        ]);

        $academicYear = AcademicYear::where('is_active', true)->first()
            ?? AcademicYear::create(['year_name' => '2098/2099', 'is_active' => true]);

        $extracurricular = Extracurricular::create([
            'name' => 'Ekskul Uji Nilai',
            'schedule' => 'Senin 15:00',
            'coach_id' => $coach->id,
            'fee' => 0,
        ]);

        $registration = ExtracurricularRegistration::create([
            'student_id' => $student->id,
            'extracurricular_id' => $extracurricular->id,
            'academic_year_id' => $academicYear->id,
            'status' => 'approved',
        ]);

        // Kirim nilai angka tanpa predikat atau dengan predikat tidak sesuai; backend harus sinkron otomatis
        $response = $this->actingAs($coach)->post(route('coach.extracurriculars.grade', [$extracurricular->id, $registration->id]), [
            'academic_year_id' => $academicYear->id,
            'ganjil_score' => 90,
            'ganjil_grade' => '',
            'genap_score' => 75,
            'genap_grade' => 'D',
        ]);

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('extracurricular_grades', [
            'registration_id' => $registration->id,
            'academic_year_id' => $academicYear->id,
            'semester' => 'ganjil',
            'score' => 90,
            'grade' => 'A',
        ]);

        $this->assertDatabaseHas('extracurricular_grades', [
            'registration_id' => $registration->id,
            'academic_year_id' => $academicYear->id,
            'semester' => 'genap',
            'score' => 75,
            'grade' => 'B',
        ]);

        // Uji batas bawah (0 -> D) dan batas C (60 -> C)
        $responseBoundary = $this->actingAs($coach)->post(route('coach.extracurriculars.grade', [$extracurricular->id, $registration->id]), [
            'academic_year_id' => $academicYear->id,
            'ganjil_score' => 0,
            'ganjil_grade' => '',
            'genap_score' => 60,
            'genap_grade' => '',
        ]);

        $responseBoundary->assertSessionHas('success');

        $this->assertDatabaseHas('extracurricular_grades', [
            'registration_id' => $registration->id,
            'academic_year_id' => $academicYear->id,
            'semester' => 'ganjil',
            'score' => 0,
            'grade' => 'D',
        ]);

        $this->assertDatabaseHas('extracurricular_grades', [
            'registration_id' => $registration->id,
            'academic_year_id' => $academicYear->id,
            'semester' => 'genap',
            'score' => 60,
            'grade' => 'C',
        ]);
    }
}
