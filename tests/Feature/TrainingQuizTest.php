<?php

namespace Tests\Feature;

use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Support\TrainingQuiz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingQuizTest extends TestCase
{
    use RefreshDatabase;

    private const QUESTIONS = "Where is the nearest fire exit?\n* Through the canteen\n- Down the lift\n\nWho do you tell about a near miss?\n- Nobody\n* Your supervisor\n- The canteen";

    private TrainingCourse $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 09:00:00');
        $this->course = TrainingCourse::factory()->create(['name' => 'Fire safety', 'valid_for_months' => 12]);
    }

    public function test_an_administrator_writes_a_quiz_and_mistakes_are_explained(): void
    {
        $admin = User::factory()->withPermissions('training.view', 'training.edit')->create();

        $this->actingAs($admin)->put(route('training.quiz.update', $this->course), ['questions' => "Question?\n- a\n- b\n\n* answer first", 'pass_mark' => 80])
            ->assertSessionHasErrors(['questions' => 'Question 1 needs exactly one right answer, marked with *.']);
        $this->assertFalse($this->course->fresh()->hasQuiz());

        $this->put(route('training.quiz.update', $this->course), ['questions' => self::QUESTIONS, 'pass_mark' => 100])
            ->assertSessionHas('status', 'Saved 2 questions. People pass with 100% or more.');
        $course = $this->course->fresh();
        $this->assertSame(['Nobody', 'Your supervisor', 'The canteen'], $course->quiz_questions[1]['options']);
        $this->assertSame(1, $course->quiz_questions[1]['answer']);
        $this->get(route('training.quiz.edit', $course))->assertSee('* Your supervisor');

        $this->put(route('training.quiz.update', $course), ['questions' => '', 'pass_mark' => 80])->assertSessionHas('status', 'Fire safety has no quiz.');
        $this->assertFalse($course->fresh()->hasQuiz());

        $this->actingAs(User::factory()->create())->put(route('training.quiz.update', $course), ['questions' => self::QUESTIONS, 'pass_mark' => 50])->assertForbidden();
    }

    public function test_passing_records_the_course_and_goes_are_limited(): void
    {
        $this->course->update(['quiz_questions' => TrainingQuiz::parse(self::QUESTIONS)['questions'], 'quiz_pass_mark' => 100]);
        $person = User::factory()->create();

        $this->actingAs($person)->get(route('quizzes.index'))->assertOk()->assertSee('Fire safety')->assertSee('Take the quiz');
        $this->get(route('quizzes.show', $this->course))->assertOk()->assertSee('Who do you tell about a near miss?')->assertDontSee('"answer"', false);

        $this->post(route('quizzes.submit', $this->course), ['answers' => [0 => 0, 1 => 0]])->assertRedirect(route('quizzes.show', $this->course));
        $this->get(route('quizzes.show', $this->course))->assertSee('50%')->assertSee('Not this time.')->assertSee('Not right: question 2.');
        $this->assertSame(0, TrainingRecord::count());

        $this->post(route('quizzes.submit', $this->course), ['answers' => [0 => 0, 1 => 1]]);
        $record = TrainingRecord::sole();
        $this->assertSame([$person->id, '2027-12-16', 'Passed the quiz with 100%'], [$record->user_id, $record->expires_on->toDateString(), $record->note]);

        $this->post(route('quizzes.submit', $this->course), ['answers' => [0 => 1, 1 => 1]]);
        $this->post(route('quizzes.submit', $this->course), ['answers' => [0 => 0, 1 => 1]])->assertSessionHasErrors('answers');
        $this->assertSame(3, $this->course->quizAttempts()->count());

        $this->travelTo('2026-12-17 09:00:00');
        $this->post(route('quizzes.submit', $this->course), ['answers' => [0 => 0, 1 => 1]])->assertSessionHasNoErrors();
    }

    public function test_a_course_without_a_quiz_cannot_be_taken(): void
    {
        $this->actingAs(User::factory()->create())->get(route('quizzes.show', $this->course))->assertNotFound();
        $this->post(route('quizzes.submit', $this->course), ['answers' => [0 => 0]])->assertNotFound();
    }
}
