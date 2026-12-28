<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('app:reset-demo {--force : Выполнить без подтверждения}')]
#[Description('Сбрасывает демонстрационные данные к исходному набору')]
class ResetDemoDataCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->option('force')) {
            if (! $this->input->isInteractive()) {
                $this->error('Для неинтерактивного запуска укажите --force.');

                return self::FAILURE;
            }

            if (! $this->confirm('Сбросить все демонстрационные данные к исходным?')) {
                $this->info('Сброс отменён.');

                return self::FAILURE;
            }
        }

        DB::transaction(function (): void {
            foreach ([
                'service_supplies',
                'service',
                'equipment',
                'employee',
                'location',
                'type_equipment',
                'supplies',
                'notifications',
                'imports',
                'exports',
                'failed_import_rows',
            ] as $table) {
                DB::table($table)->delete();
            }

            $this->call('db:seed', [
                '--class' => DemoDataSeeder::class,
                '--force' => true,
            ]);

            $email = config('demo.user.email');
            $password = config('demo.user.password');

            if (filled($email) && filled($password)) {
                User::query()->updateOrCreate(
                    ['email' => $email],
                    [
                        'name' => (string) config('demo.user.name', 'Демо'),
                        'password' => (string) $password,
                        'is_demo' => true,
                    ],
                );
            }
        });

        $this->info('Демо-данные сброшены к исходному состоянию.');

        return self::SUCCESS;
    }
}
