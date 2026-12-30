<?php

namespace App\Console\Commands;

use App\Domain\Administration\Actions\CreateInitialAdmin;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateAdminCommand extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Membuat Super Administrator pertama pada instalasi baru';

    public function handle(CreateInitialAdmin $action): int
    {
        $name = (string) $this->ask('Nama');
        $email = (string) $this->ask('Email');
        $password = (string) $this->secret('Kata sandi (minimal 12 karakter, huruf besar, huruf kecil, dan angka)');

        if ($password !== (string) $this->secret('Ulangi kata sandi')) {
            $this->error('Kata sandi tidak sama.');

            return self::FAILURE;
        }

        try {
            $user = $action->execute($name, $email, $password);
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        } catch (BusinessRuleException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Super Administrator {$user->email} dibuat. Masuk lewat ".url('/admin'));

        return self::SUCCESS;
    }
}
