<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\Service;
use App\Models\Supply;
use App\Models\TypeEquipment;
use Database\Factories\SupplyFactory;
use Database\Factories\TypeEquipmentFactory;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    /**
     * Seed the application's database with demo equipment tracking data.
     */
    public function run(): void
    {
        $locations = collect($this->locations())
            ->map(fn (array $attributes): Location => Location::query()->updateOrCreate(
                [
                    'city' => $attributes['city'],
                    'office' => $attributes['office'],
                ],
                ['address' => $attributes['address']],
            ));

        $employees = collect($this->employees())
            ->map(fn (string $fullName, int $index): Employee => Employee::query()->updateOrCreate(
                ['full_name' => $fullName],
                ['id_location' => $locations[$index % $locations->count()]->id_location],
            ));

        $types = collect(TypeEquipmentFactory::catalog())
            ->map(fn (array $attributes): TypeEquipment => TypeEquipment::query()->updateOrCreate(
                [
                    'name_type' => $attributes['name_type'],
                    'manufacturer' => $attributes['manufacturer'],
                    'model' => $attributes['model'],
                ],
            ));

        $supplies = collect(SupplyFactory::catalog())
            ->map(fn (string $name, int $index): Supply => Supply::query()->firstOrCreate(
                ['name_supplies' => $name],
                ['quantity' => 350 + ($index * 10)],
            ));

        $equipment = collect(range(0, 29))
            ->map(function (int $index) use ($employees, $types): Equipment {
                $isAssigned = $index < 20;
                $hasSerialNumber = $index < 25;

                return Equipment::query()->firstOrCreate(
                    ['inv_number' => sprintf('INV-%04d', $index + 1)],
                    [
                        'serial_number' => $hasSerialNumber ? sprintf('SN-%04d', $index + 1) : null,
                        'id_type' => $types[$index % $types->count()]->id_type,
                        'id_employee' => $isAssigned ? $employees[$index % $employees->count()]->id_employee : null,
                        'assignment_date' => $isAssigned
                            ? now()->subDays(30 + ($index * 17))->toDateString()
                            : null,
                    ],
                );
            });

        $descriptions = [
            'Плановое техобслуживание',
            'Чистка от пыли',
            'Замена картриджа',
            'Заправка картриджа',
            'Диагностика неисправности',
            'Замена комплектующих',
            'Обновление прошивки',
            'Настройка после перемещения',
        ];

        foreach (range(0, 24) as $index) {
            $service = Service::query()->firstOrCreate(
                [
                    'id_equipment' => $equipment[$index]->id_equipment,
                    'description' => $descriptions[$index % count($descriptions)],
                ],
                [
                    'service_date' => now()->subDays(($index * 7) % 180)->toDateString(),
                ],
            );

            if (! $service->wasRecentlyCreated) {
                continue;
            }

            $usedSupplyCount = ($index % 3) + 1;

            for ($usedIndex = 0; $usedIndex < $usedSupplyCount; $usedIndex++) {
                $supply = $supplies[($index + ($usedIndex * 3)) % $supplies->count()];

                $service->supplies()->attach($supply->id_supply, [
                    'quantity_used' => (($index + $usedIndex) % 5) + 1,
                ]);
            }
        }
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function locations(): array
    {
        return [
            ['city' => 'Москва', 'office' => 'Центральный офис', 'address' => 'ул. Тверская, д. 1'],
            ['city' => 'Москва', 'office' => 'Склад', 'address' => 'ул. Складская, д. 5'],
            ['city' => 'Санкт-Петербург', 'office' => 'Офис', 'address' => 'Невский пр-т, д. 10'],
            ['city' => 'Казань', 'office' => 'Офис', 'address' => 'ул. Баумана, д. 15'],
            ['city' => 'Екатеринбург', 'office' => 'Сервисный центр', 'address' => 'ул. Ленина, д. 20'],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function employees(): array
    {
        return [
            'Иванов Иван Иванович',
            'Петрова Анна Сергеевна',
            'Сидоров Алексей Петрович',
            'Кузнецова Мария Андреевна',
            'Смирнов Дмитрий Николаевич',
            'Волкова Елена Викторовна',
            'Морозов Сергей Александрович',
            'Новикова Ольга Игоревна',
            'Фёдоров Павел Алексеевич',
            'Соколова Наталья Дмитриевна',
            'Попов Андрей Владимирович',
            'Лебедева Светлана Юрьевна',
            'Козлов Максим Олегович',
            'Виноградова Ирина Павловна',
            'Захаров Артём Романович',
        ];
    }
}
