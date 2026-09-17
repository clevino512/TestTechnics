<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonType;
use App\Models\ProgressStatus;
use App\Models\Status;
use App\Models\User;
use App\Models\UserType;
use App\Notifications\NewLessonPublished;
use App\Notifications\StudentProgressCompleted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CourseScheduleNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_publishing_a_scheduled_lesson_notifies_assigned_students(): void
    {
        Notification::fake();
        [$professor, $student, $course, $module, $lessonType] = $this->context();

        $this->actingAs($professor)->post(
            route('professeur.courses.modules.lessons.store', [$course, $module]),
            [
                'title' => 'Leçon planifiée',
                'position' => 1,
                'lesson_type_id' => $lessonType->id,
                'is_published' => true,
                'available_from' => '2026-09-18 08:00:00',
                'due_at' => '2026-09-20 18:00:00',
            ]
        )->assertCreated();

        $this->assertDatabaseHas('lessons', [
            'title' => 'Leçon planifiée',
            'available_from' => '2026-09-18 08:00:00',
            'due_at' => '2026-09-20 18:00:00',
        ]);
        Notification::assertSentTo($student, NewLessonPublished::class);
    }

    public function test_student_cannot_complete_a_lesson_before_its_availability(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-09-17 09:00:00');
        [, $student, $course, $module, $lessonType] = $this->context();
        $lesson = Lesson::create([
            'title' => 'Leçon future',
            'position' => 1,
            'lesson_type_id' => $lessonType->id,
            'module_id' => $module->id,
            'is_published' => true,
            'available_from' => now()->addDay(),
            'due_at' => now()->addDays(2),
        ]);

        $this->actingAs($student)
            ->patch(route('etudiant.courses.modules.lessons.complete', [$course, $module, $lesson]))
            ->assertUnprocessable();

        $this->assertDatabaseMissing('lesson_progress', ['lesson_id' => $lesson->id, 'user_id' => $student->id]);
    }

    public function test_professor_is_notified_when_student_completes_lesson_and_module(): void
    {
        Notification::fake();
        [$professor, $student, $course, $module, $lessonType] = $this->context();
        foreach (['not_started', 'in_progress', 'completed'] as $name) {
            ProgressStatus::create(['name' => $name]);
        }
        $lesson = Lesson::create([
            'title' => 'Leçon finale',
            'position' => 1,
            'lesson_type_id' => $lessonType->id,
            'module_id' => $module->id,
            'is_published' => true,
            'available_from' => now()->subHour(),
            'due_at' => now()->addHour(),
        ]);

        $this->actingAs($student)
            ->patch(route('etudiant.courses.modules.lessons.complete', [$course, $module, $lesson]))
            ->assertOk();

        Notification::assertSentToTimes($professor, StudentProgressCompleted::class, 2);
        Notification::assertSentTo($professor, StudentProgressCompleted::class, fn ($notification) => $notification->itemType === 'leçon');
        Notification::assertSentTo($professor, StudentProgressCompleted::class, fn ($notification) => $notification->itemType === 'module');
    }

    public function test_user_marks_only_the_selected_notification_as_read(): void
    {
        [, $student, , $module, $lessonType] = $this->context();
        $firstLesson = Lesson::create([
            'title' => 'Première leçon',
            'position' => 1,
            'lesson_type_id' => $lessonType->id,
            'module_id' => $module->id,
            'is_published' => true,
        ]);
        $secondLesson = Lesson::create([
            'title' => 'Deuxième leçon',
            'position' => 2,
            'lesson_type_id' => $lessonType->id,
            'module_id' => $module->id,
            'is_published' => true,
        ]);
        $student->notify(new NewLessonPublished($firstLesson));
        $student->notify(new NewLessonPublished($secondLesson));
        $selected = $student->notifications()->oldest()->firstOrFail();

        $this->actingAs($student)
            ->post(route('notifications.read', $selected->id))
            ->assertRedirect();

        $this->assertNotNull($selected->fresh()->read_at);
        $this->assertSame(1, $student->unreadNotifications()->count());
    }

    private function context(): array
    {
        $status = Status::factory()->create(['name' => 'actif']);
        $professorType = UserType::factory()->create(['name' => 'professeur']);
        $studentType = UserType::factory()->create(['name' => 'etudiant']);
        $professor = User::factory()->create(['id_1' => $professorType->id, 'id_2' => $status->id, 'must_change_password' => false]);
        $student = User::factory()->create(['id_1' => $studentType->id, 'id_2' => $status->id, 'must_change_password' => false]);
        $course = Course::create(['name' => 'Cours planifié']);
        $course->users()->attach([$professor->id, $student->id]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Module 1', 'position' => 1]);
        $lessonType = LessonType::create(['name' => 'PDF']);

        return [$professor, $student, $course, $module, $lessonType];
    }
}
