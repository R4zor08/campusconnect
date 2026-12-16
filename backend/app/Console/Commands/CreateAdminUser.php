<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdminUser extends Command
{
    protected $signature = 'campusconnect:create-admin
                            {email : Admin email}
                            {--name=System Admin : Display name}
                            {--password= : Password (prompted if omitted)}';

    protected $description = 'Create an admin user (protected system command; not a public API).';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $name = (string) $this->option('name');
        $password = $this->option('password') ?: $this->secret('Password');

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:8'],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $err) {
                $this->error($err);
            }

            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => (string) $password, // hashed cast
            'role' => 'admin',
            'must_change_password' => false,
            'is_active' => true,
        ])->save();

        $this->info('Admin created id='.$user->id.' role=admin');

        return self::SUCCESS;
    }
}
