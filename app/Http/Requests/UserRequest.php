<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $target = $this->route('user');

        if (! $actor->isAdmin()) {
            return false;
        }

        // Admin lokasi hanya boleh mengubah user di gudangnya (bukan Super Admin)
        return ! $target || $actor->canManageUser($target);
    }

    protected function prepareForValidation(): void
    {
        $actor = $this->user();

        // Admin lokasi: user yang dibuat/diubah selalu berada di gudangnya sendiri
        if ($actor && ! $actor->isSuperAdmin()) {
            $this->merge(['warehouse_id' => $actor->warehouse_id]);
        }

        if ($this->input('role') === User::ROLE_SUPER_ADMIN) {
            $this->merge(['warehouse_id' => null]);
        }
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id;
        $passwordRule = $this->isMethod('post')
            ? ['required', 'string', 'min:8']
            : ['nullable', 'string', 'min:8'];

        $roles = $this->user()->isSuperAdmin()
            ? User::ROLES
            : [User::ROLE_ADMIN, User::ROLE_GUDANG];

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'password' => $passwordRule,
            'role' => ['required', Rule::in($roles)],
            'warehouse_id' => [
                Rule::requiredIf(fn () => $this->input('role') !== User::ROLE_SUPER_ADMIN),
                'nullable',
                'integer',
                'exists:warehouses,id',
            ],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'role.in' => 'Role tidak valid untuk akun Anda.',
            'warehouse_id.required' => 'Gudang wajib dipilih untuk Admin / Gudang.',
        ];
    }
}
