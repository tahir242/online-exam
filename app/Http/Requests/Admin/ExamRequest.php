<?php

namespace App\Http\Requests\Admin;

use App\Models\Exam;
use App\Models\Paper;
use App\Models\Question;
use App\Support\Format;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Examination schedule. Date/times are entered in the display time zone and stored in UTC.
 * Fixed window: everyone ends at start + duration. Per candidate: each
 * candidate gets the full duration but never beyond the window close.
 */
class ExamRequest extends FormRequest
{
    public function authorize(): bool
    {
        $exam = $this->route('exam');

        return $exam ? $this->user()->can('update', $exam) : $this->user()->can('create', Exam::class);
    }

    public function rules(): array
    {
        $id = $this->route('exam')?->id;

        return [
            'title' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('exams', 'code')->ignore($id)],
            'paper_id' => ['required', 'integer', Rule::exists('papers', 'id')->whereNot('status', Paper::STATUS_ARCHIVED)],
            'course_id' => ['nullable', 'integer', Rule::exists('courses', 'id')->whereNull('deleted_at')],
            'academic_session_id' => ['nullable', 'integer', 'exists:academic_sessions,id'],
            'mode' => ['required', 'in:online,onsite'],
            'centers' => ['nullable', 'array', 'required_if:mode,onsite'],
            'centers.*' => ['integer', Rule::exists('exam_centers', 'id')->whereNull('deleted_at')],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'required_if:timing_mode,per_candidate'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'timing_mode' => ['required', 'in:fixed_window,per_candidate'],
            'instructions' => ['nullable', 'string', 'max:10000'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:10'],
            'passing_marks' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'negative_marking' => ['boolean'],
            'floor_score_at_zero' => ['boolean'],
            'registration_requires_approval' => ['boolean'],
            'result_policy' => ['required', Rule::in(array_keys(Exam::RESULT_POLICIES))],
            'result_publish_at' => ['nullable', 'date', 'required_if:result_policy,scheduled'],
            'allow_answer_review' => ['boolean'],
            'require_fullscreen' => ['boolean'],
            'camera_monitoring' => ['boolean'],
            'camera_detect_objects' => ['boolean'],
            'camera_detect_looking_away' => ['boolean'],
            'camera_evidence' => ['boolean'],
            'camera_counts_as_violation' => ['boolean'],
            'camera_max_alerts' => ['nullable', 'integer', 'min:0', 'max:100'],
            'violation_warning_threshold' => ['required', 'integer', 'min:1', 'max:100'],
            'max_violations' => ['required', 'integer', 'min:0', 'max:1000'],
            'violation_action' => ['required', Rule::in(array_keys(Exam::VIOLATION_ACTIONS))],
            'status' => ['required', 'in:draft,scheduled'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'Use letters, numbers, dot, dash or underscore.',
            'ends_at.required_if' => 'Per-candidate timing needs a window closing time.',
            'result_publish_at.required_if' => 'Choose when results are published.',
            'centers.required_if' => 'Choose at least one examination centre for an on-site examination.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $d = $this->examData();
            if ($d['ends_at']->lte($d['starts_at'])) {
                $v->errors()->add('ends_at', 'The window must close after it opens.');
            }
            if ($d['timing_mode'] === 'per_candidate' && $d['duration_minutes'] > $d['starts_at']->diffInMinutes($d['ends_at'])) {
                $v->errors()->add('duration_minutes', 'The duration is longer than the examination window.');
            }
            if ($d['status'] === 'scheduled' && Paper::find($d['paper_id'])?->status !== Paper::STATUS_APPROVED) {
                $v->errors()->add('paper_id', 'Only an approved paper can be used for a scheduled examination. Save as draft until the paper is approved.');
            }
            if ($d['result_policy'] === 'instant' && $d['paper_id'] && Question::where('paper_id', $d['paper_id'])->whereNotIn('type', [Question::TYPE_MCQ_SINGLE, Question::TYPE_MCQ_MULTIPLE])->exists()) {
                $v->errors()->add('result_policy', 'The paper has short or long questions that must be evaluated by an examiner, so results cannot be instant.');
            }
            // A pass mark above what the paper can give would fail every candidate.
            $total = Paper::whereKey($d['paper_id'])->value('total_marks');
            if (($d['passing_marks'] ?? null) !== null && $total !== null && (float) $d['passing_marks'] > (float) $total) {
                $v->errors()->add('passing_marks', 'The pass mark cannot be more than the paper\'s total of '.rtrim(rtrim(number_format((float) $total, 2, '.', ''), '0'), '.').' marks.');
            }
            $exam = $this->route('exam');
            if ($exam && $exam->attempts()->exists()) {
                if ((int) $d['paper_id'] !== (int) $exam->paper_id) {
                    $v->errors()->add('paper_id', 'Candidates have already started this examination; the paper cannot be changed.');
                }
                if ($d['timing_mode'] !== $exam->timing_mode) {
                    $v->errors()->add('timing_mode', 'Candidates have already started; the timing mode cannot be changed.');
                }
                // Candidates writing now keep the time they were given: the window may only be extended.
                $writing = $exam->attempts()->where('status', 'in_progress')->where('deadline_at', '>', now())->count();
                if ($writing && $d['ends_at']->lt($exam->ends_at)) {
                    $field = $d['timing_mode'] === 'fixed_window' ? 'starts_at' : 'ends_at';
                    $v->errors()->add($field, "{$writing} candidate(s) are writing this examination now, so it cannot be made to end earlier"
                        .' (currently '.$exam->ends_at->format('d M Y H:i').'). You can extend it, or end individual attempts from live monitoring.');
                }
            }
            // Publishing while candidates can still write would let early finishers pass on their results.
            if ($d['result_policy'] === 'scheduled' && $d['result_publish_at'] && $d['result_publish_at']->lt($d['ends_at'])) {
                $v->errors()->add('result_publish_at', 'Results cannot be published before the examination window closes.');
            }
        });
    }

    public function examData(): array
    {
        $d = $this->safe()->all();
        $d['starts_at'] = Format::parseLocal($d['starts_at']);
        $d['ends_at'] = $d['timing_mode'] === 'fixed_window' || empty($d['ends_at'])
            ? $d['starts_at']->copy()->addMinutes((int) $d['duration_minutes'])
            : Format::parseLocal($d['ends_at']);
        $d['result_publish_at'] = $d['result_policy'] === 'scheduled' ? Format::parseLocal($d['result_publish_at'] ?? null) : null;
        unset($d['centers']);
        // Object and looking-away detection are part of camera monitoring and never run on their own.
        // So are evidence photos and the camera policy.
        $camera = (bool) ($d['camera_monitoring'] ?? false);
        foreach (['camera_detect_objects', 'camera_detect_looking_away', 'camera_evidence', 'camera_counts_as_violation'] as $key) {
            if (array_key_exists($key, $d)) {
                $d[$key] = $camera && (bool) $d[$key];
            }
        }
        if (array_key_exists('camera_max_alerts', $d)) {
            $d['camera_max_alerts'] = $camera ? (int) $d['camera_max_alerts'] : 0;
        }
        $d['academic_session_id'] ??= null;
        $d['course_id'] ??= null;

        return $d;
    }
}
