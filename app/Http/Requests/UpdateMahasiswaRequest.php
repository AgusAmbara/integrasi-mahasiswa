<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMahasiswaRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nim' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('mahasiswas', 'nim')->ignore($this->route('mahasiswa')),
            ],
            'nama' => ['sometimes', 'required', 'string', 'max:100'],
            'angkatan' => ['sometimes', 'required', 'integer', 'min:2000', 'max:' . date('Y')],
            'jurusan' => ['sometimes', 'required', 'string', 'max:100'],
        ];
    }
}