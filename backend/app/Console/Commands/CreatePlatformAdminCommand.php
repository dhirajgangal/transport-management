<?php

namespace App\Console\Commands;

use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreatePlatformAdminCommand extends Command
{
    protected $signature = 'platform:create-admin';

    protected $description = 'Interactively create a platform Super Admin (password is typed hidden, never passed as an argument)';

    public function handle(AuditLogger $auditLogger): int
    {
        $data = [
            'name' => (string) $this->ask('Full name'),
            'email' => strtolower(trim((string) $this->ask('Email'))),
            'password' => (string) $this->secret('Password (min 12 characters)'),
            'password_confirmation' => (string) $this->secret('Repeat the password'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($data, $auditLogger): void {
            $admin = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'status' => 'active',
                'is_platform_admin' => true,
                'platform_role' => PlatformRole::SuperAdmin,
            ]);

            $auditLogger->log('platform.admin.created', $admin, null, $admin);
        });

        $this->info('Platform Super Admin created: '.$data['email']);

        return self::SUCCESS;
    }
}
