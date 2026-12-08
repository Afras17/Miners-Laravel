<?php

namespace App\Http\Requests;

use App\Rules\StratumUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMinerPoolRequest extends FormRequest
{
    /**
     * Ownership (MinerPolicy) runs before the rules, so a non-owner gets 403
     * even for invalid input and never sees validation messages.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('miner')) ?? false;
    }

    /**
     * pool_url is the only key, so validated() drops every other posted field.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pool_url' => ['required', 'string', new StratumUrl],
        ];
    }
}
