<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\QuizMode;
use App\Models\Group;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CustomQuizRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Guests must provide `passed_group_ids` explicitly, whereas authenticated
     * members can omit it and rely on their stored learning progress.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isGuest = ! ($this->user() instanceof User);

        return [
            'question_count' => ['required', 'integer', Rule::in(QuizMode::QUESTION_COUNT_OPTIONS)],
            'quiz_mode' => ['sometimes', 'string', Rule::in(QuizMode::availableValues())],
            'passed_group_ids' => [$isGuest ? 'required' : 'sometimes', 'array'],
            'passed_group_ids.*' => ['integer'],
        ];
    }

    /**
     * Validate all passed group IDs in a single query instead of per-item exists checks.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $passedGroupIds = $this->input('passed_group_ids');
                if (! is_array($passedGroupIds) || $passedGroupIds === []) {
                    return;
                }

                $integerIdsByIndex = [];
                foreach ($passedGroupIds as $index => $rawId) {
                    $parsed = filter_var($rawId, FILTER_VALIDATE_INT);
                    if ($parsed !== false) {
                        $integerIdsByIndex[$index] = (int) $parsed;
                    }
                }

                if ($integerIdsByIndex === []) {
                    return;
                }

                $existingIds = Group::query()
                    ->whereIn('id', array_values(array_unique($integerIdsByIndex)))
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->flip()
                    ->all();

                foreach ($integerIdsByIndex as $index => $groupId) {
                    if (isset($existingIds[$groupId])) {
                        continue;
                    }

                    $attribute = "passed_group_ids.{$index}";
                    $validator->errors()->add(
                        $attribute,
                        __('validation.exists', ['attribute' => $attribute]),
                    );
                }
            },
        ];
    }
}
