<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreHabitRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'weekdays' => ['required', 'array', 'list', 'min:1', 'max:7'],
            'weekdays.*' => ['required', 'integer:strict', 'between:1,7', 'distinct'],
        ];
    }
}
