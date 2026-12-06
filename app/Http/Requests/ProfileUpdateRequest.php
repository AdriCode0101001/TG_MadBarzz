<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Cambiar el correo permite tomar la cuenta (se pide un reset al
        // correo nuevo): exige la contraseña actual. Si no cambia, no se pide.
        $cambiaCorreo = $this->input('email') !== $this->user()->email;

        return ($cambiaCorreo ? ['current_password' => ['required', 'current_password']] : []) + [
            // El username es editable por su dueño, pero debe ser único
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique(User::class, 'name')->ignore($this->user()->id),
            ],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
        ];
    }
}
