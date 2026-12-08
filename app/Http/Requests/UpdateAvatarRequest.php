<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class UpdateAvatarRequest extends FormRequest
{
    /**
     * The route sits behind `auth` and the owner is always the session user.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Content is sniffed (finfo), never the client name or extension.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'avatar' => [
                'required',
                File::image()                                     // SVG excluded unless allowSvg
                    ->types(['jpg', 'jpeg', 'png', 'webp'])       // mimes: checks content, not the extension
                    ->max(2 * 1024)                               // KB
                    ->dimensions(Rule::dimensions()->maxWidth(4000)->maxHeight(4000)),
            ],
        ];
    }

    /**
     * A file over PHP's upload_max_filesize fails the "uploaded" check before the
     * size rule runs, so give that case the same plain message.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.uploaded' => 'The picture must be 2 MB or smaller.',
            'avatar.max' => 'The picture must be 2 MB or smaller.',
        ];
    }
}
