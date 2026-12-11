<?php

namespace App\Http\Requests\Admin;

use App\Enums\Gender;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi data panitia (nama, jabatan, jenis kelamin, foto opsional). */
class SaveCommitteeMemberRequest extends FormRequest
{
    private const PHOTO_FORMAT_MESSAGE = 'Foto harus berformat JPG atau PNG. Bila foto dari galeri tidak bisa dipakai, ubah dulu ke JPG.';

    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'position' => ['required', 'string', 'max:60'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'photo' => [
                'nullable',
                'image',
                'mimes:'.implode(',', (array) config('camp.photo_mimes')),
                'max:'.config('camp.max_photo_kb'),
            ],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nama', 'position' => 'jabatan', 'gender' => 'jenis kelamin', 'photo' => 'foto'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photo.max' => 'Ukuran foto maksimal '.round(config('camp.max_photo_kb') / 1024).' MB.',
            'photo.image' => self::PHOTO_FORMAT_MESSAGE,
            'photo.mimes' => self::PHOTO_FORMAT_MESSAGE,
        ];
    }
}
