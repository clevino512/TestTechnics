<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AssessmentManagementController extends Controller
{
    public function index(Request $request): Response
    {
        $routePrefix = $this->isAdmin($request) ? 'admin.evaluations' : 'professeur.evaluations';
        $courses = $this->manageableCourses($request)->with(['users' => fn ($query) => $query->whereHas('userType', fn ($type) => $type->whereIn('name', ['étudiant', 'etudiant', 'student']))])->orderBy('name')->get();
        $assessments = Assessment::query()->whereIn('course_id', $courses->pluck('id'))->with([
            'course',
            'questions.options',
            'submissions.user',
            'attempts.user',
            'attempts.questions.options',
            'attempts.answers.option',
        ])->latest()->get();

        return Inertia::render('Evaluations/Manage', [
            'courses' => $courses->map(fn ($course) => ['id' => $course->id, 'name' => $course->name]),
            'assessments' => $assessments->map(function (Assessment $assessment) use ($routePrefix) {
                $usedQuestionIds = $assessment->attempts
                    ->flatMap(fn ($attempt) => $attempt->questions->pluck('id'))
                    ->unique();
                $completedAttempts = $assessment->attempts->whereNotNull('completed_at')->map(fn ($attempt) => [
                    'id' => $attempt->id,
                    'student_id' => $attempt->user_id,
                    'student' => $attempt->user->name,
                    'score' => $attempt->score,
                    'total' => $attempt->total_questions,
                    'percentage' => round($attempt->score / max($attempt->total_questions, 1) * 100, 2),
                    'completed_at' => $attempt->completed_at?->toDateTimeString(),
                    'answers' => $attempt->questions->map(function (AssessmentQuestion $question) use ($attempt) {
                        $answer = $attempt->answers->firstWhere('question_id', $question->id);

                        return [
                            'question' => $question->prompt,
                            'student_answer' => $answer?->option?->option_text ?? 'Aucune réponse',
                            'correct_answer' => $question->options->firstWhere('is_correct', true)?->option_text,
                            'is_correct' => (bool) $answer?->is_correct,
                        ];
                    })->values(),
                ])->values();

                return [
                    'id' => $assessment->id,
                    'course' => ['id' => $assessment->course->id, 'name' => $assessment->course->name],
                    'type' => $assessment->type,
                    'title' => $assessment->title,
                    'instructions' => $assessment->instructions,
                    'attachment_name' => $assessment->attachment_name,
                    'attachment_url' => $assessment->attachment_path ? route($routePrefix.'.attachment', $assessment) : null,
                    'due_at' => $assessment->due_at?->format('Y-m-d\TH:i'),
                    'is_published' => $assessment->is_published,
                    'questions_count' => $assessment->questions->count(),
                    'random_question_count' => $assessment->random_question_count,
                    'questions' => $assessment->questions->map(fn (AssessmentQuestion $question) => [
                        'id' => $question->id,
                        'type' => $question->type,
                        'prompt' => $question->prompt,
                        'options' => $question->options->pluck('option_text')->values(),
                        'correct_option' => $question->options->search(fn ($option) => $option->is_correct),
                        'is_used' => $usedQuestionIds->contains($question->id),
                    ])->values(),
                    'attempts' => $completedAttempts,
                    'student_results' => $completedAttempts->groupBy('student_id')->map(fn ($attempts) => [
                        'student_id' => $attempts->first()['student_id'],
                        'student' => $attempts->first()['student'],
                        'best_percentage' => $attempts->max('percentage'),
                        'attempts' => $attempts->values(),
                    ])->values(),
                    'submissions' => $assessment->submissions->map(fn (AssignmentSubmission $submission) => [
                        'id' => $submission->id,
                        'student' => $submission->user->name,
                        'original_name' => $submission->original_name,
                        'file_path' => $submission->file_path,
                        'download_url' => route($routePrefix.'.download', [$assessment, $submission]),
                        'submitted_at' => $submission->submitted_at?->toDateTimeString(),
                        'grade' => $submission->grade,
                        'feedback' => $submission->feedback,
                    ])->values(),
                ];
            })->values(),
            'routePrefix' => $routePrefix,
            'flashSuccess' => $request->session()->get('success'),
        ]);
    }

    public function update(Request $request, Assessment $assessment): JsonResponse
    {
        $this->authorizeAssessment($request, $assessment);
        abort_unless($assessment->type === 'quiz', 404);

        $validated = $request->validate([
            'random_question_count' => ['required', 'integer', 'min:1'],
            'questions' => ['required', 'array', 'min:2'],
            'questions.*.id' => ['nullable', 'integer', 'distinct'],
            'questions.*.type' => ['required', Rule::in(['multiple_choice', 'true_false'])],
            'questions.*.prompt' => ['required', 'string'],
            'questions.*.options' => ['required', 'array', 'min:2'],
            'questions.*.options.*' => ['required', 'string', 'max:1000'],
            'questions.*.correct_option' => ['required', 'integer', 'min:0'],
        ], [
            'questions.min' => 'Le quiz doit contenir au moins deux questions.',
            'questions.*.prompt.required' => 'Chaque question doit avoir un énoncé.',
            'questions.*.options.*.required' => 'Toutes les propositions de réponse doivent être renseignées.',
        ]);

        $questionsCount = count($validated['questions']);
        if ((int) $validated['random_question_count'] * 2 > $questionsCount) {
            throw ValidationException::withMessages([
                'random_question_count' => 'Ajoutez au moins deux fois plus de questions que le nombre tiré par tentative afin que la deuxième tentative soit différente.',
            ]);
        }

        DB::transaction(function () use ($assessment, $validated): void {
            $existingQuestions = $assessment->questions()->with('options')->get()->keyBy('id');
            $submittedIds = collect($validated['questions'])->pluck('id')->filter()->map(fn ($id) => (int) $id);

            if ($submittedIds->contains(fn ($id) => ! $existingQuestions->has($id))) {
                throw ValidationException::withMessages(['questions' => 'Une question ne fait pas partie de ce quiz.']);
            }

            $usedQuestionIds = DB::table('quiz_attempt_questions')
                ->whereIn('question_id', $existingQuestions->keys())
                ->pluck('question_id');

            foreach ($validated['questions'] as $questionIndex => $questionData) {
                $options = $this->normalizedOptions($questionData);
                $this->ensureCorrectOptionExists($questionData, $options);
                $questionId = isset($questionData['id']) ? (int) $questionData['id'] : null;
                $existingQuestion = $questionId ? $existingQuestions->get($questionId) : null;

                if (! $existingQuestion) {
                    $this->createQuestion($assessment, $questionData, $options, $questionIndex + 1);

                    continue;
                }

                $isUsed = $usedQuestionIds->contains($existingQuestion->id);
                if ($isUsed && $this->questionContentChanged($existingQuestion, $questionData, $options)) {
                    $existingQuestion->update(['is_active' => false]);
                    $this->createQuestion($assessment, $questionData, $options, $questionIndex + 1);

                    continue;
                }

                $existingQuestion->update([
                    'type' => $questionData['type'],
                    'prompt' => $questionData['prompt'],
                    'position' => $questionIndex + 1,
                ]);
                $this->syncQuestionOptions($existingQuestion, $options, (int) $questionData['correct_option']);
            }

            $existingQuestions->each(function (AssessmentQuestion $question) use ($submittedIds, $usedQuestionIds): void {
                if ($submittedIds->contains($question->id)) {
                    return;
                }

                if ($usedQuestionIds->contains($question->id)) {
                    $question->update(['is_active' => false]);
                } else {
                    $question->delete();
                }
            });

            $assessment->update(['random_question_count' => (int) $validated['random_question_count']]);
        });

        return response()->json(['message' => 'Les questions du quiz ont été mises à jour.']);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $courseIds = collect($this->manageableCourses($request)->pluck('courses.id'));
        abort_unless($courseIds->contains((int) $request->input('course_id')), 404);
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'type' => ['required', Rule::in(['quiz', 'assignment'])],
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string'],
            'attachment' => ['required_if:type,assignment', 'nullable', 'file', 'mimetypes:application/pdf,video/mp4,image/jpeg,image/png', 'max:102400'],
            'due_at' => ['required_if:type,assignment', 'nullable', 'date', 'after:now'],
            'random_question_count' => ['nullable', 'integer', 'min:1'],
            'is_published' => ['required', 'boolean'],
            'questions' => ['required_if:type,quiz', 'array', 'min:1'],
            'questions.*.type' => ['exclude_unless:type,quiz', 'required', Rule::in(['multiple_choice', 'true_false'])],
            'questions.*.prompt' => ['exclude_unless:type,quiz', 'required', 'string'],
            'questions.*.options' => ['exclude_unless:type,quiz', 'required', 'array', 'min:2'],
            'questions.*.options.*' => ['exclude_unless:type,quiz', 'required', 'string', 'max:1000'],
            'questions.*.correct_option' => ['exclude_unless:type,quiz', 'required', 'integer', 'min:0'],
        ], [
            'course_id.required' => 'Veuillez sélectionner un cours.',
            'title.required' => 'Le titre est obligatoire.',
            'due_at.required_if' => 'La date limite est obligatoire pour un devoir.',
            'due_at.after' => 'La date limite doit être située dans le futur.',
            'attachment.required_if' => 'Le fichier du devoir est obligatoire.',
            'attachment.file' => 'Le fichier du devoir est invalide.',
            'attachment.mimetypes' => 'Le devoir doit être un PDF, MP4, JPG ou PNG.',
            'attachment.max' => 'Le fichier du devoir ne doit pas dépasser 100 Mo.',
            'questions.required_if' => 'Ajoutez au moins une question au quiz.',
            'questions.*.prompt.required' => 'Chaque question doit avoir un énoncé.',
            'questions.*.options.*.required' => 'Toutes les propositions de réponse doivent être renseignées.',
        ]);

        if ($validated['type'] === 'quiz') {
            $questionsCount = count($validated['questions'] ?? []);
            $questionsPerAttempt = (int) ($validated['random_question_count'] ?? $questionsCount);

            if ($questionsCount < 2 || $questionsPerAttempt * 2 > $questionsCount) {
                throw ValidationException::withMessages([
                    'random_question_count' => 'Ajoutez au moins deux fois plus de questions que le nombre tiré par tentative afin que la deuxième tentative soit différente.',
                ]);
            }
        }

        $assessment = DB::transaction(function () use ($validated, $request): Assessment {
            $questions = $validated['type'] === 'quiz' ? ($validated['questions'] ?? []) : [];
            $attachment = $validated['type'] === 'assignment' ? ($validated['attachment'] ?? null) : null;
            $attachmentPath = $attachment?->store("assignments/subjects/{$request->user()->id}", 'local');
            $assessment = Assessment::create([
                'course_id' => $validated['course_id'], 'created_by' => $request->user()->id,
                'type' => $validated['type'], 'title' => $validated['title'],
                'instructions' => $validated['instructions'] ?? null,
                'attachment_path' => $attachmentPath,
                'attachment_name' => $attachment?->getClientOriginalName(),
                'attachment_mime' => $attachment?->getMimeType(),
                'attachment_size' => $attachment?->getSize(),
                'due_at' => $validated['type'] === 'assignment' ? ($validated['due_at'] ?? null) : null,
                'random_question_count' => $validated['type'] === 'quiz' ? min((int) ($validated['random_question_count'] ?? count($questions)), count($questions)) : null,
                'is_published' => $validated['is_published'],
            ]);

            foreach ($questions as $questionIndex => $questionData) {
                $options = $questionData['type'] === 'true_false' ? ['Vrai', 'Faux'] : $questionData['options'];
                abort_if($questionData['correct_option'] >= count($options), 422, 'La bonne réponse est invalide.');
                $question = $assessment->questions()->create(['type' => $questionData['type'], 'prompt' => $questionData['prompt'], 'position' => $questionIndex + 1]);
                foreach ($options as $optionIndex => $optionText) {
                    $question->options()->create(['option_text' => $optionText, 'is_correct' => $optionIndex === (int) $questionData['correct_option'], 'position' => $optionIndex + 1]);
                }
            }

            return $assessment;
        });

        $assessment->refresh();

        if ($request->header('X-Inertia')) {
            return redirect()->route($this->isAdmin($request) ? 'admin.evaluations.index' : 'professeur.evaluations.index')
                ->with('success', $assessment->type === 'assignment'
                    ? 'Le devoir a été créé et ajouté à la liste.'
                    : 'Le quiz a été créé et ajouté à la liste.');
        }

        return response()->json([
            'message' => 'Évaluation créée.',
            'id' => $assessment->id,
            'type' => $assessment->type,
        ], 201);
    }

    public function updatePublication(Request $request, Assessment $assessment): JsonResponse
    {
        $this->authorizeAssessment($request, $assessment);
        $validated = $request->validate(['is_published' => ['required', 'boolean']]);
        $assessment->update($validated);

        return response()->json(['message' => 'Publication mise à jour.']);
    }

    public function grade(Request $request, Assessment $assessment, AssignmentSubmission $submission): JsonResponse
    {
        $this->authorizeAssessment($request, $assessment);
        abort_unless($assessment->type === 'assignment' && $submission->assessment_id === $assessment->id, 404);
        $validated = $request->validate(['grade' => ['required', 'numeric', 'min:0', 'max:100'], 'feedback' => ['required', 'string', 'max:5000']]);
        $submission->update([...$validated, 'graded_by' => $request->user()->id, 'graded_at' => now()]);

        return response()->json(['message' => 'Correction enregistrée.']);
    }

    public function destroy(Request $request, Assessment $assessment): JsonResponse
    {
        $this->authorizeAssessment($request, $assessment);
        $assessment->load('submissions');
        foreach ($assessment->submissions as $submission) {
            Storage::disk('local')->delete($submission->file_path);
        }
        if ($assessment->attachment_path) {
            Storage::disk('local')->delete($assessment->attachment_path);
        }
        $assessment->delete();

        return response()->json(['message' => 'Évaluation supprimée.']);
    }

    public function download(Request $request, Assessment $assessment, AssignmentSubmission $submission): BinaryFileResponse
    {
        $this->authorizeAssessment($request, $assessment);
        abort_unless($submission->assessment_id === $assessment->id && Storage::disk('local')->exists($submission->file_path), 404);

        return response()->file(Storage::disk('local')->path($submission->file_path), [
            'Content-Type' => $submission->mime_type,
            'Content-Disposition' => 'inline',
        ]);
    }

    public function downloadAttachment(Request $request, Assessment $assessment): BinaryFileResponse
    {
        $this->authorizeAssessment($request, $assessment);
        abort_unless($assessment->attachment_path && Storage::disk('local')->exists($assessment->attachment_path), 404);

        return response()->file(Storage::disk('local')->path($assessment->attachment_path), [
            'Content-Type' => $assessment->attachment_mime,
            'Content-Disposition' => 'inline',
        ]);
    }

    private function normalizedOptions(array $questionData): array
    {
        return $questionData['type'] === 'true_false'
            ? ['Vrai', 'Faux']
            : array_values($questionData['options']);
    }

    private function ensureCorrectOptionExists(array $questionData, array $options): void
    {
        if ((int) $questionData['correct_option'] >= count($options)) {
            throw ValidationException::withMessages([
                'questions' => 'La bonne réponse sélectionnée est invalide.',
            ]);
        }
    }

    private function createQuestion(Assessment $assessment, array $questionData, array $options, int $position): void
    {
        $question = $assessment->questions()->create([
            'type' => $questionData['type'],
            'prompt' => $questionData['prompt'],
            'position' => $position,
            'is_active' => true,
        ]);

        $this->syncQuestionOptions($question, $options, (int) $questionData['correct_option']);
    }

    private function syncQuestionOptions(AssessmentQuestion $question, array $options, int $correctOption): void
    {
        $existingOptions = $question->options()->get()->keyBy('position');

        foreach ($options as $optionIndex => $optionText) {
            $position = $optionIndex + 1;
            $values = [
                'option_text' => $optionText,
                'is_correct' => $optionIndex === $correctOption,
                'position' => $position,
            ];

            if ($existingOptions->has($position)) {
                $existingOptions->get($position)->update($values);
            } else {
                $question->options()->create($values);
            }
        }

        $question->options()->where('position', '>', count($options))->delete();
    }

    private function questionContentChanged(AssessmentQuestion $question, array $questionData, array $options): bool
    {
        $currentCorrectOption = $question->options->search(fn ($option) => $option->is_correct);

        return $question->type !== $questionData['type']
            || $question->prompt !== $questionData['prompt']
            || $question->options->pluck('option_text')->values()->all() !== $options
            || $currentCorrectOption !== (int) $questionData['correct_option'];
    }

    private function manageableCourses(Request $request)
    {
        return $this->isAdmin($request) ? Course::query() : $request->user()->courses();
    }

    private function authorizeAssessment(Request $request, Assessment $assessment): void
    {
        abort_unless($this->isAdmin($request) || $request->user()->courses()->whereKey($assessment->course_id)->exists(), 404);
    }

    private function isAdmin(Request $request): bool
    {
        return in_array(mb_strtolower((string) $request->user()->userType?->name), ['admin', 'administrateur'], true);
    }
}
