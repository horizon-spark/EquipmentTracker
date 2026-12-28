<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('app:create-admin {email : E-mail администратора} {--name=Администратор : Имя администратора} {--password= : Пароль (если не указан, будет запрошен)} {--demo : Ограничить учётную запись до просмотра (демо-пользователь)}')]
#[Description('Создаёт или обновляет учётную запись администратора')]
class CreateAdminCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $name = trim((string) $this->option('name')) ?: 'Администратор';
        $password = $this->option('password');

        if ($password === null || $password === '') {
            if (! $this->input->isInteractive()) {
                $this->error('Укажите пароль через --password.');

                return self::FAILURE;
            }

            $password = $this->secret('Пароль (минимум 8 символов)');
            $confirmation = $this->secret('Повторите пароль');

            if ($password !== $confirmation) {
                $this->error('Пароли не совпадают.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make([
            'email' => $email,
            'name' => $name,
            'password' => $password,
        ], [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'is_demo' => (bool) $this->option('demo'),
            ],
        );

        $message = $user->wasRecentlyCreated
            ? "Администратор {$email} создан."
            : "Учётная запись администратора {$email} обновлена.";

        $this->info($message);

        return self::SUCCESS;
    }
}
