<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class MakeSuperAdmin extends Command
{
    protected $signature = 'shopbridge:super-admin {email} {name=Owner}';

    protected $description = 'Create the first Super Admin';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        $password = (string) $this->secret('Password (10+ characters, upper, lower and a number)');
        $check = Validator::make(compact('email', 'password'), ['email' => ['required', 'email', 'unique:admins,email'], 'password' => ['required', Password::defaults()]]);
        if ($check->fails()) {
            $this->error(implode(' ', $check->errors()->all()));

            return self::FAILURE;
        }
        $role = Role::where('slug', 'super-admin')->first();
        if (! $role) {
            $this->error('Run "php artisan db:seed --force" first.');

            return self::FAILURE;
        }
        Admin::create(['name' => $this->argument('name'), 'email' => $email, 'password' => $password, 'role_id' => $role->id, 'status' => 'active']);
        $this->info('Super Admin created. Log in to set up two-factor.');

        return self::SUCCESS;
    }
}
