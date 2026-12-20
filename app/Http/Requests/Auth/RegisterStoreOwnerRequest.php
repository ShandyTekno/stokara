<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterStoreOwnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'store_name' => ['required', 'string', 'min:3', 'max:100'],
            'phone' => [
                'required',
                'string',
                'max:20',
                'regex:/^(\+62|62|0)[0-9\s\-]{8,18}$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $digits = preg_replace('/\D+/', '', (string) $value);
                    if ($digits === null || strlen($digits) < 10 || strlen($digits) > 15) {
                        $fail('Nomor HP / WhatsApp harus terdiri dari 10 hingga 15 digit.');
                    }
                },
            ],
            'address' => ['required', 'string', 'min:10', 'max:255'],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
            'website' => ['nullable', 'max:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'store_name' => 'nama toko',
            'phone' => 'nomor HP / WhatsApp',
            'address' => 'alamat toko',
            'name' => 'nama pemilik',
            'email' => 'email',
            'password' => 'kata sandi',
            'website' => 'kolom verifikasi',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'min' => ':attribute minimal :min karakter.',
            'email' => 'Format email tidak valid.',
            'unique' => ':attribute sudah terdaftar.',
            'confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'max' => ':attribute terlalu panjang.',
            'phone.regex' => 'Gunakan nomor HP / WhatsApp Indonesia yang valid (contoh: 081234567890).',
            'website.max' => 'Permintaan pendaftaran terdeteksi tidak valid.',
        ];
    }
}
