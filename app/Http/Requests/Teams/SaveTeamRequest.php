<?php

namespace App\Http\Requests\Teams;

use App\Rules\TeamName;
use App\Support\Currencies;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveTeamRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', new TeamName],
            'icon' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            // Spec 002, R2 (D-113): optional, so creating a team or renaming it works without it.
            // On create it is validated and ignored: new teams take the configured default.
            'currency' => ['sometimes', 'required', 'string', Currencies::rule()],
        ];
    }
}
